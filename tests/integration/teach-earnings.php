<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The teacher's Earnings page, the home number and ext/lms/teach/earnings against real core and real rows written with
 * EarningStore: who may open them, whose rows show, no buyer or order, month and paging, the balance below zero.
 * Pages run in a process of their own (lib/teach-child.php); the API runs through core's own kernel.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-earnings.php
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
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\api\ApiServices;
use mindstellar\api\auth\UserRows;
use mindstellar\api\identity\WebIdentity;
use mindstellar\api\read\SiteFacts;
use mindstellar\api\Request;
use mindstellar\api\Response;
use mindstellar\api\schema\Validator;
use mindstellar\apikey\ApiKeys;
use mindstellar\apikey\ApiSettings;
use mindstellar\apikey\KeyOwner;
use mindstellar\apikey\Scopes;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Api as TeachApi;
use mindstellar\lms\Teacher\Routes;
use mindstellar\lms\ApiRoutes;
use mindstellar\model\ApiCredential;
use mindstellar\utility\SystemClock;

$database = 'osc_lms_teach_earnings_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One request in a child process.
 *
 * @param array<string,mixed> $query
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed}
 */
function teach(int $user, string $route, string $method = 'GET', array $query = array()): array
{
    global $database, $lmsPlugins;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg('') . ' 1 ' . escapeshellarg('[]') . ' ' . escapeshellarg((string) json_encode($query)) . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null);
}

harness_section('fixtures');
$tess  = seed_user($admin, 'tess', 'tess@example.test');
$tara  = seed_user($admin, 'tara', 'tara@example.test');
$neg   = seed_user($admin, 'neg', 'neg@example.test');
$gone  = seed_user($admin, 'gone', 'gone@example.test');
$ex    = seed_user($admin, 'ex', 'ex@example.test');
$mo    = seed_user($admin, 'mo', 'mo@example.test');
foreach (array($tess, $tara, $neg, $gone, $ex) as $id) {
    lms_teacher_give($id, $boss);
}
$bread  = lms_teacher_draft($tess, $cat, 'Bread at home');
$pastry = lms_teacher_draft($tess, $cat, 'Pastry basics');
$knives = lms_teacher_draft($tara, $cat, 'Knife skills');
$jam    = lms_teacher_draft($neg, $cat, 'Jam making');
$old    = lms_teacher_draft($ex, $cat, 'Old course');
scratchdb_forget_cache();
lms_teacher_take($ex, $boss);
Plugin::reset();

$store = new EarningStore();
$here  = date('Y-m-');
$day   = static fn (int $d): string => $here . sprintf('%02d', $d) . ' 10:00:00';
$last  = date('Y-m-', (int) mktime(12, 0, 0, (int) date('n') - 1, 15, (int) date('Y')));
$micro = static fn (float $v): int => (int) round($v * 1000000);
$line  = 1000;
$sale  = static function (int $teacher, int $item, float $gross, float $net, string $date, string $cur = 'USD') use ($store, $micro, &$line): void {
    $store->add(array('teacher' => $teacher, 'kind' => 'sale', 'order' => 424242, 'line' => ++$line, 'item' => $item, 'gross' => $micro($gross), 'rate' => 7000, 'net' => $micro($net), 'currency' => $cur, 'date' => $date));
};
$refund = static function (int $teacher, int $item, float $gross, float $net, string $date, string $cur = 'USD') use ($store, $micro, &$line): void {
    $store->add(array('teacher' => $teacher, 'kind' => 'refund', 'order' => 424242, 'line' => ++$line, 'item' => $item, 'gross' => -$micro($gross), 'rate' => 7000, 'net' => -$micro($net), 'currency' => $cur, 'date' => $date));
};
$payout = static function (int $teacher, float $amount, string $date, string $note, string $cur = 'USD') use ($store, $micro): void {
    $store->add(array('teacher' => $teacher, 'kind' => 'payout', 'net' => -$micro($amount), 'currency' => $cur, 'date' => $date, 'note' => $note));
};
$sale($tess, $bread, 39.00, 27.30, $day(12));
$sale($tess, $bread, 31.20, 21.84, $day(9));
$sale($tess, $pastry, 45.00, 31.50, $day(8));
$refund($tess, $pastry, 45.00, 31.50, $day(10));
$sale($tess, $bread, 39.00, 27.30, $last . '10 09:00:00');
$sale($tess, $bread, 34.00, 23.80, $day(11), 'EUR');
$payout($tess, 20.00, $here . '03 00:00:00', 'Bank <b>x</b> FH-1');
for ($i = 0; $i < 300; $i++) {
    $sale($tara, $knives, 10.00, 7.00, $day(5));
}
$sale($tara, $knives, 777.77, 544.44, $day(6));
$sale($neg, $jam, 45.00, 31.50, $last . '05 09:00:00');
$payout($neg, 31.50, $last . '20 00:00:00', 'Paid');
$refund($neg, $jam, 45.00, 31.50, $day(2));
$sale($gone, 999999, 5.00, 3.50, $day(4));
$sale($ex, $old, 10.00, 7.00, $day(4));
scratchdb_forget_cache();

$ym = date('Y-m');
$sees = static fn (string $html, string ...$needles): bool => array_reduce($needles, static fn (bool $ok, string $n): bool => $ok && str_contains($html, $n), true);

harness_section('who may open it');
$r = teach(0, Routes::EARNINGS);
pin('signed out is sent to sign in', 302, $r['status']);
pin('a member with no rows gets 404', 404, teach($mo, Routes::EARNINGS)['status']);
$r = teach($tess, Routes::EARNINGS);
check('a teacher gets 200, no-store', $r['status'] === 200 && in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode(array($r['status'], $r['sent'])));
$r = teach($ex, Routes::EARNINGS);
check('a former teacher with rows still sees what is owed', $r['status'] === 200 && $sees($r['body'], 'Old course', '7.00'), $r['body']);
check('the menu has Earnings for a teacher only', in_array('opt_lms_teach_earnings', (array) json_decode(teach($tess, Routes::HOME, 'MENU')['body'], true), true) && !in_array('opt_lms_teach_earnings', (array) json_decode(teach($mo, Routes::HOME, 'MENU')['body'], true), true));

harness_section('the page');
$html = teach($tess, Routes::EARNINGS)['body'];
check('two currencies: a balance for each, refunds and payouts taken off', $sees($html, 'Balance in EUR', 'Balance in USD', '23.80', '56.44'), $html);
check('the rate line: the site rate', $sees($html, 'Your share: 70', 'The site rate for teachers.', 'The site pays you by hand.'), $html);
check('by course, with the refund counted', $sees($html, 'Bread at home', 'Pastry basics', '1 refund'), $html);
check('this month\'s share: 27.30 + 21.84 for bread', $sees($html, '49.14'), $html);
check('the refund row is a minus row', $sees($html, 'is-minus'), $html);
check('the payout and its reference, escaped', $sees($html, 'Payouts received', 'Bank &lt;b&gt;x&lt;/b&gt; FH-1') && !str_contains($html, '<b>x</b>'), $html);
check('no order id, line id, buyer or another teacher\'s data', !$sees($html, '424242') && !str_contains($html, 'Knife skills') && !str_contains($html, '777.77') && !str_contains($html, '@example.test'), $html);
check('the month picker has 13 months and marks the current one', substr_count($html, '<option') === 13 && str_contains($html, '<option value="' . $ym . '" selected>'), $html);
$html = teach($tess, Routes::EARNINGS, 'GET', array('month' => rtrim($last, '-')))['body'];
check('last month shows last month\'s sale only', $sees($html, 'Bread at home', '39.00') && !str_contains($html, 'Pastry basics') && !str_contains($html, '49.14'), $html);
check('and the picker follows', str_contains($html, '<option value="' . rtrim($last, '-') . '" selected>'), $html);
foreach (array('../x', '2099-01', "2026-1", '<script>') as $bad) {
    $html = teach($tess, Routes::EARNINGS, 'GET', array('month' => $bad))['body'];
    check('month "' . $bad . '" shows the current month', str_contains($html, '<option value="' . $ym . '" selected>') && !str_contains($html, '<script>'), $html);
}
$html = teach($neg, Routes::EARNINGS)['body'];
check('a refund after the payout: below zero, the next-payout line', $sees($html, 'This will come off your next payout') && str_contains($html, "\u{2212}") && str_contains($html, '31.50'), $html);
$html = teach($gone, Routes::EARNINGS)['body'];
check('a course that is gone is named by its number', $sees($html, 'Course 999999'), $html);
$empty = seed_user($admin, 'empty', 'empty@example.test');
lms_teacher_give($empty, $boss);
$html = teach($empty, Routes::EARNINGS)['body'];
check('a teacher with no rows: quiet lines, a zero balance', $sees($html, 'No sales this month.', 'No payouts yet.', 'Nothing is owed to you') && !str_contains($html, '<table'), $html);

harness_section('the rate');
(new Rates(\mindstellar\lms\Teacher\Profile::real(), new \mindstellar\lms\Teacher\TeacherSettings()))->set($tess, '80');
$html = teach($tess, Routes::EARNINGS)['body'];
check('an own rate is shown and called so', $sees($html, 'Your share: 80', 'Your own rate.'), $html);
(new Rates(\mindstellar\lms\Teacher\Profile::real(), new \mindstellar\lms\Teacher\TeacherSettings()))->set($tess, '');

harness_section('another teacher\'s rows');
$html = teach($tara, Routes::EARNINGS, 'GET', array('teacher' => (string) $tess, 'user' => (string) $tess, 'id' => (string) $tess))['body'];
check('asking for another teacher shows your own', $sees($html, 'Knife skills', '777.77') && !str_contains($html, 'Bread at home') && !str_contains($html, '56.44'), $html);
check('tess never sees tara\'s rows', !str_contains(teach($tess, Routes::EARNINGS)['body'], 'Knife skills'));
$payout($tara, 1.00, $here . '04 00:00:00', 'TARA-REF');
$tessPage = teach($tess, Routes::EARNINGS)['body'];
$taraPage = teach($tara, Routes::EARNINGS)['body'];
check('each sees only their own payouts', str_contains($tessPage, 'FH-1') && !str_contains($tessPage, 'TARA-REF') && str_contains($taraPage, 'TARA-REF') && !str_contains($taraPage, 'FH-1'));
pin('and the payouts list holds only theirs', array(array('Bank <b>x</b> FH-1'), array('TARA-REF')), array(array_column($store->payouts($tess), 'note'), array_column($store->payouts($tara), 'note')));

harness_section('paging and the cost');
$few  = teach($tess, Routes::EARNINGS);
$many = teach($tara, Routes::EARNINGS);
check('301 rows: 7 pages, 50 rows on the first', $sees($many['body'], 'Page 1 of 7') && substr_count($many['body'], '<tr') < 70, $many['body']);
pin('3 rows and 301 rows cost the same number of statements', $few['statements'], $many['statements']);
check('the statements were counted', $many['statements'] > 0, (string) $many['statements']);
$html = teach($tara, Routes::EARNINGS, 'GET', array('iPage' => '7'))['body'];
check('the last page has one row and no Next link', $sees($html, 'Page 7 of 7') && !str_contains($html, '>Next<') && $sees($html, '>Previous<'), $html);
check('a page past the end is the last', str_contains(teach($tara, Routes::EARNINGS, 'GET', array('iPage' => '99'))['body'], 'Page 7 of 7'));
check('a next link keeps the month', str_contains($many['body'], 'month=' . $ym) && str_contains($many['body'], 'iPage=2'), $many['body']);

harness_section('the home');
$html = teach($tess, Routes::HOME)['body'];
check('Earned this month: the month\'s share in each currency, payouts left out', $sees($html, 'Earned this month', '49.14', '23.80'), $html);
check('another teacher\'s number is not there', !str_contains($html, '544.44') && !str_contains($html, '2,6'), $html);
check('a teacher with no rows has zero', $sees(teach($empty, Routes::HOME)['body'], 'Earned this month', '0.00'));
check('the home of a user without the role is 404', teach($mo, Routes::HOME)['status'] === 404);

harness_section('the API');
$scopes   = Scopes::fromHooks();
$services = static fn (): ApiServices => new ApiServices(
    new ApiSettings(true, userKeys: true, passwordGrant: true),
    $scopes,
    new ApiCredential(),
    new UserRows(),
    new SystemClock(),
    api_test_limiter(),
    new SiteFacts('en_US', array('en_US' => array('name' => 'English', 'direction' => 'ltr')))
);
$call = static function (string $path, ?string $token = null, array $query = array()) use ($services): Response {
    $_GET = array();
    Params::init();
    WebIdentity::forget();

    return $services()->kernel()->handle(new Request('GET', 'v1/' . $path, $query, $token === null ? array() : array('Authorization' => 'Bearer ' . $token), '192.0.2.81', ''));
};
$key  = static fn (int $user, array $held): string => (new ApiKeys(new ApiCredential(), $scopes, new SystemClock()))->create('key', 'test key', $held, KeyOwner::user($user))->token();
$code = static fn (Response $r): string => $r->status() . ' ' . (string) ($r->body()['code'] ?? '');
$raw  = static fn (Response $r): string => $r->prepare('GET')['body'];
$path = 'ext/lms/teach/earnings';
$tessKey = $key($tess, array(TeachApi::SCOPE));
$taraKey = $key($tara, array(TeachApi::SCOPE));
$moKey   = $key($mo, array(TeachApi::SCOPE));
$doc = $call('openapi.json')->body();
check('the document lists GET /ext/lms/teach/earnings with the teach scope', str_contains((string) json_encode($doc['paths']['/' . $path]['get'] ?? null), TeachApi::SCOPE));
$r    = $call($path, $tessKey);
$data = (array) ($r->body()['data'] ?? array());
pin('a teacher gets the month, never stored', array('200 ', $ym, 'private, no-store'), array($code($r), $data['month'] ?? '', $r->header('Cache-Control')));
pin('the balances per currency', array('EUR' => '23.80', 'USD' => '56.44'), array_column(array_map(static fn (array $a): array => array($a['currency'], $a['amount']), (array) ($data['balances'] ?? array())), 1, 0));
pin('the rate', array('percent' => 70, 'custom' => false), $data['rate'] ?? null);
pin('not below zero', false, $data['negative'] ?? null);
$validator = new Validator();
$schemas   = ApiRoutes::schemas();
pin('the answer fits its schema', array(), $validator->check($schemas['Earnings'], json_decode((string) json_encode($data), true)));
check('no order id, buyer or another teacher\'s course in the body', !str_contains($raw($r), '424242') && !str_contains($raw($r), 'Knife skills') && !str_contains($raw($r), '@example.test'), $raw($r));
$t = $call($path, $taraKey);
pin('another teacher: their own 301 rows, 50 a page', array(301, 7, 50), array($t->body()['data']['total'], $t->body()['data']['pages'], count($t->body()['data']['sales'])));
pin('a page past the end answers the last', 7, $call($path, $taraKey, array('page' => '99'))->body()['data']['page']);
pin('a month that is not the picker\'s answers the current one', $ym, $call($path, $tessKey, array('month' => '2099-01'))->body()['data']['month']);
pin('a user who is no teacher and has no rows gets 404', '404 not_found', $code($call($path, $moKey)));
pin('no key gets 401', '401 unauthorized', $code($call($path)));

exit(harness_result());
