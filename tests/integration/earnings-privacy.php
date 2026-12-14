<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The month CSV and the privacy export of earnings rows on a real database: titles and names read from core,
 * the formula guard, a fixed number of reads for 1 200 rows, only the user's own rows in the export, and rows that survive erase.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/earnings-privacy.php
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

use mindstellar\lms\Earnings\Csv;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;

$database = 'osc_lms_earnings_privacy_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat = earning_site($admin);
Plugin::reset();

$ana   = seed_user($admin, 'ana', 'ana@example.test');
$ben   = seed_user($admin, 'ben', 'ben@example.test');
$admin->query("UPDATE {$p}t_user SET s_name = 'Ana López' WHERE pk_i_id = {$ana}");
$admin->query("UPDATE {$p}t_user SET s_name = '=cmd|calc' WHERE pk_i_id = {$ben}");
$m       = static fn (float $v): int => (int) round($v * 1000000);
$sheets  = earning_course($admin, $cat, $ana, 'Spreadsheets', 40);
$formula = earning_course($admin, $cat, $ben, '=HYPERLINK("http://evil.test","Win")', 20);
$store   = new EarningStore();
$sale    = static fn (int $teacher, int $item, int $line, int $order, int $gross, int $rate, string $cur, string $date) => $store->add(array(
    'teacher' => $teacher, 'kind' => 'sale', 'order' => $order, 'line' => $line, 'item' => $item, 'gross' => $gross, 'rate' => $rate,
    'net' => intdiv($gross * $rate, 10000), 'currency' => $cur, 'date' => $date,
));
$parse = static function (string $text): array {
    $h = fopen('php://temp', 'w+');
    fwrite($h, $text);
    rewind($h);
    $rows = array();
    while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
        $rows[] = $r;
    }

    return $rows;
};
$csv = Csv::real();

harness_section('a month with no rows');
pin('the header only', array(Csv::HEADER), $parse($csv->csv('2026-11')));

harness_section('columns, names, titles and amounts');
$sale($ana, $sheets, 101, 900, $m(36), 7000, 'USD', '2026-11-04 10:00:00');
$sale($ana, $sheets, 102, 901, $m(10), 5000, 'USD', '2026-12-04 10:00:00');
$store->add(array('teacher' => $ana, 'kind' => 'refund', 'order' => 900, 'line' => 101, 'item' => $sheets, 'gross' => -$m(36), 'rate' => 7000, 'net' => -$m(25.2), 'currency' => 'USD', 'date' => '2026-11-20 09:00:00'));
$store->add(array('teacher' => $ana, 'kind' => 'payout', 'net' => -$m(5), 'currency' => 'USD', 'date' => '2026-11-25 00:00:00', 'note' => '@wire 7'));
$sale($ben, $formula, 103, 902, $m(20), 7000, 'USD', '2026-11-06 12:00:00');
$out = $parse($csv->csv('2026-11'));
pin('one line per row of the month, by teacher then date', 5, count($out));
pin('a sale', array('2026-11-04', (string) $ana, 'Ana López', 'sale', '900', (string) $sheets, 'Spreadsheets', '36.00', '70', '25.20', 'USD', ''), $out[1]);
pin('its refund is minus', array('refund', '-36.00', '-25.20'), array($out[2][3], $out[2][7], $out[2][9]));
pin('a payout has its reference quoted against formulas', array('payout', '', '-5.00', "'@wire 7"), array($out[3][3], $out[3][7], $out[3][9], $out[3][11]));
pin('a teacher name and a course title that start with = are quoted', array("'=cmd|calc", "'=HYPERLINK(\"http://evil.test\",\"Win\")"), array($out[4][2], $out[4][6]));
pin('another month is not in it', 1, count(array_filter($parse($csv->csv('2026-12')), static fn (array $r): bool => $r[3] === 'sale')));
check('no buyer data in the file', !str_contains(implode(',', $out[0]), 'buyer') && !str_contains(implode("\n", array_map(static fn (array $r): string => implode(',', $r), $out)), 'example.test'));

harness_section('a course that is gone');
$gone = seed_user($admin, 'gone', 'gone@example.test');
$sale($gone, 999999, 104, 903, $m(8), 7000, 'USD', '2026-11-07 12:00:00');
pin('a deleted course has no title and does not stop the file', '', $parse($csv->csv('2026-11'))[5][6] ?? 'missing');

harness_section('1 200 rows');
$bulk = seed_user($admin, 'bulk', 'bulk@example.test');
$sale($bulk, $sheets, 4999, 4999, $m(10), 7000, 'USD', '2026-09-10 10:00:00');
$csv->csv('2026-09');
$one  = harness_query_count(static fn () => $csv->csv('2026-09'));
$admin->query('START TRANSACTION');
$values = array();
for ($i = 1; $i <= 1200; $i++) {
    $values[] = "({$bulk}, 'sale', " . (5000 + $i) . ', ' . (7000 + $i) . ", {$sheets}, {$m(10)}, 7000, {$m(7)}, 'USD', '2026-10-" . sprintf('%02d', 1 + $i % 28) . " 10:00:00')";
}
$admin->query("INSERT INTO {$p}t_lms_earning (fk_i_teacher_id, s_kind, fk_i_order_id, fk_i_line_id, fk_i_item_id, i_gross, i_rate, i_net, s_currency, dt_date) VALUES " . implode(', ', $values));
$admin->query('COMMIT');
$text = '';
$many = harness_query_count(static function () use ($csv, &$text): void {
    $text = $csv->csv('2026-10');
});
pin('every row is in the file', 1201, count($parse($text)));
pin('1 200 rows cost the reads of 1 row', $one, $many);

harness_section('the privacy export');
$mine = Privacy::export(array(), $ana)['data'][Privacy::EARNINGS_SECTION] ?? array();
pin('kept as an accounting record', 'kept: accounting record', $mine['retention'] ?? null);
pin('Ana\'s four rows, no one else\'s', array('sale', 'sale', 'refund', 'payout'), array_column($mine['rows'] ?? array(), 'kind'));
pin('a sale in plain amounts, with no order id', array('2026-11-04 10:00:00', false, '36.00', 70, '25.20', 'USD'), array($mine['rows'][0]['date'] ?? null, array_key_exists('order_id', $mine['rows'][0] ?? array()), $mine['rows'][0]['amount'] ?? null, $mine['rows'][0]['rate'] ?? null, $mine['rows'][0]['share'] ?? null, $mine['rows'][0]['currency'] ?? null));
pin('the payout reference is there', '@wire 7', $mine['rows'][3]['reference'] ?? null);
$json = (string) json_encode($mine);
check('nothing of Ben\'s', !str_contains($json, 'evil.test') && !str_contains($json, '902'), $json);
pin('a user with no rows gets no section', false, isset(Privacy::export(array(), $gone + 100)['data'][Privacy::EARNINGS_SECTION]));

harness_section('erase');
$count = static fn (int $user): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_lms_earning WHERE fk_i_teacher_id = {$user}")->fetch_row()[0];
Privacy::erase($ana);
pin('erasing the account keeps the earnings rows', 4, $count($ana));
pin('and the export still holds them', 4, count(Privacy::export(array(), $ana)['data'][Privacy::EARNINGS_SECTION]['rows'] ?? array()));

exit(harness_result());
