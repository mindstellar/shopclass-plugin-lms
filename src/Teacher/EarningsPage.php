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

namespace mindstellar\lms\Teacher;

use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Earnings\Report;
use mindstellar\lms\Front\PageData;

/**
 * What the Earnings page and the earnings API say for one teacher: balances, the rate, one month and the payouts.
 * Only the signed-in teacher's own rows are read, and no buyer or order is named.
 */
final class EarningsPage
{
    /**
     * @param \Closure(int,string):array{amount:string,currency:string,formatted:string} $money an amount in micros and a currency code
     * @param \Closure(string,string):string                                              $date  a site-time date and a format, ready to print
     * @param \Closure():string                                                           $site  the site's currency code
     */
    public function __construct(private Report $report, private Rates $rates, private \Closure $money, private \Closure $date, private \Closure $site)
    {
    }

    public static function real(): self
    {
        return new self(
            Report::real(),
            Rates::real(),
            static function (int $micros, string $code): array {
                $code = strtoupper($code);

                return array(
                    'amount'    => (string) \mindstellar\api\serializer\Format::amount($micros),
                    'currency'  => $code,
                    'formatted' => \mindstellar\currency\CurrencyService::make()->money($micros, $code, false, true),
                );
            },
            static fn (string $date, string $format): string => function_exists('osc_format_date') ? (string) osc_format_date($date, $format) : (string) date($format, (int) strtotime($date)),
            static fn (): string => \mindstellar\currency\CurrencyService::siteCode()
        );
    }

    /** Whether the user may open the page: a teacher now, or someone with rows left from before. */
    public function mayOpen(bool $isTeacher, int $userId): bool
    {
        return $isTeacher || $this->report->hasRows($userId);
    }

    /**
     * The numbers of the page, in micros inside Amount arrays.
     *
     * @return array<string,mixed>
     */
    public function data(int $userId, string $month, int $number): array
    {
        $month = $this->report->month($userId, $month, $number);
        $rate  = $this->rates->forTeachers(array($userId))[$userId] ?? 0;
        $money = fn (array $perCurrency, string $field): array => array_values(array_map(fn (string $cur): array => ($this->money)($perCurrency[$cur][$field], $cur), array_keys($perCurrency)));

        $balances = $this->report->balances(array($userId))[$userId] ?? array();
        ksort($balances);

        return array(
            'month'    => $month['month'],
            'rate'     => array('percent' => intdiv($rate, 100), 'custom' => $this->rates->isCustom($userId)),
            'balances' => array_values(array_map(fn (string $cur): array => ($this->money)($balances[$cur], $cur), array_keys($balances))),
            'negative' => $balances !== array() && min($balances) < 0,
            'courses'  => array_map(fn (array $c): array => array(
                'title'   => $c['title'] !== '' ? $c['title'] : sprintf(__('Course %d', 'lms'), $c['item']),
                'sales'   => $c['sales'],
                'refunds' => $c['refunds'],
                'gross'   => $money($c['money'], 'gross'),
                'share'   => $money($c['money'], 'net'),
            ), $month['courses']),
            'totals'   => array(
                'sales'   => array_sum(array_column($month['totals'], 'sales')),
                'refunds' => array_sum(array_column($month['totals'], 'refunds')),
                'gross'   => $money($month['totals'], 'gross'),
                'share'   => $money($month['totals'], 'net'),
            ),
            'sales'    => array_map(fn (array $r): array => array(
                'date'   => $r['date'],
                'kind'   => $r['kind'],
                'course' => $r['title'] !== '' ? $r['title'] : sprintf(__('Course %d', 'lms'), (int) $r['item']),
                'gross'  => ($this->money)($r['gross'], $r['currency']),
                'share'  => ($this->money)($r['net'], $r['currency']),
            ), $month['rows']),
            'total'    => $month['total'],
            'page'     => $month['page'],
            'pages'    => $month['pages'],
            'payouts'  => array_map(fn (array $p): array => array(
                'date'      => $p['date'],
                'amount'    => ($this->money)($p['amount'], $p['currency']),
                'reference' => $p['note'],
            ), $this->report->payouts($userId)),
        );
    }

    /**
     * The view the Earnings page prints.
     *
     * @return array<string,mixed>
     */
    public function build(int $userId, string $month, int $number): array
    {
        $data  = $this->data($userId, $month, $number);
        $query = static fn (int $page): string => Routes::url(Routes::EARNINGS, array('month' => $data['month']) + ($page > 1 ? array('iPage' => $page) : array()));
        $months = array();
        foreach ($this->report->months() as $ym) {
            $months[] = array('value' => $ym, 'label' => PageData::date((int) gmmktime(12, 0, 0, (int) substr($ym, 5, 2), 15, (int) substr($ym, 0, 4)), 'F Y'), 'selected' => $ym === $data['month']);
        }
        $balances = $data['balances'] === array() ? array(($this->money)(0, ($this->site)())) : $data['balances'];

        return array(
            'page'     => 'earnings',
            'action'   => Routes::url(Routes::EARNINGS),
            'months'   => $months,
            'balances' => array_map(static fn (array $a): array => array('amount' => $a['formatted'], 'currency' => $a['currency'], 'negative' => str_starts_with($a['amount'], '-'), 'zero' => (float) $a['amount'] === 0.0), $balances),
            'currencies' => count($balances),
            'negative' => $data['negative'],
            'rate'     => $data['rate'],
            'courses'  => $data['courses'],
            'totals'   => $data['totals'],
            'sales'    => array_map(fn (array $r): array => array(
                'date'   => ($this->date)($r['date'], 'j M'),
                'refund' => $r['kind'] === 'refund',
                'course' => $r['course'],
                'gross'  => $r['gross']['formatted'],
                'share'  => $r['share']['formatted'],
            ), $data['sales']),
            'payouts'  => array_map(fn (array $p): array => array(
                'date'      => ($this->date)($p['date'], 'j M Y'),
                'amount'    => $p['amount']['formatted'],
                'reference' => $p['reference'],
            ), $data['payouts']),
            'total'    => $data['total'],
            'number'   => $data['page'],
            'last'     => $data['pages'],
            'prev'     => $data['page'] > 1 ? $query($data['page'] - 1) : '',
            'next'     => $data['page'] < $data['pages'] ? $query($data['page'] + 1) : '',
        );
    }

    /**
     * "Earned this month" for the Teaching home: the month's share per currency, or zero in the site's currency.
     *
     * @return list<string>
     */
    public function earned(int $userId): array
    {
        $month = $this->report->pick('');
        $mine  = $this->report->monthTotals(array($userId), $month)[$userId] ?? array();
        ksort($mine);
        $out = array();
        foreach ($mine as $cur => $micros) {
            $out[] = ($this->money)($micros, (string) $cur)['formatted'];
        }

        return $out === array() ? array(($this->money)(0, ($this->site)())['formatted']) : $out;
    }
}
