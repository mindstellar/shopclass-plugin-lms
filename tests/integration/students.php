<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Students screen against a real database: who may post, enrol by e-mail, revoke and restore,
 * and the list's find, chips, pages and per-course counts.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/students.php
 */

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as "lms".
$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/builder-kit.php';

use mindstellar\lms\Access;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Students;
use mindstellar\lms\Certificates;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Decision;
use mindstellar\lms\Enrolment;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;

$database = 'osc_lms_students_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$t = DB_TABLE_PREFIX . 't_lms_enrolment';

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$tom    = seed_user($admin, 'tom', 'tom@example.test');
$ann    = seed_user($admin, 'ann', 'ann@example.test');
$sheets = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
$spain  = seed_item($admin, $cat, $seller, 'Spanish for Travellers', 0.0);
$empty  = seed_item($admin, $cat, $seller, 'SQL: First Steps', 5.0);
$mug    = seed_item($admin, $cat, $seller, 'A mug', 9.0);
scratchdb_forget_cache();
Plugin::reset();

$kv      = new KvStore();
$courses = new Courses($kv);
$lessons = new Lessons($kv);
$a       = $lessons->create($sheets, Lesson::LESSON, 'A');
$b       = $lessons->create($sheets, Lesson::LESSON, 'B');
$course  = $courses->create($sheets);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id)));
$courses->save($course);
$courses->create($spain);
$courses->create($empty);
Plugin::reset();

$boss = api_admin_seed_admin($admin, 'boss');
$mod  = api_admin_seed_admin($admin, 'mod', true);

$store = new DbEnrolmentStore();
$send  = static fn (int $as, array $fields, bool $token = true): array => lms_post($database, $as, Screens::STUDENTS, $fields, array(), $token);
$rows  = static fn (string $where = '1'): int => (int) $admin->query("SELECT COUNT(*) FROM {$t} WHERE {$where}")->fetch_row()[0];
$seat  = static fn (int $user, int $item): ?array => $admin->query("SELECT * FROM {$t} WHERE fk_i_user_id = {$user} AND fk_i_item_id = {$item}")->fetch_assoc();
$flash = static fn (array $r): string => (string) ($r['flash'][0][0] ?? '');

harness_section('who may post');
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => 'tom@example.test'), false);
pin('a post with no token enrols no one', 0, $rows());
pin('and is sent back with a message', 'error', $flash($r));
$r = $send($mod, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => 'tom@example.test'));
pin('a moderator enrols no one', array(0, 'error'), array($rows(), $flash($r)));

harness_section('enrol by e-mail');
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => 'nobody@example.test'));
pin('an unknown e-mail enrols no one and says so', array(0, 'error'), array($rows(), $flash($r)));
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => ''));
pin('an empty e-mail enrols no one', array(0, 'error'), array($rows(), $flash($r)));
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $mug, 'email' => 'tom@example.test'));
pin('a product that is not a course enrols no one', array(0, 'error'), array($rows(), $flash($r)));
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => '  tom@example.test '));
pin('a known e-mail makes one active row', array(1, Enrolment::ACTIVE, 'ok'), array($rows(), $seat($tom, $sheets)['s_status'] ?? '', $flash($r)));
pin('with no order', null, $seat($tom, $sheets)['fk_i_order_id']);
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => 'tom@example.test'));
pin('enrolling again keeps the one row', array(1, 'ok'), array($rows(), $flash($r)));
check('and says they are enrolled already', str_contains((string) ($r['flash'][0][1] ?? ''), 'already'), (string) ($r['flash'][0][1] ?? ''));

harness_section('revoke and restore');
$tomSeat = (int) $seat($tom, $sheets)['pk_i_id'];
$admin->query("UPDATE {$t} SET dt_enrolled = '2026-10-01 08:00:00' WHERE pk_i_id = {$tomSeat}");
Plugin::enrolments()->mark($tom, $sheets, $a->id, true);
$before  = $seat($tom, $sheets);
pin('the seat has a mark', 1, (int) $before['i_done']);
$annSeat = $store->insert($ann, $spain, null, time())->id;

$r = $send($boss, array('lms_do' => 'revoke-student', 'course' => $sheets, 'student' => $tomSeat), false);
pin('a revoke with no token changes nothing', Enrolment::ACTIVE, $seat($tom, $sheets)['s_status']);
$r = $send($mod, array('lms_do' => 'revoke-student', 'course' => $sheets, 'student' => $tomSeat));
pin('a moderator\'s revoke changes nothing', Enrolment::ACTIVE, $seat($tom, $sheets)['s_status']);
$r = $send($boss, array('lms_do' => 'revoke-student', 'course' => $sheets, 'student' => $annSeat));
pin('an enrolment of another course is refused', array(Enrolment::ACTIVE, 'error'), array($seat($ann, $spain)['s_status'], $flash($r)));
$r = $send($boss, array('lms_do' => 'revoke-student', 'course' => 999999, 'student' => $tomSeat));
pin('a course that does not exist is refused', array(Enrolment::ACTIVE, 'error'), array($seat($tom, $sheets)['s_status'], $flash($r)));

$r = $send($boss, array('lms_do' => 'revoke-student', 'course' => $sheets, 'student' => $tomSeat, 'show' => 'progress', 'q' => 'to m', 'iPage' => 2));
pin('revoke ends the access', array(Enrolment::REVOKED, 'ok'), array($seat($tom, $sheets)['s_status'], $flash($r)));
$after = $seat($tom, $sheets);
pin('the enrol date and progress are kept', array($before['dt_enrolled'], $before['s_progress'], $before['i_done']), array($after['dt_enrolled'], $after['s_progress'], $after['i_done']));

$admin->query("UPDATE {$t} SET s_status = 'revoked' WHERE pk_i_id = {$annSeat}");
$r = $send($boss, array('lms_do' => 'restore-student', 'course' => $sheets, 'student' => $annSeat));
pin('restore with an enrolment of another course is refused', array(Enrolment::REVOKED, 'error'), array($seat($ann, $spain)['s_status'], $flash($r)));
$r = $send($boss, array('lms_do' => 'restore-student', 'course' => $sheets, 'student' => $tomSeat), false);
pin('a restore with no token changes nothing', Enrolment::REVOKED, $seat($tom, $sheets)['s_status']);
$r = $send($boss, array('lms_do' => 'restore-student', 'course' => $sheets, 'student' => $tomSeat));
pin('restore brings the access back', array(Enrolment::ACTIVE, 'ok'), array($seat($tom, $sheets)['s_status'], $flash($r)));
$after = $seat($tom, $sheets);
pin('with the first enrol date and the progress', array('2026-10-01 08:00:00', $before['s_progress'], 1), array($after['dt_enrolled'], $after['s_progress'], (int) $after['i_done']));

$send($boss, array('lms_do' => 'revoke-student', 'course' => $sheets, 'student' => $tomSeat));
$r = $send($boss, array('lms_do' => 'enrol-student', 'course' => $sheets, 'email' => 'tom@example.test'));
pin('enrolling a revoked student by e-mail brings the same row back', array(1, Enrolment::ACTIVE, '2026-10-01 08:00:00'), array($rows("fk_i_item_id = {$sheets}"), $seat($tom, $sheets)['s_status'], $seat($tom, $sheets)['dt_enrolled']));
pin('an action that is not ours is left to the screen', array(true, ''), array($send($boss, array('lms_do' => 'save-outline', 'course' => $sheets))['reached'], $flash($send($boss, array('lms_do' => 'save-outline', 'course' => $sheets)))));

harness_section('the list');
// 24 more students in the first course, enrolled a minute apart: student 1 is the oldest.
$base = strtotime('2026-11-01 00:00:00 UTC');
$ids  = array();
for ($i = 1; $i <= 24; $i++) {
    $user    = seed_user($admin, sprintf('student%02d', $i), sprintf('s%02d@school.test', $i));
    $ids[$i] = $store->insert($user, $sheets, $i === 3 ? 77 : null, $base + $i * 60)->id;
}
$admin->query("UPDATE {$t} SET dt_completed = '2026-11-20 10:00:00' WHERE pk_i_id IN ({$ids[1]}, {$ids[2]}, {$ids[3]})");
$admin->query("UPDATE {$t} SET s_status = 'revoked' WHERE pk_i_id IN ({$ids[3]}, {$ids[4]})");
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_user SET s_name = '100% Maya_B <b>x</b>' WHERE s_email = 's05@school.test'");
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_user SET s_name = 'Maya Brook' WHERE s_email = 's06@school.test'");

$names = static fn (array $view): array => array_map(static fn (array $r): string => $r['email'], $view['rows']);
$all   = Students::view($sheets, 'all', '', 1);
pin('25 students, 20 on the first page', array(25, 20, 1, 2), array($all['total'], count($all['rows']), $all['page'], $all['pages']));
pin('newest first', array('s24@school.test', 's23@school.test'), array_slice($names($all), 0, 2));
$two = Students::view($sheets, 'all', '', 2);
pin('page 2 starts with row 21', 's04@school.test', $names($two)[0] ?? '');
pin('and ends with the oldest enrolment', 'tom@example.test', $names($two)[4] ?? '');
pin('no student is on both pages', array(), array_values(array_intersect($names($all), $names($two))));
pin('a page past the end is the last page', 2, Students::view($sheets, 'all', '', 9)['page']);
pin('the row carries the seat, the name and the e-mail', array($ids[24], 'student24', 's24@school.test', null), array($all['rows'][0]['seat']->id, $all['rows'][0]['name'], $all['rows'][0]['email'], $all['rows'][0]['seat']->orderId));

pin('the chip counts', array('all' => 25, 'progress' => 21, 'done' => 2, 'ended' => 2), $all['counts']);
foreach (array('progress', 'done', 'ended') as $chip) {
    $n = 0;
    for ($page = 1; $page <= Students::view($sheets, $chip, '', 1)['pages']; $page++) {
        $n += count(Students::view($sheets, $chip, '', $page)['rows']);
    }
    pin("the {$chip} chip lists as many rows as it counts", $all['counts'][$chip], $n);
}
pin('Completed lists students with access who completed', array('s02@school.test', 's01@school.test'), $names(Students::view($sheets, 'done', '', 1)));
pin('Access ended lists revoked seats, completed or not', array('s04@school.test', 's03@school.test'), $names(Students::view($sheets, 'ended', '', 1)));
pin('an unknown chip is All', 25, Students::view($sheets, 'zzz', '', 1)['total']);
pin('another course has its own students', array(1, 'ann@example.test'), array(Students::view($spain, 'all', '', 1)['total'], $names(Students::view($spain, 'all', '', 1))[0] ?? ''));
pin('a course with no students lists none', array(0, array('all' => 0, 'progress' => 0, 'done' => 0, 'ended' => 0)), array(count(Students::view($empty, 'all', '', 1)['rows']), Students::view($empty, 'all', '', 1)['counts']));

harness_section('find');
pin('find matches part of a name', array('s06@school.test', 's05@school.test'), $names(Students::view($sheets, 'all', 'maya', 1)));
pin('find matches part of an e-mail', array('tom@example.test'), $names(Students::view($sheets, 'all', 'm@example', 1)));
pin('the counts follow the find', array('all' => 2, 'progress' => 2, 'done' => 0, 'ended' => 0), Students::view($sheets, 'all', 'maya', 1)['counts']);
pin('% is text, not a wildcard', array('s05@school.test'), $names(Students::view($sheets, 'all', '100%', 1)));
pin('a lone % matches only the name that has one', 1, Students::view($sheets, 'all', '%', 1)['total']);
pin('_ is text too', array('s05@school.test'), $names(Students::view($sheets, 'all', 'Maya_B', 1)));
pin('and so is the escape sign', 0, Students::view($sheets, 'all', '!', 1)['total']);
pin('a quote in the find is harmless', 0, Students::view($sheets, 'all', "' OR 1=1 -- ", 1)['total']);
pin('find and a chip work together', array('s03@school.test'), $names(Students::view($sheets, 'ended', 's03', 1)));
$marked = Students::view($sheets, 'all', '100%', 1)['rows'][0];
check('a name with markup is escaped in the Student cell', !str_contains(Students::nameCell($marked['name'], $marked['email']), '<b>'), Students::nameCell($marked['name'], $marked['email']));

harness_section('one student, by e-mail and per course');
pin('one() reads a student of the course', array($tomSeat, 'tom', 'tom@example.test'), array(Students::one($sheets, $tomSeat)['seat']->id ?? 0, Students::one($sheets, $tomSeat)['name'] ?? '', Students::one($sheets, $tomSeat)['email'] ?? ''));
pin('and nothing for an enrolment of another course', null, Students::one($sheets, $annSeat));
pin('the seat carries its progress', array($a->id), array_keys(Students::one($sheets, $tomSeat)['seat']->progress));
pin('an account is found by its e-mail', $ann, Students::userIdByEmail(' ann@example.test '));
pin('an unknown or empty e-mail finds none', array(null, null, null), array(Students::userIdByEmail('ann@example'), Students::userIdByEmail(''), Students::userIdByEmail('%')));
pin('countsByCourse: everyone enrolled, and those with access who completed', array($sheets => array('students' => 25, 'completed' => 2), $spain => array('students' => 1, 'completed' => 0)), Students::countsByCourse(array($sheets, $spain, $empty, 999999)));
pin('and nothing for no courses', array(), Students::countsByCourse(array()));

harness_section('the screen');
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_item_description SET s_title = 'Spanish <i>fast</i>' WHERE fk_i_item_id = {$spain}");
$forms = static function (string $html): array {
    preg_match_all('~<form\b[^>]*method="post"[^>]*>.*?</form>~s', $html, $found);
    $out = array();
    foreach ($found[0] as $form) {
        preg_match_all('~name="([^"]+)"\s+value="([^"]*)"~', $form, $f);
        $out[] = array_combine($f[1], $f[2]) + array('nocsrf' => preg_match('~^<form\b[^>]*\bnocsrf\b~', $form) === 1);
    }

    return $out;
};
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'q' => '100%'));
check('the screen draws with no notice', str_contains($html, '<table class="table">') && preg_match('~(Warning|Notice|Deprecated|Fatal error):~', $html) !== 1, $html);
check('a name with markup is escaped in the row and in its dialog', !str_contains($html, '<b>x</b>') && substr_count($html, 'Maya_B &lt;b&gt;x&lt;/b&gt;') === 2, $html);
check('a course title with markup is escaped in the select', !str_contains($html, '<i>fast</i>') && str_contains($html, '<option value="' . $spain . '">Spanish &lt;i&gt;fast&lt;/i&gt;</option>'), $html);
check('the find box keeps its value', str_contains($html, 'name="q" class="form-control form-control-sm" value="100%"'), $html);
$posts = $forms($html);
pin('the enrol form posts the course', array('lms_do' => 'enrol-student', 'course' => (string) $sheets, 'nocsrf' => false), $posts[0] ?? null);
pin('the revoke form posts the course, the enrolment and the list as it was', array('lms_do' => 'revoke-student', 'course' => (string) $sheets, 'student' => (string) $ids[5], 'iPage' => '1', 'q' => '100%', 'nocsrf' => false), $posts[1] ?? null);
pin('and there is no other post form', 2, count($posts));
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'show' => 'ended', 'q' => 's03'));
pin('a student whose access ended gets a restore form', array('lms_do' => 'restore-student', 'course' => (string) $sheets, 'student' => (string) $ids[3], 'iPage' => '1', 'show' => 'ended', 'q' => 's03', 'nocsrf' => false), $forms($html)[1] ?? null);
check('with the order link and no revoke', str_contains($html, 'id=77">#77</a>') && !str_contains($html, 'revoke-student'), $html);
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'q' => 'x" onfocus="alert(1)'));
check('a quote in the find cannot leave its attribute', str_contains($html, 'value="x&quot; onfocus=&quot;alert(1)"') && !str_contains($html, '" onfocus="'), $html);
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $tomSeat));
check('the progress panel lists the outline with the done date', str_contains($html, 'id="lms-student-progress"') && str_contains($html, '1 of 2 · 50%') && str_contains($html, 'Done on ') && str_contains($html, 'Not done'), $html);
check('an enrolment of another course opens no panel', !str_contains(lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $annSeat)), 'id="lms-student-progress"'));
$html = lms_screen($database, $boss, 'students.php', array('course' => $empty));
check('a course nobody joined is one quiet line under the enrol form and the course picker', str_contains($html, 'This course has no students yet.') && str_contains($html, 'value="enrol-student"') && str_contains($html, 'id="lms-st-course"') && !str_contains($html, '<table'), $html);

harness_section('a preview lesson with a later drip day');
$peek          = $lessons->create($sheets, Lesson::LESSON, 'Peek');
$peek->preview = true;
$peek->drip    = 300;
$lessons->save($peek);
$wait       = $lessons->create($sheets, Lesson::LESSON, 'Wait');
$wait->drip = 300;
$lessons->save($wait);
$course           = $courses->find($sheets);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id, $peek->id, $wait->id)));
$courses->save($course);
Plugin::reset();
pin('the student can open the preview and not its neighbour', array(Decision::PREVIEW, Decision::LOCKED), array(Access::lesson($tom, $peek->id)->state, Access::lesson($tom, $wait->id)->state));
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $tomSeat));
$step = static function (string $title) use (&$html): string {
    preg_match('~<li class="lms-step[^>]*>(?:(?!</li>).)*<span class="lms-step-title">' . $title . '\b.*?</li>~s', $html, $m);

    return $m[0] ?? '';
};
check('the panel reads the preview as open, like the student\'s page', str_contains($step('Peek'), 'class="lms-step is-todo"') && str_contains($step('Peek'), 'Not done') && !str_contains($step('Peek'), 'Opens '), $step('Peek'));
check('and the lesson beside it as not open yet', str_contains($step('Wait'), 'class="lms-step is-locked"') && str_contains($step('Wait'), 'Opens '), $step('Wait'));
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id)));
$courses->save($course);
Plugin::reset();

harness_section('the Certificate row action');
$admin->query("UPDATE {$t} SET s_cert_code = '00112233445566aa' WHERE pk_i_id = {$ids[1]}");
$admin->query("UPDATE {$t} SET s_cert_code = '00112233445566bb' WHERE pk_i_id = {$ids[3]}");
$switch = static function (bool $on) use ($courses, $sheets): void {
    $course              = $courses->find($sheets);
    $course->certificate = $on;
    $courses->save($course);
};
$action = static fn (string $code): string => '<li><a href="' . osc_esc_html(Certificates::checkUrl($code)) . '" target="_blank" rel="noopener">Certificate</a></li>';
// The screen child gets the same stand-in for the front route address as this process.
$drawn = static function (array $query) use ($database, $boss): string {
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d auto_prepend_file=' . escapeshellarg(__DIR__ . '/lib/route-url.php') . ' ' . escapeshellarg(__DIR__ . '/lib/screen-child.php')
        . ' ' . escapeshellarg($database) . ' ' . $boss . ' students.php ' . escapeshellarg((string) json_encode($query)) . ' 2>&1');

    return (string) strstr($out, "LMS_SCREEN\n");
};
$switch(true);
$html = $drawn(array('course' => $sheets, 'q' => 's01'));
check('a completed student with a code has the Certificate action to the check address', str_contains(Certificates::checkUrl('00112233445566aa'), '00112233445566aa') && substr_count($html, $action('00112233445566aa')) === 1, $html);
check('the revoke dialog says the certificate goes too', str_contains($html, 'They can no longer open lessons, download the files or show their certificate.'), $html);
$html = $drawn(array('course' => $sheets, 'q' => 's02'));
check('a completed student with no code has none', str_contains($html, 's02@school.test') && !str_contains($html, '>Certificate</a>'), $html);
$html = $drawn(array('course' => $sheets, 'q' => 's03'));
check('a revoked student with a code has the same action', substr_count($html, $action('00112233445566bb')) === 1, $html);
$html = $drawn(array('course' => $sheets, 'q' => 's24'));
check('a student in progress has none', str_contains($html, 's24@school.test') && !str_contains($html, '>Certificate</a>'), $html);
$switch(false);
$html = $drawn(array('course' => $sheets, 'q' => 's01'));
check('with the course\'s switch off nobody has it', str_contains($html, 's01@school.test') && !str_contains($html, '>Certificate</a>'), $html);

$html = lms_screen($database, $mod, 'students.php', array('course' => $sheets));
check('a moderator sees no student', str_contains($html, 'Only an administrator') && !str_contains($html, '<table') && !str_contains($html, '@'), $html);

harness_section('another try at a quiz');
$paper = static fn (int $attempts): array => array('intro' => '', 'pass' => 70, 'attempts' => $attempts, 'shuffle' => false, 'reveal' => true, 'questions' => array(
    array('id' => 901, 'type' => 'single', 'text' => 'Q1', 'options' => array(array('id' => 902, 'text' => 'a', 'right' => true), array('id' => 903, 'text' => 'b', 'right' => false))),
    array('id' => 904, 'type' => 'single', 'text' => 'Q2', 'options' => array(array('id' => 905, 'text' => 'a', 'right' => true), array('id' => 906, 'text' => 'b', 'right' => false))),
));
$quiz        = $lessons->create($sheets, Lesson::QUIZ, 'Check <em>one</em>');
$quiz->quiz  = $paper(2);
$lessons->save($quiz);
$blank       = $lessons->create($sheets, Lesson::QUIZ, 'Nothing in it');
$loose       = $lessons->create($sheets, Lesson::QUIZ, 'Not in the outline');
$loose->quiz = $paper(2);
$lessons->save($loose);
$other       = $lessons->create($spain, Lesson::QUIZ, 'Spanish quiz');
$other->quiz = $paper(2);
$lessons->save($other);
$course           = $courses->find($sheets);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id, $quiz->id, $blank->id, $other->id)));
$courses->save($course);
$spanish           = $courses->find($spain);
$spanish->sections = array(array('id' => 1, 'title' => 'Uno', 'items' => array($other->id)));
$courses->save($spanish);
Plugin::reset();

$failed = array('attempts' => 2, 'score' => 50, 'right' => 1, 'total' => 2, 'last' => array('at' => 1795000000, 'right' => 0, 'total' => 2, 'score' => 0, 'wrong' => array(901, 904)));
$put    = static function (int $seatId, array $entries) use ($admin, $t): void {
    $now = (array) json_decode((string) $admin->query("SELECT s_progress FROM {$t} WHERE pk_i_id = {$seatId}")->fetch_row()[0], true);
    $admin->query("UPDATE {$t} SET s_progress = '" . $admin->real_escape_string((string) json_encode($entries + $now)) . "' WHERE pk_i_id = {$seatId}");
};
$entryOf = static fn (int $seatId, int $lessonId): mixed => ((array) json_decode((string) $admin->query("SELECT s_progress FROM {$t} WHERE pk_i_id = {$seatId}")->fetch_row()[0], true))[$lessonId] ?? null;
$put($tomSeat, array($a->id => $failed, $quiz->id => $failed, $loose->id => $failed, $other->id => $failed));
$put($annSeat, array($other->id => $failed));
$admin->query("UPDATE {$t} SET s_status = 'active' WHERE pk_i_id = {$annSeat}");
$retry    = static fn (int $course, int $student, int $lesson): array => array('lms_do' => 'retry-quiz', 'course' => $course, 'student' => $student, 'lesson' => $lesson);
$tomRow   = static fn (): array => $admin->query("SELECT s_progress, i_done, dt_completed, s_status FROM {$t} WHERE pk_i_id = {$tomSeat}")->fetch_assoc();
$untouched = $tomRow();

$r = $send($boss, $retry($sheets, $tomSeat, $quiz->id), false);
pin('with no token nothing changes', $untouched, $tomRow());
$r = $send($mod, $retry($sheets, $tomSeat, $quiz->id));
pin('from a moderator nothing changes', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry($spain, $tomSeat, $other->id));
pin('an enrolment of another course is refused', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry($sheets, $annSeat, $quiz->id));
pin('and so is a student of another course', array($failed, 'error'), array($entryOf($annSeat, $other->id), $flash($r)));
$r = $send($boss, $retry($sheets, $tomSeat, $a->id));
pin('a lesson id changes nothing, also with tries stored under it', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry($sheets, $tomSeat, $other->id));
pin('a quiz of another course that this outline lists changes nothing', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry($sheets, $tomSeat, $loose->id));
pin('a quiz that is not in the outline changes nothing', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry($sheets, $tomSeat, 0));
pin('no lesson changes nothing', array($untouched, 'error'), array($tomRow(), $flash($r)));
$r = $send($boss, $retry(999999, $tomSeat, $quiz->id));
pin('a course that does not exist changes nothing', array($untouched, 'error'), array($tomRow(), $flash($r)));

$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $tomSeat, 'q' => 'tom'));
check('the panel shows the failed quiz with no try left', str_contains($html, 'Not passed · best 50% · no tries left'), $html);
check('and a quiz nobody tried', str_contains($html, 'Not tried'), $html);
check('a quiz title with markup is escaped', !str_contains($html, '<em>one</em>') && str_contains($html, 'Check &lt;em&gt;one&lt;/em&gt; <span class="lms-flag">Quiz</span>'), $html);
$tries = array_values(array_filter($forms($html), static fn (array $f): bool => ($f['lms_do'] ?? '') === 'retry-quiz'));
pin('only the tried quiz has an Allow another try form, with the list as it was', array(array('lms_do' => 'retry-quiz', 'course' => (string) $sheets, 'student' => (string) $tomSeat, 'lesson' => (string) $quiz->id, 'q' => 'tom', 'nocsrf' => false)), $tries);

$r = $send($boss, $retry($sheets, $tomSeat, $quiz->id) + array('q' => 'tom'));
pin('Allow another try sets the tries back to 0 and keeps the best and the last result', array('attempts' => 0) + $failed, $entryOf($tomSeat, $quiz->id));
pin('and says so', array('ok', 'They can take the quiz again. Their best score is kept.'), array($flash($r), (string) ($r['flash'][0][1] ?? '')));
pin('the other entries, the marks and the status are as they were', array($failed, $failed, $untouched['i_done'], $untouched['dt_completed'], $untouched['s_status']), array($entryOf($tomSeat, $loose->id), $entryOf($tomSeat, $other->id), $tomRow()['i_done'], $tomRow()['dt_completed'], $tomRow()['s_status']));
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $tomSeat));
check('the panel then counts 0 of 2 tries and offers nothing more', str_contains($html, 'Not passed · best 50% · 0 of 2 tries') && !str_contains($html, 'retry-quiz'), $html);
$given = $tomRow();
$r     = $send($boss, $retry($sheets, $tomSeat, $quiz->id));
pin('a second press has nothing to give', array($given, 'error'), array($tomRow(), $flash($r)));

$passed = array('attempts' => 2, 'score' => 100, 'right' => 2, 'total' => 2, 'passed' => true, 'done' => 1795000000, 'last' => array('at' => 1795000000, 'right' => 2, 'total' => 2, 'score' => 100, 'wrong' => array()));
$put($tomSeat, array($quiz->id => $passed));
$r = $send($boss, $retry($sheets, $tomSeat, $quiz->id));
pin('a passed quiz is left alone', array($passed, 'error'), array($entryOf($tomSeat, $quiz->id), $flash($r)));
$html = lms_screen($database, $boss, 'students.php', array('course' => $sheets, 'student' => $tomSeat, 'q' => 'tom'));
check('and reads Passed with its score and date, with no form', str_contains($html, 'Passed · 100% · ') && !str_contains($html, 'retry-quiz') && preg_match('~(Warning|Notice|Deprecated|Fatal error):~', $html) !== 1, $html);

harness_section('the course builder');
$html = lms_builder_screen($database, $boss, $sheets);
pin('a quiz with no questions is flagged once', 1, substr_count($html, 'lms-item-note'));
$at = strpos($html, 'No questions yet.');
check('on the row of that quiz', $at !== false && strrpos(substr($html, 0, (int) $at), 'data-id="') === strrpos(substr($html, 0, (int) $at), 'data-id="' . $blank->id . '"'), $html);
check('the builder draws to its end with no notice', str_contains($html, 'data-sort-root') && str_contains($html, 'id="lms-remove"') && preg_match('~(Warning|Notice|Deprecated|Fatal error):~', $html) !== 1, substr($html, -1500));

foreach (array($sheets, $spain, $empty) as $itemId) {
    $courses->remove($itemId);
}
$html = lms_screen($database, $boss, 'students.php');
check('with no course the screen is one quiet line with a link to Courses', str_contains($html, 'There is no course yet') && str_contains($html, 'route=lms-courses') && !str_contains($html, '<form') && !str_contains($html, '<table'), $html);

exit(harness_result());
