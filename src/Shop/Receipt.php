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

use mindstellar\billing\event\ReceiptComposing;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;

/**
 * A link to each course on the receipt of a paid order.
 */
final class Receipt
{
    public static function register(): void
    {
        osc_add_filter('billing_receipt_details', array(self::class, 'onDetails'));
    }

    public static function onDetails(ReceiptComposing $event): void
    {
        $order = $event->order();
        if (!$order->isPaid()) {
            return;
        }
        $seen = array();
        foreach (Orders::read($order->getId())['lines'] ?? array() as $line) {
            $itemId = (int) $line['item_id'];
            if ($itemId < 1 || isset($seen[$itemId]) || Plugin::courses()->find($itemId) === null) {
                continue;
            }
            $seen[$itemId] = true;
            $event->addExtraRow(sprintf(__('Start the course: %s', 'lms'), $line['title']), Routes::url(Routes::COURSE, array('id' => $itemId)));
        }
    }
}
