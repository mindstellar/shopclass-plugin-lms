<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Teachers screen against a real database: the list and its month, the rate and payout posts with their token and
 * role checks, the payout mail, Remove on payout rows only, and the CSV download.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/admin-teachers.php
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
require_once __DIR__ . '/lib/earning-kit.php';
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/builder-kit.php';

use mindstellar\billing\Receipts;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Teachers;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\Role;
use mindstellar\user\role\UserRoleStore;

$database = 'osc_lms_admin_teachers_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
$mod  = api_admin_seed_admin($admin, 'mod', true);
Plugin::reset();
foreach (array('billing_enabled' => '1', 'billing_currency' => 'USD', 'billing_receipt_email' => '0') as $name => $value) {
    Preference::getInstance()->set($name, $value);
}
Receipts::$mailer = static fn (array $params): bool => true;
osc_reset_preferences();

$m = static fn (float $v): int => (int) round($v * 1000000);

$send = static function (int $as, string $method, array $fields, array $query = array(), bool $token = true) use ($database): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teachers-child.php')
        . ' ' . escapeshellarg($database) . ' ' . $as . ' ' . $method
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg((string) json_encode($query)) . ' ' . ($token ? '1' : '0') . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
        if (preg_match('/LMS_RESULT (.*)$/m', $out, $hit) === 1) {
        $r = json_decode($hit[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

        return array('flash' => array(), 'mails' => array(), 'body' => $out);
};
$post  = static fn (int $as, array $fields, bool $token = true): array => $send($as, 'POST', $fields, array(), $token);
$flash = static fn (array $r): string => (string) ($r['flash'][0][0] ?? '');
$text  = static fn (array $r): string => (string) ($r['flash'][0][1] ?? '');
$page  = static fn (array $query = array()): string => lms_screen($database, $boss, 'teachers.php', array('route' => 'lms-teachers') + $query);
$names = static function (string $html): array {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $out = array();
    foreach ((new DOMXPath($dom))->query('//tr[contains(@class,"status-active")]/td[1]//strong/a') as $a) {
        $out[] = trim($a->textContent);
    }

    return $out;
};
$cell = static fn (string $html, string $name, string $col): string => (string) lms_browser_value($html, '//tr[contains(@class,"status-active")][.//strong/a[normalize-space()="' . $name . '"]]/td[@data-col-name="' . $col . '"]');

harness_section('no teachers yet');
$html = $page();
check('a quiet line, no table', str_contains($html, 'No teachers yet') && !str_contains($html, '<table'), substr($html, 0, 200));

$ana   = seed_user($admin, 'ana', 'ana@example.test');
$ben   = seed_user($admin, 'ben', 'ben@example.test');
$carl  = seed_user($admin, 'carl', 'carl@example.test');
$dora  = seed_user($admin, 'dora', 'dora@example.test');
$buyer = seed_user($admin, 'buyer', 'buyer@example.test');
lms_teacher_give($ana, $boss);
lms_teacher_give($ben, $boss);
lms_teacher_give($carl, $boss);
(new UserRoleStore())->insertNew($dora, Role::ID, UserRoleStore::ASKED, null, date('Y-m-d H:i:s'));
$sheets = earning_course($admin, $cat, $ana, 'Spreadsheets', 40);
$spanish = earning_course($admin, $cat, $ana, 'Spanish', 30);
$chess  = earning_course($admin, $cat, $ben, 'Chess', 20);
$carls  = earning_course($admin, $cat, $carl, 'Carl course', 10);
earning_order($buyer, array(earning_line($sheets, $m(40)), earning_line($spanish, $m(30)), earning_line($carls, $m(10))));
lms_teacher_take($carl, $boss);
$store = new EarningStore();
$ym    = date('Y-m');
$rowsOf = static fn (string $where = '1'): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_lms_earning WHERE {$where}")->fetch_row()[0];

harness_section('the list');
$html = $page();
pin('role holders and the former teacher with rows, by name; no one who only asked', array('ana', 'ben', 'carl'), $names($html));
pin('Ana: two courses, one student each, 70 gross in the month, 49 owed, site rate', array('2', '2', '70.00 US Dollar · 2 sales', '49.00 US Dollar', '70 %site'), array(
    $cell($html, 'ana', 'Courses'), $cell($html, 'ana', 'Enrolments'), $cell($html, 'ana', 'Sales this month'), $cell($html, 'ana', 'Balance'), $cell($html, 'ana', 'Rate'),
));
pin('Ben has a course and no sales', array('1', '0'), array($cell($html, 'ben', 'Courses'), $cell($html, 'ben', 'Enrolments')));
pin('Carl lost the role but still shows with his balance', '7.00 US Dollar', $cell($html, 'carl', 'Balance'));
check('the month picker offers 13 months with this one picked', substr_count($html, '<option') >= 13 && str_contains($html, 'value="' . $ym . '" selected'));
$old = date('Y-m', (int) strtotime('first day of -2 month'));
check('another month is picked and has no sales', str_contains($page(array('month' => $old)), 'value="' . $old . '" selected') && $cell($page(array('month' => $old)), 'ana', 'Sales this month') === '—');
check('a bad month falls back to this one', str_contains($page(array('month' => '../x')), 'value="' . $ym . '" selected'));
pin('a find narrows the list', array('ben'), $names($page(array('q' => 'BEN'))));
check('a find with nothing says so', str_contains($page(array('q' => 'zzz')), 'No teacher matches'));
check('the Download CSV link names the month', str_contains($html, 'csv=' . $ym));

harness_section('the cost does not grow with the teachers');
$few = harness_query_count(static fn () => Teachers::view($ym, '', 1));
for ($i = 0; $i < 18; $i++) {
    $u = seed_user($admin, sprintf('zed%02d', $i), "zed{$i}@example.test");
    lms_teacher_give($u, $boss);
    earning_course($admin, $cat, $u, 'Z' . $i, 5);
}
$many = harness_query_count(static fn () => Teachers::view($ym, '', 1));
$view = Teachers::view($ym, '', 1);
pin('3 and 20 teachers cost the same number of queries', $few, $many);
pin('20 on the first page of 21', array(20, 21), array(count($view['rows']), $view['total']));
pin('and the last one on the second', 1, count(Teachers::view($ym, '', 2)['rows']));

harness_section('set rate');
$rates = Rates::real();
$r = $post($boss, array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => '80'));
pin('a valid rate is saved and said', array(80, 'ok'), array(Profile::real()->rate($ana), $flash($r)));
$html = $page();
pin('the column says custom', '80 %custom', $cell($html, 'ana', 'Rate'));
check('the form opens from the row action', str_contains($page(array('rate' => $ana)), 'name="rate_value"'));
$r = $post($boss, array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => '101'));
pin('101 is refused and the old rate stays', array(80, 'error'), array(Profile::real()->rate($ana), $flash($r)));
$r = $post($boss, array('lms_do' => 'set-rate', 'teacher' => $buyer, 'rate_value' => '50'));
pin('a user who is not a teacher is refused', array(null, 'error'), array(Profile::real()->rate($buyer), $flash($r)));
$r = $post($boss, array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => ''));
pin('empty goes back to the site rate', array(null, 'ok'), array(Profile::real()->rate($ana), $flash($r)));
$post($boss, array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => '60'), false);
pin('a post with no token changes nothing', null, Profile::real()->rate($ana));
$r = $post($mod, array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => '60'));
pin('a moderator changes nothing', array(null, 'error'), array(Profile::real()->rate($ana), $flash($r)));
$send($boss, 'GET', array('lms_do' => 'set-rate', 'teacher' => $ana, 'rate_value' => '60'));
pin('a GET changes nothing', null, Profile::real()->rate($ana));

harness_section('record a payout');
$base = $rowsOf("s_kind = 'payout'");
$r = $post($boss, array('lms_do' => 'record-payout', 'teacher' => $ana, 'amount' => '100', 'currency' => 'USD', 'paid_on' => date('Y-m-d'), 'reference' => 'x'));
pin('more than the balance is refused', array($base, 'error'), array($rowsOf("s_kind = 'payout'"), $flash($r)));
$r = $post($boss, array('lms_do' => 'record-payout', 'teacher' => $ana, 'amount' => '20.50', 'currency' => 'USD', 'paid_on' => date('Y-m-d'), 'reference' => 'Bank & Co "7"'), false);
pin('no token, no payout', $base, $rowsOf("s_kind = 'payout'"));
$r = $post($mod, array('lms_do' => 'record-payout', 'teacher' => $ana, 'amount' => '20.50', 'currency' => 'USD', 'paid_on' => date('Y-m-d'), 'reference' => 'Bank'));
pin('a moderator records no payout', $base, $rowsOf("s_kind = 'payout'"));
$send($boss, 'GET', array('lms_do' => 'record-payout', 'teacher' => $ana, 'amount' => '20.50', 'currency' => 'USD', 'paid_on' => date('Y-m-d')));
pin('a GET records no payout', $base, $rowsOf("s_kind = 'payout'"));
$r = $post($boss, array('lms_do' => 'record-payout', 'teacher' => $ana, 'amount' => '20.50', 'currency' => 'USD', 'paid_on' => date('Y-m-d'), 'reference' => 'Bank & Co "7"'));
pin('a valid payout is one row, the balance goes down', array($base + 1, array('USD' => $m(28.5)), 'ok'), array($rowsOf("s_kind = 'payout'"), $store->balance($ana), $flash($r)));
check('the flash names the amount, the teacher and the mail', str_contains($text($r), '20.50') && str_contains($text($r), 'ana') && str_contains($text($r), 'e-mail'), $text($r));
pin('one mail went to Ana', array(1, 'ana@example.test', 'You were paid'), array(count($r['mails']), $r['mails'][0]['to'] ?? '', $r['mails'][0]['subject'] ?? ''));
check('the reference is escaped in it', str_contains((string) ($r['mails'][0]['body'] ?? ''), 'Bank &amp; Co &quot;7&quot;') && !str_contains((string) ($r['mails'][0]['body'] ?? ''), 'Bank & Co'));
$html = $page(array('pay' => $ben));
check('the form for a teacher owed nothing says so', str_contains($html, 'Nothing is owed') && !str_contains($html, 'name="paid_on"'));
check('the form for Ana offers her currency and the balance', str_contains($page(array('pay' => $ana)), 'name="paid_on"') && str_contains($page(array('pay' => $ana)), 'value="28.50"'));

harness_section('earnings rows and Remove');
$html = $page(array('teacher' => $ana));
check('the rows screen lists the sales and the payout', str_contains($html, 'Spreadsheets') && str_contains($html, 'Bank &amp; Co &quot;7&quot;'));
$payoutId = (int) $admin->query("SELECT pk_i_id FROM {$p}t_lms_earning WHERE s_kind = 'payout' AND fk_i_teacher_id = {$ana}")->fetch_row()[0];
$saleId   = (int) $admin->query("SELECT pk_i_id FROM {$p}t_lms_earning WHERE s_kind = 'sale' AND fk_i_teacher_id = {$ana} LIMIT 1")->fetch_row()[0];
$before   = $rowsOf();
$r = $post($boss, array('lms_do' => 'remove-payout', 'teacher' => $ana, 'row' => $saleId));
pin('a sale row is never removed', array($before, 'error'), array($rowsOf(), $flash($r)));
$r = $post($boss, array('lms_do' => 'remove-payout', 'teacher' => $ben, 'row' => $payoutId));
pin('a payout under another teacher is not removed', array($before, 'error'), array($rowsOf(), $flash($r)));
$post($boss, array('lms_do' => 'remove-payout', 'teacher' => $ana, 'row' => $payoutId), false);
pin('no token, no removal', $before, $rowsOf());
$post($mod, array('lms_do' => 'remove-payout', 'teacher' => $ana, 'row' => $payoutId));
pin('a moderator removes nothing', $before, $rowsOf());
$r = $post($boss, array('lms_do' => 'remove-payout', 'teacher' => $ana, 'row' => $payoutId));
pin('the payout goes, the balance is back, no mail', array($before - 1, array('USD' => $m(49)), 'ok', 0), array($rowsOf(), $store->balance($ana), $flash($r), count($r['mails'])));

harness_section('the CSV');
$r = $send($boss, 'GET', array(), array('csv' => $ym));
$lines = explode("\n", trim((string) ($r['body'] ?? '')));
pin('the header comes first', 'date,teacher_id,teacher,kind,order_id,course_id,course,amount,rate_percent,share,currency,reference', $lines[0] ?? '');
pin('one line per row of the month: three rows and the header', 4, count($lines));
$heads = implode("\n", Screens::downloadHeaders($ym));
check('it is a download, never cached', stripos($heads, 'text/csv') !== false && stripos($heads, 'no-store') !== false && str_contains($heads, 'teacher-earnings-' . $ym . '.csv'), $heads);
$r = $send($boss, 'GET', array(), array('csv' => '2020-01'));
pin('an old month with no rows is the header only', 1, count(explode("\n", trim((string) $r['body']))));
$r = $send($mod, 'GET', array(), array('csv' => $ym));
pin('a moderator gets no file, only a refusal', array(false, 'error'), array(str_contains((string) $r['body'], 'teacher_id'), $flash($r)));
$rowsNow = $rowsOf();
$send($boss, 'GET', array(), array('csv' => $ym));
pin('downloading writes nothing', $rowsNow, $rowsOf());

harness_section('a deleted teacher with a balance');
$admin->query("DELETE FROM {$p}t_user WHERE pk_i_id = {$carl}");
$gone = 'Deleted user #' . $carl;
$last = Teachers::view($ym, '', 2)['rows'];
pin('the list still shows them last, marked as gone', array($carl, $gone, true), array(end($last)['id'] ?? 0, end($last)['name'] ?? '', end($last)['gone'] ?? false));
pin('a find leaves them out', array(), array_filter(Teachers::view($ym, 'carl', 1)['rows'], static fn (array $t): bool => $t['gone']));
$r = $post($boss, array('lms_do' => 'record-payout', 'teacher' => $carl, 'amount' => '7', 'currency' => 'USD', 'paid_on' => date('Y-m-d'), 'reference' => 'Last'));
pin('their payout is recorded and no mail goes', array(array('USD' => 0), 'ok', 0), array($store->balance($carl), $flash($r), count($r['mails'])));
check('the flash says no e-mail went', str_contains($text($r), 'No e-mail'), $text($r));
pin('an id with no account and no rows is refused', 'error', $flash($post($boss, array('lms_do' => 'record-payout', 'teacher' => 999999, 'amount' => '1', 'currency' => 'USD', 'paid_on' => date('Y-m-d')))));

exit(harness_result());
