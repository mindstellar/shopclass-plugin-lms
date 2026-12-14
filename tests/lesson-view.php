<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** LessonView::of(): content only for readable states, and never a quiz's questions or answers. */

require __DIR__ . '/lib/access-fixture.php';

use mindstellar\lms\Decision;
use mindstellar\lms\Files;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonSummary;
use mindstellar\lms\LessonView;
use mindstellar\lms\Quiz;

if (!function_exists('_n')) {
    function _n($one, $many, $count, $domain = '')
    {
        return $count === 1 ? $one : $many;
    }
}

if (!function_exists('osc_route_url')) {
    function osc_route_url($id, $args = array())
    {
        return 'https://shop.test/' . $id . '/' . implode('/', $args);
    }
}

$f   = lms_access_fixture();
$a   = $f['access'];
$ids = $f['ids'];
$u   = $f['users'];
Files::$finder = static fn (int $itemId): array => $itemId === 10 ? array(
    array('pk_i_id' => 501, 'fk_i_item_id' => 10, 's_name' => 'notes.pdf', 'i_size' => 2048, 's_token' => str_repeat('a', 32)),
    array('pk_i_id' => 502, 'fk_i_item_id' => 10, 's_name' => 'week2.zip', 'i_size' => 4096, 's_token' => str_repeat('b', 32)),
    array('pk_i_id' => 503, 'fk_i_item_id' => 10, 's_name' => 'taster.pdf', 'i_size' => 100, 's_token' => str_repeat('c', 32)),
) : array();
Files::$on = true;

$early = $f['enrolledAt'] + 3600;
$cases = array(
    'signed out'        => $a->decide(0, $ids['open']),
    'stranger'          => $a->decide($u['stranger'], $ids['open']),
    'other course'      => $a->decide($u['otherStudent'], $ids['open']),
    'revoked'           => $a->decide($u['revoked'], $ids['open']),
    'locked'            => $a->decide($u['student'], $ids['drip'], false, $early),
    'not found'         => $a->decide($u['student'], $ids['orphan']),
    'hidden product'    => $a->decide($u['hiddenStudent'], $ids['hidden']),
);
harness_section('states that are not readable');
foreach ($cases as $label => $decision) {
    $view = LessonView::of($decision);
    check($label . ': not readable', !$decision->readable());
    pin($label . ': only state, title and date', array('state', 'title', 'opensAt'), array_keys($view));
    $json = json_encode($view);
    check($label . ': no body, video or file in the JSON', !preg_match('/Secret|Drip body|abcDEF12345|123456789|\.pdf|\.zip|token/', (string) $json), (string) $json);
}
pin('the locked view has the title and open date', array('Week two', $cases['locked']->opensAt), array(LessonView::of($cases['locked'])['title'], LessonView::of($cases['locked'])['opensAt']));
pin('a not-found view names nothing', '', LessonView::of($cases['not found'])['title']);

harness_section('open');
$v = LessonView::of($a->decide($u['student'], $ids['open']));
pin('state', Decision::OPEN, $v['state']);
pin('title, body and length', array('Open', '<p>Secret body</p>', 300), array($v['title'], $v['body'], $v['seconds']));
pin('video', array('provider' => 'youtube', 'id' => 'abcDEF12345', 'embed' => 'https://www.youtube-nocookie.com/embed/abcDEF12345'), $v['video']);
pin('its ticked file, linked to Digital Goods', array(array('id' => 501, 'name' => 'notes.pdf', 'size' => 2048, 'url' => 'https://shop.test/digital-goods-download/' . str_repeat('a', 32))), $v['files']);

harness_section('preview and admin: content, file names without links');
$p = LessonView::of($a->decide(0, $ids['preview']));
pin('preview body', '<p>Preview body</p>', $p['body']);
pin('preview file has no link', array(array('id' => 503, 'name' => 'taster.pdf', 'size' => 100, 'url' => '')), $p['files']);
$ad = LessonView::of($a->decide(0, $ids['drip'], true, $early));
pin('admin reads a locked lesson', array(Decision::ADMIN, '<p>Drip body</p>', 'vimeo'), array($ad['state'], $ad['body'], $ad['video']['provider']));
pin('admin file has no link', array(array('id' => 502, 'name' => 'week2.zip', 'size' => 4096, 'url' => '')), $ad['files']);

harness_section('files without Digital Goods');
Files::$on = false;
pin('an open lesson lists none', array(), LessonView::of($a->decide($u['student'], $ids['open']))['files']);
Files::$on = true;

harness_section('a quiz never carries its questions');
foreach (array('student' => $a->decide($u['student'], $ids['quiz']), 'admin' => $a->decide(0, $ids['quiz'], true), 'stranger' => $a->decide($u['stranger'], $ids['quiz'])) as $label => $decision) {
    $q    = LessonView::of($decision);
    $json = (string) json_encode($q);
    check($label . ': no "right" in the JSON', !str_contains($json, '"right"'), $json);
    check($label . ': no questions, options or quiz key', !preg_match('/"(questions|options|quiz)":/', $json) && !str_contains($json, 'Sky?') && !str_contains($json, 'Blue'), $json);
}
pin('the student sees it is a quiz', 'quiz', LessonView::of($a->decide($u['student'], $ids['quiz']))['type']);

harness_section('the kind a row shows');
$kinds = array();
foreach (array('open', 'drip', 'quiz') as $name) {
    $kinds[$name] = LessonView::kind($a->decide(0, $ids[$name], true)->lesson);
}
pin('a lesson with a video is video, a quiz is quiz', array('video', 'video', 'quiz'), array($kinds['open'], $kinds['drip'], $kinds['quiz']));
$text = new Lesson(900, 10, Lesson::LESSON, 'Reading', '<p>Words</p>');
pin('a lesson with no video is read', 'read', LessonView::kind($text));
$text->video = array('provider' => 'evil', 'id' => 'x');
pin('and so is one whose video is not a known one', 'read', LessonView::kind($text));
$quizLesson = $a->decide(0, $ids['quiz'], true)->lesson;
$row = array('type' => $quizLesson->type, 'kind' => LessonView::kind($quizLesson), 'seconds' => 0, 'state' => Decision::OPEN, 'questions' => Quiz::count($quizLesson->quiz), 'closed' => false);
$said = PageData::rowMeta($row);
check('a quiz row says how many questions and nothing of them', preg_match('/^\d+ questions?$/', $said) === 1 && !str_contains($said, 'Sky?') && !str_contains($said, 'Blue'), $said);
pin('a video row says its length, a text row that it is to read', array('5 min', '5 min read', ''), array(
    PageData::rowMeta(array('type' => 'lesson', 'kind' => 'video', 'seconds' => 300, 'state' => Decision::OPEN)),
    PageData::rowMeta(array('type' => 'lesson', 'kind' => 'read', 'seconds' => 300, 'state' => Decision::OPEN)),
    PageData::rowMeta(array('type' => 'lesson', 'kind' => 'read', 'seconds' => 0, 'state' => Decision::OPEN)),
));
pin('a locked row adds its day', '5 min · Opens 2 Dec', PageData::rowMeta(array('type' => 'lesson', 'kind' => 'video', 'seconds' => 300, 'state' => Decision::LOCKED, 'date' => '2 Dec')));

harness_section('outline and review summaries');
$text->seconds = 61;
$text->drip = 1;
$text->files = [501, 502];
$text->preview = true;
pin('the outline rounds a partial minute like the student view', '2 min read', LessonSummary::of($text));
pin('the review adds access and file counts', '2 min read · Preview · 2 files · Opens after 1 day', LessonSummary::of($text, true));
$text->video = ['provider' => 'vimeo', 'id' => '123456'];
pin('a video has the same duration', 'Video · 2 min', LessonSummary::of($text));
pin('the outline counts questions like the student view', $said, LessonSummary::of($quizLesson));
pin('only the review adds the pass mark', $said . ' · Pass at ' . Quiz::passMark($quizLesson->quiz) . '%', LessonSummary::of($quizLesson, true));

harness_section('file sizes');
pin('the kind line: the ending in capitals, or the size alone', array('XLSX · 14 KB', 'PDF · 820 B', '820 B', '820 B'), array(Files::kind('budget.xlsx', 14 * 1024), Files::kind('a.b.pdf', 820), Files::kind('README', 820), Files::kind('odd.na me', 820)));
pin('bytes, KB, MB', array('820 B', '14 KB', '2.5 MB', '3 MB'), array(Files::size(820), Files::size(14 * 1024), Files::size(2621440), Files::size(3145728)));

exit(harness_result());
