<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/teach-request.php';

use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Pages;
use mindstellar\lms\Teacher\Routes;

$database = 'osc_lms_teach_content_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');

Plugin::upgrade();
$cat = lms_teacher_site($admin);
scratchdb_forget_cache();
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();
$owner = seed_user($admin, 'tess', 'tess@example.test');
$other = seed_user($admin, 'tara', 'tara@example.test');
lms_teacher_give($owner, $boss);
lms_teacher_give($other, $boss);
$id = lms_teacher_draft($owner, $cat, 'Bread at home');
$lesson = Plugin::lessons()->create($id, Lesson::LESSON, 'Mix the dough');
$quiz   = Plugin::lessons()->create($id, Lesson::QUIZ, 'Check');
$lesson->files = array(77);
Plugin::lessons()->save($lesson);
$course = Plugin::courses()->find($id);
$course->sections[] = array('id' => Plugin::store()->nextId(), 'title' => 'Bread', 'items' => array($lesson->id, $quiz->id));
Plugin::courses()->save($course);

harness_section('teacher content editors');
$l = (string) $lesson->id;
$q = (string) $quiz->id;
$r = teachc($owner, Routes::LESSON, $l);
check('lesson opens with saved title, token and rich text', $r['status'] === 200 && str_contains($r['body'], 'Mix the dough') && str_contains($r['body'], 'CSRFToken') && str_contains($r['body'], 'data-rte'), json_encode($r['error']));
check('no files on teacher form', !str_contains($r['body'], 'name="files'));
pin('another teacher cannot see it', 404, teachc($other, Routes::LESSON, $l)['status']);
pin('a quiz has no lesson form', 404, teachc($owner, Routes::LESSON, $q)['status']);
pin('a guest must sign in', 302, teachc(0, Routes::QUIZ, $q)['status']);

$save = Routes::CONTENT_SAVE;
$post = array('id' => $l, 'type' => 'lesson', 'title' => 'Dough', 'video' => 'https://vimeo.com/456789',
    'length' => '10:30', 'body' => '<p><b>Mix</b></p><script>oops()</script>', 'preview' => '1', 'drip' => '3', 'files' => array(1));
pin('another teacher cannot save', 404, teachc($other, $save, '', 'POST', true, $post)['status']);
$r = teachc($owner, $save, '', 'POST', false, $post);
check('token required', in_array('Probable invalid request.', $r['flash'], true), json_encode($r['flash']));
$r = teachc($owner, $save, '', 'POST', true, array('video' => 'invalid') + $post);
$retry = teachc($owner, Routes::LESSON, $l, kept: (array) $r['kept']);
check('invalid link keeps typed values and removes scripts', str_contains($retry['body'], 'value="invalid"') && str_contains($retry['body'], 'Use a link') && !str_contains($retry['body'], '<script>oops()'));
Plugin::reset();
scratchdb_forget_cache();
pin('no write on refusal', 'Mix the dough', Plugin::lessons()->find($lesson->id)->title);
$r = teachc($owner, $save, '', 'POST', true, $post);
Plugin::reset();
scratchdb_forget_cache();
$now = Plugin::lessons()->find($lesson->id);
pin('valid lesson saved', array('Dough', '456789', 630, true, 3, array(77)), array($now->title, $now->video['id'] ?? '', $now->seconds, $now->preview, $now->drip, $now->files));
check('only safe markup', str_contains($now->body, '<b>Mix</b>') && !str_contains($now->body, '<script>'));

$questions = array();
foreach (array('single', 'multi', 'bool') as $type) {
    $questions[] = array('text' => 'Is it ready?', 'type' => $type, 'options' => array(
        array('text' => 'Yes', 'right' => true), array('text' => 'No', 'right' => false),
    ));
}
$post = array('id' => $q, 'type' => 'quiz', 'title' => 'Dough quiz', 'intro' => 'Review', 'pass' => '65',
    'attempts' => '2', 'shuffle' => '1', 'reveal' => '1', 'questions' => json_encode($questions));
$r = teachc($owner, $save, '', 'POST', true, array('title' => '') + $post);
$retry = teachc($owner, Routes::QUIZ, $q, kept: (array) $r['kept']);
check('quiz retry keeps questions and error', str_contains($retry['body'], 'Is it ready?') && str_contains($retry['body'], 'Give it a title.'));
$r = teachc($owner, $save, '', 'POST', true, $post);
check('quiz saved', in_array('The quiz is saved.', $r['flash'], true), json_encode($r));
Plugin::reset();
scratchdb_forget_cache();
$stored = Plugin::lessons()->find($quiz->id)->quiz;
pin('all three types', array('single', 'multi', 'bool'), array_column($stored['questions'] ?? array(), 'type'));
pin('quiz settings', array(65, 2, true, true), array($stored['pass'], $stored['attempts'], $stored['shuffle'], $stored['reveal']));
$r = teachc($owner, Routes::QUIZ, $q);
check('builder loads the saved questions', str_contains($r['body'], 'data-quiz-builder') && str_contains($r['body'], 'Is it ready?'));
pin('another teacher cannot see the answers', 404, teachc($other, Routes::QUIZ, $q)['status']);
$r = teachc($owner, $save, '', 'POST', true, array('questions' => '') + $post);
Plugin::reset();
scratchdb_forget_cache();
pin('missing builder data cannot erase questions', $stored, Plugin::lessons()->find($quiz->id)->quiz);
teachc($owner, $save, '', 'POST', true, array('questions' => '[null]') + $post);
Plugin::reset();
scratchdb_forget_cache();
pin('a malformed row cannot erase questions', $stored, Plugin::lessons()->find($quiz->id)->quiz);

harness_section('bookmarked editors during review');
$course->state = Course::WAITING;
Plugin::courses()->save($course);
$outline = Routes::url(Routes::OUTLINE, ['id' => $id]);
foreach ([Routes::LESSON => $l, Routes::QUIZ => $q] as $route => $entry) {
    $out = Pages::real()->resolve($route, (int) $entry, $owner);
    pin($route . ': the owner goes to the submitted course outline', ['redirect', $outline], [$out['kind'], $out['to'] ?? null]);
    pin($route . ': the editor redirects', 302, teachc($owner, $route, $entry)['status']);
    pin($route . ': another teacher gets no redirect', 404, teachc($other, $route, $entry)['status']);
}
pin('the wrong content type stays hidden during review', 404, teachc($owner, Routes::LESSON, $q)['status']);
$r = teachc($owner, Routes::OUTLINE, (string) $id);
check('the outline is read-only until withdrawal', $r['status'] === 200 && str_contains($r['body'], 'Take it back to edit') && !str_contains($r['body'], 'Save order'));
$stale = ['id' => $l, 'type' => 'lesson', 'title' => 'Changed', 'body' => '<p>Changed</p>'];
pin('a stale lesson form cannot save after submission', 404, teachc($owner, $save, '', 'POST', true, $stale)['status']);
pin('a stale quiz form cannot save after submission', 404, teachc($owner, $save, '', 'POST', true, ['title' => 'Changed'] + $post)['status']);
Plugin::reset();
scratchdb_forget_cache();
pin('the submission is unchanged', ['Dough', 'Dough quiz'], [Plugin::lessons()->find($lesson->id)->title, Plugin::lessons()->find($quiz->id)->title]);
exit(harness_result());
