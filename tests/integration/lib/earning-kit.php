<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Teachers' sales through core's stores: a user, a course product owned by them, and a paid order with
 * item, discount and tax lines. Load it after boot.php, on a site made with lms_boot().
 */

require_once $lmsCore . '/tests/lib/seeds.php';

use mindstellar\billing\LineTax;
use mindstellar\billing\Order;
use mindstellar\billing\OrderLineStore;
use mindstellar\lms\Plugin;

/** A language, the currency and a course category. Returns the category id. */
function earning_site(mysqli $admin): int
{
    $locale = seed_locale($admin);
    seed_currency($admin);

    return seed_category($admin, 'Courses', null, $locale);
}

/** A course product owned by the user, with its course row. Returns the item id. */
function earning_course(mysqli $admin, int $category, int $owner, string $title, float $price = 40.0): int
{
    $id = seed_item($admin, $category, $owner, $title, $price);
    scratchdb_forget_cache();
    Plugin::courses()->create($id);

    return $id;
}

/** One item line of an order, in micros. $tax is the line's own tax, or null. */
function earning_line(int $itemId, int $amount, ?LineTax $tax = null, string $title = ''): array
{
    return array(
        'kind'    => 'item',
        'item_id' => $itemId,
        'title'   => $title === '' ? 'Course ' . $itemId : $title,
        'qty'     => 1,
        'unit'    => $amount,
        'amount'  => $amount,
        'meta'    => $tax === null ? null : array('tax' => $tax->toArray()),
    );
}

/** An order-level discount line: pass a positive amount in micros. */
function earning_discount(int $amount, string $title = 'Coupon'): array
{
    return array('kind' => 'discount', 'title' => $title, 'qty' => 1, 'unit' => -$amount, 'amount' => -$amount);
}

/** A tax line that adds to the order (tax not in the price). */
function earning_tax_line(int $amount, string $title = 'VAT'): array
{
    return array('kind' => 'tax', 'title' => $title, 'qty' => 1, 'unit' => $amount, 'amount' => $amount, 'meta' => array('id' => 'vat'));
}

/** The tax a line carries: $base is its taxable amount, $amount the tax, $included whether the price holds it. */
function earning_tax(bool $included, int $base, int $amount, int $bp = 2000): LineTax
{
    return new LineTax($included, $base, array(array('tax' => 'vat', 'label' => 'VAT', 'bp' => $bp, 'amount' => $amount)));
}

/**
 * A real order for the buyer, paid through core unless $paid says otherwise ('settle' sets the status only, false leaves it pending).
 *
 * @param list<array<string,mixed>> $lines
 */
function earning_order(int $buyer, array $lines, string $currency = 'USD', bool|string $paid = true): Order
{
    $order = seed_order($buyer, $lines, array('currency' => $currency, 'paid' => $paid));
    // Core 7.3 enrols through a fulfilment job; run only those, so other queued jobs stay for the test.
    \mindstellar\job\JobWorker::run(10, 20, 'billing.fulfil');

    return $order;
}

/**
 * The item lines of an order by course, as the ledger reads them.
 *
 * @return array<int,int> item id => order line id
 */
function earning_line_ids(int $orderId): array
{
    $out = array();
    foreach (OrderLineStore::ofOrder($orderId) as $line) {
        if ($line['kind'] === 'item') {
            $out[(int) $line['item_id']] = (int) $line['id'];
        }
    }

    return $out;
}
