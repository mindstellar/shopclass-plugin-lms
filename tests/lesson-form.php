<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * LessonForm::read(): the lesson and quiz editors' posts, cleaned with core's own rich-text
 * cleaner. Skips (exit 0) when core is not next to this plugin; set SHOPCLASS_CORE to point at it.
 */

require __DIR__ . '/lib/bootstrap.php';

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (!is_file($core . '/oc-includes/vendor/autoload.php')) {
    echo "SKIP  core not found (SHOPCLASS_CORE)\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
require_once $core . '/oc-includes/vendor/autoload.php';
if (!defined('UPLOADS_PATH')) {
    define('UPLOADS_PATH', sys_get_temp_dir() . '/');
}
if (!function_exists('osc_apply_filter')) {
    function osc_apply_filter($name, $value)
    {
        return $value;
    }
}
if (!function_exists('osc_base_url')) {
    function osc_base_url($withIndex = false)
    {
        return 'http://localhost/';
    }
}
if (!function_exists('osc_uploads_path')) {
    function osc_uploads_path()
    {
        return UPLOADS_PATH;
    }
}
if (!class_exists(\mindstellar\utility\Sanitize::class) || !class_exists(\HTMLPurifier::class)) {
    echo "SKIP  core's sanitiser is not loadable\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
require_once $core . '/oc-includes/osclass/helpers/hSanitize.php';

use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\Lesson;
use mindstellar\lms\Text;

$counter = 500;
$next    = static function () use (&$counter): int {
    return ++$counter;
};
$lesson = static fn (): Lesson => new Lesson(7, 42, 'lesson', 'Old title', '<p>old</p>', array('provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'), 90, 3, true, array(11, 12));
$read   = static fn (array $post, ?Lesson $l = null): array => LessonForm::read($post + array('title' => 'New title', 'body' => '', 'video' => '', 'length' => '', 'drip' => '0', 'preview' => ''), $l ?? $lesson(), $next);

harness_section('body');
$r = $read(array('body' => '<p>Hi <strong>there</strong></p><script>alert(1)</script><iframe src="https://evil.test"></iframe><p onclick="x()">Go</p>'));
pin('saved', array(), $r['errors']);
check('script and iframe are gone', stripos($r['lesson']->body, '<script') === false && stripos($r['lesson']->body, '<iframe') === false && stripos($r['lesson']->body, 'onclick') === false, $r['lesson']->body);
check('formatting is kept', strpos($r['lesson']->body, '<strong>there</strong>') !== false);
pin('the title stays as typed', 'The <h1> & &lt;p&gt; tags', Text::typed($read(array('title' => ' The <h1> & &lt;p&gt; tags '))['lesson']->title));
pin('a long title is cut at 200', 200, mb_strlen($read(array('title' => str_repeat('é', 300)))['lesson']->title));
check('no title is an error', $read(array('title' => '  '))['lesson'] === null);

$code = '<p>Write &lt;h1&gt; &amp; &amp;lt;</p>';
check('code in the lesson text is kept', str_contains($read(array('body' => $code))['lesson']->body, $code));
$field = html_entity_decode(osc_esc_html(LessonForm::editorBody($code)), ENT_QUOTES | ENT_HTML5);
pin('and comes back as text in the editor', 'Write <h1> & &lt;', html_entity_decode(strip_tags($field), ENT_QUOTES | ENT_HTML5));

harness_section('video');
$r = $read(array('video' => 'https://youtu.be/abcDEF12345'));
pin('a good link is stored as provider and id', array('provider' => 'youtube', 'id' => 'abcDEF12345'), $r['lesson']->video);
foreach (array('https://evil.test/watch?v=abcDEF12345', 'javascript:alert(1)', '<iframe src="https://youtu.be/abcDEF12345"></iframe>') as $link) {
    $old = $lesson();
    $r   = $read(array('video' => $link), $old);
    check('refused: ' . $link, $r['lesson'] === null && $r['errors'] !== array());
    pin('the stored video is untouched', array('provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'), $old->video);
}
pin('an empty link takes the video off', null, $read(array('video' => ''))['lesson']->video);

harness_section('length, drip, preview');
pin('14:05', 845, $read(array('length' => '14:05'))['lesson']->seconds);
pin('1:02:03', 3723, $read(array('length' => '1:02:03'))['lesson']->seconds);
pin('a bare number is minutes', 600, $read(array('length' => '10'))['lesson']->seconds);
pin('empty is none', 0, $read(array('length' => ''))['lesson']->seconds);
pin('a day is the most', 86400, $read(array('length' => '99999:00'))['lesson']->seconds);
check('"soon" is an error', $read(array('length' => 'soon'))['lesson'] === null);
check('seconds over 59 are an error', $read(array('length' => '1:75'))['lesson'] === null);
pin('shown as 14:05', '14:05', LessonForm::showSeconds(845));
pin('shown as 1:02:03', '1:02:03', LessonForm::showSeconds(3723));
pin('none shows nothing', '', LessonForm::showSeconds(0));
pin('drip', array(0, 0, 3650, 12, 0), array(
    $read(array('drip' => '-4'))['lesson']->drip,
    $read(array('drip' => 'abc'))['lesson']->drip,
    $read(array('drip' => '99999'))['lesson']->drip,
    $read(array('drip' => '12'))['lesson']->drip,
    $read(array('drip' => ''))['lesson']->drip,
));
pin('preview ticked and not', array(true, false), array($read(array('preview' => '1'))['lesson']->preview, $read(array('preview' => ''))['lesson']->preview));

harness_section('what a post cannot change');
$r = $read(array('course' => '999', 'type' => 'quiz', 'files' => '1,2', 'id' => '55', 'quiz' => '{}'));
pin('course, type, id and files stay', array(42, 'lesson', 7, array(11, 12), null), array($r['lesson']->course, $r['lesson']->type, $r['lesson']->id, $r['lesson']->files, $r['lesson']->quiz));
$old = $lesson();
$read(array('title' => 'Changed'), $old);
pin('the lesson passed in is not changed', 'Old title', $old->title);

harness_section('file ticks');
$courseFiles = array(11, 12, 13);
$ticks       = static fn (array $post, ?Lesson $l = null): ?array => LessonForm::read($post + array('title' => 'T'), $l ?? $lesson(), $next, null, $courseFiles)['lesson']?->files;
pin('ticked files of the course are kept', array(13, 11), $ticks(array('files' => array('13', '11'))));
pin('a file of another product is dropped', array(12), $ticks(array('files' => array('12', '99', '-1', 'x', array('11')))));
pin('a repeated id counts once', array(12), $ticks(array('files' => array('12', '12'))));
pin('no ticks clears them', array(), $ticks(array()));
pin('a stored tick whose file is gone goes on save', array(), $ticks(array('files' => array('14')), new Lesson(7, 42, 'lesson', 'T', '', null, 0, 0, false, array(14))));
fresh();
$stored = \mindstellar\lms\Plugin::lessons()->create(42, 'lesson', 'Kept');
$saved  = LessonForm::read(array('title' => 'Kept', 'files' => array('12', '13')), $stored, $next, null, $courseFiles)['lesson'];
\mindstellar\lms\Plugin::lessons()->save($saved);
pin('ticks survive a save and reload', array(12, 13), \mindstellar\lms\Plugin::lessons()->find($stored->id)->files);
pin('without Digital Goods the stored ticks stay', array(12, 13), LessonForm::read(array('title' => 'Kept'), \mindstellar\lms\Plugin::lessons()->find($stored->id), $next)['lesson']->files);
pin('a quiz takes no ticks', array(), LessonForm::read(array('title' => 'Q', 'questions' => '[]', 'files' => array('11')), new Lesson(9, 42, 'quiz', 'Q'), $next, null, $courseFiles)['lesson']->files);

harness_section('a quiz');
$quiz = static fn (): Lesson => new Lesson(8, 42, 'quiz', 'Quiz', '', null, 0, 0, false, array(), null);
$qpost = array('title' => 'Quiz one', 'intro' => 'Go', 'pass' => '60', 'attempts' => '2', 'shuffle' => '1', 'reveal' => '',
    'questions' => json_encode(array(array('type' => 'single', 'text' => 'Q?', 'options' => array(array('text' => 'a', 'right' => true), array('text' => 'b', 'right' => false))))));
$r = LessonForm::read($qpost, $quiz(), $next);
pin('saved', array(), $r['errors']);
pin('settings', array(60, 2, true, false, 'Go'), array($r['lesson']->quiz['pass'], $r['lesson']->quiz['attempts'], $r['lesson']->quiz['shuffle'], $r['lesson']->quiz['reveal'], $r['lesson']->quiz['intro']));
pin('one question with ids', true, $r['lesson']->quiz['questions'][0]['id'] > 500 && $r['lesson']->quiz['questions'][0]['options'][1]['id'] > 500);
pin('a quiz post carries no body or video', array('', null), array($r['lesson']->body, $r['lesson']->video));
$r = LessonForm::read(array('questions' => '{broken') + $qpost, $quiz(), $next);
check('broken question JSON is an error', $r['lesson'] === null && $r['errors'] !== array());
$r = LessonForm::read(array('pass' => '500') + $qpost, $quiz(), $next);
check('a bad pass mark refuses the save', $r['lesson'] === null);
$stored = $quiz();
$stored->quiz = array('pass' => 70, 'questions' => array());
$r = LessonForm::read(array('pass' => '500') + $qpost, $stored, $next);
pin('a refused quiz keeps its old questions', array('pass' => 70, 'questions' => array()), $stored->quiz);

exit(harness_result());
