<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Enrolment against a real database and core's order flow: install makes the table, a paid order
 * enrols once, a refund and a cancel revoke, a second migration run applies nothing, and uninstall
 * leaves no table or ledger rows.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/enrol.php
 */

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as "lms".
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

use mindstellar\billing\Billing;
use mindstellar\billing\OrderLineStore;
use mindstellar\billing\OrderStore;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\EnrolException;
use mindstellar\lms\Enrolment;
use mindstellar\lms\KvStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Shop\Orders;
use mindstellar\migration\MigrationRunner;

$database = 'osc_lms_enrol_' . getmypid();
$admin    = lms_boot($database);
if (!function_exists('osc_item_url_ns')) {
    function osc_item_url_ns($id, $locale = '')
    {
        return 'https://example.test/item/' . (int) $id;
    }
}
ini_set('display_errors', 'stderr');
$p      = DB_TABLE_PREFIX;
$scalar = static fn (string $sql) => $admin->query($sql)->fetch_row()[0] ?? null;
$table  = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}t_lms_enrolment'");
$ledger = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM {$p}t_migration WHERE s_migration LIKE 'lms/%'");

harness_section('install');
pin('no table before', 0, $table());
Plugin::upgrade();
pin('a site on 0.1.0 gets the table on the next request', 1, $table());
pin('every migration is in core\'s ledger', count(glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: array()), $ledger());
pin('course review mail starts enabled', '1', (string) osc_get_preference('notify_review_courses', Plugin::PAGE));
pin('and the schema version is kept', (string) Plugin::SCHEMA, (string) osc_get_preference('schema', Plugin::PAGE));
Plugin::install();
$files = count(glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: array());
pin('install after that applies nothing more', $files, $ledger());
pin('a second run applies nothing', array(), MigrationRunner::forPlugin(Plugin::FOLDER)->run()['applied']);
$keys = array_column($admin->query("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MAX(NON_UNIQUE) AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}t_lms_enrolment' GROUP BY INDEX_NAME ORDER BY INDEX_NAME")->fetch_all(MYSQLI_ASSOC), null, 'INDEX_NAME');
pin('one seat per student and course', array('fk_i_user_id,fk_i_item_id', '0'), array($keys['uq_lms_enrolment_user_item']['c'] ?? '', (string) ($keys['uq_lms_enrolment_user_item']['n'] ?? '')));
pin('the lookups by course, order and code have keys', array('fk_i_item_id,s_status', 'fk_i_order_id', 's_cert_code'), array($keys['idx_lms_enrolment_item_status']['c'] ?? '', $keys['idx_lms_enrolment_order']['c'] ?? '', $keys['uq_lms_enrolment_cert']['c'] ?? ''));

$column = static fn (): string => strtolower((string) $scalar("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}t_lms_enrolment' AND COLUMN_NAME = 's_progress'"));
pin('progress is a MEDIUMTEXT, so a long course\'s quiz results fit', 'mediumtext', $column());
// A site on 0.6.0: the column as 0001 made it, 0002 not in the ledger, schema 1.
$admin->query("ALTER TABLE {$p}t_lms_enrolment MODIFY s_progress TEXT NULL");
$admin->query("DELETE FROM {$p}t_migration WHERE s_migration LIKE 'lms/0002%'");
osc_set_preference('schema', '1', Plugin::PAGE, 'INTEGER');
osc_reset_preferences();
Plugin::upgrade();
pin('a site on 0.6.0 gets the wider column on the next request', array('mediumtext', $files), array($column(), $ledger()));
$admin->query("DELETE FROM {$p}t_migration WHERE s_migration LIKE 'lms/0002%'");
pin('running it again on the wide column is safe', array(true, 'mediumtext'), array(MigrationRunner::forPlugin(Plugin::FOLDER)->run()['ok'], $column()));

harness_section('fixtures');
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$tom    = seed_user($admin, 'tom', 'tom@example.test');
$ann    = seed_user($admin, 'ann', 'ann@example.test');
$sheets = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
$spain  = seed_item($admin, $cat, $seller, 'Spanish for Travellers', 0.0);
$mug    = seed_item($admin, $cat, $seller, 'A mug', 9.0);
scratchdb_forget_cache();
Plugin::reset();
$courses = new Courses(new KvStore());
$courses->create($sheets);
$courses->create($spain);
Plugin::reset();
Orders::register();
check('fixtures are there', $courses->find($sheets) !== null && $courses->find($mug) === null);

$place = static function (int $user, array $items) use ($sheets): \mindstellar\billing\Order {
    $order = OrderStore::create($user, 'fake', 39000000, 'USD', 0, array('_kind' => 'goods'));
    OrderLineStore::add($order->getId(), array_map(static fn (int $id): array => array('item_id' => $id, 'title' => 'Item ' . $id, 'qty' => 1, 'unit' => 1, 'amount' => 1), $items));

    return $order;
};
$rows  = static fn (): int => (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_enrolment");
$state = static fn (int $user, int $item): ?string => $scalar("SELECT s_status FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $user AND fk_i_item_id = $item");

harness_section('a paid order');
$order = $place($tom, array($sheets, $mug));
pin('a placed order enrols no one', 0, $rows());
check('the order is paid', Billing::markPaid($order));
osc_job_run(20);
pin('paying enrols the buyer once, in the course only', array(1, Enrolment::ACTIVE), array($rows(), $state($tom, $sheets)));
pin('the row keeps the order', (string) $order->getId(), (string) $scalar("SELECT fk_i_order_id FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $tom"));
pin('the enrol date is UTC now', true, abs(strtotime((string) $scalar("SELECT dt_enrolled FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $tom") . ' UTC') - time()) < 120);
Orders::deliver(OrderStore::find($order->getId()));
pin('the step again makes no second row', 1, $rows());

harness_section('refund');
check('the order is refunded', Billing::refund(OrderStore::find($order->getId())));
osc_job_run(20);
pin('the seat is revoked', Enrolment::REVOKED, $state($tom, $sheets));
Orders::deliver(OrderStore::find($order->getId()));
pin('a replayed step keeps it revoked', Enrolment::REVOKED, $state($tom, $sheets));
Orders::takeBack(OrderStore::find($order->getId()));
pin('and so does taking it back again', Enrolment::REVOKED, $state($tom, $sheets));
$again = $place($tom, array($sheets));
Billing::markPaid($again);
osc_job_run(20);
pin('buying again brings it back on the same row', array(1, Enrolment::ACTIVE, (string) $again->getId()), array($rows(), $state($tom, $sheets), (string) $scalar("SELECT fk_i_order_id FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $tom")));

// Core tries a failed take-back again from 7.3.
if (class_exists(\mindstellar\billing\Fulfilment::class)) {
    harness_section('a refund that cannot take the seat back');
    $sam   = seed_user($admin, 'sam', 'sam@example.test');
    $stuck = $place($sam, array($sheets));
    Billing::markPaid($stuck);
    osc_job_run(20);
    Orders::$reader = static function (int $id): ?array {
        throw new RuntimeException('database gone');
    };
    Orders::$paidReader = Orders::$reader;
    check('the refund itself goes through', Billing::refund(OrderStore::find($stuck->getId())));
    osc_job_run(20);
    $step = static fn (): string => (string) (\mindstellar\billing\Fulfilment::states(OrderStore::find($stuck->getId()))['lms']['state'] ?? '');
    pin('the seat stays and core tries again', array(Enrolment::ACTIVE, 'retrying'), array($state($sam, $sheets), $step()));
    Orders::$reader = Orders::$paidReader = null;
    $admin->query("UPDATE {$p}t_job_queue SET dt_next_run = '2000-01-01 00:00:00' WHERE s_type = 'billing.fulfil'");
    osc_job_run(20);
    pin('the next try takes it back', array(Enrolment::REVOKED, 'undone'), array($state($sam, $sheets), $step()));
}

harness_section('cancel');
$pending = $place($ann, array($sheets));
(new DbEnrolmentStore())->insert($ann, $sheets, $pending->getId(), time());
check('the order is cancelled', OrderStore::cancel($pending->getId()));
pin('the seat of a cancelled order is revoked', Enrolment::REVOKED, $state($ann, $sheets));
pin('tom\'s seat from another order stays', Enrolment::ACTIVE, $state($tom, $sheets));

harness_section('free enrol on the real product');
try {
    $clicked = Plugin::enrolments()->enrolFree($ann, $spain);
    pin('a free course enrols on a click', Enrolment::ACTIVE, $clicked->status);
} catch (EnrolException $e) {
    pin('a free course enrols on a click', 'none', $e->reason());
}
$reason = 'none';
try {
    Plugin::enrolments()->enrolFree($ann, $sheets);
} catch (EnrolException $e) {
    $reason = $e->reason();
}
pin('a paid course is refused', 'priced', $reason);
$variant = static fn (int $item, string $price, string $options): bool => (bool) $admin->query("INSERT INTO {$p}t_item_variant (fk_i_item_id, i_price, s_options) VALUES ({$item}, {$price}, {$options})");
$isFree  = static fn (): bool => \mindstellar\lms\Syllabus::isFree(\mindstellar\lms\Products::find($spain));
pin('a price of 0 is free with Sell online off', true, $isFree());
$variant($spain, 'NULL', 'NULL');
pin('and with it on', true, $isFree());
$admin->query("DELETE FROM {$p}t_item_variant WHERE fk_i_item_id = {$spain}");
$variant($spain, '0', "'{\"Pace\":\"Alone\"}'");
pin('with options that all cost 0 too', true, $isFree());
$variant($spain, '5000000', "'{\"Pace\":\"With a tutor\"}'");
pin('but not with one that costs money', false, $isFree());
pin('and who was enrolled before keeps the course', Enrolment::ACTIVE, Plugin::enrolments()->active($ann, $spain)?->status);
$admin->query("DELETE FROM {$p}t_item_variant WHERE fk_i_item_id = {$spain}");
$racing = (new DbEnrolmentStore())->insert($ann, $spain, null, time());
pin('a second insert for the pair returns the first row', array(1, isset($clicked) ? $clicked->id : 0), array((int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $ann AND fk_i_item_id = $spain"), $racing->id));

harness_section('a refund while the paid hook runs');
$bob   = seed_user($admin, 'bob', 'bob@example.test');
$raced = $place($bob, array($sheets));
// The refund lands after the paid handler read the order and before it stored the seat.
Orders::$reader = static function (int $id): ?array {
    Orders::$reader = null;
    $read = Orders::read($id);
    Billing::refund(OrderStore::find($id));

    return $read;
};
check('the order is paid', Billing::markPaid($raced));
osc_job_run(20);
Orders::$reader = null;
pin('the refunded order leaves no access', array('refunded', Enrolment::REVOKED), array(OrderStore::find($raced->getId())->getStatus(), $state($bob, $sheets)));

harness_section('two paid orders for one course');
$cy     = seed_user($admin, 'cy', 'cy@example.test');
$first  = $place($cy, array($sheets));
$second = $place($cy, array($sheets));
Billing::markPaid($first);
Billing::markPaid($second);
osc_job_run(20);
$holder = static fn (): string => (string) $scalar("SELECT fk_i_order_id FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $cy AND fk_i_item_id = $sheets");
pin('one seat, from the first order', array(1, (string) $first->getId()), array((int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_enrolment WHERE fk_i_user_id = $cy"), $holder()));
Billing::refund(OrderStore::find($first->getId()));
osc_job_run(20);
pin('refunding it moves the seat to the order still paid', array(Enrolment::ACTIVE, (string) $second->getId()), array($state($cy, $sheets), $holder()));
Billing::refund(OrderStore::find($second->getId()));
osc_job_run(20);
pin('refunding that one too takes the seat', Enrolment::REVOKED, $state($cy, $sheets));

harness_section('long progress');
$store = new DbEnrolmentStore();
$long  = $store->insert($tom, $mug, null, time());
$big   = array();
for ($i = 0; $i < 500; $i++) {
    $big[100000 + $i] = array('attempts' => 1, 'score' => 0, 'right' => 0, 'total' => 30, 'passed' => false, 'last' => array('at' => 1, 'right' => 0, 'total' => 30, 'score' => 0, 'wrong' => range(200000 + $i * 30, 200029 + $i * 30)));
}
$mode = (string) \mindstellar\database\Db::scalar('SELECT @@SESSION.sql_mode');
\mindstellar\database\Db::execute("SET SESSION sql_mode = ''");
$store->locked($long->id, static fn (): array => array('progress' => $big, 'done' => 0, 'completedAt' => null));
pin('progress over 64 KB reads back whole, also on a server that is not strict', count($big), count($store->get($long->id)->progress));
$huge = array(1 => array('note' => str_repeat('a', 16777216)));
pin('progress larger than the column is not written', array(null, count($big)), array($store->locked($long->id, static fn (): array => array('progress' => $huge, 'done' => 0, 'completedAt' => null)), count($store->get($long->id)->progress)));
\mindstellar\database\Db::execute('SET SESSION sql_mode = ?', array($mode));

harness_section('a removed course');
$dee  = seed_user($admin, 'dee', 'dee@example.test');
$done = $store->insert($dee, $sheets, null, time());
$store->locked($done->id, static fn (): array => array('progress' => array(5 => array('done' => time())), 'done' => 4, 'completedAt' => time(), 'certCode' => 'abcdef0123456789'));
$r = \mindstellar\lms\Admin\CourseActions::run('remove-course', array('course' => $sheets, 'section' => 0, 'outline' => '', 'certificate' => false));
pin('the course is removed', true, $r['ok']);
pin('its student keeps access, with progress, date and certificate cleared', array('status' => 'active', 'done' => '0', 'progress' => null, 'completed' => null, 'code' => null), $admin->query("SELECT s_status AS status, i_done AS done, s_progress AS progress, dt_completed AS completed, s_cert_code AS code FROM {$p}t_lms_enrolment WHERE pk_i_id = {$done->id}")->fetch_assoc());
pin('the old certificate no longer reads', null, $store->byCode('abcdef0123456789'));
pin('a seat in a product that is no course is left alone', count($big), count($store->get($long->id)->progress));

harness_section('delete and uninstall');
Plugin::onItemDeleted($spain);
pin('a deleted course product takes its seats', 0, (int) $scalar("SELECT COUNT(*) FROM {$p}t_lms_enrolment WHERE fk_i_item_id = $spain"));
Plugin::uninstall();
pin('uninstall drops the table', 0, $table());
pin('and clears the ledger rows', 0, $ledger());
pin('and the schema version', 0, (int) $scalar("SELECT COUNT(*) FROM {$p}t_preference WHERE s_section = 'lms' AND s_name = 'schema'"));

exit(harness_result());
