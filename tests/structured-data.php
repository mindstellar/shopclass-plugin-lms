<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Course node and its registration in core's listing types.
 * Needs a core checkout (SHOPCLASS_CORE, or ../shopclass) with the listing type event.
 */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\StructuredData;
use mindstellar\seo\event\ListingTypesCollecting;
use mindstellar\seo\ListingFacts;
use mindstellar\seo\ListingTypes;

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (is_file($core . '/oc-includes/vendor/autoload.php')) {
    require_once $core . '/oc-includes/vendor/autoload.php';
}
if (!class_exists(ListingTypesCollecting::class)) {
    echo "SKIP  no core checkout with the listing types\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}

$facts = static fn (array $over = array()): ListingFacts => new ListingFacts(...($over + array(
    'id' => 9, 'categoryId' => 3, 'title' => 'Bread at home', 'description' => 'Six lessons.',
    'url' => 'https://example.test/bread', 'photos' => array('https://example.test/a.jpg'),
    'priceMinor' => 4900, 'currency' => 'USD',
)));
$live = new Course(9, false, array(), '', array(), Course::LIVE);

harness_section('registration');
$event = new ListingTypesCollecting();
StructuredData::register($event);
pin('the course type is added', true, isset($event->types()['course']));
pin('it can claim a listing', true, isset($event->types()['course']['claims']));
pin('it shows in the options', true, isset((new ListingTypes($event->types()))->options()['course']));

harness_section('the node');
$paid = StructuredData::node($facts(), $live, 'Bakery School', 'https://example.test/');
pin('a paid course', array('Course', 'Bread at home', '49.00', 'Paid', 'Online'), array(
    $paid['@type'], $paid['name'], $paid['offers']['price'], $paid['offers']['category'], $paid['hasCourseInstance']['courseMode'],
));
pin('the provider is the site', array('Bakery School', 'https://example.test/'), array($paid['provider']['name'], $paid['provider']['url']));
$free = StructuredData::node($facts(array('priceMinor' => null)), $live, 'Bakery School', 'https://example.test/');
pin('a free course', array('0.00', 'Free'), array($free['offers']['price'], $free['offers']['category']));
$cheapest = StructuredData::node($facts(array('variants' => array('count' => 2, 'lowMinor' => 1000, 'highMinor' => 2000, 'sku' => null, 'inStock' => true))), $live, 'S', 'https://example.test/');
pin('the most a buyer can pay', '20.00', $cheapest['offers']['price']);
pin('an unpublished course prints nothing', null, StructuredData::node($facts(), new Course(9, false, array(), '', array(), Course::DRAFT), 'S', 'https://example.test/'));
pin('a listing that is not a course prints nothing', null, StructuredData::node($facts(), null, 'S', 'https://example.test/'));

harness_section('the claim');
pin('a published course is claimed', true, StructuredData::claims($live));
pin('a draft is not', false, StructuredData::claims(new Course(9, false, array(), '', array(), Course::DRAFT)));
pin('a listing with no course is not', false, StructuredData::claims(null));

exit(harness_result());
