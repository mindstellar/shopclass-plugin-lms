<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * CourseDetails refusals that never reach core: who may make or change a course, and the plugin's own checks.
 * The product writes need core and run in tests/integration/course-details.php.
 */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;

const TESS = 7;
const TARA = 8;
const MO   = 9;

$store  = fresh();
$owners = array(10 => TESS, 11 => TESS, 12 => TESS, 20 => TARA);
Plugin::courses()->save(new Course(10, false, array(), '', array('Bread'), Course::DRAFT));
Plugin::courses()->save(new Course(11, false, array(), '', array(), Course::LIVE));
Plugin::courses()->save(new Course(12));
Plugin::courses()->save(new Course(20, false, array(), '', array(), Course::DRAFT));
$items         = new MemoryItems();
$items->owners = $owners;
$policy        = new TeacherPolicy($store, $items, static fn (int $user): bool => in_array($user, array(TESS, TARA), true));
$settings = new TeacherSettings(static fn (): array => array(
    array('pk_i_id' => 3, 's_name' => 'Languages'),
    array('pk_i_id' => 4, 's_name' => 'Cooking'),
));
osc_set_preference('teacher_category_ids', '3', Plugin::PAGE);
$details = new CourseDetails(Plugin::courses(), $policy, $settings);
$in      = static fn (array $extra = array()): array => $extra + array(
    'title' => 'Bread at home', 'description' => 'Six lessons.', 'category' => 3, 'price' => '',
    'learn' => '', 'certificate' => false, 'photo' => null,
);
$rows = static fn (): array => $store->rows;

harness_section('who may make a course');
$before = $rows();
pin('a member', EditResult::NOT_FOUND, $details->create(Editor::teacher(MO), $in())->code);
pin('user id 0', EditResult::NOT_FOUND, $details->create(Editor::teacher(0), $in())->code);
pin('an admin editor: teachers only in this phase', EditResult::NOT_FOUND, $details->create(Editor::admin(), $in())->code);
pin('nothing was written', $before, $rows());

harness_section('the plugin\'s own checks');
$bad = $details->create(Editor::teacher(TESS), $in(array('title' => '  ', 'category' => 4)));
pin('no title and a category teachers may not use', array(false, EditResult::INVALID, array('title', 'category')), array($bad->ok, $bad->code, array_keys($bad->errors)));
pin('category 0', array('category'), array_keys($details->create(Editor::teacher(TESS), $in(array('category' => 0)))->errors));
pin('nothing was written', $before, $rows());

harness_section('who may change a course');
foreach (array(
    'another teacher\'s draft'          => array(TESS, 20),
    'an own live course'                => array(TESS, 11),
    'an own course the admin made'      => array(TESS, 12),
    'a member naming a draft'           => array(MO, 10),
    'a course that does not exist'      => array(TESS, 999),
) as $label => [$user, $id]) {
    pin($label . ': save', EditResult::NOT_FOUND, $details->save(Editor::teacher($user), $id, $in(array('learn' => 'Mine now', 'certificate' => true)))->code);
    pin($label . ': read', null, $details->read(Editor::teacher($user), $id));
}
pin('an admin editor', array(EditResult::NOT_FOUND, null), array($details->save(Editor::admin(), 10, $in())->code, $details->read(Editor::admin(), 10)));
pin('an own draft with no title is checked first', array('title'), array_keys($details->save(Editor::teacher(TESS), 10, $in(array('title' => '')))->errors));
pin('no course changed', $before, $rows());

harness_section('a course put live after the first check');
require_once __DIR__ . '/lib/RacingStore.php';
$flipping         = new RacingStore($store);
$flipping->before = static function (): void {
    $course        = Plugin::courses()->find(10);
    $course->state = Course::LIVE;
    Plugin::courses()->save($course);
};
$raced = (new CourseDetails(new \mindstellar\lms\Courses($flipping), $policy, $settings))->save(Editor::teacher(TESS), 10, $in(array('learn' => 'Raced')));
pin('the check under the lock refuses it', EditResult::NOT_FOUND, $raced->code);
pin('and the course facts are unchanged', array('Bread'), Plugin::courses()->find(10)->learn);

exit(harness_result());
