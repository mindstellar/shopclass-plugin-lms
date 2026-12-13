<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** TeacherPolicy with stand-in role and owner lookups, Editor, and a draft going live when its product is enabled. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\Editor;
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherPolicy;

const TESS = 7;
const TARA = 8;
const TIM  = 9;

$store = fresh();
$state = static function (int $id, string $state, ?int $owner) use ($store, &$owners): void {
    Plugin::courses()->save(new Course($id, false, array(), '', array(), $state));
    $owners[$id] = $owner;
};
/** @var array<int,?int> $owners product id => owner */
$owners = array(40 => TESS);
$state(10, Course::DRAFT, TESS);
$state(11, Course::LIVE, TESS);
$state(12, '', TESS);
$state(20, Course::DRAFT, TARA);
$state(30, Course::DRAFT, TIM);
$state(31, '', null);
$teachers = array(TESS, TARA);
$calls          = array('role' => 0);
$items          = new MemoryItems();
$items->owners  = &$owners;
$items->enabled = array(11 => true);
$policy         = new TeacherPolicy(
    $store,
    $items,
    static function (int $user) use (&$teachers, &$calls): bool {
        $calls['role']++;

        return in_array($user, $teachers, true);
    }
);
$course = static fn (int $id): Course => Plugin::courses()->find($id);

harness_section('who is a teacher');
pin('a teacher', true, $policy->isTeacher(TESS));
pin('a user without the role', false, $policy->isTeacher(TIM));
pin('user id 0, even when the role lookup would say yes', false, (new TeacherPolicy($store, new MemoryItems(), static fn (): bool => true))->isTeacher(0));

harness_section('owns');
pin('an own course', true, $policy->owns(TESS, 10));
pin('another teacher\'s course', false, $policy->owns(TESS, 20));
pin('a course with no owner', false, $policy->owns(TESS, 31));
pin('an own product that is not a course', false, $policy->owns(TESS, 40));
pin('a product id with no row', false, $policy->owns(TESS, 99));
pin('a user who lost the role still owns the row', true, $policy->owns(TIM, 30));
pin('user id 0', false, $policy->owns(0, 31));

harness_section('mayEdit');
pin('an own draft', true, $policy->mayEdit(TESS, $course(10)));
pin('an own live course', false, $policy->mayEdit(TESS, $course(11)));
pin('an own course with no state', false, $policy->mayEdit(TESS, $course(12)));
pin('another teacher\'s draft', false, $policy->mayEdit(TESS, $course(20)));
pin('an own draft once the role is gone', false, $policy->mayEdit(TIM, $course(30)));
$posing = new Course(20, false, array(), '', array(), Course::DRAFT);
pin('a course object naming another product is checked against that product\'s owner', false, $policy->mayEdit(TESS, $posing));
$items->enabled[10] = true;
pin('an own draft whose product was put on the shop another way', false, $policy->mayEdit(TESS, $course(10)));
pin('and opening it says it is locked', TeacherPolicy::LOCKED, $policy->verdict(TESS, 10));
$items->enabled[10] = false;

harness_section('verdict');
pin('an own draft', TeacherPolicy::EDIT, $policy->verdict(TESS, 10));
pin('an own live course', TeacherPolicy::LOCKED, $policy->verdict(TESS, 11));
pin('an own course the admin made', TeacherPolicy::LOCKED, $policy->verdict(TESS, 12));
pin('another teacher\'s draft', TeacherPolicy::NONE, $policy->verdict(TESS, 20));
pin('an own product that is not a course', TeacherPolicy::NONE, $policy->verdict(TESS, 40));
pin('the role gone', TeacherPolicy::NONE, $policy->verdict(TIM, 30));

harness_section('coursesOf');
pin('newest first, courses only', array(12, 11, 10), array_keys($policy->coursesOf(TESS)));
pin('the courses come with them', array(Course::DRAFT), array_values(array_map(static fn (Course $c): string => $c->state, array_slice($policy->coursesOf(TESS), 2, 1))));
pin('nobody', array(), $policy->coursesOf(0));
$count = static function (int $n) use ($store, $policy, $items, &$owners): array {
    for ($i = 0; $i < $n; $i++) {
        $owners[1000 + $n * 100 + $i] = 50 + $n;
        Plugin::courses()->save(new Course(1000 + $n * 100 + $i));
    }
    $items->calls['ids']     = 0;
    $store->reads['getMany'] = 0;
    $store->reads['get']     = 0;
    $got = $policy->coursesOf(50 + $n);

    return array(count($got), $items->calls['ids'], $store->reads['getMany'], $store->reads['get']);
};
pin('3 courses: one list of ids and one read of the courses', array(3, 1, 1, 0), $count(3));
pin('30 courses: the same', array(30, 1, 1, 0), $count(30));

harness_section('closed');
pin('a teacher', false, $policy->closed(TESS));
pin('the role taken, a draft owned', true, $policy->closed(TIM));
$owners[32] = 60;
Plugin::courses()->save(new Course(32));
pin('a member who owns only a course the admin gave them', false, $policy->closed(60));
pin('a member with nothing', false, $policy->closed(61));

harness_section('Editor');
pin('admin', array(true, 0), array(Editor::admin()->isAdmin(), Editor::admin()->userId()));
pin('teacher', array(false, TESS), array(Editor::teacher(TESS)->isAdmin(), Editor::teacher(TESS)->userId()));
pin('a teacher editor of user 0 is no admin', array(false, 0), array(Editor::teacher(0)->isAdmin(), Editor::teacher(0)->userId()));

harness_section('the product is enabled');
Role::onItemEnabled(10);
pin('a draft goes live', Course::LIVE, $course(10)->state);
pin('under the course lock', true, in_array(\mindstellar\lms\Courses::lockName(10), $store->locks, true));
pin('and the teacher may no longer edit it', false, $policy->mayEdit(TESS, $course(10)));
$before = $store->rows;
Role::onItemEnabled(12);
Role::onItemEnabled(11);
Role::onItemEnabled(40);
Role::onItemEnabled('31');
pin('a course with no state, a live course and a product that is no course are left alone', $before, $store->rows);

$busy = new class ($store) implements Store {
    public function __construct(private Store $inner)
    {
    }

    public function get(string $group, string $key): mixed
    {
        return $this->inner->get($group, $key);
    }

    public function getMany(string $group, array $keys): array
    {
        return $this->inner->getMany($group, $keys);
    }

    public function set(string $group, string $key, mixed $value): void
    {
        $this->inner->set($group, $key, $value);
    }

    public function delete(string $group, string $key): bool
    {
        return $this->inner->delete($group, $key);
    }

    public function page(string $group, int $limit, ?string $after = null): array
    {
        return $this->inner->page($group, $limit, $after);
    }

    public function nextId(): int
    {
        return $this->inner->nextId();
    }

    public function deleteGroup(string $group): int
    {
        return $this->inner->deleteGroup($group);
    }

    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed
    {
        return $busy();
    }
};
Plugin::reset();
Plugin::$store = $busy;
Role::onItemEnabled(20);
pin('a lock held by another save still puts the draft live', Course::LIVE, Plugin::courses()->find(20)->state);

exit(harness_result());
