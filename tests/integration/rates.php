<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Teacher rates against real core: the site setting, an own rate in the real key-value table,
 * and the headline surviving both.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/rates.php
 */

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';

use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Profile;

$database = 'osc_lms_rates_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();
$ana = seed_user($admin, 'ana', 'ana@example.test');
$tom = seed_user($admin, 'tom', 'tom@example.test');
$sam = seed_user($admin, 'sam', 'sam@example.test');
lms_teacher_give($ana, $boss);
$kv  = static function () use ($admin, $p): array {
    $out = array();
    $res = $admin->query("SELECT s_key, s_value FROM {$p}t_key_value WHERE s_group = 'lms_teacher' ORDER BY s_key");
    while ($row = $res->fetch_assoc()) {
        $out[(int) $row['s_key']] = json_decode((string) $row['s_value'], true);
    }

    return $out;
};

$rates = Rates::real();

harness_section('the site rate');
osc_set_preference('teacher_share_percent', '', Plugin::PAGE);
pin('nothing saved gives 7000', array($ana => 7000), $rates->forTeachers(array($ana)));
osc_set_preference('teacher_share_percent', '55', Plugin::PAGE);
pin('a site rate of 55 gives 5500', array($ana => 5500, $tom => 5500), $rates->forTeachers(array($ana, $tom)));

harness_section('an own rate');
pin('saving 80 works', null, $rates->set($ana, '80'));
pin('the real key-value row holds it', array($ana => array('rate' => 80)), $kv());
pin('it wins for Ana only', array($ana => 8000, $tom => 5500, $sam => 5500), $rates->forTeachers(array($ana, $tom, $sam)));
pin('a bad value is refused and nothing changes', array('Enter a number from 0 to 100.', array($ana => array('rate' => 80))), array($rates->set($ana, '101'), $kv()));
Profile::real()->saveHeadline($ana, 'Spanish teacher');
pin('a headline saved next to it keeps the rate', array('rate' => 80, 'headline' => 'Spanish teacher'), $kv()[$ana] ?? null);
$rates->set($ana, '');
pin('clearing the rate keeps the headline and goes back to the site rate', array(array('headline' => 'Spanish teacher'), 5500), array($kv()[$ana] ?? null, $rates->forTeachers(array($ana))[$ana]));
pin('a changed site rate moves a teacher without an own rate', array($ana => 6000), (static function () use ($rates, $ana) {
    osc_set_preference('teacher_share_percent', '60', Plugin::PAGE);

    return $rates->forTeachers(array($ana));
})());

exit(harness_result());
