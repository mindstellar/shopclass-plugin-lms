<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The share rules with core's real line tax: discount split, included tax, rounding per row and in 0-decimal currencies.
 * Needs a core checkout (SHOPCLASS_CORE, or ../shopclass) for OrderLineStore and LineTax.
 */

require __DIR__ . '/lib/bootstrap.php';

$lmsCore = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (!is_file(core_class_file($lmsCore, 'billing/LineTax.php'))) {
    echo "SKIP  no core checkout with line tax\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
spl_autoload_register(static function (string $class) use ($lmsCore): void {
    if (strncmp($class, 'mindstellar\\', 12) !== 0 || strncmp($class, 'mindstellar\\lms\\', 16) === 0) {
        return;
    }
    $path = core_class_file($lmsCore, str_replace('\\', '/', substr($class, 12)) . '.php');
    if (is_file($path)) {
        require $path;
    }
});

use mindstellar\billing\LineTax;
use mindstellar\lms\Earnings\Share;

$m    = static fn (float $v): int => (int) round($v * 1000000);
$id   = 0;
$item = static function (float $amount, ?LineTax $tax = null) use (&$id, $m): array {
    return array('id' => ++$id, 'kind' => 'item', 'item_id' => 100 + $id, 'qty' => 1, 'amount' => $m($amount), 'meta' => $tax === null ? array() : array('tax' => $tax->toArray()));
};
$discount = static fn (float $amount): array => array('id' => 900, 'kind' => 'discount', 'qty' => 1, 'amount' => -$m($amount), 'meta' => array());
$taxLine  = static fn (float $amount): array => array('id' => 901, 'kind' => 'tax', 'qty' => 1, 'amount' => $m($amount), 'meta' => array());
$grosses  = static fn (array $lines, int $decimals): array => array_map(
    static fn (array $l): int => Share::gross($lines, $l['id'], $decimals),
    array_values(array_filter($lines, static fn (array $l): bool => $l['kind'] === 'item'))
);

harness_section('the discount is split by line amount');
$lines = array($item(40), $item(30), $item(20), $discount(9), $taxLine(2));
pin('40, 30 and 20 with 9 off: 4, 3 and 2 come off', array($m(36), $m(27), $m(18)), $grosses($lines, 2));
pin('a tax line on top changes nothing', $m(36), Share::gross($lines, $lines[0]['id'], 2));
pin('a line not in the order is 0', 0, Share::gross($lines, 12345, 2));

harness_section('rounding per row, the last line takes the rest');
$lines = array($item(10), $item(10), $item(10), $discount(10));
$rows  = $grosses($lines, 2);
pin('10 off three lines of 10: 3.33, 3.33 and 3.34 off', array($m(6.67), $m(6.67), $m(6.66)), $rows);
pin('the rows add up to what was paid', $m(20), array_sum($rows));
$nets = array_map(static fn (int $g): int => Share::net($g, 7000, 2), $rows);
pin('70 % of each row, rounded on its own', array($m(4.67), $m(4.67), $m(4.66)), $nets);
pin('the shares add up to 14.00', $m(14), array_sum($nets));
pin('half a cent rounds up', $m(0.04), Share::net($m(0.05), 7000, 2));
pin('just under half rounds down', $m(0.03), Share::net($m(0.049), 7000, 2));

harness_section('tax in the price comes off, tax on top does not');
$lines = array($item(50, new LineTax(true, $m(41.67), array(array('tax' => 'vat', 'label' => 'VAT', 'bp' => 2000, 'amount' => $m(8.33))))));
pin('50 with 8.33 VAT inside: 41.67', $m(41.67), Share::gross($lines, $lines[0]['id'], 2));
pin('70 % of 41.67 is 29.17', $m(29.17), Share::net($m(41.67), 7000, 2));
$lines = array($item(50, new LineTax(false, $m(50), array(array('tax' => 'vat', 'label' => 'VAT', 'bp' => 2000, 'amount' => $m(10))))), $taxLine(10));
pin('tax added on top is not in the line amount', $m(50), Share::gross($lines, $lines[0]['id'], 2));

harness_section('a currency with no decimals');
$lines = array($item(1000), $item(999), $discount(100));
pin('JPY 1000 and 999 with 100 off: 50 and 50 off', array($m(950), $m(949)), $grosses($lines, 0));
pin('70 %: 665 and 664', array($m(665), $m(664)), array(Share::net($m(950), 7000, 0), Share::net($m(949), 7000, 0)));
pin('half a yen rounds up', $m(4), Share::net($m(5), 7000, 0));

harness_section('edges');
$lines = array($item(5), $discount(20));
pin('a discount above the line leaves 0, never below', 0, Share::gross($lines, $lines[0]['id'], 2));
$lines = array($item(0));
pin('a free course is 0', array(0, 0), array(Share::gross($lines, $lines[0]['id'], 2), Share::net(0, 7000, 2)));
pin('a rate of 0 gives nothing', 0, Share::net($m(40), 0, 2));
pin('a big amount does not overflow', 6300000000000000, Share::net(9000000000000000, 7000, 2));
$lines = array($item(9000000), $item(9000000), $discount(2000000));
pin('a big discount on big lines splits evenly', array($m(8000000), $m(8000000)), $grosses($lines, 2));

exit(harness_result());
