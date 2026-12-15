<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** EarningStore with a recording stand-in for the database: what it asks for and how it reads answers. */

namespace mindstellar\database {
    final class Db
    {
        /** @var list<array{0:string,1:array<int,mixed>}> */
        public static array $calls = array();

        /** @var list<array<int,array<string,mixed>>> */
        public static array $answers = array();

        public static function select(string $sql, array $params = array()): array
        {
            self::$calls[] = array($sql, $params);

            return array_shift(self::$answers) ?? array();
        }

        public static function selectOne(string $sql, array $params = array()): ?array
        {
            return self::select($sql, $params)[0] ?? null;
        }

        public static function execute(string $sql, array $params = array()): int
        {
            self::$calls[] = array($sql, $params);

            return 1;
        }
    }
}

namespace {
require __DIR__ . '/lib/bootstrap.php';

define('DB_TABLE_PREFIX', 'oc_');

use mindstellar\database\Db;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Report;

$now     = (int) strtotime('2026-12-14 10:00:00');
$titleReads = 0;
$lineReads  = 0;
$report  = new Report(
    new EarningStore(),
    static function (array $ids) use (&$titleReads): array {
        $titleReads++;

        return array_intersect_key(array(5 => 'Spanish A1', 6 => 'Spanish A2'), array_flip($ids));
    },
    static function (array $ids) use (&$lineReads): array {
        $lineReads++;

        return array(31 => 'Old course title');
    },
    static fn (): int => $now
);
$reset = static function (array ...$answers): void {
    Db::$calls   = array();
    Db::$answers = $answers;
};
$item = static fn (int $i, string $c, string $k, int $n, int $g, int $v): array => array('i' => (string) $i, 'c' => $c, 'k' => $k, 'n' => (string) $n, 'g' => (string) $g, 'v' => (string) $v);
$row  = static fn (int $id, string $kind, int $item, int $line, int $gross, int $net, string $cur = 'EUR', string $date = '2026-12-12 09:00:00'): array => array(
    'pk_i_id' => (string) $id, 'fk_i_teacher_id' => '3', 's_kind' => $kind, 'fk_i_order_id' => '900', 'fk_i_line_id' => (string) $line, 'fk_i_item_id' => (string) $item,
    'i_gross' => (string) $gross, 'i_rate' => '7000', 'i_net' => (string) $net, 's_currency' => $cur, 'dt_date' => $date, 's_note' => null,
);

harness_section('the month');
pin('the picker: this month and 12 back', array('2026-12', '2026-11', '2025-12'), array($report->months()[0], $report->months()[1], $report->months()[12]));
pin('13 months', 13, count($report->months()));
pin('a month of the picker is kept', '2026-03', $report->pick('2026-03'));
foreach (array('../x', '2099-01', '2026-13', '2026-3', '', '2026-12-01', "2026-11\n", '2025-11') as $bad) {
    pin('"' . addcslashes($bad, "\n") . '" falls back to the current month', '2026-12', $report->pick($bad));
}
pin('a month spans to the first of the next', array('2026-11-01 00:00:00', '2026-12-01 00:00:00'), Report::span('2026-11'));
pin('December ends in January', array('2026-12-01 00:00:00', '2027-01-01 00:00:00'), Report::span('2026-12'));

harness_section('by course and totals');
$reset(
    array($item(5, 'EUR', 'sale', 2, 78000000, 54600000), $item(6, 'EUR', 'sale', 1, 45000000, 31500000), $item(6, 'EUR', 'refund', 1, -45000000, -31500000), $item(5, 'USD', 'sale', 1, 34000000, 23800000)),
    array($row(4, 'refund', 6, 22, -45000000, -31500000), $row(3, 'sale', 5, 21, 34000000, 23800000, 'USD'), $row(2, 'sale', 5, 20, 39000000, 27300000), $row(1, 'sale', 5, 19, 39000000, 27300000))
);
$m = $report->month(3, '2026-12');
pin('Spanish A1 sells 3, in both currencies', array('Spanish A1', 3, 0, array('EUR' => array('gross' => 78000000, 'net' => 54600000), 'USD' => array('gross' => 34000000, 'net' => 23800000))), array($m['courses'][0]['title'], $m['courses'][0]['sales'], $m['courses'][0]['refunds'], $m['courses'][0]['money']));
pin('Spanish A2 sold 1 and refunded 1: net zero', array(1, 1, array('EUR' => array('gross' => 0, 'net' => 0))), array($m['courses'][1]['sales'], $m['courses'][1]['refunds'], $m['courses'][1]['money']));
pin('totals per currency, refunds as minus', array('EUR' => array('sales' => 3, 'refunds' => 1, 'gross' => 78000000, 'net' => 54600000), 'USD' => array('sales' => 1, 'refunds' => 0, 'gross' => 34000000, 'net' => 23800000)), $m['totals']);
pin('the list holds sales and refunds, newest first, a refund as minus', array('refund', -31500000, 'EUR'), array($m['rows'][0]['kind'], $m['rows'][0]['net'], $m['rows'][0]['currency']));
pin('the course name is on the row', 'Spanish A2', $m['rows'][0]['title']);
pin('5 sales and refunds are 5 in total', array(5, 1, 1), array($m['total'], $m['page'], $m['pages']));
pin('two reads of rows and one of titles', array(2, 1, 0), array(count(Db::$calls), $titleReads, $lineReads));
check('the month reads are bound to the teacher and the kinds', Db::$calls[0][1][0] === 3 && Db::$calls[1][1][0] === 3 && in_array('sale', Db::$calls[0][1], true), json_encode(Db::$calls));

harness_section('the query count does not grow with the rows');
$many = array();
for ($i = 1; $i <= 50; $i++) {
    $many[] = $row($i, 'sale', 5, $i, 39000000, 27300000);
}
$reset(array($item(5, 'EUR', 'sale', 300, 300 * 39000000, 300 * 27300000)), $many);
$report->month(3, '2026-12');
$big = count(Db::$calls);
$reset(array($item(5, 'EUR', 'sale', 3, 3 * 39000000, 3 * 27300000)), array_slice($many, 0, 3));
$report->month(3, '2026-12');
pin('3 rows and 300 rows cost the same', $big, count(Db::$calls));

harness_section('paging');
$reset(array($item(5, 'EUR', 'sale', 51, 51 * 39000000, 51 * 27300000)), array($row(1, 'sale', 5, 1, 1, 1)));
$m = $report->month(3, '2026-12', 2);
pin('51 rows are 2 pages and page 2 is asked at offset 50', array(51, 2, 2, 50), array($m['total'], $m['page'], $m['pages'], (int) preg_replace('/.*OFFSET (\d+).*/s', '$1', Db::$calls[1][0])));
$reset(array($item(5, 'EUR', 'sale', 51, 1, 1)), array());
$m = $report->month(3, '2026-12', 99);
pin('a page past the end is the last page', 2, $m['page']);
$reset(array($item(5, 'EUR', 'sale', 51, 1, 1)), array());
$m = $report->month(3, '2026-12', -4);
pin('a page below 1 is the first', 1, $m['page']);
$reset(array(), array());
$m = $report->month(3, '2026-12');
pin('a month with nothing: no list query', array(0, array(), array(), 1), array($m['total'], $m['courses'], $m['rows'], count(Db::$calls)));

harness_section('a course that is gone');
$reset(array($item(77, 'EUR', 'sale', 1, 1, 1)), array($row(9, 'sale', 77, 31, 1, 1)));
$lineReads = 0;
$m = $report->month(3, '2026-12');
pin('the row takes the title the order line kept, in one more read', array('Old course title', 1), array($m['rows'][0]['title'], $lineReads));

harness_section('payouts and balances');
$payout = array('pk_i_id' => '8', 'fk_i_teacher_id' => '3', 's_kind' => 'payout', 'fk_i_order_id' => null, 'fk_i_line_id' => null, 'fk_i_item_id' => null, 'i_gross' => '0', 'i_rate' => '0', 'i_net' => '-388500000', 's_currency' => 'EUR', 'dt_date' => '2026-12-03 00:00:00', 's_note' => 'FH-04');
$reset(array($payout));
$paid = $report->payouts(3)[0];
pin('a payout reads as a positive amount with its reference', array(388500000, 'EUR', 'FH-04', '2026-12-03 00:00:00'), array($paid['amount'], $paid['currency'], $paid['note'], $paid['date']));
$reset();
$report->payouts(3, 3);
pin('page 3 of payouts starts at 40', 40, (int) preg_replace('/.*OFFSET (\d+).*/s', '$1', Db::$calls[0][0]));
$reset(array(array('t' => '3', 'c' => 'EUR', 'n' => '-4200000')));
pin('a balance can be below zero', array(3 => array('EUR' => -4200000)), $report->balances(array(3)));
$reset(array(array('t' => '3', 'c' => 'EUR', 'k' => 'sale', 'n' => '2', 'g' => '1', 'v' => '54600000'), array('t' => '3', 'c' => 'EUR', 'k' => 'refund', 'n' => '1', 'g' => '1', 'v' => '-31500000'), array('t' => '3', 'c' => 'EUR', 'k' => 'payout', 'n' => '1', 'g' => '0', 'v' => '-388500000')));
pin('the month the teacher earned leaves payouts out', array(3 => array('EUR' => 23100000)), $report->monthTotals(array(3), '2026-12'));
$reset();
pin('a month that is not the picker\'s is the current one', '2026-12-01 00:00:00', (function () use ($report, $reset): string { $reset(); $report->monthTotals(array(3), '2099-01'); return Db::$calls[0][1][count(Db::$calls[0][1]) - 2]; })());

exit(harness_result());
}
