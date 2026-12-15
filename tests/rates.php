<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The share of each teacher: the site rate, an own rate, bad input, and the kept headline. */

require __DIR__ . '/lib/front.php';

use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;

const ANA = 7;
const TOM = 8;
const SAM = 9;

$store   = fresh();
$policy  = new TeacherPolicy($store, new MemoryItems(), static fn (int $user): bool => true);
$none    = static fn (array $ids): array => array();
$profile = new Profile($store, $policy, $none, $none, $none);
$rates   = new Rates($profile, new TeacherSettings());

harness_section('the site rate');
unset($GLOBALS['prefs']['lms']);
pin('nothing saved gives 70 % in basis points', array(ANA => 7000), $rates->forTeachers(array(ANA)));
osc_set_preference('teacher_share_percent', '55', 'lms');
pin('a site rate of 55 gives 5500', array(ANA => 5500, TOM => 5500), $rates->forTeachers(array(ANA, TOM)));

harness_section('an own rate');
pin('saving 80 works', null, $rates->set(ANA, '80'));
pin('it wins over the site rate, the others keep the site rate', array(ANA => 8000, TOM => 5500, SAM => 5500), $rates->forTeachers(array(ANA, TOM, SAM)));
pin('it is marked custom, the others are not', array(true, false), array($rates->isCustom(ANA), $rates->isCustom(TOM)));
pin('0 is a real own rate', array(null, 0, true), array($rates->set(TOM, '0'), $rates->forTeachers(array(TOM))[TOM] ?? null, $rates->isCustom(TOM)));
pin('an empty one goes back to the site rate', array(null, 5500, false), array($rates->set(TOM, ''), $rates->forTeachers(array(TOM))[TOM] ?? null, $rates->isCustom(TOM)));
$store->reads['getMany'] = 0;
$rates->forTeachers(array(ANA, TOM, SAM));
pin('three teachers are read in one store read', 1, $store->reads['getMany']);

harness_section('bad input');
foreach (array('-1', '101', '8.5', 'abc', '1e2') as $bad) {
    pin('"' . $bad . '" is refused and the old 80 stays', array('Enter a number from 0 to 100.', 8000), array($rates->set(ANA, $bad), $rates->forTeachers(array(ANA))[ANA] ?? null));
}

harness_section('other kept keys');
$headline = new Profile($store, $policy, $none, $none, $none);
$headline->saveHeadline(ANA, 'Spanish teacher');
$rates->set(ANA, '60');
pin('setting a rate keeps the headline', array('Spanish teacher', 6000), array($profile->headline(ANA), $rates->forTeachers(array(ANA))[ANA]));
$profile->saveHeadline(ANA, '');
pin('clearing the headline keeps the rate', array('', 6000), array($profile->headline(ANA), $rates->forTeachers(array(ANA))[ANA]));
$rates->set(ANA, '');
pin('clearing both leaves no row', array(), $store->rows['lms_teacher'] ?? array());

exit(harness_result());
