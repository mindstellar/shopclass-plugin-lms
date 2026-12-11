<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The shop hooks with core's real event classes: shipping for a cart of courses, the seat rule at
 * checkout, the receipt row, and the order hooks driving the enrolment service.
 * Needs a core checkout (SHOPCLASS_CORE, or ../shopclass) for the event classes.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/MemoryEnrolments.php';

$lmsCore = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (!is_file(core_class_file($lmsCore, 'billing/event/CheckoutStarting.php'))) {
    echo "SKIP  no core checkout with the cart events\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
spl_autoload_register(static function (string $class) use ($lmsCore): void {
    if (strncmp($class, 'mindstellar\\', 12) !== 0 || strncmp($class, 'mindstellar\\lms\\', 16) === 0) {
        return;
    }
    $path = core_class_file($lmsCore, str_replace('\\', '/', substr($class, 12)) . '.php');
    if (is_file($path)) {
        require $path;
    }
});

function osc_route_url($id, $args = array())
{
    return 'https://example.test/' . $id . ($args === array() ? '' : '/' . implode('/', $args));
}

use mindstellar\billing\Order;
use mindstellar\billing\event\CartShipping;
use mindstellar\billing\event\CheckoutStarting;
use mindstellar\billing\event\ReceiptComposing;
use mindstellar\lms\Courses;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Plugin;
use mindstellar\lms\Shop\Cart;
use mindstellar\lms\Shop\Orders;
use mindstellar\lms\Shop\Receipt;

$store   = fresh();
$enrol   = new MemoryEnrolments();
Plugin::$enrolmentStore = $enrol;
$courses = new Courses($store);
$courses->create(10);
$courses->create(11);

$cart = static fn (array $lines, int $user = 5): array => array(
    'lines'   => array_map(static fn ($l, $i) => array('line' => $i, 'item_id' => $l[0], 'qty' => $l[1] ?? 1), $lines, array_keys($lines)),
    'user_id' => $user,
);

harness_section('shipping');
$ship = static function (array $c): bool {
    $e = new CartShipping($c);
    Cart::onShipping($e);

    return $e->needsShipping();
};
pin('a cart of courses needs no shipping', false, $ship($cart(array(array(10), array(11)))));
pin('a cart with a course and a mug keeps it', true, $ship($cart(array(array(10), array(20)))));
pin('a cart of mugs keeps it', true, $ship($cart(array(array(20)))));
pin('an empty cart is left alone', true, $ship($cart(array())));

harness_section('one seat per student');
$start = static function (array $c): array {
    $e = new CheckoutStarting($c);
    Cart::onCheckout($e);

    return array_map(static fn ($r) => array($r['pointer'], $r['code']), $e->refusals());
};
pin('a first purchase goes through', array(), $start($cart(array(array(20), array(10)))));
pin('quantity 2 of a course is refused on its line', array(array('/lines/1', Cart::ONCE)), $start($cart(array(array(20, 3), array(10, 2)))));
pin('two lines of the same course are refused', array(array('/lines/1', Cart::ONCE)), $start($cart(array(array(10), array(10)))));
$enrol->insert(5, 11, null, 1760000000);
pin('a course the buyer has is refused', array(array('/lines/1', Cart::OWNED)), $start($cart(array(array(10), array(11)))));
pin('another buyer may buy it', array(), $start($cart(array(array(11)), 6)));
$enrol->setStatus($enrol->find(5, 11)->id, Enrolment::REVOKED, null);
pin('after a refund it may be bought again', array(), $start($cart(array(array(11)))));

harness_section('a seat needs an account');
if (interface_exists('mindstellar\\billing\\GuestGateway')) {
    pin('a guest cart with a course is refused', array(array('/lines', Cart::ACCOUNT)), $start($cart(array(array(20), array(10)), 0)));
    pin('with its message', 'Sign in to buy courses.', (static function () use ($cart): string {
        $e = new CheckoutStarting($cart(array(array(10)), 0));
        Cart::onCheckout($e);

        return (string) ($e->refusals()[0]['message'] ?? '');
    })());
    pin('a guest cart with no course is left alone', array(), $start($cart(array(array(20)), 0)));
} else {
    pin('a core without guest orders: a cart with no user is not refused for it', array(), $start($cart(array(array(10)), 0)));
}

harness_section('receipt');
$orders = array(
    1 => array('user' => 5, 'paid' => true, 'lines' => array(array('item_id' => 10, 'qty' => 1, 'title' => 'Spanish <b>for</b> Travellers'), array('item_id' => 20, 'qty' => 1, 'title' => 'Mug'))),
    2 => array('user' => 5, 'paid' => false, 'lines' => array(array('item_id' => 10, 'qty' => 1, 'title' => 'Spanish'))),
);
Orders::$reader = static function (int $id) use (&$orders): ?array {
    return $orders[$id] ?? null;
};
$receipt = static function (int $id, string $status): array {
    $e = new ReceiptComposing(new Order($id, 5, 'fake', null, 100, 'USD', 0, $status), array('title' => 'Receipt'));
    Receipt::onDetails($e);

    return $e->extraRows();
};
$rows = $receipt(1, Order::STATUS_PAID);
pin('a paid order has one row per course', 1, count($rows));
pin('it links to the course page', 'https://example.test/lms-learn-course/10', $rows[0]['value'] ?? null);
check('and names the course', str_contains($rows[0]['label'] ?? '', 'Start the course: Spanish'));
pin('a pending order has none', array(), $receipt(2, Order::STATUS_PENDING));

harness_section('order hooks');
Orders::paid('1', '5');
pin('billing_order_paid enrols the buyer', Enrolment::ACTIVE, $enrol->find(5, 10)?->status);
Orders::paid(1, 5);
pin('and once only', 1, count(array_filter($enrol->rows, static fn ($r) => $r['itemId'] === 10)));
$orders[1]['paid'] = false;
Orders::revoked('1');
pin('billing_order_refunded revokes it', Enrolment::REVOKED, $enrol->find(5, 10)?->status);
$orders[3] = array('user' => 7, 'paid' => true, 'lines' => array(array('item_id' => 11, 'qty' => 1, 'title' => 'SQL')));
Orders::paid(3, 7);
Orders::revoked(3);
pin('billing_order_cancelled revokes it', Enrolment::REVOKED, $enrol->find(7, 11)?->status);
Orders::$reader = static function (int $id): ?array {
    throw new RuntimeException('database gone');
};
$log = ini_set('error_log', '/dev/null');
Orders::paid(1, 5);
ini_set('error_log', (string) $log);
check('a failure in the hook does not stop the payment', true);

harness_section('deleting a course product');
$enrol->insert(9, 10, null, 1760000000);
Plugin::onItemDeleted(10);
pin('its enrolments go with it', array(), array_values(array_filter($enrol->rows, static fn ($r) => $r['itemId'] === 10)));
pin('another course keeps its own', 2, count(array_filter($enrol->rows, static fn ($r) => $r['itemId'] === 11)));

exit(harness_result());
