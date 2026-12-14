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

use mindstellar\currency\Money;
use mindstellar\database\Db;
use mindstellar\listing\ListingStore;
use mindstellar\user\UserStore;

/**
 * One month of earnings rows, all teachers, as CSV for the site's books. It holds no buyer data.
 */
final class Csv
{
    /** Teachers read per round; each round is a fixed number of queries. */
    public const CHUNK = 500;

    public const HEADER = array('date', 'teacher_id', 'teacher', 'kind', 'order_id', 'course_id', 'course', 'amount', 'rate_percent', 'share', 'currency', 'reference');

    /**
     * @param \Closure(int[]):array<int,string> $names      teacher names by user id
     * @param \Closure(int[]):array<int,string> $titles     course titles by product id
     * @param \Closure(int[]):array<int,string> $lineTitles order line titles by line id, for a course that is gone
     * @param \Closure(string):int              $decimals   decimals of a currency
     */
    public function __construct(
        private EarningStore $store,
        private \Closure $names,
        private \Closure $titles,
        private \Closure $lineTitles,
        private \Closure $decimals
    ) {
    }

    public static function real(): self
    {
        return new self(
            new EarningStore(),
            static fn (array $ids): array => UserStore::displayNames($ids),
            static fn (array $ids): array => ListingStore::titles($ids),
            static function (array $ids): array {
                $out = array();
                foreach (Db::select(
                    'SELECT pk_i_id, s_title FROM ' . DB_TABLE_PREFIX . 't_billing_order_line WHERE pk_i_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
                    $ids
                ) as $row) {
                    $out[(int) $row['pk_i_id']] = (string) $row['s_title'];
                }

                return $out;
            },
            static fn (string $currency): int => Money::decimals($currency)
        );
    }

    /**
     * Every row dated in the month (YYYY-MM), by teacher then date. A month that is not one gives the header only.
     */
    public function csv(string $ym): string
    {
        $out = fopen('php://temp', 'w+');
        fputcsv($out, self::HEADER, ',', '"', '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) === 1) {
            [$from, $to] = Report::span($ym);
            $after       = 0;
            do {
                $teachers = $this->store->teachers($after, self::CHUNK);
                if ($teachers === array()) {
                    break;
                }
                $after = max($teachers);
                $this->write($out, $teachers, $from, $to);
            } while (count($teachers) === self::CHUNK);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * @param resource $out
     * @param int[]    $teachers
     */
    private function write($out, array $teachers, string $from, string $to): void
    {
        $rows = Db::select(
            'SELECT * FROM ' . EarningStore::table() . ' WHERE fk_i_teacher_id IN (' . implode(', ', array_fill(0, count($teachers), '?')) . ')'
            . ' AND s_kind IN (?, ?, ?) AND dt_date >= ? AND dt_date < ? ORDER BY fk_i_teacher_id, dt_date, pk_i_id',
            array_merge($teachers, EarningStore::KINDS, array($from, $to))
        );
        if ($rows === array()) {
            return;
        }
        $names  = ($this->names)(array_values(array_unique(array_map(static fn (array $r): int => (int) $r['fk_i_teacher_id'], $rows))));
        $items  = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) $r['fk_i_item_id'], $rows))));
        $titles = $items === array() ? array() : ($this->titles)($items);
        $lines  = array();
        foreach ($rows as $r) {
            if ($r['fk_i_line_id'] !== null && !isset($titles[(int) $r['fk_i_item_id']])) {
                $lines[] = (int) $r['fk_i_line_id'];
            }
        }
        $lineTitles = $lines === array() ? array() : ($this->lineTitles)(array_values(array_unique($lines)));
        foreach ($rows as $r) {
            fputcsv($out, $this->line($r, $names, $titles, $lineTitles), ',', '"', '');
        }
    }

    /**
     * @param array<string,mixed>                $r
     * @param array<int,string>                  $names
     * @param array<int,string>                  $titles
     * @param array<int,string>                  $lineTitles
     *
     * @return list<string>
     */
    private function line(array $r, array $names, array $titles, array $lineTitles): array
    {
        $teacher  = (int) $r['fk_i_teacher_id'];
        $item     = (int) $r['fk_i_item_id'];
        $currency = (string) $r['s_currency'];
        $decimals = ($this->decimals)($currency);
        $payout   = $r['s_kind'] === EarningStore::PAYOUT;
        $title    = $payout ? '' : ($titles[$item] ?? ($lineTitles[(int) $r['fk_i_line_id']] ?? ''));

        return array(
            substr((string) $r['dt_date'], 0, 10),
            (string) $teacher,
            self::safe($names[$teacher] ?? ''),
            (string) $r['s_kind'],
            $r['fk_i_order_id'] === null ? '' : (string) $r['fk_i_order_id'],
            $r['fk_i_item_id'] === null ? '' : (string) $item,
            self::safe($title),
            $payout ? '' : self::amount((int) $r['i_gross'], $decimals),
            $payout ? '' : rtrim(rtrim(number_format((int) $r['i_rate'] / 100, 2, '.', ''), '0'), '.'),
            self::amount((int) $r['i_net'], $decimals),
            $currency,
            self::safe((string) ($r['s_note'] ?? '')),
        );
    }

    /** Micros as a plain amount with the currency's decimals. */
    private static function amount(int $micros, int $decimals): string
    {
        return number_format($micros / 1000000, $decimals, '.', '');
    }

    /** A text cell a spreadsheet would run as a formula gets a leading quote. */
    private static function safe(string $cell): string
    {
        return $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? "'" . $cell : $cell;
    }
}
