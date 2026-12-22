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

namespace mindstellar\lms\Shop;

use mindstellar\billing\Fulfilment;
use mindstellar\billing\Order;
use mindstellar\billing\OrderLineStore;
use mindstellar\billing\OrderStore;
use mindstellar\database\Db;
use mindstellar\lms\Plugin;

/**
 * Hands the shop's order events to the enrolment service.
 */
final class Orders
{
    /** @var \Closure|null replaces the order lookup in tests: fn(int $orderId): ?array */
    public static ?\Closure $reader = null;

    /** @var \Closure|null replaces paidFor() in tests: fn(int $userId, int $itemId): int[] */
    public static ?\Closure $paidReader = null;

    public static function register(): void
    {
        if (class_exists(Fulfilment::class)) {
            Fulfilment::register('lms', array(self::class, 'deliver'), static fn (): string => __('Course access', 'lms'), array(self::class, 'takeBack'));
        } else {
            osc_add_hook('billing_order_paid', array(self::class, 'paid'));
            osc_add_hook('billing_order_refunded', array(self::class, 'revoked'));
        }
        osc_add_hook('billing_order_cancelled', array(self::class, 'revoked'));
    }

    /**
     * What the enrolment rules need from an order: its buyer, whether the money is in, and its item lines.
     *
     * @return array{user:int,paid:bool,lines:array<int,array{item_id:int,qty:int,title:string}>}|null
     */
    public static function read(int $orderId): ?array
    {
        if (self::$reader !== null) {
            return (self::$reader)($orderId);
        }
        $order = $orderId > 0 ? OrderStore::find($orderId) : null;
        if ($order === null) {
            return null;
        }
        $lines = array();
        foreach (OrderLineStore::itemLines($orderId) as $line) {
            $lines[] = array('item_id' => (int) ($line['item_id'] ?? 0), 'qty' => (int) $line['qty'], 'title' => (string) $line['title']);
        }

        return array('user' => $order->getUserId(), 'paid' => $order->isPaid(), 'lines' => $lines);
    }

    /**
     * The student's orders with this listing on them in a paid, processing, shipped or delivered
     * state, newest first. Each still needs read() to say it is paid.
     *
     * @return int[]
     */
    public static function paidFor(int $userId, int $itemId): array
    {
        if (self::$paidReader !== null) {
            return (self::$paidReader)($userId, $itemId);
        }
        // A stand-in order lookup has no order table behind it.
        if ($userId < 1 || $itemId < 1 || self::$reader !== null) {
            return array();
        }
        $rows = Db::select(
            'SELECT DISTINCT o.pk_i_id FROM ' . DB_TABLE_PREFIX . 't_billing_order o'
            . ' INNER JOIN ' . DB_TABLE_PREFIX . 't_billing_order_line l ON l.fk_i_order_id = o.pk_i_id'
            . ' WHERE o.fk_i_user_id = ? AND o.s_status IN (' . implode(', ', array_fill(0, count(Order::SETTLED), '?')) . ') AND l.fk_i_item_id = ?'
            . ' ORDER BY o.pk_i_id DESC LIMIT 20',
            array_merge(array($userId), Order::SETTLED, array($itemId))
        );

        return array_map(static fn (array $row): int => (int) $row['pk_i_id'], $rows);
    }

    /** billing_order_paid. A failure is logged so the payment itself still goes through. */
    public static function paid(mixed $orderId, mixed $userId = 0): void
    {
        self::guard('paid', (int) $orderId, static fn () => Plugin::enrolments()->onPaid((int) $orderId, (int) $userId));
    }

    /** Core's fulfilment step (7.3+). A failure throws, so core tries again. */
    public static function deliver(Order $order): void
    {
        Plugin::enrolments()->onPaid($order->getId(), $order->getUserId());
    }

    /** Core's undo for a refunded order (7.3+). A failure throws, so core tries again. */
    public static function takeBack(Order $order): void
    {
        Plugin::enrolments()->onRevoked($order->getId());
    }

    /** billing_order_cancelled, and billing_order_refunded before 7.3. */
    public static function revoked(mixed $orderId): void
    {
        self::guard('refunded or cancelled', (int) $orderId, static fn () => Plugin::enrolments()->onRevoked((int) $orderId));
    }

    private static function guard(string $what, int $orderId, \Closure $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('LMS: order ' . $orderId . ' ' . $what . ': ' . $e->getMessage());
        }
    }
}
