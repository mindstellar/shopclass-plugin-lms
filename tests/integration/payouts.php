<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Hand payouts on a real database: refused input, the balance check under the teacher's lock, the mail,
 * removing a payout, and a refund after a payout taking the balance below zero.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/payouts.php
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

use mindstellar\billing\Billing;
use mindstellar\billing\OrderStore;
use mindstellar\billing\Receipts;
use mindstellar\database\Db;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Payouts;
use mindstellar\lms\Plugin;

$database = 'osc_lms_payouts_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();
require_once __DIR__ . '/lib/review-mail.php';
foreach (array('billing_enabled' => '1', 'billing_currency' => 'USD', 'billing_receipt_email' => '0') as $name => $value) {
    Preference::getInstance()->set($name, $value);
}
Receipts::$mailer = static fn (array $params): bool => true;
osc_reset_preferences();

$ana   = seed_user($admin, 'ana', 'ana@example.test');
$buyer = seed_user($admin, 'buyer', 'buyer@example.test');
lms_teacher_give($ana, $boss);
$m      = static fn (float $v): int => (int) round($v * 1000000);
$sheets = earning_course($admin, $cat, $ana, 'Spreadsheets', 40);
$order  = earning_order($buyer, array(earning_line($sheets, $m(40))));
$store  = new EarningStore();
$pay    = Payouts::real();
$today  = date('Y-m-d');
$count  = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_lms_earning WHERE s_kind = 'payout'")->fetch_row()[0];
pin('the sale leaves Ana 28.00 owed', array('USD' => $m(28)), $store->balance($ana));

harness_section('refused');
foreach (array(
    'above the balance'           => array('28.01', 'USD', $today, 'At most 28.00 USD is owed.'),
    'a currency with no balance'  => array('5', 'EUR', $today, 'Nothing is owed in this currency.'),
    'zero'                        => array('0', 'USD', $today, 'Enter an amount above zero.'),
    'a negative amount'           => array('-5', 'USD', $today, 'Enter an amount above zero.'),
    'text'                        => array('ten', 'USD', $today, 'Enter the amount as a number.'),
    'an exponent'                 => array('1e1', 'USD', $today, 'Enter the amount as a number.'),
    'more decimals than the cent' => array('1.005', 'USD', $today, 'Use at most 2 decimals.'),
    'a date in the future'        => array('5', 'USD', date('Y-m-d', strtotime('+1 day')), 'The date cannot be in the future.'),
    'a date that is not one'      => array('5', 'USD', '2026-13-01', 'Enter the date as YYYY-MM-DD.'),
    'no currency'                 => array('5', '', $today, 'Choose a currency the teacher is owed in.'),
) as $label => [$amount, $currency, $date, $error]) {
    pin($label . ': refused, no row', array(false, $error, 0), (static function () use ($pay, $ana, $amount, $currency, $date, $count): array {
        $r = $pay->record($ana, $amount, $currency, $date, '');

        return array($r['ok'], $r['error'], $count());
    })());
}

harness_section('recorded');
$r = $pay->record($ana, '10.50', 'usd', $today, "  <b>Ref & \"1\"</b>\n");
pin('10.50 is recorded', array(true, null), array($r['ok'], $r['error']));
pin('as a payout row of minus 10.50 on the typed day, the note kept as typed', array('payout', -$m(10.5), $today . ' 00:00:00', '<b>Ref & "1"</b>'), (static function () use ($store, $r): array {
    $row = $store->find((int) $r['row']);

    return array($row['kind'] ?? null, $row['net'] ?? null, $row['date'] ?? null, $row['note'] ?? null);
})());
pin('the balance is 17.50', array('USD' => $m(17.5)), $store->balance($ana));
$r2 = $pay->record($ana, '15', 'USD', $today, '');
$r3 = $pay->record($ana, '15', 'USD', $today, '');
pin('two payouts of 15 cannot both pass: the second is refused', array(true, false, 'At most 2.50 USD is owed.'), array($r2['ok'], $r3['ok'], $r3['error']));

harness_section('the teacher\'s lock');
$other = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
$other->query("SELECT GET_LOCK('" . $other->real_escape_string(Db::lockName('lms_payout_', (string) $ana)) . "', 0)");
$before = $count();
$busy   = $pay->record($ana, '1', 'USD', $today, '');
pin('while another payout holds it, nothing is written', array(false, 'Another payout for this teacher is being saved. Try again.', $before), array($busy['ok'], $busy['error'], $count()));
$other->close();
pin('once it is free, the payout goes through', true, $pay->record($ana, '1', 'USD', $today, '')['ok']);

harness_section('the mail');
test_record_mail();
pin('the teacher is told', true, $pay->mailPaid((int) $r['row']));
$mail = TestMailer::$sent[0] ?? array('to' => '', 'subject' => '', 'body' => '');
pin('one mail to Ana: You were paid', array(1, 'ana@example.test', 'You were paid'), array(count(TestMailer::$sent), $mail['to'], $mail['subject']));
check('it names the amount and the date', str_contains($mail['body'], '10.50') && str_contains($mail['body'], $today));
check('the reference is escaped', str_contains($mail['body'], '&lt;b&gt;Ref &amp; &quot;1&quot;&lt;/b&gt;') && !str_contains($mail['body'], '<b>Ref'));
check('it links to the earnings page', str_contains($mail['body'], 'See your earnings') && str_contains($mail['body'], 'lms-teach-earnings'));
test_record_mail();
pin('a sale row is no payout: no mail', array(false, 0), array($pay->mailPaid($store->salesOfOrder($order->getId())[0]['id']), count(TestMailer::$sent)));
TestMailer::$down = true;
pin('a failed send says so', false, $pay->mailPaid((int) $r['row']));
TestMailer::$down = false;

harness_section('remove');
$sale = $store->salesOfOrder($order->getId())[0]['id'];
pin('a sale row cannot be removed', array(false, true), array($pay->remove($sale, $boss), $store->find($sale) !== null));
pin('a payout row can', array(true, null), array($pay->remove((int) $r2['row'], $boss), $store->find((int) $r2['row'])));
pin('and the admin log says so', 1, (int) $admin->query("SELECT COUNT(*) FROM {$p}t_log WHERE s_section = 'lms' AND s_action = 'remove payout' AND fk_i_id = " . (int) $r2['row'])->fetch_row()[0]);
pin('removing it again does nothing', false, $pay->remove((int) $r2['row'], $boss));
pin('the balance is back to 16.50', array('USD' => $m(16.5)), $store->balance($ana));

harness_section('a refund after a payout');
Billing::refund(OrderStore::find($order->getId()));
pin('the balance goes below zero by what was paid out', array('USD' => -$m(11.5)), $store->balance($ana));
pin('and no payout can be recorded', 'Nothing is owed in this currency.', $pay->record($ana, '1', 'USD', $today, '')['error']);

exit(harness_result());
