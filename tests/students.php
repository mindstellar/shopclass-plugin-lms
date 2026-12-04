<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** What the Students screen says about one enrolment: status, progress, order and the progress panel's rows. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Admin\Students;
use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Lesson;

function osc_esc_html($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function _n($one, $many, $count, $domain = '')
{
    return (int) $count === 1 ? $one : $many;
}
function osc_route_admin_url($id, $args = array())
{
    return 'https://example.test/oc-admin/index.php?page=plugins&action=renderplugin&route=' . $id;
}
function osc_admin_base_url($index = false)
{
    return 'https://example.test/oc-admin/' . ($index ? 'index.php' : '');
}
function osc_route_url($id, $args = array())
{
    return 'https://example.test/' . $id . '?a=1&code=' . implode('/', $args);
}
function osc_admin_billing_order_url(int $orderId): string
{
    return osc_admin_base_url(true) . '?page=billing&action=order&id=' . $orderId;
}

$day  = 86400;
$then = 1795000000;
$seat = static fn (string $status, ?int $completedAt = null, ?int $order = null, array $progress = array()): Enrolment
    => new Enrolment(5, 9, 10, $order, $status, $then, $completedAt, null, 0, $progress);

harness_section('status');
pin('an active seat is in progress', array('state' => 'processing', 'word' => 'In progress', 'row' => 'status-active'), Students::status($seat(Enrolment::ACTIVE)));
pin('an active completed seat is Completed', array('state' => 'active', 'word' => 'Completed', 'row' => 'status-active'), Students::status($seat(Enrolment::ACTIVE, $then + $day)));
pin('a revoked seat reads Access ended', array('state' => 'refunded', 'word' => 'Access ended', 'row' => 'status-inactive'), Students::status($seat(Enrolment::REVOKED)));
pin('a completed seat that was revoked reads Access ended too', 'Access ended', Students::status($seat(Enrolment::REVOKED, $then + $day))['word']);

harness_section('progress');
pin('the progress text comes from the summary', '8 of 24 · 33%', Students::progressText(array('done' => 8, 'total' => 24, 'percent' => 33)));

harness_section('cells');
$cell = Students::orderCell(1042);
check('an order id is a link to the order', str_contains($cell, '<a href="https://example.test/oc-admin/index.php?page=billing&amp;action=order&amp;id=1042">#1042</a>'), $cell);
$none = Students::orderCell(null);
check('no order id says No order, with no link', str_contains($none, 'No order') && !str_contains($none, '<a '), $none);
pin('order 0 is no order', $none, Students::orderCell(0));
$name = Students::nameCell('<script>alert(1)</script> Tom', 'tom"@example.test');
check('a name with markup is escaped', !str_contains($name, '<script>') && str_contains($name, '&lt;script&gt;alert(1)&lt;/script&gt; Tom'), $name);
check('and so is the e-mail', str_contains($name, 'tom&quot;@example.test') && !str_contains($name, 'tom"@'), $name);
$bare = Students::nameCell('', 'ann@example.test');
check('an account with no name shows the e-mail once', substr_count($bare, 'ann@example.test') === 1 && str_contains($bare, '<strong>ann@example.test</strong>'), $bare);

harness_section('the Certificate row action');
$code   = '0123456789abcdef';
$holder = static fn (string $status, ?int $completedAt, ?string $code): Enrolment => new Enrolment(5, 9, 10, null, $status, $then, $completedAt, $code);
$on     = new Course(10, false, true);
$off    = new Course(10, false, false);
$link   = Students::certificateAction($holder(Enrolment::ACTIVE, $then + $day, $code), $on);
check('a completed seat with a code gets the action, opening in a new tab', str_starts_with($link, '<li><a ') && str_contains($link, '>Certificate</a></li>') && str_contains($link, 'target="_blank"') && str_contains($link, 'rel="noopener"'), $link);
check('the link is the check address, escaped', str_contains($link, 'href="' . osc_esc_html(Certificates::checkUrl($code)) . '"') && str_contains($link, '?a=1&amp;code=' . $code . '"'), $link);
pin('a revoked seat with a code gets the same link', $link, Students::certificateAction($holder(Enrolment::REVOKED, $then + $day, $code), $on));
pin('a completed seat with no code gets none', '', Students::certificateAction($holder(Enrolment::ACTIVE, $then + $day, null), $on));
pin('with the switch off there is none', '', Students::certificateAction($holder(Enrolment::ACTIVE, $then + $day, $code), $off));
pin('an unfinished seat gets none', '', Students::certificateAction($holder(Enrolment::ACTIVE, null, null), $on));
pin('a seat of another course gets none', '', Students::certificateAction($holder(Enrolment::ACTIVE, $then + $day, $code), new Course(11, false, true)));

harness_section('the screen\'s address');
$base = 'https://example.test/oc-admin/index.php?page=plugins&action=renderplugin&route=lms-students';
pin('with nothing picked it is the bare screen', $base, Students::url());
pin('a course alone', $base . '&course=14', Students::url(14));
pin('All, an empty find and page 1 are left out', $base . '&course=14', Students::url(14, 'all', '  ', 1));
pin('the chip, the find and the page are kept', $base . '&course=14&show=ended&q=to+m%26x%3D1&iPage=3', Students::url(14, 'ended', ' to m&x=1 ', 3));
pin('an unknown chip is left out', $base . '&course=14', Students::url(14, 'zzz'));
pin('the student whose progress to show comes last', $base . '&course=14&show=done&student=5', Students::url(14, 'done', '', 1, array('student' => 5)));

harness_section('quiet lines');
$line = Students::quietLine(0, 0);
check('with no course it is one line with a link to Courses', str_starts_with($line, '<p class="lms-muted lms-quiet">There is no course yet') && substr_count($line, '<a href="https://example.test/oc-admin/index.php?page=plugins&amp;action=renderplugin&amp;route=lms-courses">Go to Courses</a>') === 1, $line);
$line = Students::quietLine(3, 0);
check('a course nobody joined says so, with no link', str_starts_with($line, '<p class="lms-muted lms-quiet">This course has no students yet.') && !str_contains($line, '<a '), $line);
pin('with a student there is no line', '', Students::quietLine(3, 1));
pin('a find that matches nobody is not an empty course', '', Students::quietLine(3, 0, ' tom '));

harness_section('the progress panel');
$a = new Lesson(1, 10, Lesson::LESSON, 'Welcome');
$b = new Lesson(2, 10, Lesson::LESSON, 'Typing data');
$c = new Lesson(3, 10, Lesson::LESSON, 'Later', '', null, 0, 3);
$q = new Lesson(4, 10, Lesson::QUIZ, 'Quiz one');
$x = new Lesson(5, 77, Lesson::LESSON, 'Of another course');
$course  = new Course(10, false, false, array(
    array('id' => 1, 'title' => 'Start', 'items' => array(1, 2, 5, 999)),
    array('id' => 2, 'title' => 'More', 'items' => array(3, 4)),
));
$lessons = array(1 => $a, 2 => $b, 3 => $c, 4 => $q, 5 => $x);
$utc     = new DateTimeZone('UTC');
$student = $seat(Enrolment::ACTIVE, null, null, array(1 => array('done' => $then + 60), 4 => array('done' => $then + 90)));
$out     = Students::outline($course, $lessons, $student, $utc, $then + $day);
pin('sections keep their order and names', array('Start', 'More'), array_column($out, 'title'));
pin('entries of another course or with no lesson are left out', array(1, 2), array_column($out[0]['items'], 'id'));
pin('a marked lesson is done with its date', array('done', $then + 60), array($out[0]['items'][0]['state'], $out[0]['items'][0]['at']));
pin('an open lesson with no mark is to do', array('todo', null), array($out[0]['items'][1]['state'], $out[0]['items'][1]['at']));
$opens = (int) (new DateTimeImmutable('@' . $then))->setTime(0, 0)->modify('+3 days')->getTimestamp();
pin('a drip lesson that has not opened says when it opens', array('locked', $opens), array($out[1]['items'][0]['state'], $out[1]['items'][0]['at']));
pin('a quiz that is not passed is to do, and is named a quiz', array('todo', Lesson::QUIZ), array($out[1]['items'][1]['state'], $out[1]['items'][1]['type']));
$later = Students::outline($course, $lessons, $student, $utc, $opens);
pin('the drip lesson is to do once its day comes', 'todo', $later[1]['items'][0]['state']);
$kolkata = Students::outline($course, $lessons, $student, new DateTimeZone('Asia/Kolkata'), $then);
check('the opening day follows the site time zone', $kolkata[1]['items'][0]['at'] !== $opens && $kolkata[1]['items'][0]['at'] % 3600 === 1800, (string) $kolkata[1]['items'][0]['at']);
$shown   = new Lesson(8, 10, Lesson::LESSON, 'Free look', '', null, 0, 3, true);
$preview = Students::outline(new Course(10, false, false, array(array('id' => 1, 'title' => 'Start', 'items' => array(3, 8)))), array(3 => $c, 8 => $shown), $student, $utc, $then + $day)[0]['items'];
pin('a preview lesson is to do before its drip day, as on the student\'s page; its neighbour stays locked', array(array('locked', $opens), array('todo', null)), array(array($preview[0]['state'], $preview[0]['at']), array($preview[1]['state'], $preview[1]['at'])));
$early = $seat(Enrolment::ACTIVE, null, null, array(3 => array('done' => $then + 5)));
pin('a lesson marked before its drip was set stays done', 'done', Students::outline($course, $lessons, $early, $utc, $then + 10)[1]['items'][0]['state']);

harness_section('quiz results on the progress panel');
$paper = static fn (int $attempts): array => array('pass' => 70, 'attempts' => $attempts, 'questions' => array());
$q3    = new Lesson(4, 10, Lesson::QUIZ, 'Three <b>tries</b>', '', null, 0, 0, false, array(), $paper(3));
$q0    = new Lesson(6, 10, Lesson::QUIZ, 'Any tries', '', null, 0, 0, false, array(), $paper(0));
$qd    = new Lesson(7, 10, Lesson::QUIZ, 'Later quiz', '', null, 0, 9, false, array(), $paper(3));
$quizzes = new Course(10, false, false, array(array('id' => 1, 'title' => 'Quizzes', 'items' => array(1, 4, 6, 7))));
$set     = array(1 => $a, 4 => $q3, 6 => $q0, 7 => $qd);
$rowsOf  = static function (array $progress) use ($quizzes, $set, $seat, $utc, $then, $day): array {
    return array_column(Students::outline($quizzes, $set, $seat(Enrolment::ACTIVE, null, null, $progress), $utc, $then + $day)[0]['items'], null, 'id');
};
$rows = $rowsOf(array(4 => array('attempts' => 2, 'score' => 50, 'right' => 1, 'total' => 2, 'last' => array('at' => $then + 70, 'right' => 0, 'total' => 2, 'score' => 0, 'wrong' => array(901, 904)))));
pin('a lesson row carries no quiz result', null, $rows[1]['quiz']);
pin('a quiz row carries the tries, the best score and what is left', array('attempts' => 2, 'score' => 50, 'passed' => false, 'tried' => true, 'limit' => 3, 'left' => 1), $rows[4]['quiz']);
pin('a quiz with no limit has no count of tries left', array('attempts' => 0, 'score' => 0, 'passed' => false, 'tried' => false, 'limit' => 0, 'left' => null), $rows[6]['quiz']);
check('the row does not carry which questions were wrong', !str_contains((string) json_encode($rows), '901'), (string) json_encode($rows[4]));
pin('a failed quiz reads the best score and the tries', 'Not passed · best 50% · 2 of 3 tries', Students::quizText($rows[4]['quiz']));
pin('a quiz nobody opened reads Not tried', 'Not tried', Students::quizText($rows[6]['quiz']));
pin('a failed quiz may get another try', array(true, false), array(Students::canRetry($rows[4]['quiz']), Students::canRetry($rows[6]['quiz'])));
pin('a quiz that is not open yet and was not tried stays locked', array('locked', false), array($rows[7]['state'], Students::canRetry($rows[7]['quiz'])));

$rows = $rowsOf(array(4 => array('attempts' => 3, 'score' => 50, 'right' => 1, 'total' => 2), 6 => array('attempts' => 1, 'score' => 0, 'right' => 0, 'total' => 2)));
pin('with every try used it says so', 'Not passed · best 50% · no tries left', Students::quizText($rows[4]['quiz']));
pin('with no limit it counts the tries', 'Not passed · best 0% · 1 try', Students::quizText($rows[6]['quiz']));
pin('only a quiz with a limit has another try to give', array(true, false), array(Students::canRetry($rows[4]['quiz']), Students::canRetry($rows[6]['quiz'])));

$rows = $rowsOf(array(4 => array('attempts' => 2, 'score' => 75, 'right' => 6, 'total' => 8, 'passed' => true, 'done' => $then + 80)));
pin('a passed quiz is done with the date of the pass', array('done', $then + 80), array($rows[4]['state'], $rows[4]['at']));
pin('and reads Passed with the best score', 'Passed · 75%', Students::quizText($rows[4]['quiz']));
pin('and with the date when one is given', 'Passed · 75% · 18 Nov 2026', Students::quizText($rows[4]['quiz'], '18 Nov 2026'));
pin('a passed quiz gets no other try', false, Students::canRetry($rows[4]['quiz']));

$rows = $rowsOf(array(4 => array('attempts' => 0, 'score' => 50, 'right' => 1, 'total' => 2), 6 => array('attempts' => 0, 'score' => 0, 'right' => 0, 'total' => 2)));
pin('after another try was given the best score still shows', 'Not passed · best 50% · 0 of 3 tries', Students::quizText($rows[4]['quiz']));
pin('also a best of nothing', 'Not passed · best 0% · 0 tries', Students::quizText($rows[6]['quiz']));
pin('and there is nothing more to give', false, Students::canRetry($rows[4]['quiz']));
$rows = $rowsOf(array(4 => 'junk', 6 => array('attempts' => '9', 'score' => 900, 'passed' => 1)));
pin('a broken entry reads as not tried', array('Not tried', 'Not tried'), array(Students::quizText($rows[4]['quiz']), Students::quizText($rows[6]['quiz'])));
pin('the title is handed over as stored, for the screen to escape', 'Three <b>tries</b>', $rows[4]['title']);

exit(harness_result());
