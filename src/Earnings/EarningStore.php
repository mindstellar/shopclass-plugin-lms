<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms\Earnings;

use mindstellar\database\Db;

/**
 * The earnings table: one row per sale, refund or payout, in micros. Rows are never edited; only a payout is ever removed.
 */
final class EarningStore
{
    public const TABLE = 't_lms_earning';

    public const SALE = 'sale';

    public const REFUND = 'refund';

    public const PAYOUT = 'payout';

    /** Every kind, named in each teacher query so the (teacher, kind, date) key is used. */
    public const KINDS = array(self::SALE, self::REFUND, self::PAYOUT);

    public static function table(): string
    {
        return DB_TABLE_PREFIX . self::TABLE;
    }

    /** Uninstall: the table and every row in it. */
    public static function drop(): void
    {
        Db::execute('DROP TABLE IF EXISTS ' . self::table());
    }

    /**
     * Write a sale, refund or payout row. A second row of the same kind for the same line is ignored.
     *
     * @param array{teacher:int,kind:string,order?:?int,line?:?int,item?:?int,gross?:int,rate?:int,net:int,currency:string,date:string,note?:?string} $row
     *
     * @return bool true when a row was written
     */
    public function add(array $row): bool
    {
        $note = $row['note'] ?? null;

        return Db::execute(
            'INSERT IGNORE INTO ' . self::table()
            . ' (fk_i_teacher_id, s_kind, fk_i_order_id, fk_i_line_id, fk_i_item_id, i_gross, i_rate, i_net, s_currency, dt_date, s_note)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array(
                $row['teacher'],
                $row['kind'],
                $row['order'] ?? null,
                $row['line'] ?? null,
                $row['item'] ?? null,
                $row['gross'] ?? 0,
                $row['rate'] ?? 0,
                $row['net'],
                $row['currency'],
                $row['date'],
                $note === null ? null : mb_substr($note, 0, 190, 'UTF-8'),
            )
        ) > 0;
    }

    /**
     * The sale rows of an order.
     *
     * @return list<array<string,mixed>>
     */
    public function salesOfOrder(int $orderId): array
    {
        return self::typed(Db::select(
            'SELECT * FROM ' . self::table() . ' WHERE fk_i_order_id = ? AND s_kind = ? ORDER BY pk_i_id',
            array($orderId, self::SALE)
        ));
    }

    /**
     * The sale rows of some order lines, by line id.
     *
     * @param list<int> $lineIds
     *
     * @return array<int,array<string,mixed>>
     */
    public function salesOfLines(array $lineIds): array
    {
        $lineIds = array_values(array_unique(array_map('intval', $lineIds)));
        if ($lineIds === array()) {
            return array();
        }
        $out = array();
        foreach (self::typed(Db::select(
            'SELECT * FROM ' . self::table() . ' WHERE s_kind = ? AND fk_i_line_id IN (' . self::marks($lineIds) . ')',
            array_merge(array(self::SALE), $lineIds)
        )) as $row) {
            $out[$row['line']] = $row;
        }

        return $out;
    }

    /**
     * One teacher's balance per currency: sales minus refunds minus payouts.
     *
     * @return array<string,int> currency => micros
     */
    public function balance(int $teacher): array
    {
        return $this->balances(array($teacher))[$teacher] ?? array();
    }

    /**
     * The balances of several teachers in one query. A teacher with no rows has no entry.
     *
     * @param list<int> $teachers
     *
     * @return array<int,array<string,int>> teacher => currency => micros
     */
    public function balances(array $teachers): array
    {
        $teachers = self::ids($teachers);
        if ($teachers === array()) {
            return array();
        }
        $out = array();
        foreach (Db::select(
            'SELECT fk_i_teacher_id AS t, s_currency AS c, SUM(i_net) AS n FROM ' . self::table()
            . ' WHERE fk_i_teacher_id IN (' . self::marks($teachers) . ') GROUP BY fk_i_teacher_id, s_currency',
            $teachers
        ) as $row) {
            $out[(int) $row['t']][(string) $row['c']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * What the teachers' rows add up to in a month, per teacher, currency and kind.
     *
     * @param list<int> $teachers
     * @param string    $from     first moment of the month, Y-m-d H:i:s
     * @param string    $to       first moment of the next month
     *
     * @return list<array{teacher:int,currency:string,kind:string,count:int,gross:int,net:int}>
     */
    public function monthTotals(array $teachers, string $from, string $to): array
    {
        $teachers = self::ids($teachers);
        if ($teachers === array()) {
            return array();
        }
        $rows = Db::select(
            'SELECT fk_i_teacher_id AS t, s_currency AS c, s_kind AS k, COUNT(*) AS n, SUM(i_gross) AS g, SUM(i_net) AS v FROM ' . self::table()
            . ' WHERE fk_i_teacher_id IN (' . self::marks($teachers) . ') AND s_kind IN (' . self::kindMarks(self::KINDS) . ')'
            . ' AND dt_date >= ? AND dt_date < ? GROUP BY fk_i_teacher_id, s_currency, s_kind ORDER BY fk_i_teacher_id, s_currency, s_kind',
            array_merge($teachers, self::KINDS, array($from, $to))
        );

        return array_map(static fn (array $r): array => array(
            'teacher'  => (int) $r['t'],
            'currency' => (string) $r['c'],
            'kind'     => (string) $r['k'],
            'count'    => (int) $r['n'],
            'gross'    => (int) $r['g'],
            'net'      => (int) $r['v'],
        ), $rows);
    }

    /**
     * One teacher's month grouped by course, per currency and kind. Payouts have no course and are left out.
     *
     * @return list<array{item:int,currency:string,kind:string,count:int,gross:int,net:int}>
     */
    public function monthByItem(int $teacher, string $from, string $to): array
    {
        $rows = Db::select(
            'SELECT fk_i_item_id AS i, s_currency AS c, s_kind AS k, COUNT(*) AS n, SUM(i_gross) AS g, SUM(i_net) AS v FROM ' . self::table()
            . ' WHERE fk_i_teacher_id = ? AND s_kind IN (?, ?) AND dt_date >= ? AND dt_date < ?'
            . ' GROUP BY fk_i_item_id, s_currency, s_kind ORDER BY fk_i_item_id, s_currency, s_kind',
            array($teacher, self::SALE, self::REFUND, $from, $to)
        );

        return array_map(static fn (array $r): array => array(
            'item'     => (int) $r['i'],
            'currency' => (string) $r['c'],
            'kind'     => (string) $r['k'],
            'count'    => (int) $r['n'],
            'gross'    => (int) $r['g'],
            'net'      => (int) $r['v'],
        ), $rows);
    }

    /**
     * One teacher's sales and refunds in a month, newest first.
     *
     * @return list<array<string,mixed>>
     */
    public function monthRows(int $teacher, string $from, string $to, int $limit, int $offset): array
    {
        return self::typed(Db::select(
            'SELECT * FROM ' . self::table()
            . ' WHERE fk_i_teacher_id = ? AND s_kind IN (?, ?) AND dt_date >= ? AND dt_date < ?'
            . ' ORDER BY dt_date DESC, pk_i_id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            array($teacher, self::SALE, self::REFUND, $from, $to)
        ));
    }

    /**
     * One teacher's payouts, newest first.
     *
     * @return list<array<string,mixed>>
     */
    public function payouts(int $teacher, int $limit = 20, int $offset = 0): array
    {
        return self::typed(Db::select(
            'SELECT * FROM ' . self::table() . ' WHERE fk_i_teacher_id = ? AND s_kind = ?'
            . ' ORDER BY dt_date DESC, pk_i_id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            array($teacher, self::PAYOUT)
        ));
    }

    /**
     * Teachers that have rows, in id order, after $after.
     *
     * @return list<int>
     */
    public function teachers(int $after = 0, int $limit = 500): array
    {
        return array_map(static fn (array $r): int => (int) $r['t'], Db::select(
            'SELECT DISTINCT fk_i_teacher_id AS t FROM ' . self::table() . ' WHERE fk_i_teacher_id > ? ORDER BY fk_i_teacher_id LIMIT ' . max(1, $limit),
            array($after)
        ));
    }

    /** Whether the user has any row. */
    public function hasRows(int $teacher): bool
    {
        return Db::selectOne('SELECT 1 AS x FROM ' . self::table() . ' WHERE fk_i_teacher_id = ? AND s_kind IN (?, ?, ?) LIMIT 1', array_merge(array($teacher), self::KINDS)) !== null;
    }

    /**
     * Every row of one teacher, oldest first, for the privacy export.
     *
     * @return list<array<string,mixed>>
     */
    public function ofTeacher(int $teacher): array
    {
        return self::typed(Db::select('SELECT * FROM ' . self::table() . ' WHERE fk_i_teacher_id = ? ORDER BY pk_i_id', array($teacher)));
    }

    /**
     * One row, or null.
     *
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = Db::selectOne('SELECT * FROM ' . self::table() . ' WHERE pk_i_id = ?', array($id));

        return $row === null ? null : self::row($row);
    }

    /** Remove one payout row. A sale or refund row is never removed. @return bool true when a row was removed */
    public function removePayout(int $id): bool
    {
        return Db::execute('DELETE FROM ' . self::table() . ' WHERE pk_i_id = ? AND s_kind = ?', array($id, self::PAYOUT)) > 0;
    }

    /**
     * @param list<array<string,mixed>> $rows
     *
     * @return list<array<string,mixed>>
     */
    private static function typed(array $rows): array
    {
        return array_map(self::row(...), $rows);
    }

    /**
     * @param array<string,mixed> $r
     *
     * @return array<string,mixed>
     */
    private static function row(array $r): array
    {
        return array(
            'id'       => (int) $r['pk_i_id'],
            'teacher'  => (int) $r['fk_i_teacher_id'],
            'kind'     => (string) $r['s_kind'],
            'order'    => $r['fk_i_order_id'] === null ? null : (int) $r['fk_i_order_id'],
            'line'     => $r['fk_i_line_id'] === null ? null : (int) $r['fk_i_line_id'],
            'item'     => $r['fk_i_item_id'] === null ? null : (int) $r['fk_i_item_id'],
            'gross'    => (int) $r['i_gross'],
            'rate'     => (int) $r['i_rate'],
            'net'      => (int) $r['i_net'],
            'currency' => (string) $r['s_currency'],
            'date'     => (string) $r['dt_date'],
            'note'     => $r['s_note'] === null ? null : (string) $r['s_note'],
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** @param list<int> $ids */
    private static function marks(array $ids): string
    {
        return implode(', ', array_fill(0, count($ids), '?'));
    }

    /** @param list<string> $kinds */
    private static function kindMarks(array $kinds): string
    {
        return implode(', ', array_fill(0, count($kinds), '?'));
    }
}
