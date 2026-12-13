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
use mindstellar\lms\Teacher\TeacherSettings;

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
    // A custom field only draws; it stores nothing.
    $names = array_merge($names, array_column(array_filter($group['fields'], static fn (array $f): bool => $f['type'] !== 'custom'), 'name'));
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

harness_section('teacher settings');
$tree = static fn (): array => array(
    array('pk_i_id' => 1, 's_name' => 'Languages', 'categories' => array(
        array('pk_i_id' => 2, 's_name' => 'Spanish', 'categories' => array()),
        array('pk_i_id' => 3, 's_name' => 'French', 'categories' => array()),
    )),
    array('pk_i_id' => 4, 's_name' => 'Design', 'categories' => array()),
);
$teach = new TeacherSettings($tree);
unset($GLOBALS['prefs']['lms']);
pin('the share is 70 until one is saved', 70, $teach->share());
pin('every enabled category is offered until some are ticked', array(1 => 'Languages', 2 => 'Spanish', 3 => 'French', 4 => 'Design'), $teach->categories());
check('and every one is allowed', $teach->allows(3) && $teach->allows(4));
pin('each category knows how deep it sits, for the indented list', array(1 => 0, 2 => 1, 3 => 1, 4 => 0), $teach->depths());
osc_set_preference('teacher_share_percent', '55', 'lms');
pin('a saved share of 55 is read back', 55, $teach->share());
foreach (array('-1', '101', 'abc', '5.5', '1000') as $bad) {
    pin('"' . $bad . '" is refused with the mockup\'s words', 'Enter a number from 0 to 100.', TeacherSettings::shareError($bad));
}
foreach (array('0', '100', '70', '') as $good) {
    pin('"' . $good . '" is accepted', null, TeacherSettings::shareError($good));
}
osc_set_preference('teacher_share_percent', '120', 'lms');
pin('a stored share out of range reads as 70', 70, $teach->share());
osc_set_preference('teacher_share_percent', '', 'lms');
pin('an empty one reads as 70', 70, $teach->share());
$field = $field('teacher_share_percent');
pin('the form field refuses a bad share through its own rule', array('Enter a number from 0 to 100.', null), array($field['validate']('101'), $field['validate']('0')));

osc_set_preference('teacher_category_ids', '2,4', 'lms');
pin('ticked categories limit what is offered', array(2 => 'Spanish', 4 => 'Design'), $teach->categories());
check('allows follows the ticks', $teach->allows(2) && !$teach->allows(3) && !$teach->allows(1));
osc_set_preference('teacher_category_ids', '2,99', 'lms');
pin('a ticked category that is gone or disabled is not offered', array(2 => 'Spanish'), $teach->categories());
check('and is not allowed', !$teach->allows(99));
osc_set_preference('teacher_category_ids', '99', 'lms');
pin('only gone ones ticked offers nothing', array(), $teach->categories());
osc_set_preference('teacher_category_ids', '', 'lms');
check('none ticked allows all again', $teach->allows(1) && $teach->allows(4));
pin('the ticks read from a post keep only real ids, once, in order', '2,4', TeacherSettings::listFrom(array('4', '2', '2', '99', 'x', '-3', array('1')), array(1 => 2, 2 => 4)));
pin('no ticks save an empty list', '', TeacherSettings::listFrom(array(), array(2, 4)));

harness_section('uninstall removes both');
osc_set_preference('teacher_share_percent', '55', 'lms');
osc_set_preference('teacher_category_ids', '2', 'lms');
Plugin::uninstall();
pin('both preferences are gone', array('', ''), array(osc_get_preference('teacher_share_percent', 'lms'), osc_get_preference('teacher_category_ids', 'lms')));
pin('and the share reads as 70 again', 70, $teach->share());

exit(harness_result());
