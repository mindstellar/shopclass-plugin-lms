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

use mindstellar\billing\OrderLineStore;

/**
 * The money rules of a sale row, in micros: what the student paid for a line and the teacher's part of it.
 */
final class Share
{
    /**
     * What the student paid for one item line: its amount, less its own tax when the price holds it,
     * less its part of the order's discounts. Discounts are split by item line amount; the last line takes the rounding rest.
     *
     * @param list<array<string,mixed>> $lines    an order's lines as OrderLineStore reads them
     * @param int                       $decimals the order currency's decimals
     */
    public static function gross(array $lines, int $lineId, int $decimals): int
    {
        $items    = array();
        $discount = 0;
        foreach ($lines as $line) {
            $kind = (string) ($line['kind'] ?? '');
            if ($kind === OrderLineStore::KIND_ITEM) {
                $items[(int) ($line['id'] ?? 0)] = $line;
            } elseif ($kind === OrderLineStore::KIND_DISCOUNT) {
                $discount -= (int) ($line['amount'] ?? 0);
            }
        }
        if (!isset($items[$lineId])) {
            return 0;
        }
        $discount = max(0, $discount);
        $total    = 0;
        foreach ($items as $line) {
            $total += max(0, (int) ($line['amount'] ?? 0));
        }

        $part = 0;
        if ($discount > 0 && $total > 0) {
            $given = 0;
            $last  = array_key_last($items);
            foreach ($items as $id => $line) {
                $share = $id === $last ? $discount - $given : self::scale($discount, max(0, (int) ($line['amount'] ?? 0)), $total, $decimals);
                $given += $share;
                if ($id === $lineId) {
                    $part = $share;
                    break;
                }
            }
        }

        $line = $items[$lineId];
        $tax  = OrderLineStore::lineTax($line);
        $own  = $tax !== null && $tax->included ? $tax->amount : 0;

        return self::round(max(0, (int) ($line['amount'] ?? 0) - $own - $part), $decimals);
    }

    /** The teacher's part of a gross amount at a rate in basis points, rounded half up to the currency's decimals. */
    public static function net(int $gross, int $bp, int $decimals): int
    {
        return self::scale($gross, $bp, Rates::FULL, $decimals);
    }

    /** $amount × $x / $total, rounded half up to the currency's decimals: the part of a row a refund of $x out of $total takes back. */
    public static function part(int $amount, int $x, int $total, int $decimals): int
    {
        return self::scale($amount, $x, $total, $decimals);
    }

    /**
     * $a × $b / $c, rounded half away from zero to the currency's decimals, in micros. Core has no integer
     * micros rounder, so this one stays integer and falls back to floats only when $a × $b passes PHP_INT_MAX.
     */
    private static function scale(int $a, int $b, int $c, int $decimals): int
    {
        if ($c === 0) {
            return 0;
        }
        $step = self::step($decimals);
        $num  = $a * $b;
        $den  = $c * $step;
        if (is_int($num) && is_int($den) && $den > 0) {
            $q = intdiv(abs($num) + intdiv($den, 2), $den) * $step;

            return $num < 0 ? -$q : $q;
        }

        return (int) (round($a * ($b / $c) / $step, 0, PHP_ROUND_HALF_UP) * $step);
    }

    private static function round(int $micros, int $decimals): int
    {
        $step = self::step($decimals);
        $q    = intdiv(abs($micros) + intdiv($step, 2), $step) * $step;

        return $micros < 0 ? -$q : $q;
    }

    private static function step(int $decimals): int
    {
        return 10 ** (6 - max(0, min(6, $decimals)));
    }
}
