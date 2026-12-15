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

use mindstellar\currency\CurrencyService;
use mindstellar\currency\Money;
use mindstellar\lms\Front\PageData;

/**
 * What the earnings rows add up to: balances, one month by course, the sales list and the payouts.
 * Every read is one query for a page of rows, so the cost does not grow with the number of rows.
 */
final class Report
{
    public const PER_PAGE = 50;

    public const PAYOUTS_PER_PAGE = 20;

    /** How many months the picker offers, the current one included. */
    public const MONTHS = 13;

    /**
     * @param \Closure(int[]):array<int,string>      $titles     course titles by product id
     * @param \Closure(int[]):array<int,string>      $lineTitles order line titles by line id, for a course that is gone
     * @param \Closure():int                         $now        the current time
     */
    public function __construct(
        private EarningStore $store,
        private \Closure $titles,
        private \Closure $lineTitles,
        private \Closure $now
    ) {
    }

    public static function real(): self
    {
        return new self(
            new EarningStore(),
            static fn (array $ids): array => \mindstellar\listing\ListingStore::titles($ids),
            EarningStore::lineTitles(...),
            static fn (): int => time()
        );
    }

    /**
     * The month asked for as YYYY-MM, or the current month when it is not one of the picker's months.
     */
    public function pick(string $typed): string
    {
        return in_array($typed, $this->months(), true) ? $typed : $this->months()[0];
    }

    /**
     * The picker's months, the current one first.
     *
     * @return list<string>
     */
    public function months(): array
    {
        $now = ($this->now)();
        $out = array();
        for ($i = 0; $i < self::MONTHS; $i++) {
            $out[] = date('Y-m', (int) mktime(12, 0, 0, (int) date('n', $now) - $i, 15, (int) date('Y', $now)));
        }

        return $out;
    }

    /**
     * The first moment of a picked month and of the next one, in site time.
     *
     * @return array{0:string,1:string}
     */
    public static function span(string $ym): array
    {
        $stamp = (int) mktime(12, 0, 0, (int) substr($ym, 5, 2), 15, (int) substr($ym, 0, 4));

        return array($ym . '-01 00:00:00', date('Y-m', (int) strtotime('+1 month', $stamp)) . '-01 00:00:00');
    }

    /** The month as a name, like "December 2026". */
    public static function monthLabel(string $ym): string
    {
        return PageData::date((int) gmmktime(12, 0, 0, (int) substr($ym, 5, 2), 15, (int) substr($ym, 0, 4)), 'F Y');
    }

    /** An amount for people, like "€412.30" or "−€4.20". */
    public static function money(int $micros, string $currency): string
    {
        return CurrencyService::make()->money($micros, strtoupper($currency), false, true);
    }

    /** An amount as the plain number a form or CSV takes, in the currency's decimals. */
    public static function plain(int $micros, string $currency): string
    {
        return Money::fromMicros($micros, CurrencyService::make()->decimals($currency));
    }

    /**
     * What each teacher is owed per currency: sales minus refunds minus payouts. It can be below zero.
     *
     * @param int[] $teachers
     *
     * @return array<int,array<string,int>> teacher => currency => micros
     */
    public function balances(array $teachers): array
    {
        return $this->store->balances(array_values($teachers));
    }

    /**
     * What each teacher earned in a month per currency: sales minus refunds, payouts left out.
     *
     * @param int[] $teachers
     *
     * @return array<int,array<string,int>> teacher => currency => micros
     */
    public function monthTotals(array $teachers, string $ym): array
    {
        [$from, $to] = self::span($this->pick($ym));
        $out         = array();
        foreach ($this->store->monthTotals(array_values($teachers), $from, $to) as $row) {
            if ($row['kind'] !== EarningStore::PAYOUT) {
                $out[$row['teacher']][$row['currency']] = ($out[$row['teacher']][$row['currency']] ?? 0) + $row['net'];
            }
        }

        return $out;
    }

    /**
     * One teacher's month: by course, the totals, and one page of sales and refunds, newest first. Amounts are micros.
     *
     * @return array{month:string,courses:list<array<string,mixed>>,totals:array<string,array{sales:int,refunds:int,gross:int,net:int}>,rows:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function month(int $teacher, string $ym, int $page = 1): array
    {
        $ym          = $this->pick($ym);
        [$from, $to] = self::span($ym);
        $courses     = array();
        $totals      = array();
        $count       = 0;
        foreach ($this->store->monthByItem($teacher, $from, $to) as $r) {
            $isSale = $r['kind'] === EarningStore::SALE;
            $item   = (int) $r['item'];
            $cur    = $r['currency'];
            $courses[$item] ??= array('item' => $item, 'sales' => 0, 'refunds' => 0, 'money' => array());
            $courses[$item][$isSale ? 'sales' : 'refunds'] += $r['count'];
            $m = $courses[$item]['money'][$cur] ?? array('gross' => 0, 'net' => 0);
            $courses[$item]['money'][$cur] = array('gross' => $m['gross'] + $r['gross'], 'net' => $m['net'] + $r['net']);
            $t = $totals[$cur] ?? array('sales' => 0, 'refunds' => 0, 'gross' => 0, 'net' => 0);
            $t[$isSale ? 'sales' : 'refunds'] += $r['count'];
            $totals[$cur] = array('sales' => $t['sales'], 'refunds' => $t['refunds'], 'gross' => $t['gross'] + $r['gross'], 'net' => $t['net'] + $r['net']);
            $count += $r['count'];
        }
        ksort($totals);
        $pages = max(1, (int) ceil($count / self::PER_PAGE));
        $page  = max(1, min($page, $pages));
        $rows  = $count === 0 ? array() : $this->store->monthRows($teacher, $from, $to, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $titles = $this->titlesOf(array_merge(array_keys($courses), array_column($rows, 'item')), $rows);
        $list   = array();
        foreach ($courses as $item => $c) {
            ksort($c['money']);
            $list[] = array('item' => $item, 'title' => $titles['items'][$item] ?? '', 'sales' => $c['sales'], 'refunds' => $c['refunds'], 'money' => $c['money']);
        }
        usort($list, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        return array(
            'month'   => $ym,
            'courses' => $list,
            'totals'  => $totals,
            'rows'    => array_map(static fn (array $r): array => array(
                'date'     => $r['date'],
                'kind'     => $r['kind'],
                'item'     => $r['item'],
                'title'    => $titles['items'][(int) $r['item']] ?? ($titles['lines'][(int) $r['line']] ?? ''),
                'gross'    => $r['gross'],
                'net'      => $r['net'],
                'currency' => $r['currency'],
            ), $rows),
            'total'   => $count,
            'page'    => $page,
            'pages'   => $pages,
        );
    }

    /**
     * One page of a teacher's payouts, newest first.
     *
     * @return list<array{date:string,amount:int,currency:string,note:string}> amount is positive micros
     */
    public function payouts(int $teacher, int $page = 1): array
    {
        $rows = $this->store->payouts($teacher, self::PAYOUTS_PER_PAGE, (max(1, $page) - 1) * self::PAYOUTS_PER_PAGE);

        return array_map(static fn (array $r): array => array(
            'date'     => $r['date'],
            'amount'   => -$r['net'],
            'currency' => $r['currency'],
            'note'     => (string) $r['note'],
        ), $rows);
    }

    /** Whether the user has any earnings row, a payout included. */
    public function hasRows(int $teacher): bool
    {
        return $teacher > 0 && $this->store->hasRows($teacher);
    }

    /**
     * Titles of the courses, and of the order lines of rows whose course has no title any more: one query each at most.
     *
     * @param list<int>                 $items
     * @param list<array<string,mixed>> $rows
     *
     * @return array{items:array<int,string>,lines:array<int,string>}
     */
    private function titlesOf(array $items, array $rows): array
    {
        $items = array_values(array_unique(array_filter(array_map('intval', $items), static fn (int $id): bool => $id > 0)));
        $own   = $items === array() ? array() : ($this->titles)($items);
        $lines = array();
        foreach ($rows as $r) {
            if ((int) $r['item'] < 1 || !isset($own[(int) $r['item']])) {
                $lines[] = (int) ($r['line'] ?? 0);
            }
        }
        $lines = array_values(array_filter($lines));

        return array('items' => $own, 'lines' => $lines === array() ? array() : ($this->lineTitles)($lines));
    }
}
