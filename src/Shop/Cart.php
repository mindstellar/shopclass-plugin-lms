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

use mindstellar\billing\event\CartShipping;
use mindstellar\billing\event\CheckoutStarting;
use mindstellar\lms\Plugin;

/**
 * Courses in the cart: nothing to ship, and one seat per student.
 */
final class Cart
{
    public const OWNED = 'course_owned';

    public const ONCE = 'course_once';

    public static function register(): void
    {
        osc_add_filter('cart_needs_shipping', array(self::class, 'onShipping'));
        osc_add_hook('cart_checkout_before', array(self::class, 'onCheckout'));
    }

    /** A cart that holds only courses asks for no address or delivery. */
    public static function onShipping(CartShipping $event): void
    {
        if (!$event->needsShipping()) {
            return;
        }
        $lines = (array) ($event->cartArray()['lines'] ?? array());
        if ($lines === array()) {
            return;
        }
        foreach ($lines as $line) {
            if (!self::isCourse(is_array($line) ? (int) ($line['item_id'] ?? 0) : 0)) {
                return;
            }
        }
        $event->setNeedsShipping(false);
    }

    /** Refuse a course the buyer already has, or more than one of it. */
    public static function onCheckout(CheckoutStarting $event): void
    {
        $cart  = $event->cartArray();
        $user  = (int) ($cart['user_id'] ?? 0);
        $seen  = array();
        foreach ((array) ($cart['lines'] ?? array()) as $i => $line) {
            $itemId = is_array($line) ? (int) ($line['item_id'] ?? 0) : 0;
            if (!self::isCourse($itemId)) {
                continue;
            }
            $pointer = '/lines/' . (is_int($line['line'] ?? null) ? $line['line'] : $i);
            if ($user > 0 && Plugin::enrolments()->active($user, $itemId) !== null) {
                $event->refuse($pointer, self::OWNED, __('You already have this course.', 'lms'));

                return;
            }
            $seen[$itemId] = ($seen[$itemId] ?? 0) + (int) ($line['qty'] ?? 1);
            if ($seen[$itemId] > 1) {
                $event->refuse($pointer, self::ONCE, __('A course is bought once. Set the quantity to 1.', 'lms'));

                return;
            }
        }
    }

    private static function isCourse(int $itemId): bool
    {
        return $itemId > 0 && Plugin::courses()->find($itemId) !== null;
    }
}
