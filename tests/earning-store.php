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

        /** Thrown by the next execute(), then cleared. */
        public static ?\Throwable $fail = null;

        public static function execute(string $sql, array $params = array()): int
        {
            self::$calls[] = array($sql, $params);
            if (self::$fail !== null) {
                $e          = self::$fail;
                self::$fail = null;
                throw $e;
            }

            return 1;
        }
    }
}

namespace mindstellar\database {
    class DbException extends \RuntimeException
    {
    }
}

namespace {
require __DIR__ . '/lib/bootstrap.php';

define('DB_TABLE_PREFIX', 'oc_');

use mindstellar\database\Db;
use mindstellar\lms\Earnings\EarningStore;

$store = new EarningStore();
$reset = static function (array ...$answers): void {
    Db::$calls   = array();
    Db::$answers = $answers;
};

harness_section('rows read back typed');
$reset(array(array('pk_i_id' => '7', 'fk_i_teacher_id' => '3', 's_kind' => 'sale', 'fk_i_order_id' => '9', 'fk_i_line_id' => '21', 'fk_i_item_id' => '5', 'i_gross' => '36000000', 'i_rate' => '7000', 'i_net' => '25200000', 's_currency' => 'USD', 'dt_date' => '2026-11-10 12:00:00', 's_note' => null)));
pin('a stored row', array('id' => 7, 'teacher' => 3, 'kind' => 'sale', 'order' => 9, 'line' => 21, 'item' => 5, 'gross' => 36000000, 'rate' => 7000, 'net' => 25200000, 'currency' => 'USD', 'date' => '2026-11-10 12:00:00', 'note' => null), $store->find(7));
$reset(array(array('pk_i_id' => '8', 'fk_i_teacher_id' => '3', 's_kind' => 'payout', 'fk_i_order_id' => null, 'fk_i_line_id' => null, 'fk_i_item_id' => null, 'i_gross' => '0', 'i_rate' => '0', 'i_net' => '-5000000', 's_currency' => 'USD', 'dt_date' => '2026-11-25 00:00:00', 's_note' => 'Ref')));
$payout = $store->payouts(3)[0];
pin('a payout has no order, line or course', array(null, null, null, -5000000, 'Ref'), array($payout['order'], $payout['line'], $payout['item'], $payout['net'], $payout['note']));
$reset(array(array('pk_i_id' => '7', 'fk_i_teacher_id' => '3', 's_kind' => 'sale', 'fk_i_order_id' => '9', 'fk_i_line_id' => '21', 'fk_i_item_id' => '5', 'i_gross' => '1', 'i_rate' => '1', 'i_net' => '1', 's_currency' => 'USD', 'dt_date' => 'd', 's_note' => null)));
pin('sale rows of lines are keyed by line', array(21), array_keys($store->salesOfLines(array(21))));

harness_section('balances');
$reset(array(array('t' => '3', 'c' => 'USD', 'n' => '25200000'), array('t' => '3', 'c' => 'EUR', 'n' => '-1000000'), array('t' => '4', 'c' => 'USD', 'n' => '5')));
pin('per teacher and currency, below zero kept', array(3 => array('USD' => 25200000, 'EUR' => -1000000), 4 => array('USD' => 5)), $store->balances(array(3, 4)));
$reset();
$store->balances(array(3, '3', 4));
pin('a teacher asked for twice is bound once', array(3, 4), Db::$calls[0][1]);
$reset();
pin('no teachers, no query', array(array(), 0), array($store->balances(array()), count(Db::$calls)));
$reset();
pin('no lines, no query', array(array(), 0), array($store->salesOfLines(array()), count(Db::$calls)));
$reset();
$store->monthTotals(array(), 'a', 'b');
pin('no teachers in a month, no query', 0, count(Db::$calls));

harness_section('what a query binds');
$reset();
$store->monthTotals(array(3), '2026-11-01 00:00:00', '2026-12-01 00:00:00');
pin('a month names the kinds and the range', array(3, 'sale', 'refund', 'payout', '2026-11-01 00:00:00', '2026-12-01 00:00:00'), Db::$calls[0][1]);
$reset();
$store->monthRows(3, 'a', 'b', 0, -5);
pin('a page never asks for fewer than one row or a negative start', true, str_contains(Db::$calls[0][0], 'LIMIT 1 OFFSET 0'));
$reset();
$store->add(array('teacher' => 3, 'kind' => 'payout', 'net' => -1, 'currency' => 'USD', 'date' => '2026-11-25 00:00:00', 'note' => str_repeat('é', 300)));
pin('a payout\'s order, line and course are null and the note is cut to 190 characters', array(null, null, null, 190), array(Db::$calls[0][1][2], Db::$calls[0][1][3], Db::$calls[0][1][4], mb_strlen(Db::$calls[0][1][10], 'UTF-8')));

harness_section('a row the table would cut is refused');
$good = array('teacher' => 3, 'kind' => 'sale', 'order' => 9, 'line' => 21, 'item' => 5, 'gross' => 100, 'rate' => 7000, 'net' => 70, 'currency' => 'USD', 'date' => '2026-11-10 12:00:00');
foreach (array(
    'a four-letter currency'    => array('currency' => 'USDX'),
    'a lower-case currency'     => array('currency' => 'usd'),
    'an unknown kind'           => array('kind' => 'bonus'),
    'a rate above 100 %'        => array('rate' => 10001),
    'a negative rate'           => array('rate' => -1),
    'a teacher id of 0'         => array('teacher' => 0),
    'an id past INT UNSIGNED'   => array('order' => 4294967296),
    'a date that is not one'    => array('date' => '2026-13-40 99:00:00'),
    'a date in another shape'   => array('date' => '10/11/2026'),
    'an amount that is a float' => array('net' => 70.5),
) as $what => $bad) {
    $reset();
    $threw = false;
    try {
        $store->add($bad + $good);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    pin($what . ' throws and sends nothing', array(true, 0), array($threw, count(Db::$calls)));
}
$reset();
pin('a good row is sent as a plain INSERT', array(true, true), array($store->add($good), str_starts_with(Db::$calls[0][0], 'INSERT INTO ')));
$reset();
Db::$fail = new mindstellar\database\DbException('dup', 1062);
pin('a duplicate line is no row, not an error', false, $store->add($good));
$reset();
Db::$fail = new mindstellar\database\DbException('gone', 1146);
$threw = false;
try {
    $store->add($good);
} catch (mindstellar\database\DbException) {
    $threw = true;
}
pin('any other database error is thrown', true, $threw);

$reset();
$store->removePayout(4);
pin('removing names the payout kind, so a sale id removes nothing', array(4, 'payout'), Db::$calls[0][1]);

exit(harness_result());
}
