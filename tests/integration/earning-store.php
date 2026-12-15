<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The earnings table on a real database: the migration (fresh, again, from schema 3), the keys, the
 * double-write guard, every query the store has, and uninstall.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/earning-store.php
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
require_once __DIR__ . '/lib/earning-kit.php';

use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Plugin;
use mindstellar\migration\MigrationRunner;

$database = 'osc_lms_earning_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p      = DB_TABLE_PREFIX;
$scalar = static fn (string $sql) => $admin->query($sql)->fetch_row()[0] ?? null;
$table  = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}t_lms_earning'");
$ledger = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM {$p}t_migration WHERE s_migration LIKE 'lms/0004%'");
$keys   = static fn (): array => array_column($admin->query("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MAX(NON_UNIQUE) AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}t_lms_earning' GROUP BY INDEX_NAME ORDER BY INDEX_NAME")->fetch_all(MYSQLI_ASSOC), null, 'INDEX_NAME');

harness_section('migration');
pin('no table before', 0, $table());
Plugin::upgrade();
pin('the first request after the update makes the table, once in the ledger', array(1, 1), array($table(), $ledger()));
$k = $keys();
pin('the teacher, line and order keys', array('fk_i_teacher_id,s_kind,dt_date', 's_kind,fk_i_line_id', 'fk_i_order_id'), array($k['idx_lms_earning_teacher']['c'] ?? '', $k['uq_lms_earning_line']['c'] ?? '', $k['idx_lms_earning_order']['c'] ?? ''));
pin('only the line key is unique', array('0', '1', '1'), array((string) ($k['uq_lms_earning_line']['n'] ?? ''), (string) ($k['idx_lms_earning_teacher']['n'] ?? ''), (string) ($k['idx_lms_earning_order']['n'] ?? '')));
pin('the schema version is kept', (string) Plugin::SCHEMA, (string) osc_get_preference('schema', Plugin::PAGE));
pin('running the migrations again applies nothing and keeps one table', array(array(), 1), array(MigrationRunner::forPlugin(Plugin::FOLDER)->run()['applied'], $table()));
// A site on schema 3: no table, no ledger row for 0004.
$admin->query("DROP TABLE {$p}t_lms_earning");
$admin->query("DELETE FROM {$p}t_migration WHERE s_migration LIKE 'lms/0004%'");
osc_set_preference('schema', '3', Plugin::PAGE, 'INTEGER');
osc_reset_preferences();
Plugin::upgrade();
pin('an update from schema 3 runs 0004 once', array(1, 1, (string) Plugin::SCHEMA), array($table(), $ledger(), (string) osc_get_preference('schema', Plugin::PAGE)));
Plugin::upgrade();
pin('and the next request does nothing', array(1, 1), array($table(), $ledger()));

harness_section('fixtures');
$cat   = earning_site($admin);
$ana   = seed_user($admin, 'ana', 'ana@example.test');
$ben   = seed_user($admin, 'ben', 'ben@example.test');
$buyer = seed_user($admin, 'buyer', 'buyer@example.test');
$m     = static fn (float $v): int => (int) round($v * 1000000);
$sheets = earning_course($admin, $cat, $ana, 'Spreadsheets', 40);
$spain  = earning_course($admin, $cat, $ana, 'Spanish', 30);
$chess  = earning_course($admin, $cat, $ben, 'Chess', 20);
$order  = earning_order($buyer, array(earning_line($sheets, $m(40)), earning_line($spain, $m(30)), earning_line($chess, $m(20)), earning_discount($m(9)), earning_tax_line($m(2))));
$lines  = earning_line_ids($order->getId());
check('a real paid order with three course lines, a coupon and tax', count($lines) === 3 && $order->isPaid());
$store = new EarningStore();
$sale  = static fn (int $teacher, int $item, int $gross, int $rate, string $date, ?int $orderId = null) => array(
    'teacher' => $teacher, 'kind' => EarningStore::SALE, 'order' => $orderId ?? $order->getId(), 'line' => $lines[$item], 'item' => $item,
    'gross' => $gross, 'rate' => $rate, 'net' => intdiv($gross * $rate, 10000), 'currency' => 'USD', 'date' => $date,
);

harness_section('writing rows');
pin('a sale row is written', true, $store->add($sale($ana, $sheets, $m(36), 7000, '2026-11-10 12:00:00')));
pin('the same line again is ignored', array(false, 1), array($store->add($sale($ana, $sheets, $m(99), 9000, '2026-11-11 12:00:00')), (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_earning WHERE s_kind = 'sale'")));
pin('and the first row keeps its numbers', array(36000000, 7000), array((int) $scalar("SELECT i_gross FROM {$p}t_lms_earning WHERE fk_i_line_id = {$lines[$sheets]}"), (int) $scalar("SELECT i_rate FROM {$p}t_lms_earning WHERE fk_i_line_id = {$lines[$sheets]}")));
$refund = array('teacher' => $ana, 'kind' => EarningStore::REFUND, 'order' => $order->getId(), 'line' => $lines[$sheets], 'item' => $sheets, 'gross' => -$m(36), 'rate' => 7000, 'net' => -$m(25.2), 'currency' => 'USD', 'date' => '2026-11-20 09:00:00');
pin('a refund row for the same line is not blocked by the sale', true, $store->add($refund));
pin('but a second refund for it is', false, $store->add($refund));
$pay1 = array('teacher' => $ana, 'kind' => EarningStore::PAYOUT, 'net' => -$m(3), 'currency' => 'USD', 'date' => '2026-11-25 00:00:00', 'note' => 'Ref 1');
$pay2 = array('teacher' => $ana, 'kind' => EarningStore::PAYOUT, 'net' => -$m(2), 'currency' => 'USD', 'date' => '2026-12-02 00:00:00', 'note' => str_repeat('n', 300));
pin('two payouts, both with no line, do not clash', array(true, true), array($store->add($pay1), $store->add($pay2)));
pin('a long note is cut to 190', 190, (int) $scalar("SELECT CHAR_LENGTH(s_note) FROM {$p}t_lms_earning WHERE s_kind = 'payout' AND dt_date = '2026-12-02'"));
$store->add($sale($ana, $spain, $m(27), 7000, '2026-12-03 10:00:00'));
$store->add($sale($ben, $chess, $m(18), 8000, '2026-12-03 10:00:00'));
$otherOrder = earning_order($buyer, array(earning_line($chess, $m(20))), 'EUR');
$otherLines = earning_line_ids($otherOrder->getId());
$store->add(array('teacher' => $ben, 'kind' => EarningStore::SALE, 'order' => $otherOrder->getId(), 'line' => $otherLines[$chess], 'item' => $chess, 'gross' => $m(20), 'rate' => 8000, 'net' => $m(16), 'currency' => 'EUR', 'date' => '2026-12-05 08:00:00'));

harness_section('reading rows');
pin('the sale rows of an order', array($lines[$sheets], $lines[$spain], $lines[$chess]), array_column($store->salesOfOrder($order->getId()), 'line'));
pin('and no refund among them', 3, count($store->salesOfOrder($order->getId())));
pin('the sale rows of lines, by line', array($lines[$spain], $lines[$chess]), array_keys($store->salesOfLines(array($lines[$spain], $lines[$chess], 987654))));
pin('no lines, no rows', array(), $store->salesOfLines(array()));
pin('a balance per currency: sales minus refund minus payouts', array('USD' => $m(36 * .7) - $m(25.2) + $m(27 * .7) - $m(3) - $m(2)), $store->balance($ana));
pin('another teacher\'s balance, in two currencies', array('USD' => $m(14.4), 'EUR' => $m(16)), $store->balance($ben));
pin('a user with no rows has no balance', array(), $store->balance($buyer));
$all = $store->balances(array($ana, $ben, $buyer));
pin('balances of several teachers in one go', array($ana, $ben), array_keys($all));
pin('the balance can go below zero', array('USD' => -$m(1)), (function () use ($store, $m, $buyer): array {
    $store->add(array('teacher' => $buyer, 'kind' => EarningStore::PAYOUT, 'net' => -$m(1), 'currency' => 'USD', 'date' => '2026-12-06 00:00:00'));

    return $store->balance($buyer);
})());
$admin->query("DELETE FROM {$p}t_lms_earning WHERE fk_i_teacher_id = {$buyer}");

$totals = $store->monthTotals(array($ana), '2026-11-01 00:00:00', '2026-12-01 00:00:00');
pin('November totals for one teacher: sale, refund and payout', array(array('payout', 1, 0, -$m(3)), array('refund', 1, -$m(36), -$m(25.2)), array('sale', 1, $m(36), $m(25.2))), array_map(static fn (array $r): array => array($r['kind'], $r['count'], $r['gross'], $r['net']), $totals));
pin('the end of the month is not in it', 0, count($store->monthTotals(array($ana), '2026-12-03 10:00:01', '2026-12-04 00:00:00')));
$batch = $store->monthTotals(array($ana, $ben), '2026-12-01 00:00:00', '2027-01-01 00:00:00');
pin('December for two teachers in one query: ana sale and payout, ben in two currencies', array(array($ana, 'USD', 'payout'), array($ana, 'USD', 'sale'), array($ben, 'EUR', 'sale'), array($ben, 'USD', 'sale')), array_map(static fn (array $r): array => array($r['teacher'], $r['currency'], $r['kind']), $batch));
$admin->query("INSERT INTO {$p}t_lms_earning (fk_i_teacher_id, s_kind, i_net, s_currency, dt_date) VALUES ({$ana}, 'stray', 5000000, 'USD', '2026-12-04 00:00:00')");
$stray = static fn (array $rows): int => count(array_filter($rows, static fn (array $r): bool => $r['kind'] === 'stray'));
pin('a row of an unknown kind is in no total, list or course table', array(0, 0, 0, 0), array(
    $stray($store->monthTotals(array($ana), '2026-12-01 00:00:00', '2027-01-01 00:00:00')),
    $stray($store->monthRows($ana, '2026-12-01 00:00:00', '2027-01-01 00:00:00', 50, 0)),
    $stray($store->monthByItem($ana, '2026-12-01 00:00:00', '2027-01-01 00:00:00')),
    $stray($store->payouts($ana, 20)),
));
$admin->query("DELETE FROM {$p}t_lms_earning WHERE s_kind = 'stray'");
pin('by course for ana\'s November', array(array($sheets, 'refund', -$m(25.2)), array($sheets, 'sale', $m(25.2))), array_map(static fn (array $r): array => array($r['item'], $r['kind'], $r['net']), $store->monthByItem($ana, '2026-11-01 00:00:00', '2026-12-01 00:00:00')));
$list = $store->monthRows($ana, '2026-11-01 00:00:00', '2026-12-01 00:00:00', 50, 0);
pin('the month list is sales and refunds, newest first', array('refund', 'sale'), array_column($list, 'kind'));
pin('and pages', array(array('refund'), array('sale'), array()), array(array_column($store->monthRows($ana, '2026-11-01 00:00:00', '2026-12-01 00:00:00', 1, 0), 'kind'), array_column($store->monthRows($ana, '2026-11-01 00:00:00', '2026-12-01 00:00:00', 1, 1), 'kind'), array_column($store->monthRows($ana, '2026-11-01 00:00:00', '2026-12-01 00:00:00', 1, 2), 'kind')));
pin('payouts, newest first', array('2026-12-02 00:00:00', '2026-11-25 00:00:00'), array_column($store->payouts($ana), 'date'));
pin('only ana\'s payouts', 2, count($store->payouts($ana, 20)));
pin('teachers with rows', array($ana, $ben), $store->teachers());
pin('and after one of them', array($ben), $store->teachers($ana));
pin('whether a user has rows', array(true, false), array($store->hasRows($ana), $store->hasRows($buyer)));
$mine = $store->ofTeacher($ben);
pin('everything of one teacher, oldest first, none of another', array(array(2, 'sale'), array($ben)), array(array(count($mine), $mine[0]['kind']), array_values(array_unique(array_column($mine, 'teacher')))));
pin('a row reads back whole', array($ana, 'sale', $order->getId(), $lines[$sheets], $sheets, $m(36), 7000, 'USD', '2026-11-10 12:00:00', null), (function () use ($store, $lines, $sheets, $ana, $order): array {
    $r = $store->salesOfLines(array($lines[$sheets]))[$lines[$sheets]];

    return array($r['teacher'], $r['kind'], $r['order'], $r['line'], $r['item'], $r['gross'], $r['rate'], $r['currency'], $r['date'], $r['note']);
})());

harness_section('removing');
$payId = $store->payouts($ana)[0]['id'];
$saleId = $store->salesOfLines(array($lines[$sheets]))[$lines[$sheets]]['id'];
pin('a sale row is never removed', array(false, 1), array($store->removePayout($saleId), (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_earning WHERE pk_i_id = {$saleId}")));
pin('a payout is', array(true, null), array($store->removePayout($payId), $store->find($payId)));
pin('and the balance goes back up', true, $store->balance($ana)['USD'] === $m(36 * .7) - $m(25.2) + $m(27 * .7) - $m(3));

harness_section('uninstall');
$kept = (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_earning");
Plugin::uninstall();
pin('uninstall keeps the table and its rows, an accounting record', array(1, $kept), array($table(), (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_earning")));
Plugin::install();
pin('installing again keeps them too', array(1, $kept), array($table(), (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_earning")));

exit(harness_result());
