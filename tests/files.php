<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The digital_goods_access filter against Digital Goods' own Access class, read from its checkout
 * (DIGITAL_GOODS, or ../shopclass-plugin-digital-goods). Skips when it is not there, fails under REQUIRE_CORE=1.
 */

require __DIR__ . '/lib/access-fixture.php';

use mindstellar\lms\Files;
use mindstellar\lms\Plugin;

$dg = rtrim(getenv('DIGITAL_GOODS') ?: dirname(__DIR__, 2) . '/shopclass-plugin-digital-goods', '/');
if (!is_file($dg . '/src/Access.php')) {
    echo "SKIP  Digital Goods not found (DIGITAL_GOODS)\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}

$GLOBALS['t'] = array('user' => 0, 'paid' => array(), 'filters' => array(), 'rows' => array(), 'owners' => array());

function osc_add_filter($name, $fn, $priority = 5)
{
    $GLOBALS['t']['filters'][$name][] = $fn;
}
function osc_add_hook($name, $fn, $priority = 5)
{
}
function osc_apply_filter($name, $value, ...$args)
{
    foreach ($GLOBALS['t']['filters'][$name] ?? array() as $fn) {
        $value = $fn($value, ...$args);
    }

    return $value;
}
function osc_is_web_user_logged_in()
{
    return $GLOBALS['t']['user'] > 0;
}
function osc_logged_user_id()
{
    return $GLOBALS['t']['user'];
}
function osc_order_bought(int $userId, int $itemId): bool
{
    return in_array(array($userId, $itemId), $GLOBALS['t']['paid'], true);
}
function osc_db_select_one($sql, $params = array())
{
    foreach ($GLOBALS['t']['rows'] as $row) {
        if ($row['s_token'] === ($params[0] ?? null)) {
            return $row;
        }
    }

    return null;
}
function osc_route_url($id, $args = array())
{
    return 'https://shop.test/digital-goods/download/' . ($args['key'] ?? '');
}
class Item
{
    public static function getInstance(): self
    {
        return new self();
    }

    public function findByPrimaryKey($id)
    {
        return array('pk_i_id' => (int) $id, 'fk_i_user_id' => $GLOBALS['t']['owners'][(int) $id] ?? null);
    }
}

if (!defined('DB_TABLE_PREFIX')) {
    define('DB_TABLE_PREFIX', 'oc_');
}
foreach (array('Plugin', 'Files', 'Access') as $class) {
    require_once $dg . '/src/' . $class . '.php';
}

use mindstellar\digitalgoods\Access as DgAccess;

if (!defined(DgAccess::class . '::FILTER')) {
    echo "FAIL  Digital Goods has no digital_goods_access filter (needs 2.5.0)\n";
    exit(1);
}

$f   = lms_access_fixture();
$u   = $f['users'];
$row = static fn (int $id, int $item, string $tok): array => array('pk_i_id' => $id, 'fk_i_item_id' => $item, 's_name' => 'f' . $id, 's_token' => str_repeat($tok, 32), 'i_size' => 1);
$GLOBALS['t']['rows'] = array(
    $row(501, 10, 'a'), // on the open lesson
    $row(502, 10, 'b'), // only on the drip-7 lesson
    $row(504, 10, 'd'), // on no lesson
    $row(601, 20, 'e'), // a mug's manual: not a course
);
Files::$finder = static fn (int $itemId): array => array_values(array_filter($GLOBALS['t']['rows'], static fn (array $r): bool => $r['fk_i_item_id'] === $itemId));
\mindstellar\lms\Access::$clock = static fn (): int => $f['enrolledAt'] + 86400;
\mindstellar\lms\Access::$owner = static fn (int $user, int $item): bool => $user > 0 && ($GLOBALS['t']['owners'][$item] ?? 0) === $user;
Files::register();
pin('the filter name matches Digital Goods', DgAccess::FILTER, Files::FILTER);
pin('a course product lists no files on its page, any other product does', array(false, true), array(osc_apply_filter('digital_goods_listed', true, 10), osc_apply_filter('digital_goods_listed', true, 20)));
check('Files::available() sees the filter', Files::available());

$get = static function (int $user, string $tok, string $rule): int {
    $GLOBALS['t']['user'] = $user;
    $GLOBALS['prefs']['digital_goods']['access'] = $rule;

    return DgAccess::forKey(str_repeat($tok, 32))[0];
};

harness_section('the enrolled student');
foreach (array('anyone', 'registered', 'buyer', 'seller') as $rule) {
    pin("$rule: an open lesson's file", 200, $get($u['student'], 'a', $rule));
    pin("$rule: a file only on a locked lesson", 403, $get($u['student'], 'b', $rule));
    pin("$rule: a file on no lesson", 200, $get($u['student'], 'd', $rule));
}

harness_section('everyone else is refused under every rule');
$GLOBALS['t']['paid'] = array(array($u['stranger'], 20), array($u['revoked'], 10));
$who = array('signed out' => 0, 'stranger with a paid order for another product' => $u['stranger'], 'student of another course' => $u['otherStudent'], 'revoked student with a paid order' => $u['revoked']);
foreach (array('anyone', 'registered', 'buyer') as $rule) {
    foreach ($who as $label => $user) {
        pin("$rule: $label", array(403, 403), array($get($user, 'a', $rule), $get($user, 'd', $rule)));
    }
}
$GLOBALS['t']['user'] = $u['stranger'];
check('the listing as a whole: stranger refused', !DgAccess::allows(10));
$GLOBALS['t']['user'] = $u['student'];
check('the listing as a whole: student allowed', DgAccess::allows(10));

harness_section('a product that is not a course keeps Digital Goods\' answer');
pin('anyone: signed out', 200, $get(0, 'e', 'anyone'));
pin('registered: signed out', 403, $get(0, 'e', 'registered'));
pin('registered: signed in', 200, $get($u['stranger'], 'e', 'registered'));
pin('buyer: paid', 200, $get($u['stranger'], 'e', 'buyer'));
pin('buyer: not paid', 403, $get($u['student'], 'e', 'buyer'));

harness_section('rows without an id, as the API list sends them');
$GLOBALS['prefs']['digital_goods']['access'] = 'registered';
$noId = static fn (string $tok): array => array('fk_i_item_id' => 10, 's_name' => 'x', 's_token' => str_repeat($tok, 32));
pin('found by token: open', true, DgAccess::answer(10, $u['student'], null, $noId('a')));
pin('found by token: locked', false, DgAccess::answer(10, $u['student'], null, $noId('b')));
pin('an unknown row is refused', false, DgAccess::answer(10, $u['student'], null, $noId('z')));
pin('a row of another listing is refused', false, DgAccess::answer(10, $u['student'], null, $row(601, 20, 'e')));

harness_section('a pending upload and the course owner');
$GLOBALS['prefs']['digital_goods']['access'] = 'registered';
$GLOBALS['t']['owners'][10] = 30;
Plugin::store()->set(\mindstellar\lms\DraftStore::GROUP, 'f10', array('added' => array(504), 'removed' => array()));
pin('the course list leaves the pending file out', array(501, 502), array_column(Files::ofCourse(10), 'id'));
pin('the editor list keeps it', array(501, 502, 504), array_column(Files::ofCourse(10, true), 'id'));
pin('student: the pending file is refused', 403, $get($u['student'], 'd', 'registered'));
pin('student: a live file still opens', 200, $get($u['student'], 'a', 'registered'));
pin('owner: the pending file', 200, $get(30, 'd', 'registered'));
pin('owner: a file on a locked lesson', 200, $get(30, 'b', 'registered'));
pin('owner: found by token in a row without an id', true, DgAccess::answer(10, 30, null, $noId('d')));
pin('owner: a row of another listing is refused', false, DgAccess::answer(10, 30, null, $row(601, 20, 'e')));
$GLOBALS['t']['user'] = 30;
check('owner: the listing as a whole', DgAccess::allows(10));
pin('a stranger is not the owner', 403, $get($u['stranger'], 'd', 'registered'));
Plugin::store()->delete(\mindstellar\lms\DraftStore::GROUP, 'f10');
pin('once approved the student gets it', 200, $get($u['student'], 'd', 'registered'));

harness_section('revoked after buying');
\mindstellar\lms\Shop\Orders::$paidReader = static fn (): array => array();
Plugin::enrolments()->onRevoked(1);
pin('the refunded student loses the file', 403, $get($u['student'], 'a', 'anyone'));

exit(harness_result());
