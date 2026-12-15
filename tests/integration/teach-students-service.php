<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The teacher's students service against a real database: only the teacher's own seats, a fixed set of
 * fields, no e-mail, phone or order, and a fixed number of queries per page.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-students-service.php
 */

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

use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Enrolment;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Students;
use mindstellar\lms\Teacher\TeacherPolicy;

$database = 'osc_lms_teach_students_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat   = seed_category($admin, 'Courses', null, $locale);
$tess  = seed_user($admin, 'tess', 'tess@example.test');
$tara  = seed_user($admin, 'tara', 'tara@example.test');
$plain = seed_user($admin, 'plain', 'plain@example.test');
$mine  = seed_item($admin, $cat, $tess, 'Sourdough', 25.0);
$other = seed_item($admin, $cat, $tara, 'Pasta', 25.0);
$empty = seed_item($admin, $cat, $tess, 'Cheese', 25.0);
scratchdb_forget_cache();
Plugin::reset();

$kv      = new KvStore();
$courses = new Courses($kv);
$lessons = new Lessons($kv);
$a       = $lessons->create($mine, Lesson::LESSON, 'Starter');
$b       = $lessons->create($mine, Lesson::LESSON, 'Bake');
$course  = $courses->create($mine);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id)));
$courses->save($course);
$courses->create($other);
$courses->create($empty);
Plugin::reset();

$store = new DbEnrolmentStore();
$names = array('Zed Zulu', 'Ann 50%', 'Bob_x', 'Cy');
$ids   = array();
$kids  = array();
foreach ($names as $i => $name) {
    $email = 'kid' . $i . '@secret.example';
    $uid   = seed_user($admin, 'kid' . $i, $email);
    $admin->query("UPDATE {$p}t_user SET s_name = '" . $admin->real_escape_string($name) . "', s_phone_mobile = '555-010{$i}', s_address = '{$i} Hidden Street' WHERE pk_i_id = {$uid}");
    $seat = $store->insert($uid, $mine, 880000 + $i, time());
    $admin->query("UPDATE {$p}t_lms_enrolment SET dt_enrolled = '2026-10-0" . ($i + 1) . " 08:00:00' WHERE pk_i_id = {$seat->id}");
    $ids[$name] = $seat->id;
    $kids[]     = $uid;
}
$nameless = seed_user($admin, 'nameless', 'nameless@secret.example');
$admin->query("UPDATE {$p}t_user SET s_name = '' WHERE pk_i_id = {$nameless}");
$store->insert($nameless, $mine, null, time());
$foreign = $store->insert($kids[0], $other, 990001, time())->id;
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'revoked' WHERE pk_i_id = {$ids['Cy']}");
Plugin::enrolments()->mark($kids[1], $mine, $a->id, true);
// Bob finished on a stored date; Zed finished both lessons but has no stored date.
$admin->query("UPDATE {$p}t_lms_enrolment SET dt_completed = '2026-11-05 09:00:00', s_progress = '{\"{$a->id}\":{\"done\":1762333200},\"{$b->id}\":{\"done\":1762333200}}' WHERE pk_i_id = {$ids['Bob_x']}");
$admin->query("UPDATE {$p}t_lms_enrolment SET dt_completed = NULL, s_progress = '{\"{$a->id}\":{\"done\":1762000000},\"{$b->id}\":{\"done\":1762100000}}' WHERE pk_i_id = {$ids['Zed Zulu']}");
scratchdb_forget_cache();
Plugin::reset();

$service = new Students(new TeacherPolicy(Plugin::store(), new mindstellar\lms\Teacher\DbItemStore(), static fn (int $u): bool => true), Plugin::lessons());
$secrets = array('secret.example', '@', '555-010', 'Hidden Street', '880000', '880001', '880002', '880003', '990001');
$clean   = static function (mixed $value) use ($secrets): bool {
    $json = (string) json_encode($value);
    foreach ($secrets as $s) {
        if (str_contains($json, $s)) {
            return false;
        }
    }

    return true;
};

harness_section('courses');
$list = $service->courses($tess);
pin('only the teacher\'s own courses, with all seats', array($empty => 0, $mine => 5), array_map(static fn (array $c): int => $c['students'], $list));
pin('with titles', array('Cheese', 'Sourdough'), array_values(array_map(static fn (array $c): string => $c['title'], $list)));
pin('another teacher\'s list', array($other), array_keys($service->courses($tara)));
pin('a user with no course', array(), $service->courses($plain));

harness_section('page');
$page = $service->page($tess, $mine, '', 1);
pin('every seat of the course, newest first', array('nameless', 'Cy', 'Bob_x', 'Ann 50%', 'Zed Zulu'), array_map(static fn (array $r): string => $r['name'], $page['rows']));
pin('a user with no name shows the username', true, $page['rows'][0]['name'] === 'nameless');
pin('a revoked seat is in, with its status', 'revoked', $page['rows'][1]['status']);
$ann = array_values(array_filter($page['rows'], static fn (array $r): bool => $r['id'] === $ids['Ann 50%']))[0];
pin('progress counts the live outline', array(1, 2, false), array($ann['done'], $ann['total'], $ann['completed']));
$byId = array_column($page['rows'], null, 'id');
pin('a finished seat has its stored finish date', array(true, strtotime('2026-11-05 09:00:00 UTC')), array($byId[$ids['Bob_x']]['completed'], $byId[$ids['Bob_x']]['completedAt']));
pin('a finished seat with no stored date takes its last lesson time', array(true, 1762100000), array($byId[$ids['Zed Zulu']]['completed'], $byId[$ids['Zed Zulu']]['completedAt']));
pin('an unfinished seat has none', null, $ann['completedAt']);
pin('the student detail has the same date', strtotime('2026-11-05 09:00:00 UTC'), $service->one($tess, $ids['Bob_x'])['completedAt']);
pin('rows hold only the fixed fields', array('completed', 'completedAt', 'done', 'enrolled', 'id', 'name', 'status', 'total'), (static function () use ($page): array {
    $keys = array_keys($page['rows'][0]);
    sort($keys);

    return $keys;
})());
pin('total and pages', array(5, 1), array($page['total'], $page['pages']));
$two = $service->page($tess, $mine, '', 2, 2);
pin('paging', array(3, 2, 2), array($two['pages'], $two['page'], count($two['rows'])));
$last = $service->page($tess, $mine, '', 99, 2);
pin('a page past the end shows the last page', array(3, 1), array($last['page'], count($last['rows'])));
pin('find by name', array('Ann 50%'), array_map(static fn (array $r): string => $r['name'], $service->page($tess, $mine, 'ann', 1)['rows']));
pin('a % in the find is plain text', array('Ann 50%'), array_map(static fn (array $r): string => $r['name'], $service->page($tess, $mine, '50%', 1)['rows']));
pin('an _ in the find is plain text', array('Bob_x'), array_map(static fn (array $r): string => $r['name'], $service->page($tess, $mine, 'b_x', 1)['rows']));
pin('and does not stand for any letter', 0, $service->page($tess, $mine, 'B_b', 1)['total']);
pin('find by the username of a nameless user', 1, $service->page($tess, $mine, 'nameless', 1)['total']);
pin('find by e-mail matches nothing', 0, $service->page($tess, $mine, 'kid1@secret', 1)['total']);
pin('find by e-mail domain matches nothing', 0, $service->page($tess, $mine, 'secret.example', 1)['total']);
pin('teacher B with A\'s course', null, $service->page($tara, $mine, '', 1));
pin('a plain user', null, $service->page($plain, $mine, '', 1));
pin('A with B\'s course', null, $service->page($tess, $other, '', 1));
pin('a course id that does not exist', null, $service->page($tess, 99999, '', 1));
pin('nothing in a page holds an e-mail, phone, address or order id', true, $clean($page) && $clean($two));

harness_section('one');
$one = $service->one($tess, $ids['Ann 50%']);
pin('the seat with its name and progress', array('Ann 50%', 1, 2, $mine), array($one['name'], $one['done'], $one['total'], $one['course']));
pin('the outline marks the done lesson', array('done', 'todo'), array_map(static fn (array $i): string => $i['state'], $one['outline'][0]['items']));
pin('and has a last-lesson time key', true, array_key_exists('last', $one));
pin('teacher B with A\'s enrolment', null, $service->one($tara, $ids['Ann 50%']));
pin('a plain user', null, $service->one($plain, $ids['Ann 50%']));
pin('A with an enrolment of B\'s course', null, $service->one($tess, $foreign));
pin('an enrolment id that does not exist', null, $service->one($tess, 999999));
pin('a revoked seat is shown with its status', 'revoked', $service->one($tess, $ids['Cy'])['status']);
pin('nothing in a student holds an e-mail, phone, address or order id', true, $clean($one) && $clean($service->one($tess, $ids['Cy'])));

harness_section('recent');
$recent = $service->recent($tess, 3);
pin('three newest active seats, with course titles', array('nameless', 'Bob_x', 'Ann 50%'), array_map(static fn (array $r): string => $r['name'], $recent));
pin('each names its course', 'Sourdough', $recent[0]['course']);
pin('nothing for another teacher\'s students', array(), array_filter($service->recent($tara), static fn (array $r): bool => $r['item'] === $mine));
pin('nothing in recent holds an e-mail, phone, address or order id', true, $clean($recent));

harness_section('queries');
$ids2 = array();
foreach (range(1, 15) as $i) {
    $uid = seed_user($admin, 'extra' . $i, 'extra' . $i . '@secret.example');
    $store->insert($uid, $mine, null, time());
}
scratchdb_forget_cache();
$fresh = new Students(TeacherPolicy::real(), Plugin::lessons());
$q5  = harness_query_count(static fn () => $fresh->page($tess, $mine, '', 1, 5));
$q20 = harness_query_count(static fn () => $fresh->page($tess, $mine, '', 1, 20));
pin('a page of 5 and of 20 cost the same', $q5, $q20);
$qOne    = harness_query_count(static fn () => $fresh->one($tess, $ids['Ann 50%']));
$quizzes = array($lessons->create($mine, Lesson::QUIZ, 'Quiz one'), $lessons->create($mine, Lesson::QUIZ, 'Quiz two'));
$course  = $courses->find($mine);
$course->sections[0]['items'] = array_merge($course->sections[0]['items'], array($quizzes[0]->id, $quizzes[1]->id));
$courses->save($course);
scratchdb_forget_cache();
Plugin::reset();
$fresh = new Students(TeacherPolicy::real(), Plugin::lessons());
$qTwo  = harness_query_count(static fn () => $fresh->one($tess, $ids['Ann 50%']));
pin('a student with two more quizzes and their pass marks costs the same', $qOne, $qTwo);
pin('each quiz has its pass mark', array($quizzes[0]->id => 70, $quizzes[1]->id => 70), $fresh->one($tess, $ids['Ann 50%'])['passMarks']);
check('and it is a small fixed number', $q20 > 0 && $q20 <= 6, (string) $q20);

exit(harness_result());
