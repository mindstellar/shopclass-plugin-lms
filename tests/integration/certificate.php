<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Certificate codes against a real database: the lookup by code, two requests issuing the same
 * row's code at the same moment, a code another row holds, and a stored code that is never replaced.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/certificate.php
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
use mindstellar\database\DbException;
use mindstellar\lms\Certificates;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;

$database = 'osc_lms_cert_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$t = DB_TABLE_PREFIX . 't_lms_enrolment';

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$users  = array();
foreach (array('tom', 'ann', 'bea', 'cal', 'dee', 'eve') as $name) {
    $users[$name] = seed_user($admin, $name, $name . '@example.test');
}
$item = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
scratchdb_forget_cache();
Plugin::reset();

$kv      = new KvStore();
$courses = new Courses($kv);
$lessons = new Lessons($kv);
$a       = $lessons->create($item, Lesson::LESSON, 'A');
$b       = $lessons->create($item, Lesson::LESSON, 'B');
$course  = $courses->create($item);
$course->certificate = true;
$course->sections    = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id)));
$courses->save($course);
Plugin::reset();

$store = new DbEnrolmentStore();
$seats = array();
foreach ($users as $name => $userId) {
    $seats[$name] = $store->insert($userId, $item, null, time())->id;
}
$complete = static function (int $id) use ($admin, $t): void {
    $admin->query("UPDATE {$t} SET dt_completed = '2026-11-12 10:00:00', i_done = 2 WHERE pk_i_id = {$id}");
};
$codeOf = static fn (int $id): ?string => $admin->query("SELECT s_cert_code FROM {$t} WHERE pk_i_id = {$id}")->fetch_row()[0];
$hex    = static fn (?string $code): bool => preg_match('/^[0-9a-f]{16}$/', (string) $code) === 1;

harness_section('the code is issued by the write that completes the course');
Plugin::enrolments()->mark($users['tom'], $item, $a->id, true);
pin('one of two lessons: no code', null, $codeOf($seats['tom']));
$done = Plugin::enrolments()->mark($users['tom'], $item, $b->id, true);
check('the last mark stores a code', $hex($codeOf($seats['tom'])), (string) $codeOf($seats['tom']));
pin('and answers the row with it', $codeOf($seats['tom']), $done?->certCode);
$tomCode = (string) $codeOf($seats['tom']);
Plugin::enrolments()->mark($users['tom'], $item, $b->id, false);
Plugin::enrolments()->mark($users['tom'], $item, $b->id, true);
pin('un-marking and marking again keeps it', $tomCode, $codeOf($seats['tom']));

harness_section('lookup by code');
pin('byCode finds the row', array($seats['tom'], $users['tom'], $tomCode), (static fn (?Enrolment $e): array => array($e?->id, $e?->userId, $e?->certCode))($store->byCode($tomCode)));
pin('a code nobody has answers null', null, $store->byCode('ffffffffffffffff'));
pin('find() gives the seat and the course', array(Certificates::VALID, $seats['tom'], $item), (static fn (array $f): array => array($f['status'], $f['seat']?->id, $f['course']?->itemId))(Certificates::find(strtoupper($tomCode))));
$store->setStatus($seats['tom'], Enrolment::REVOKED, null);
pin('revoked: the code stays and says so', array(Certificates::REVOKED, $tomCode), array(Certificates::find($tomCode)['status'], $codeOf($seats['tom'])));
$store->setStatus($seats['tom'], Enrolment::ACTIVE, null);
pin('restored: valid, same code', array(Certificates::VALID, $tomCode), array(Certificates::find($tomCode)['status'], $codeOf($seats['tom'])));
$plan = $admin->query("EXPLAIN SELECT * FROM {$t} WHERE s_cert_code = '{$tomCode}'")->fetch_assoc();
echo 'EXPLAIN byCode: ' . json_encode($plan) . "\n";
pin('the read is one row on the unique key', array('const', 'uq_lms_enrolment_cert', '1'), array($plan['type'], $plan['key'], (string) $plan['rows']));

harness_section('two requests issue the same row\'s code at the same moment');
$spawn = static function (int $id) use ($database, $lmsCore): array {
    $pipes = array();
    $proc  = proc_open(
        array(PHP_BINARY, __DIR__ . '/lib/issue-child.php', $database, (string) $id),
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
$complete($seats['ann']);
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
$racer->query('SET SESSION innodb_lock_wait_timeout = 30');
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$seats['ann']} FOR UPDATE");
$one = $spawn($seats['ann']);
$two = $spawn($seats['ann']);
$on  = $waitingOn(array($one, $two), 2);
pin('both wait at their locked read of the row', 2, count($on));
pin('no code while they wait', null, $codeOf($seats['ann']));
$racer->query('COMMIT');
$results = array($outcome($one), $outcome($two));
check('the first answers a code', $hex(substr($results[0], 5)) && str_starts_with($results[0], 'code:'), $results[0]);
pin('the second answers the same one', $results[0], $results[1]);
pin('and the row has it', $results[0], 'code:' . $codeOf($seats['ann']));
pin('a third request changes nothing', $results[0], 'code:' . Certificates::issue($store->get($seats['ann']))?->certCode);

harness_section('a row that is not completed, and one deleted while the request waits');
pin('not completed: null', null, Certificates::issue($store->get($seats['bea'])));
pin('and no code', null, $codeOf($seats['bea']));
$complete($seats['bea']);
$racer->query('START TRANSACTION');
$racer->query("SELECT pk_i_id FROM {$t} WHERE pk_i_id = {$seats['bea']} FOR UPDATE");
$child = $spawn($seats['bea']);
pin('the request waits at its locked read', 1, count($waitingOn(array($child), 1)));
$racer->query("DELETE FROM {$t} WHERE pk_i_id = {$seats['bea']}");
$racer->query('COMMIT');
pin('the row is gone under the lock: none', 'none', $outcome($child));
$racer->close();

harness_section('a code another row holds');
$complete($seats['cal']);
$draws = array($tomCode, '00000000000000c1');
Certificates::$generator = static function () use (&$draws): string {
    return (string) array_shift($draws);
};
pin('the first draw is taken, the second is stored', '00000000000000c1', Certificates::issue($store->get($seats['cal']))?->certCode);
pin('in the row', '00000000000000c1', $codeOf($seats['cal']));
pin('the other row keeps its code', $tomCode, $codeOf($seats['tom']));
pin('no transaction is left open', false, Db::inTransaction());
$complete($seats['dee']);
$draws = array($tomCode, $tomCode, $tomCode, '00000000000000d1');
$thrown = null;
try {
    Certificates::issue($store->get($seats['dee']));
} catch (DbException $e) {
    $thrown = (int) $e->getCode();
}
pin('three taken draws in a row give up with the duplicate error', array(DbEnrolmentStore::DUPLICATE, 1, null), array($thrown, count($draws), $codeOf($seats['dee'])));
Certificates::$generator = null;
check('the next request issues it', $hex(Certificates::issue($store->get($seats['dee']))?->certCode));

harness_section('a stored code is never replaced');
$kept = $store->locked($seats['cal'], static fn (Enrolment $row): array => array('progress' => array($a->id => array('done' => 5)), 'done' => 1, 'completedAt' => $row->completedAt, 'certCode' => 'eeeeeeeeeeeeeeee'));
pin('a closure that answers another code changes the rest only', array('00000000000000c1', 1), array($kept?->certCode, $kept?->done));
pin('in the row too', '00000000000000c1', $codeOf($seats['cal']));
$plain = $store->locked($seats['eve'], static fn (Enrolment $row): array => array('progress' => array(), 'done' => 0, 'completedAt' => null));
pin('a closure with no code stores none', array(null, null), array($plain?->certCode, $codeOf($seats['eve'])));
$set = $store->locked($seats['eve'], static fn (Enrolment $row): array => array('progress' => array(), 'done' => 0, 'completedAt' => null, 'certCode' => '00000000000000e1'));
pin('a row without one takes the closure\'s code', '00000000000000e1', $set?->certCode);

harness_section('the routes');
lms_load_plugin();
$routes = Rewrite::getInstance()->getRoutes();
pin('the certificate is a page route under the course', array('learn/course/{id}/certificate', false), array($routes[Routes::CERTIFICATE]['url'] ?? null, CWebRoute::isHookRoute($routes, Routes::CERTIFICATE)));
pin('the check is a page route with the code', array('learn/certificate/{code}', false), array($routes[Routes::CHECK]['url'] ?? null, CWebRoute::isHookRoute($routes, Routes::CHECK)));
pin('they name the view files', array('views/certificate.php', 'views/certificate-check.php'), array(substr((string) $routes[Routes::CERTIFICATE]['file'], -21), substr((string) $routes[Routes::CHECK]['file'], -27)));
$match = static function (string $path) use ($routes): ?string {
    foreach ($routes as $id => $route) {
        $matched = preg_match('#^' . $route['regexp'] . '#', $path);
        if ($matched === false) {
            throw new RuntimeException('Invalid route pattern for ' . $id);
        }
        if ($matched === 1) {
            return (string) $id;
        }
    }

    return null;
};
pin('the course page still answers its own address', Routes::COURSE, $match('learn/course/15'));
pin('the certificate address goes to the certificate', Routes::CERTIFICATE, $match('learn/course/15/certificate'));
pin('a code goes to the check', Routes::CHECK, $match('learn/certificate/' . strtoupper($tomCode)));
pin('a wrong-shaped guess still reaches the check, to be counted', Routes::CHECK, $match('learn/certificate/zz9'));
pin('a teacher profile resolves by username', \mindstellar\lms\Front\TeacherPage::ROUTE, $match('learn/teacher/ada'));
pin('40 characters reach the check', Routes::CHECK, $match('learn/certificate/' . str_repeat('a', 40)));
pin('41 characters match no route', null, $match('learn/certificate/' . str_repeat('a', 41)));

exit(harness_result());
