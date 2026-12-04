<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The settings page declaration: the check limit field and the sample link under the counts tick. */

require __DIR__ . '/lib/front.php';

use mindstellar\lms\Certificates;
use mindstellar\lms\Courses;
use mindstellar\lms\Plugin;

$store = fresh();
$page  = require __DIR__ . '/../settings.php';
$field = static function (string $name) use ($page): ?array {
    foreach ($page['groups'] as $group) {
        foreach ($group['fields'] as $spec) {
            if ($spec['name'] === $name) {
                return $spec + array('group' => $group['title']);
            }
        }
    }

    return null;
};
$names = array();
foreach ($page['groups'] as $group) {
    $names = array_merge($names, array_column($group['fields'], 'name'));
}

harness_section('fields');
sort($names);
$saved = Plugin::SETTINGS;
sort($saved);
pin('every field is a setting uninstall removes, and the other way round', $saved, $names);
$limit = $field('check_limit');
pin('the check limit is a number in the Certificate group, 30 unless changed, never below 0', array('number', 'Certificate', 30, 0), array($limit['type'] ?? '', $limit['group'] ?? '', $limit['default'] ?? null, $limit['min'] ?? null));
pin('its default is the limit the check uses when nothing is saved', Certificates::DEFAULT_LIMIT, $limit['default'] ?? null);
$students = $field('show_students');
pin('the student count switch is a tick in its own group, on unless changed', array('checkbox', 'Course page', true), array($students['type'] ?? '', $students['group'] ?? '', $students['default'] ?? null));

harness_section('the sample link');
$help = $field('show_counts')['help_html'] ?? null;
check('the help is worked out when the form is drawn', $help instanceof Closure);
$courses = new Courses($store);
$courses->create(7);
$plain = $help();
check('with no course that gives certificates there is the help and no link', str_contains($plain, 'always shown') && !str_contains($plain, '<a '), $plain);
foreach (array(9, 12) as $id) {
    $course              = $courses->create($id);
    $course->certificate = true;
    $courses->save($course);
}
Plugin::reset();
Plugin::$store = $store;
$linked = $help();
check('with one it links the sample of the first such course, in a new tab', str_contains($linked, '<a href="' . osc_esc_html(Certificates::sheetUrl(9)) . '" target="_blank" rel="noopener">See a sample certificate</a>'), $linked);
pin('and only that one', 1, substr_count($linked, '<a '));
check('the help text stays', str_starts_with($linked, $plain), $linked);

exit(harness_result());
