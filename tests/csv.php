<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The month's CSV: columns, amounts by currency, the formula guard, and reads per round of teachers. */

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
$lmsCore = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
$money   = core_class_file($lmsCore, 'currency/Money.php');
if (!is_file($money)) {
    echo "SKIP  no core checkout with currency/Money.php\n";
    exit(0);
}
require $money;

use mindstellar\database\Db;
use mindstellar\lms\Earnings\Csv;
use mindstellar\lms\Earnings\EarningStore;

$csv = new Csv(
    new EarningStore(),
    static fn (array $ids): array => array_intersect_key(array(3 => 'Ana López', 4 => '=cmd|calc'), array_flip($ids)),
    static fn (array $ids): array => array_intersect_key(array(5 => '=HYPERLINK("http://x","Spanish")', 6 => 'Chess'), array_flip($ids)),
    static fn (array $ids): array => array_intersect_key(array(31 => 'Old title'), array_flip($ids)),
    static fn (string $c): int => $c === 'JPY' ? 0 : 2
);
$row = static fn (int $id, int $t, string $kind, ?int $order, ?int $line, ?int $item, int $gross, int $rate, int $net, string $cur, string $date, ?string $note = null): array => array(
    'pk_i_id' => (string) $id, 'fk_i_teacher_id' => (string) $t, 's_kind' => $kind, 'fk_i_order_id' => $order === null ? null : (string) $order,
    'fk_i_line_id' => $line === null ? null : (string) $line, 'fk_i_item_id' => $item === null ? null : (string) $item,
    'i_gross' => (string) $gross, 'i_rate' => (string) $rate, 'i_net' => (string) $net, 's_currency' => $cur, 'dt_date' => $date, 's_note' => $note,
);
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
$reset = static function (array ...$answers): void {
    Db::$calls   = array();
    Db::$answers = $answers;
};

harness_section('columns and amounts');
$reset(
    array(array('t' => '3'), array('t' => '4')),
    array(
        $row(1, 3, 'sale', 900, 21, 6, 36000000, 7000, 25200000, 'EUR', '2026-12-02 10:00:00'),
        $row(2, 3, 'refund', 900, 21, 6, -36000000, 7000, -25200000, 'EUR', '2026-12-05 08:00:00'),
        $row(3, 3, 'payout', null, null, null, 0, 0, -1000000, 'EUR', '2026-12-09 00:00:00', 'FH-04'),
        $row(4, 4, 'sale', 901, 22, 6, 1000000000, 6500, 650000000, 'JPY', '2026-12-03 00:00:00'),
    )
);
$out = $parse($csv->csv('2026-12'));
pin('the header', Csv::HEADER, $out[0]);
pin('a sale: date, teacher, course, paid, rate, share', array('2026-12-02', '3', 'Ana López', 'sale', '900', '6', 'Chess', '36.00', '70', '25.20', 'EUR', ''), $out[1]);
pin('a refund is minus', array('-36.00', '-25.20'), array($out[2][7], $out[2][9]));
pin('a payout has no order, course, paid or rate, and keeps its reference', array('payout', '', '', '', '', '', '-1.00', 'FH-04'), array($out[3][3], $out[3][4], $out[3][5], $out[3][6], $out[3][7], $out[3][8], $out[3][9], $out[3][11]));
pin('JPY has no decimals and a rate of 65 %', array('1000', '65', '650', 'JPY'), array($out[4][7], $out[4][8], $out[4][9], $out[4][10]));
pin('the month is asked by its first and the next first day', array('2026-12-01 00:00:00', '2027-01-01 00:00:00'), array_slice(Db::$calls[1][1], -2));
check('the rows are asked by teacher and kind, in the index\'s order', str_contains(Db::$calls[1][0], 's_kind IN') && str_contains(Db::$calls[1][0], 'fk_i_teacher_id IN'), Db::$calls[1][0]);

harness_section('the formula guard');
$reset(array(array('t' => '4')), array($row(5, 4, 'sale', 902, 23, 5, 1000000, 7000, 700000, 'EUR', '2026-12-04 00:00:00'), $row(6, 4, 'payout', null, null, null, 0, 0, -1000000, 'EUR', '2026-12-04 00:00:00', '@cmd')));
$out = $parse($csv->csv('2026-12'));
pin('a teacher name and a course title that start with = are quoted', array("'=cmd|calc", "'=HYPERLINK(\"http://x\",\"Spanish\")"), array($out[1][2], $out[1][6]));
pin('a reference that starts with @ is quoted', "'@cmd", $out[2][11]);
pin('a minus amount is left a number', '-1.00', $out[2][9]);

harness_section('a course that is gone');
$reset(array(array('t' => '3')), array($row(7, 3, 'sale', 903, 31, 99, 1000000, 7000, 700000, 'EUR', '2026-12-04 00:00:00')));
pin('the row takes the title the order line kept', 'Old title', $parse($csv->csv('2026-12'))[1][6]);

harness_section('nothing to export');
$reset(array());
pin('a month with no rows is the header only', array(Csv::HEADER), $parse($csv->csv('2026-11')));
$reset();
pin('a bad month is the header only and reads nothing', array(array(Csv::HEADER), 0), array($parse($csv->csv('../x')), count(Db::$calls)));
pin('so is month 13', array(Csv::HEADER), $parse($csv->csv('2026-13')));

harness_section('reads grow by round, not by row');
$teachers = static function (int $from, int $n): array {
    $list = array();
    for ($i = 0; $i < $n; $i++) {
        $list[] = array('t' => (string) ($from + $i));
    }

    return $list;
};
$many = array();
for ($i = 1; $i <= 1200; $i++) {
    $many[] = $row($i, 3, 'sale', 900 + $i, 1000 + $i, 6, 1000000, 7000, 700000, 'EUR', '2026-12-02 10:00:00');
}
$reset($teachers(1, 3), $many);
$out = $parse($csv->csv('2026-12'));
pin('1200 rows are all there', 1201, count($out));
$few = count(Db::$calls);
$reset($teachers(1, 3), array($row(1, 3, 'sale', 900, 1001, 6, 1000000, 7000, 700000, 'EUR', '2026-12-02 10:00:00')));
$csv->csv('2026-12');
pin('1200 rows cost what 1 row costs', $few, count(Db::$calls));
$reset($teachers(1, 500), array(), $teachers(501, 120), array());
$csv->csv('2026-12');
pin('620 teachers are two rounds: two teacher reads, two row reads', 4, count(Db::$calls));
pin('the second round starts after the 500th teacher', 500, Db::$calls[2][1][0]);

exit(harness_result());
}
