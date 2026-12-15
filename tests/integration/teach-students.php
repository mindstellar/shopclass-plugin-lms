<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Students page against real core: who may open it, whose students show, the find box, the one-student view and the
 * Teaching home's recent enrolments. Each request runs in a process of its own (lib/teach-child.php) with the real role lookup.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-students.php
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

use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;

$database = 'osc_lms_teach_students_page_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
osc_set_preference('dateFormat', 'j M Y');
scratchdb_forget_cache();
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One request in a child process.
 *
 * @param array<string,mixed> $fields
 * @param array<string,mixed> $query
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed}
 */
function teach(int $user, string $route, string $id = '', string $method = 'GET', bool $token = true, array $fields = array(), array $query = array()): array
{
    global $database, $lmsPlugins;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg($id) . ' ' . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg((string) json_encode($query)) . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null);
}

/** The number printed under a label of the home's stat boxes. */
function teach_stat(string $html, string $label): int
{
    return preg_match('~<dt>' . preg_quote($label, '~') . '</dt><dd>(\d+)</dd>~', $html, $m) === 1 ? (int) $m[1] : -1;
}

harness_section('fixtures');
$tess = seed_user($admin, 'tess', 'tess@example.test');
$tara = seed_user($admin, 'tara', 'tara@example.test');
$tim  = seed_user($admin, 'tim', 'tim@example.test');
$mo   = seed_user($admin, 'mo', 'mo@example.test');
foreach (array($tess, $tara, $tim) as $id) {
    lms_teacher_give($id, $boss);
}
$mine  = lms_teacher_draft($tess, $cat, 'Bread at home');
$second = lms_teacher_draft($tess, $cat, 'Pastry basics');
$other = lms_teacher_draft($tara, $cat, 'Knife skills');
$timC  = lms_teacher_draft($tim, $cat, 'Pasta');
$lessons = Plugin::lessons();
$one     = $lessons->create($mine, Lesson::LESSON, 'Starter');
$two     = $lessons->create($mine, Lesson::LESSON, 'Bake');
$quiz    = $lessons->create($mine, Lesson::QUIZ, 'Crumb quiz');
$quiz->quiz['pass'] = 80;
$lessons->save($quiz);
$course  = Plugin::courses()->find($mine);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($one->id, $two->id, $quiz->id)));
Plugin::courses()->save($course);
$theirs = $lessons->create($other, Lesson::LESSON, 'Sharpening');
$tc     = Plugin::courses()->find($other);
$tc->sections = array(array('id' => 1, 'title' => 'Knives', 'items' => array($theirs->id)));
Plugin::courses()->save($tc);
scratchdb_forget_cache();
lms_teacher_take($tim, $boss);
Plugin::reset();

$seats = new DbEnrolmentStore();
$kids  = array();
$names = array('Ann <b>Ames</b>', 'Bob Bell', 'Cy Cole');
foreach ($names as $i => $name) {
    $uid = seed_user($admin, 'kid' . $i, 'kid' . $i . '@secret.example');
    $admin->query("UPDATE {$p}t_user SET s_name = '" . $admin->real_escape_string($name) . "', s_phone_mobile = '555-010{$i}', s_address = '{$i} Hidden Street' WHERE pk_i_id = {$uid}");
    $seat = $seats->insert($uid, $mine, 770000 + $i, time());
    $admin->query("UPDATE {$p}t_lms_enrolment SET dt_enrolled = '2026-10-0" . ($i + 1) . " 08:00:00' WHERE pk_i_id = {$seat->id}");
    $kids[$name] = array('user' => $uid, 'seat' => $seat->id);
}
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'revoked' WHERE pk_i_id = " . $kids['Cy Cole']['seat']);
$admin->query("UPDATE {$p}t_lms_enrolment SET dt_completed = '2026-11-05 09:00:00', s_progress = '" . $admin->real_escape_string((string) json_encode(array((string) $quiz->id => array('attempts' => 1, 'score' => 40, 'passed' => false)))) . "' WHERE pk_i_id = " . $kids['Bob Bell']['seat']);
$foreignKid = seed_user($admin, 'fk', 'fk@secret.example');
$foreign    = $seats->insert($foreignKid, $other, 990001, time())->id;
Plugin::enrolments()->mark($kids['Ann <b>Ames</b>']['user'], $mine, $one->id, true);
scratchdb_forget_cache();
Plugin::reset();
$ann = $kids['Ann <b>Ames</b>']['seat'];
$bob = $kids['Bob Bell']['seat'];
$cy  = $kids['Cy Cole']['seat'];

/** Nothing a teacher reads may carry an e-mail, a phone, an address or an order id. */
$clean = static function (string $html): bool {
    foreach (array('secret.example', '@', '555-010', 'Hidden Street', '770000', '770001', '770002', '990001') as $secret) {
        if (str_contains($html, $secret)) {
            return false;
        }
    }

    return true;
};
$pick = static fn (string $html, string $needle): bool => str_contains($html, $needle);

harness_section('who may open it');
$r = teach(0, Routes::STUDENTS);
check('signed out is sent to sign in', $r['status'] === 302, json_encode($r));
pin('a member gets 404', 404, teach($mo, Routes::STUDENTS)['status']);
$r = teach($tim, Routes::STUDENTS);
check('the role taken away shows the closed line, not the course', $r['status'] === 200 && str_contains($r['body'], 'no longer have the teacher role') && !str_contains($r['body'], 'Pasta'), $r['body']);
$r = teach($tess, Routes::STUDENTS);
check('a teacher gets 200 with no-store', $r['status'] === 200 && in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode(array($r['status'], $r['sent'])));
check('the menu has the Students entry for a teacher only', in_array('opt_lms_teach_students', (array) json_decode(teach($tess, Routes::HOME, '', 'MENU')['body'], true), true) && !in_array('opt_lms_teach_students', (array) json_decode(teach($mo, Routes::HOME, '', 'MENU')['body'], true), true));

harness_section('the list');
$html = teach($tess, Routes::STUDENTS)['body'];
check('the first course is shown with its students, newest first', $pick($html, 'Cy Cole') && $pick($html, 'Bob Bell') && strpos($html, 'Cy Cole') < strpos($html, 'Bob Bell') && strpos($html, 'Bob Bell') < strpos($html, 'Ann &lt;b&gt;Ames'), $html);
check('a name with markup is escaped', !str_contains($html, '<b>Ames</b>') && $pick($html, 'Ann &lt;b&gt;Ames&lt;/b&gt;'), $html);
check('progress reads "1 of 3" for the student with one lesson done', $pick($html, '1 of 3'), $html);
$finished = PageData::date(strtotime('2026-11-05 09:00:00 UTC'), (string) osc_date_format() ?: 'j M Y');
check('the Completed column shows the finish date, not Yes', (bool) preg_match('~data-label="Completed">\\s*' . preg_quote(osc_esc_html($finished), '~') . '\\s*</td>~', $html) && !preg_match('~data-label="Completed">\\s*Yes~', $html), $html);
check('the revoked seat is greyed, says so and is not a link', $pick($html, 'No longer enrolled') && !str_contains($html, 'student=' . $cy), $html);
check('both of the teacher\'s courses are in the picker, and no other teacher\'s', $pick($html, 'Bread at home') && $pick($html, 'Pastry basics') && !$pick($html, 'Knife skills'), $html);
check('the page holds no e-mail, phone, address or order id', $clean($html), $html);
check('the other teacher\'s student is nowhere', !$pick($html, 'student=' . $foreign), $html);
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $second))['body'];
check('a course with no students says so quietly', $pick($html, 'No students in this course yet.') && !$pick($html, '<table'), $html);
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine, 'q' => 'bob'))['body'];
check('find by name', $pick($html, 'Bob Bell') && !$pick($html, 'Cy Cole') && !$pick($html, 'Ames'), $html);
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine, 'q' => 'kid1@secret'))['body'];
check('find by e-mail finds nobody', !$pick($html, 'Bob Bell') && $pick($html, 'No student matches that name.') && !$pick($html, 'kid1@secret.example'), $html);
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine, 'q' => 'x"y&z'))['body'];
check('the find text is escaped back into its box', !str_contains($html, 'value="x"y') && $pick($html, 'value="x&quot;y&amp;z"'), $html);

harness_section('another teacher\'s ids');
pin('teacher B with A\'s course id gets 404', 404, teach($tara, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine))['status']);
pin('teacher B with A\'s enrolment id gets 404', 404, teach($tara, Routes::STUDENTS, '', 'GET', true, array(), array('student' => (string) $ann))['status']);
pin('A with B\'s course id gets 404', 404, teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $other))['status']);
pin('A with B\'s enrolment id gets 404', 404, teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('student' => (string) $foreign))['status']);
pin('A\'s course and an enrolment of another course of theirs: 404', 404, teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $second, 'student' => (string) $ann))['status']);
pin('an unknown course id gets 404', 404, teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => '999999'))['status']);
pin('an unknown student id gets 404', 404, teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('student' => '999999'))['status']);
$r = teach($tim, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine, 'student' => (string) $ann));
check('the role taken away gets no student either', !str_contains($r['body'], 'Ann') && $clean($r['body']), $r['body']);

harness_section('one student');
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('course' => (string) $mine, 'student' => (string) $ann))['body'];
check('the outline shows the lessons with one done', $pick($html, 'Starter') && $pick($html, 'Bake') && $pick($html, 'Crumb quiz') && substr_count($html, 'lms-t-mark done') === 1, $html);
check('the quiz says it is not tried', $pick($html, 'Not tried'), $html);
check('the page says 1 of 3 done and has a Close link back to the list', $pick($html, '1 of 3 done') && $pick($html, '>Close<'), $html);
check('no contact link, e-mail, phone or order id', $clean($html) && !$pick($html, 'mailto:') && !$pick($html, 'Contact'), $html);
$html = teach($tess, Routes::STUDENTS, '', 'GET', true, array(), array('student' => (string) $bob))['body'];
check('a student alone in the address opens in their own course', $pick($html, 'Bob Bell') && $pick($html, 'Starter'), $html);
check('a failed quiz names its pass mark', $pick($html, 'pass mark 80%'), $html);
check('the detail says when the student completed the course', $pick($html, osc_esc_html('completed ' . $finished)), $html);

harness_section('the home');
$newcomer = seed_user($admin, 'nia', 'nia@example.test');
lms_teacher_give($newcomer, $boss);
$html = teach($tess, Routes::HOME)['body'];
check('recent enrolments name the student and the course, with All students', $pick($html, 'Recent enrolments') && $pick($html, 'Bob Bell') && $pick($html, 'Bread at home') && $pick($html, 'All students') && !$pick($html, 'Cy Cole'), $html);
check('the home holds no e-mail, phone, address or order id', $clean($html), $html);
$html = teach($tara, Routes::HOME)['body'];
check('another teacher sees only their own recent student', $pick($html, 'Recent enrolments') && !$pick($html, 'Bob Bell') && $clean($html), $html);
check('a teacher with no students has no Recent section', !$pick(teach($newcomer, Routes::HOME)['body'], 'Recent enrolments'));

exit(harness_result());
