<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Earning rows from real core orders in shop mode: a sale row per teacher course line, refunds by order and by
 * credit note, cancel, the paid/refund race, and a ledger failure that must not stop the payment.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/ledger.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/earning-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\billing\Billing;
use mindstellar\billing\DocumentStore;
use mindstellar\billing\event\DocumentIssued;
use mindstellar\billing\event\OrderPaid;
use mindstellar\billing\Order;
use mindstellar\billing\OrderStore;
use mindstellar\billing\Receipts;
use mindstellar\boot\CoreServices;
use mindstellar\job\JobWorker;
use mindstellar\currency\CurrencyService;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Ledger;
use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Role;
use mindstellar\user\role\UserRoleStore;

$database = 'osc_lms_ledger_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();
foreach (array('billing_enabled' => '1', 'billing_currency' => 'USD', 'billing_receipt_email' => '0') as $name => $value) {
    Preference::getInstance()->set($name, $value);
}
Receipts::$mailer = static fn (array $params): bool => true;
osc_reset_preferences();
seed_currency($admin, 'JPY', 'Yen');
scratchdb_forget_cache();
CurrencyService::make()->update('JPY', null, null, 0);

$ana   = seed_user($admin, 'ana', 'ana@example.test');
$ben   = seed_user($admin, 'ben', 'ben@example.test');
$carl  = seed_user($admin, 'carl', 'carl@example.test');
$dora  = seed_user($admin, 'dora', 'dora@example.test');
$buyer = seed_user($admin, 'buyer', 'buyer@example.test');
lms_teacher_give($ana, $boss);
lms_teacher_give($ben, $boss);
(new UserRoleStore())->insertNew($dora, Role::ID, UserRoleStore::ASKED, null, date('Y-m-d H:i:s'));

$m       = static fn (float $v): int => (int) round($v * 1000000);
$sheets  = earning_course($admin, $cat, $ana, 'Spreadsheets', 40);
$spanish = earning_course($admin, $cat, $ana, 'Spanish', 30);
$chess   = earning_course($admin, $cat, $ben, 'Chess', 20);
$house   = seed_item($admin, $cat, null, 'Site course', 30);
Plugin::courses()->create($house);
$carls   = earning_course($admin, $cat, $carl, 'Carl course', 10);
$doras   = earning_course($admin, $cat, $dora, 'Dora course', 10);
$mug     = seed_item($admin, $cat, $ana, 'A mug', 10);
$store   = new EarningStore();
$rates   = Rates::real();
$rows    = static function (int $orderId) use ($admin, $p): array {
    return $admin->query("SELECT fk_i_teacher_id AS t, s_kind AS k, fk_i_item_id AS i, i_gross AS g, i_rate AS r, i_net AS n, s_currency AS c, dt_date AS d FROM {$p}t_lms_earning WHERE fk_i_order_id = {$orderId} ORDER BY pk_i_id")->fetch_all(MYSQLI_ASSOC);
};
$net  = static fn (int $orderId): int => (int) array_sum(array_column($rows($orderId), 'n'));
$pick = static fn (array $list, string ...$keys): array => array_map(static fn (array $r): array => array_map(static fn (string $k) => $r[$k], $keys), $list);

harness_section('a paid order');
$rates->set($ben, '80');
$o1 = earning_order($buyer, array(
    earning_line($sheets, $m(40)), earning_line($chess, $m(20)), earning_line($house, $m(30)), earning_line($mug, $m(10)),
    earning_discount($m(10)), earning_tax_line($m(5)),
));
check('the order is paid through core', $o1->isPaid());
$r1 = $rows($o1->getId());
pin(
    'two sale rows: Ana 36 at 70 %, Ben 18 at his 80 %; the site course and the mug get none',
    array(array((string) $ana, 'sale', (string) $sheets, (string) $m(36), '7000', (string) $m(25.2), 'USD'), array((string) $ben, 'sale', (string) $chess, (string) $m(18), '8000', (string) $m(14.4), 'USD')),
    $pick($r1, 't', 'k', 'i', 'g', 'r', 'n', 'c')
);
pin('dated when the order was paid', array($o1->getPaidDate(), $o1->getPaidDate()), array_column($r1, 'd'));
Ledger::real()->onPaid($o1->getId());
CoreServices::dispatcher()->dispatch(new OrderPaid($o1->getId(), $buyer));
pin('the paid event again writes nothing more', 2, count($rows($o1->getId())));

harness_section('a rate change counts for new sales only');
osc_set_preference('teacher_share_percent', '50', Plugin::PAGE);
osc_reset_preferences();
$rates->set($ben, '60');
pin('the old rows keep their rate and share', $pick($r1, 'r', 'n'), $pick($rows($o1->getId()), 'r', 'n'));
Ledger::real()->onPaid($o1->getId());
pin('the old order paid again keeps its rate and share', $pick($r1, 'r', 'n'), $pick($rows($o1->getId()), 'r', 'n'));
$o2 = earning_order($buyer, array(earning_line($spanish, $m(30)), earning_line($chess, $m(20))));
pin('the next sale uses the new site rate and the new own rate', array(array('5000', (string) $m(15)), array('6000', (string) $m(12))), $pick($rows($o2->getId()), 'r', 'n'));
osc_set_preference('teacher_share_percent', '70', Plugin::PAGE);
osc_reset_preferences();
$rates->set($ben, '');

harness_section('tax in the price and a currency with no decimals');
$o3 = earning_order($buyer, array(earning_line($sheets, $m(50), earning_tax(true, $m(41.67), $m(8.33)))));
pin('50 with 8.33 VAT inside: 41.67, Ana gets 29.17', array(array((string) $m(41.67), (string) $m(29.17))), $pick($rows($o3->getId()), 'g', 'n'));
$o4 = earning_order($buyer, array(earning_line($sheets, $m(1000)), earning_line($chess, $m(999)), earning_discount($m(100))), 'JPY');
pin('JPY 1000 and 999 with 100 off: 950 and 949, shares 665 and 664', array(array((string) $m(950), (string) $m(665), 'JPY'), array((string) $m(949), (string) $m(664), 'JPY')), $pick($rows($o4->getId()), 'g', 'n', 'c'));

harness_section('who gets a row');
$o5 = earning_order($buyer, array(earning_line($carls, $m(10)), earning_line($doras, $m(10))));
pin('an owner without the role, or who only asked for it, gets none', array(), $rows($o5->getId()));
$o6 = earning_order($buyer, array(earning_line($spanish, 0)));
pin('a free course in a 0 order is a sale of 0', array(array('sale', '0', '0')), $pick($rows($o6->getId()), 'k', 'g', 'n'));
$pending = earning_order($buyer, array(earning_line($sheets, $m(40))), 'USD', false);
pin('an order that is not paid gets no row of any kind', array(0, array()), array(Ledger::real()->onPaid($pending->getId()), $rows($pending->getId())));

harness_section('a full refund');
$saleRows = $rows($o1->getId());
check('Billing refunds the order', Billing::refund(OrderStore::find($o1->getId())));
$after = $rows($o1->getId());
pin(
    'one refund row per sale row, with the sale\'s teacher, rate and minus amounts',
    array(array((string) $ana, 'refund', '7000', (string) -$m(36), (string) -$m(25.2)), array((string) $ben, 'refund', '8000', (string) -$m(18), (string) -$m(14.4))),
    $pick(array_slice($after, 2), 't', 'k', 'r', 'g', 'n')
);
pin('the order nets 0', 0, $net($o1->getId()));
Billing::refund(OrderStore::find($o1->getId()));
pin('refunded again: no more rows', 4, count($rows($o1->getId())));

harness_section('a refund with no credit note');
$o1b = earning_order($buyer, array(earning_line($spanish, $m(30))));
$admin->query("UPDATE {$p}t_billing_order SET s_status = 'refunded' WHERE pk_i_id = " . $o1b->getId());
osc_run_hook('billing_order_refunded', $o1b->getId());
pin('the refund hook alone reverses the sale', array(array('sale', (string) $m(21)), array('refund', (string) -$m(21))), $pick($rows($o1b->getId()), 'k', 'n'));

harness_section('a cancel');
$o7 = earning_order($buyer, array(earning_line($spanish, $m(30))), 'USD', 'settle');
Ledger::real()->onPaid($o7->getId());
pin('a sale row', 1, count($rows($o7->getId())));
// Cancel closes an order that is not paid; the admin moved this one back first.
$admin->query("UPDATE {$p}t_billing_order SET s_status = 'pending' WHERE pk_i_id = " . $o7->getId());
check('core cancels it', OrderStore::cancel($o7->getId()));
pin('the cancel reverses it', array(array('sale', (string) $m(21)), array('refund', (string) -$m(21))), $pick($rows($o7->getId()), 'k', 'n'));
OrderStore::cancel($o7->getId());
pin('and only once', 2, count($rows($o7->getId())));

harness_section('a part refund by line');
$o8    = earning_order($buyer, array(earning_line($sheets, $m(40)), earning_line($chess, $m(20))));
$lines = earning_line_ids($o8->getId());
$part  = Billing::refundPart(OrderStore::find($o8->getId()), 0, array($lines[$sheets] => 1), 'Returned', false, false);
pin('core refunds the Spreadsheets line', 'refunded', $part->getOutcome());
pin('only that line is reversed', array(array('sale', (string) $sheets), array('sale', (string) $chess), array('refund', (string) $sheets)), $pick($rows($o8->getId()), 'k', 'i'));
Billing::refund(OrderStore::find($o8->getId()));
pin('then a full refund reverses the other line, none twice', array(array('refund', (string) $sheets), array('refund', (string) $chess)), $pick(array_slice($rows($o8->getId()), 2), 'k', 'i'));
pin('the order nets 0', 0, $net($o8->getId()));

harness_section('a part refund by amount');
$noteRows = static fn (int $orderId): array => $admin->query("SELECT fk_i_teacher_id AS t, fk_i_line_id AS l, i_gross AS g, i_net AS n, s_note AS x FROM {$p}t_lms_earning WHERE fk_i_order_id = {$orderId} AND s_kind = 'refund' ORDER BY pk_i_id")->fetch_all(MYSQLI_ASSOC);
$o9   = earning_order($buyer, array(earning_line($sheets, $m(40))));
$part = Billing::refundPart(OrderStore::find($o9->getId()), $m(16), array(), 'Goodwill', false, false);
pin('core refunds 16 of 40 by amount', 'refunded', $part->getOutcome());
$cn9  = DocumentStore::forOrder($o9->getId())[1];
pin('40 % comes off the sale: 16 paid, 11.20 share, named by the credit note', array(array((string) $ana, null, (string) -$m(16), (string) -$m(11.2), $cn9->number)), array_map('array_values', $noteRows($o9->getId())));
pin('the same note again writes nothing', 0, Ledger::real()->onCreditNote($cn9));
CoreServices::dispatcher()->dispatch(new DocumentIssued($cn9->id, $o9->getId(), $cn9->type));
pin('and its event again neither', 1, count($noteRows($o9->getId())));
check('then the rest is refunded in full', Billing::refund(OrderStore::find($o9->getId())));
$rest = $noteRows($o9->getId())[1] ?? array('g' => null, 'n' => null);
pin('the full refund takes back only the rest: 24 paid, 16.80 share', array((string) -$m(24), (string) -$m(16.8)), array($rest['g'], $rest['n']));
pin('the order nets 0', 0, $net($o9->getId()));
pin('a sync afterwards writes nothing', 0, Ledger::real()->sync($o9->getId()));

$o9b  = earning_order($buyer, array(earning_line($sheets, $m(40)), earning_line($chess, $m(20))));
$part = Billing::refundPart(OrderStore::find($o9b->getId()), $m(10), array(), 'Goodwill', false, false);
pin('core refunds 10 of 60 by amount', 'refunded', $part->getOutcome());
pin(
    'each teacher loses a sixth of their line: Ana 6.67 paid / 4.67 share, Ben 3.33 / 2.33',
    array(array((string) $ana, (string) -$m(6.67), (string) -$m(4.67)), array((string) $ben, (string) -$m(3.33), (string) -$m(2.33))),
    $pick($noteRows($o9b->getId()), 't', 'g', 'n')
);
Billing::refund(OrderStore::find($o9b->getId()));
pin('a full refund after it: each line nets 0', array(0, 0), array(
    (int) $admin->query("SELECT SUM(i_net) FROM {$p}t_lms_earning WHERE fk_i_order_id = {$o9b->getId()} AND fk_i_teacher_id = {$ana}")->fetch_row()[0],
    (int) $admin->query("SELECT SUM(i_net) FROM {$p}t_lms_earning WHERE fk_i_order_id = {$o9b->getId()} AND fk_i_teacher_id = {$ben}")->fetch_row()[0],
));

harness_section('the refund lands before the sale rows');
$o10 = earning_order($buyer, array(earning_line($sheets, $m(40))), 'USD', 'settle');
Ledger::real()->reverseOrder($o10->getId());
// The refund commits while the sale rows are written.
$admin->query("CREATE TRIGGER {$p}lms_race AFTER INSERT ON {$p}t_lms_earning FOR EACH ROW UPDATE {$p}t_billing_order SET s_status = 'refunded' WHERE pk_i_id = NEW.fk_i_order_id AND NEW.s_kind = 'sale'");
Ledger::real()->onPaid($o10->getId());
$admin->query("DROP TRIGGER {$p}lms_race");
pin('the sale is written and reversed at once: the order nets 0', array(2, 0), array(count($rows($o10->getId())), $net($o10->getId())));

harness_section('the refund goes to the teacher of the sale');
$o11 = earning_order($buyer, array(earning_line($spanish, $m(30)), earning_line($sheets, $m(40))));
$admin->query("UPDATE {$p}t_item SET fk_i_user_id = {$ben} WHERE pk_i_id = {$spanish}");
Plugin::onItemDeleted($sheets);
$admin->query("DELETE FROM {$p}t_item_description WHERE fk_i_item_id = {$sheets}");
$admin->query("DELETE FROM {$p}t_item WHERE pk_i_id = {$sheets}");
Billing::refund(OrderStore::find($o11->getId()));
pin('a course given to Ben and a deleted course: both refunds are Ana\'s', array(array((string) $ana, 'refund'), array((string) $ana, 'refund')), $pick(array_slice($rows($o11->getId()), 2), 't', 'k'));

harness_section('a ledger failure does not stop the payment');
$admin->query("RENAME TABLE {$p}t_lms_earning TO {$p}t_lms_earning_away");
$o12 = earning_order($buyer, array(earning_line($chess, $m(20))));
$admin->query("RENAME TABLE {$p}t_lms_earning_away TO {$p}t_lms_earning");
pin('the order is paid', Order::STATUS_PAID, OrderStore::find($o12->getId())->getStatus());
pin('the student is enrolled', Enrolment::ACTIVE, Plugin::enrolments()->active($buyer, $chess)?->status);
pin('and no row was written', array(), $rows($o12->getId()));
$queued = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_job_queue WHERE s_type = '" . Ledger::JOB . "' AND s_status = 'pending' AND s_unique = 'order-" . $o12->getId() . "'")->fetch_row()[0];
pin('the order is queued to be written again', 1, $queued());
JobWorker::run(10, 5, 'lms.');
pin('the queued job writes the sale row', array(array((string) $chess, 'sale')), $pick($rows($o12->getId()), 'i', 'k'));
pin('and leaves the queue', 0, $queued());

pin('Ana\'s balance is the sum of her rows', (int) $admin->query("SELECT SUM(i_net) FROM {$p}t_lms_earning WHERE fk_i_teacher_id = {$ana} AND s_currency = 'USD'")->fetch_row()[0], $store->balance($ana)['USD'] ?? null);

exit(harness_result());
