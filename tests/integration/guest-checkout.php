<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * A course needs an account: the quote says so (needs_account), and core's checkout refuses a guest's cart that holds a course, through
 * the service and through POST guest/orders, and places it for a signed-in buyer. On a core before
 * guest orders it only says so.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/guest-checkout.php
 */

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 3) . '/shopclass', '/');
require_once $core . '/tests/lib/harness.php';
if (!is_file($core . '/oc-includes/classes/billing/GuestGateway.php')) {
    harness_section('a guest cart with a course');
    check('skipped: this core has no guest orders', true);
    exit(harness_result());
}
require_once $core . '/tests/lib/boot.php';
require_once $core . '/tests/lib/api-admin-kit.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\lms\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        require __DIR__ . '/../../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

use mindstellar\billing\Buyer;
use mindstellar\billing\CartPricer;
use mindstellar\billing\GoodsCheckout;
use mindstellar\exception\InvalidException;
use mindstellar\listing\VariantStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Shop\Cart;

$admin = api_admin_boot('osc_lms_guest_checkout');
scratchdb_pin_site_mode($admin, 'shop');

$locale = seed_locale($admin);
seed_currency($admin);
seed_country($admin, 'US', 'United States');
$cat = seed_category($admin, 'Courses', null, $locale);
$sue = seed_user($admin, 'sue', 'sue@example.test');
$tom = seed_user($admin, 'tom', 'tom@example.test');
foreach (array(
    'enabled_users'          => '1',
    'language'               => 'en_US',
    'currency'               => 'USD',
    'billing_currency'       => 'USD',
    'billing_enabled'        => '1',
    'billing_offline_enabled' => '1',
    'billing_offline_instructions' => 'Pay to account 123',
    'billing_guest_checkout' => '1',
    'api_enabled'            => '1',
) as $k => $v) {
    osc_set_preference($k, $v);
}
scratchdb_forget_cache();
osc_reset_preferences();

$mug     = seed_item($admin, $cat, $sue, 'Mug', 10.0);
$spanish = seed_item($admin, $cat, $sue, 'Spanish for Travellers', 30.0);
$mugV     = VariantStore::saveDefault($mug, array('i_stock' => 100));
$spanishV = VariantStore::saveDefault($spanish, array('i_stock' => 100));
Plugin::courses()->create($spanish);
// Seats live in memory: this test checks the checkout, not the enrolment table.
require __DIR__ . '/../lib/MemoryEnrolments.php';
Plugin::$enrolmentStore = new MemoryEnrolments();

// As index.php wires it.
Cart::register();

$address  = array('name' => 'Gail Guest', 'phone' => '5550100', 'line1' => '1 Main St', 'line2' => '', 'city' => 'Austin', 'state' => 'TX', 'postcode' => '73301', 'country' => 'US');
$checkout = new GoodsCheckout();
$ip       = 0;
/** The errors of a refused placement as [pointer, code, message]; [] when it was placed. */
$refused = static function (callable $fn) use ($admin): array {
    $admin->query('DELETE FROM ' . DB_TABLE_PREFIX . 't_rate_counter');
    try {
        $fn();
    } catch (InvalidException $e) {
        return array_map(static fn (array $err): array => array($err['pointer'], $err['code'], $err['message']), $e->errors());
    }

    return array();
};
$guest = static function (array $lines) use ($checkout, $address, &$ip) {
    $ip++;

    return $checkout->placeGuest(Buyer::guest('gail@example.test', '', ''), '198.51.100.' . $ip, $lines, $address, 'standard', 'offline');
};
$refusal = array(array('/lines', 'account_needed', 'Sign in to buy courses.'));
$orders  = static fn (): int => (int) $admin->query('SELECT COUNT(*) FROM ' . DB_TABLE_PREFIX . 't_billing_order')->fetch_row()[0];

harness_section('the quote');
$pricer = new CartPricer();
$quote  = static fn (array $lines, int $user = 0) => $pricer->quote($lines, array('address' => array('country' => 'US', 'state' => 'TX'), 'user_id' => $user));
if (method_exists('mindstellar\\billing\\event\\CartProblems', 'needAccount')) {
    pin('a guest quote with a course says to sign in', 'Sign in to buy courses.', $quote(array(array('variant' => $spanishV, 'qty' => 1)))->needsAccount());
    pin('also with something else in it', 'Sign in to buy courses.', $quote(array(array('variant' => $mugV, 'qty' => 1), array('variant' => $spanishV, 'qty' => 1)))->needsAccount());
    pin('a signed-in quote with a course has none', null, $quote(array(array('variant' => $spanishV, 'qty' => 1)), $tom)->needsAccount());
    pin('a guest quote with no course has none', null, $quote(array(array('variant' => $mugV, 'qty' => 1)))->needsAccount());
} else {
    check('skipped: this core has no needAccount()', true);
}

harness_section('a guest cart with a course');
pin('is refused with its message', $refusal, $refused(static fn () => $guest(array(array('variant' => $spanishV, 'qty' => 1)))));
pin('also with something else in it', $refusal, $refused(static fn () => $guest(array(array('variant' => $mugV, 'qty' => 1), array('variant' => $spanishV, 'qty' => 1)))));
pin('nothing was written', 0, $orders());
pin('a guest cart with no course is placed', array(), $refused(static fn () => $guest(array(array('variant' => $mugV, 'qty' => 1)))));
pin('a signed-in buyer places the course', array(), $refused(static fn () => $checkout->place($tom, array(array('variant' => $spanishV, 'qty' => 1)), $address, 'standard', 'offline')));

harness_section('the refusal kept for a core with no needAccount()');
$starting = static function (int $user, array $itemIds): array {
    $event = new \mindstellar\billing\event\CheckoutStarting(array('user_id' => $user, 'lines' => array_map(static fn (int $id): array => array('item_id' => $id, 'qty' => 1), $itemIds)));
    Cart::onCheckout($event);

    return array_map(static fn (array $r): array => array($r['pointer'], $r['code'], $r['message']), $event->refusals());
};
pin('a guest cart with a course is refused by the plugin itself', $refusal, $starting(0, array($mug, $spanish)));
pin('a guest cart with no course is not', array(), $starting(0, array($mug)));
pin('a signed-in buyer\'s course is not', array(), $starting($tom, array($spanish)));

harness_section('through POST guest/orders');
$admin->query('DELETE FROM ' . DB_TABLE_PREFIX . 't_rate_counter');
$before = $orders();
$res    = api_admin_caller()('POST', 'guest/orders', array('email' => 'ann@example.test', 'lines' => array(array('variant' => $spanishV, 'qty' => 1)), 'address' => $address, 'shipping_method' => 'standard', 'gateway' => 'offline'));
$body   = $res->body();
pin('the API refuses it the same way', array(422, '/lines', 'account_needed'), array($res->status(), $body['errors'][0]['pointer'] ?? null, $body['errors'][0]['code'] ?? null));
pin('and places nothing', $before, $orders());

exit(harness_result());
