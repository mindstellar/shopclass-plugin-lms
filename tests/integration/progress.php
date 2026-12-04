<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Marks against a real database: two marks at the same moment both land, a seat revoked while a
 * mark waits is refused, and deleting a user through core removes their enrolments.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/progress.php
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

use mindstellar\database\Db;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;

$database = 'osc_lms_progress_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;
$t = $p . 't_lms_enrolment';

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$tom    = seed_user($admin, 'tom', 'tom@example.test');
$ann    = seed_user($admin, 'ann', 'ann@example.test');
$item   = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
$second = seed_item($admin, $cat, $seller, 'Spanish for Travellers', 0.0);
scratchdb_forget_cache();
Plugin::reset();

$kv      = new KvStore();
$courses = new Courses($kv);
$lessons = new Lessons($kv);
$a       = $lessons->create($item, Lesson::LESSON, 'A');
$b       = $lessons->create($item, Lesson::LESSON, 'B');
$c       = $lessons->create($item, Lesson::LESSON, 'C');
$course  = $courses->create($item);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id, $c->id)));
$courses->save($course);
$courses->create($second);
Plugin::reset();

$store = new DbEnrolmentStore();
$seat  = $store->insert($tom, $item, null, time());
$store->insert($tom, $second, null, time());
$annSeat = $store->insert($ann, $item, null, time());
$row     = static fn (int $id): ?array => $admin->query("SELECT s_status, i_done, s_progress, dt_completed FROM {$t} WHERE pk_i_id = {$id}")->fetch_assoc();
$marks   = static function (int $id) use ($row): array {
    $ids = array_keys((array) json_decode((string) ($row($id)['s_progress'] ?? ''), true));
    sort($ids);

    return $ids;
};

$spawn = static function (int $user, int $course, int $lesson, bool $done) use ($database, $lmsCore): array {
    $pipes = array();
    $proc  = proc_open(
        array(PHP_BINARY, __DIR__ . '/lib/mark-child.php', $database, (string) $user, (string) $course, (string) $lesson, $done ? '1' : '0'),
        array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes,
        null,
        array('SHOPCLASS_CORE' => $lmsCore) + getenv()
    );

    return array($proc, $pipes);
};
// The locked read of the table that waits while the racer holds the row; '' when the child ends first.
$waitingOn = static function (array $h) use ($admin, $t): string {
    $until = microtime(true) + 20;
    while (microtime(true) < $until && proc_get_status($h[0])['running']) {
        foreach ($admin->query('SHOW FULL PROCESSLIST')->fetch_all(MYSQLI_ASSOC) as $thread) {
            if ($thread['db'] === DB_NAME && $thread['Command'] === 'Query' && str_contains((string) $thread['Info'], $t) && str_ends_with((string) $thread['Info'], 'FOR UPDATE')) {
                return (string) $thread['Info'];
            }
        }
        usleep(20000);
    }

    return '';
};
$outcome = static function (array $h): string {
    $out = trim((string) stream_get_contents($h[1][1]));
    $err = trim((string) stream_get_contents($h[1][2]));
    proc_close($h[0]);

    return $out !== '' ? $out : 'crashed: ' . substr($err, 0, 300);
};
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
$racer->query('SET SESSION innodb_lock_wait_timeout = 20');

harness_section('one mark');
$first = Plugin::enrolments()->mark($tom, $item, $c->id, true);
pin('a mark is written with its count', array('1', array($c->id)), array((string) $row($seat->id)['i_done'], $marks($seat->id)));
pin('and comes back as stored', array(1, array($c->id), null), array($first?->done, array_keys($first?->progress ?? array()), $first?->completedAt));
pin('the stored time is a number', true, is_int($first?->progress[$c->id]['done'] ?? null));
Plugin::enrolments()->mark($tom, $item, $c->id, false);
pin('un-marking the only lesson leaves no map', array('0', null), array((string) $row($seat->id)['i_done'], $row($seat->id)['s_progress']));

harness_section('two marks at the same moment');
// The racer is a request that holds the row and has not written lesson B yet.
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$seat->id} FOR UPDATE");
$child = $spawn($tom, $item, $a->id, true);
$on = $waitingOn($child);
check('the second mark waits at its locked read of the row', $on !== '');
$racer->query("UPDATE {$t} SET s_progress = '" . $racer->real_escape_string((string) json_encode(array($b->id => array('done' => time())))) . "', i_done = 1 WHERE pk_i_id = {$seat->id}");
$racer->query('COMMIT');
pin('then counts both', 'marked:2', $outcome($child));
pin('the row has A and B', array($a->id, $b->id), $marks($seat->id));
pin('and i_done matches the map', '2', (string) $row($seat->id)['i_done']);
pin('two of three is not completed', null, $row($seat->id)['dt_completed']);

harness_section('the last mark, and a seat revoked while a mark waits');
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$annSeat->id} FOR UPDATE");
$child = $spawn($ann, $item, $a->id, true);
$on = $waitingOn($child);
check('the mark waits at its locked read', $on !== '');
$racer->query("UPDATE {$t} SET s_status = 'revoked' WHERE pk_i_id = {$annSeat->id}");
$racer->query('COMMIT');
pin('and is refused on the locked row', 'refused', $outcome($child));
pin('with nothing written', array('revoked', '0', null), array($row($annSeat->id)['s_status'], (string) $row($annSeat->id)['i_done'], $row($annSeat->id)['s_progress']));
$done = Plugin::enrolments()->mark($tom, $item, $c->id, true);
check('the last mark sets dt_completed to now, UTC', $done?->completedAt !== null && abs($done->completedAt - time()) < 120 && abs(strtotime((string) $row($seat->id)['dt_completed'] . ' UTC') - time()) < 120);
$stamp = $row($seat->id)['dt_completed'];
Plugin::enrolments()->mark($tom, $item, $a->id, false);
pin('un-marking keeps it', array($stamp, '2'), array($row($seat->id)['dt_completed'], (string) $row($seat->id)['i_done']));
$racer->close();

harness_section('query plans');
$plan = static function (string $sql) use ($admin): array {
    $r = $admin->query('EXPLAIN ' . $sql)->fetch_assoc();
    echo '      ' . $sql . "\n      type=" . ($r['type'] ?? '') . ' key=' . ($r['key'] ?? '') . ' rows=' . ($r['rows'] ?? '') . ' extra=' . ($r['Extra'] ?? '') . "\n";

    return $r;
};
$locked = $plan("SELECT * FROM {$t} WHERE pk_i_id = {$seat->id} FOR UPDATE");
pin('the locked read is one row by primary key', array('const', 'PRIMARY'), array($locked['type'], $locked['key']));
$erase = $plan("DELETE FROM {$t} WHERE fk_i_user_id = {$tom}");
pin('the delete by user uses the user and course key', 'uq_lms_enrolment_user_item', $erase['key']);

harness_section('rows that are gone');
$store->insert($ann, $second, null, time());
lms_load_plugin();
$routes = Rewrite::getInstance()->getRoutes();
pin('the plugin registers the Students screen and the Mark done route', array(true, true), array(str_ends_with((string) ($routes[Screens::STUDENTS]['file'] ?? ''), 'admin/students.php'), CWebRoute::isHookRoute($routes, Routes::COMPLETE)));
$export = osc_apply_filter('personal_data_export', array('data' => array()), $tom);
$listed = array_column($export['data'][Privacy::SECTION]['rows'] ?? array(), 'course_id');
sort($listed);
pin('the export filter lists the user\'s two courses', array($item, $second), $listed);
check('deleting the user through core works', User::getInstance()->deleteUser($tom) === true);
pin('their enrolments are gone', '0', (string) $admin->query("SELECT COUNT(*) FROM {$t} WHERE fk_i_user_id = {$tom}")->fetch_row()[0]);
pin('another user\'s stay', '2', (string) $admin->query("SELECT COUNT(*) FROM {$t} WHERE fk_i_user_id = {$ann}")->fetch_row()[0]);
$called = false;
pin('locked() on a deleted row answers null', null, $store->locked($seat->id, static function (Enrolment $e) use (&$called): ?array {
    $called = true;

    return null;
}));
pin('without calling back', false, $called);
pin('get() too', null, $store->get($seat->id));
pin('a mark for the deleted user is refused', null, Plugin::enrolments()->mark($tom, $item, $a->id, true));
pin('no transaction is left open', false, Db::inTransaction());

exit(harness_result());
