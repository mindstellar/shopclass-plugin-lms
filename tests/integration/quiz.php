<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Quiz tries against a real database: two posts at the same moment take one try between them, a
 * seat revoked while a try waits is refused, and a try is stored as the result page reads it.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/quiz.php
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
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;
use mindstellar\lms\Progress;
use mindstellar\lms\Quiz;

$database = 'osc_lms_quiz_' . getmypid();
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
$bea    = seed_user($admin, 'bea', 'bea@example.test');
$item   = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
scratchdb_forget_cache();
Plugin::reset();

$paper = static fn (int $attempts): array => array('intro' => '', 'pass' => 100, 'attempts' => $attempts, 'shuffle' => true, 'reveal' => true, 'questions' => array(
    array('id' => 901, 'type' => 'single', 'text' => 'Q1', 'options' => array(array('id' => 902, 'text' => 'a', 'right' => true), array('id' => 903, 'text' => 'b', 'right' => false))),
    array('id' => 904, 'type' => 'multi', 'text' => 'Q2', 'options' => array(array('id' => 905, 'text' => 'a', 'right' => true), array('id' => 906, 'text' => 'b', 'right' => true), array('id' => 907, 'text' => 'c', 'right' => false))),
));
$kv       = new KvStore();
$courses  = new Courses($kv);
$lessons  = new Lessons($kv);
$a        = $lessons->create($item, Lesson::LESSON, 'A');
$once     = $lessons->create($item, Lesson::QUIZ, 'One try');
$once->quiz = $paper(1);
$lessons->save($once);
$free     = $lessons->create($item, Lesson::QUIZ, 'Any number of tries');
$free->quiz = $paper(0);
$lessons->save($free);
$course   = $courses->create($item);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $once->id, $free->id)));
$courses->save($course);
Plugin::reset();

$store   = new DbEnrolmentStore();
$seat    = $store->insert($tom, $item, null, time());
$annSeat = $store->insert($ann, $item, null, time());
$beaSeat = $store->insert($bea, $item, null, time());
$row     = static fn (int $id): ?array => $admin->query("SELECT s_status, i_done, s_progress, dt_completed FROM {$t} WHERE pk_i_id = {$id}")->fetch_assoc();
$entry   = static fn (int $id, int $quiz): array => (array) (((array) json_decode((string) ($row($id)['s_progress'] ?? ''), true))[$quiz] ?? array());
$rev     = Quiz::rev($once->quiz);
$right   = array(901 => array(902), 904 => array(905, 906));
$wrong   = array(901 => array(903));

$spawn = static function (int $user, int $quiz, array $answers, ?int $used = null, ?string $formRev = null) use ($database, $lmsCore, $item, $rev): array {
    $pipes = array();
    $proc  = proc_open(
        array_merge(array(PHP_BINARY, __DIR__ . '/lib/attempt-child.php', $database, (string) $user, (string) $item, (string) $quiz, $formRev ?? $rev, (string) json_encode($answers)), $used === null ? array() : array((string) $used)),
        array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes,
        null,
        array('SHOPCLASS_CORE' => $lmsCore) + getenv()
    );

    return array($proc, $pipes);
};
// The locked reads of the table that wait while the racer holds the row, once $count of them do or a child has ended.
$waitingOn = static function (array $children, int $count) use ($admin, $t): array {
    $until = microtime(true) + 30;
    $found = array();
    while (microtime(true) < $until) {
        $found = array();
        foreach ($admin->query('SHOW FULL PROCESSLIST')->fetch_all(MYSQLI_ASSOC) as $thread) {
            if ($thread['db'] === DB_NAME && $thread['Command'] === 'Query' && str_contains((string) $thread['Info'], $t) && str_ends_with((string) $thread['Info'], 'FOR UPDATE')) {
                $found[] = (string) $thread['Info'];
            }
        }
        $running = array_filter($children, static fn (array $h): bool => proc_get_status($h[0])['running']);
        if (count($found) >= $count || count($running) < $count) {
            break;
        }
        usleep(20000);
    }

    return $found;
};
$outcome = static function (array $h): string {
    $out = trim((string) stream_get_contents($h[1][1]));
    $err = trim((string) stream_get_contents($h[1][2]));
    proc_close($h[0]);

    return $out !== '' ? $out : 'crashed: ' . substr($err, 0, 300);
};
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
$racer->query('SET SESSION innodb_lock_wait_timeout = 30');

harness_section('one try, stored');
$now   = time();
$first = Plugin::enrolments()->attempt($bea, $item, $free->id, $wrong, Quiz::rev($free->quiz));
pin('a failed try is marked', array('marked', 0, false, array(901, 904)), array($first['kind'], $first['result']['score'] ?? null, $first['result']['passed'] ?? null, $first['result']['wrong'] ?? null));
$read = Progress::quiz($entry($beaSeat->id, $free->id), 0);
pin('and reads back from the row with whole numbers', array(1, 0, 0, 2, false, null), array($read['attempts'], $read['score'], $read['right'], $read['total'], $read['passed'], $read['left']));
check('with the time of the try', is_int($read['last']['at'] ?? null) && abs($read['last']['at'] - $now) < 120);
pin('and the questions answered wrong', array(901, 904), $read['last']['wrong'] ?? null);
check('the row names no option', preg_match('/(?<!\d)90[23567](?!\d)/', (string) $row($beaSeat->id)['s_progress']) === 0, (string) $row($beaSeat->id)['s_progress']);
pin('a failed quiz is not counted as done', '0', (string) $row($beaSeat->id)['i_done']);
$pass = Plugin::enrolments()->attempt($bea, $item, $free->id, $right, Quiz::rev($free->quiz));
pin('a pass is counted', array('marked', true, '1'), array($pass['kind'], $pass['result']['passed'] ?? null, (string) $row($beaSeat->id)['i_done']));
pin('the stored pass is a real true', true, $entry($beaSeat->id, $free->id)['passed'] ?? null);
pin('no transaction is left open', false, Db::inTransaction());

harness_section('two posts for the last try at the same moment');
// The racer is a request that holds the row; both posts read the seat, then wait for it.
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$seat->id} FOR UPDATE");
$one = $spawn($tom, $once->id, $wrong);
$two = $spawn($tom, $once->id, array(904 => array(907)));
$on  = $waitingOn(array($one, $two), 2);
pin('both wait at their locked read of the row', 2, count($on));
pin('nothing is written while they wait', null, $row($seat->id)['s_progress']);
$racer->query('COMMIT');
$results = array($outcome($one), $outcome($two));
sort($results);
pin('one is marked and the other finds the quiz closed', array('closed:1', 'marked:1'), $results);
pin('the row has one try', 1, $entry($seat->id, $once->id)['attempts'] ?? null);
pin('a third post changes nothing', array('closed', 1), array(Plugin::enrolments()->attempt($tom, $item, $once->id, $right, $rev)['kind'], $entry($seat->id, $once->id)['attempts'] ?? null));

harness_section('the same form sent twice at once');
$cal     = seed_user($admin, 'cal', 'cal@example.test');
$calSeat = $store->insert($cal, $item, null, time());
$freeRev = Quiz::rev($free->quiz);
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$calSeat->id} FOR UPDATE");
$one = $spawn($cal, $free->id, $wrong, 0, $freeRev);
$two = $spawn($cal, $free->id, $wrong, 0, $freeRev);
pin('both wait at their locked read of the row', 2, count($waitingOn(array($one, $two), 2)));
$racer->query('COMMIT');
$results = array($outcome($one), $outcome($two));
sort($results);
pin('on a quiz with no limit, one is marked and the other answers the earlier result', array('marked:1', 'repeat:1'), $results);
pin('one try is used', 1, $entry($calSeat->id, $free->id)['attempts'] ?? null);

harness_section('a seat revoked while a try waits');
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$annSeat->id} FOR UPDATE");
$child = $spawn($ann, $once->id, $right);
$on    = $waitingOn(array($child), 1);
pin('the try waits at its locked read', 1, count($on));
$racer->query("UPDATE {$t} SET s_status = 'revoked' WHERE pk_i_id = {$annSeat->id}");
$racer->query('COMMIT');
pin('and is refused on the locked row', 'refused:-', $outcome($child));
pin('with nothing written', array('revoked', '0', null), array($row($annSeat->id)['s_status'], (string) $row($annSeat->id)['i_done'], $row($annSeat->id)['s_progress']));
$racer->close();

harness_section('another try, and the last entry');
pin('retry on the real row', true, Plugin::enrolments()->retry($seat->id, $once->id));
pin('the count is 0 and the last result stays', array(0, true), array($entry($seat->id, $once->id)['attempts'] ?? null, isset($entry($seat->id, $once->id)['last']['at'])));
pin('retry with nothing to reset', false, Plugin::enrolments()->retry($seat->id, $once->id));
pin('retry on a passed quiz', false, Plugin::enrolments()->retry($beaSeat->id, $free->id));
Plugin::enrolments()->mark($bea, $item, $a->id, true);
$last = Plugin::enrolments()->attempt($bea, $item, $once->id, $right, $rev);
check('the pass on the last open entry sets dt_completed, UTC', ($last['result']['completed'] ?? null) === true && abs(strtotime((string) $row($beaSeat->id)['dt_completed'] . ' UTC') - time()) < 120);
pin('and i_done is the whole outline', '3', (string) $row($beaSeat->id)['i_done']);

harness_section('the route and the export');
lms_load_plugin();
$routes = Rewrite::getInstance()->getRoutes();
pin('the plugin registers the quiz post as a hook route', true, CWebRoute::isHookRoute($routes, Routes::QUIZ));
pin('at learn/quiz', 'learn/quiz', $routes[Routes::QUIZ]['url'] ?? null);
pin('it is not the admin quiz editor\'s id', true, Routes::QUIZ !== \mindstellar\lms\Admin\Screens::QUIZ);
Routes::$current = Routes::QUIZ;
pin('current() knows it', Routes::QUIZ, Routes::current());
Routes::$current = null;
$export = osc_apply_filter('personal_data_export', array('data' => array()), $bea);
pin('the export filter lists the quiz results', array($once->id => array('score' => 100, 'attempts' => 1, 'passed' => true), $free->id => array('score' => 100, 'attempts' => 2, 'passed' => true)), (static function (array $q): array {
    ksort($q);

    return $q;
})($export['data'][Privacy::SECTION]['rows'][0]['quizzes'] ?? array()));

exit(harness_result());
