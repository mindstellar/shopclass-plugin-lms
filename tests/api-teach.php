<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The teacher API's pure methods on memory stores: who is refused before any read, and the course fields. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\ApiRefusal;
use mindstellar\lms\ApiRoutes;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Api;
use mindstellar\lms\Teacher\CourseRows;
use mindstellar\lms\Teacher\Students;
use mindstellar\lms\Teacher\TeacherPolicy;

if (!function_exists('osc_route_url')) {
    function osc_route_url($route, $args = array())
    {
        return 'https://example.test/' . $route . '/' . implode('/', $args);
    }
}

/** What a call did: array('ok', answer) or array(problem code, sentence). */
function teach_try(Closure $fn): array
{
    try {
        return array('ok', $fn());
    } catch (ApiRefusal $e) {
        return array($e->problem, $e->getMessage());
    }
}

$store = fresh();
$live  = new Course(20, false, array(), '', array(), Course::LIVE);
$live->editedAt = '2026-12-01 10:30:00';
$live->note     = 'ADMIN-NOTE-SECRET';
Plugin::courses()->save($live);
Plugin::courses()->save(new Course(10, false, array(), '', array(), Course::DRAFT));
Plugin::courses()->save(new Course(30, false, array(), '', array(), Course::DRAFT));
$owners  = array(10 => 7, 20 => 7, 30 => 8);
$enabled = array(20 => true);
$items   = new MemoryItems();
$items->owners  = &$owners;
$items->enabled = &$enabled;
$teachers = array(7 => true, 8 => true, 9 => true);
$policy   = new TeacherPolicy($store, $items, static function (int $id) use (&$teachers): bool {
    return $teachers[$id] ?? false;
});
$rows = new CourseRows(
    $policy,
    $items,
    static fn (array $ids): array => array_intersect_key(array(
        10 => array('title' => 'Bread', 'price' => null, 'live' => false, 'url' => '', 'image' => ''),
        20 => array('title' => 'Cheese <b>101</b>', 'price' => 2500000, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/20', 'image' => ''),
    ), array_flip($ids)),
    static fn (array $ids): array => array(20 => 4),
    static fn (string $utc): string => $utc === '' ? '' : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($utc . ' UTC')),
    static fn (int $micros, string $code): string => ''
);
$api = new Api($policy, new Students($policy, Plugin::lessons()), $rows);

harness_section('own courses');
[$status, $list] = teach_try(static fn (): array => $api->courses(7));
pin('newest first, with the fixed fields', array('ok', array(
    array('id' => 20, 'title' => 'Cheese <b>101</b>', 'state' => CourseRows::ROW_ON_SHOP, 'published' => true, 'students' => 4, 'edited_at' => '2026-12-01T10:30:00Z'),
    array('id' => 10, 'title' => 'Bread', 'state' => Course::DRAFT, 'published' => false, 'students' => 0, 'edited_at' => null),
)), array($status, $list));
check('the admin\'s note is not in the answer', !str_contains((string) json_encode($list), 'ADMIN-NOTE'));
pin('another teacher sees only their own', array(30), array_column($api->courses(8), 'id'));
pin('a teacher with no course gets an empty list', array(), $api->courses(9));

harness_section('who is refused');
$teachers[7] = false;
pin('role taken away: courses', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->courses(7)));
pin('role taken away: own course\'s students', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->students(7, 20, '', 1)));
pin('role taken away: a student', array('not_found', 'No such student.'), teach_try(static fn (): array => $api->student(7, 1)));
$teachers[7] = true;
pin('a plain user: courses', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->courses(5)));
pin('a visitor: courses', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->courses(0)));
pin('teacher B with A\'s course id reads as no course', teach_try(static fn (): array => $api->students(9, 99999, '', 1)), teach_try(static fn (): array => $api->students(9, 20, '', 1)));
pin('teacher B with A\'s course id', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->students(9, 20, '', 1)));
pin('A with B\'s course id', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->students(7, 30, '', 1)));
pin('course id 0', array('not_found', 'No such course.'), teach_try(static fn (): array => $api->students(7, 0, '', 1)));
pin('a teacher with no course asks for a student', array('not_found', 'No such student.'), teach_try(static fn (): array => $api->student(9, 1)));
pin('enrolment id 0', array('not_found', 'No such student.'), teach_try(static fn (): array => $api->student(7, 0)));

harness_section('the scope');
$scopes = ApiRoutes::scopes(array());
pin('ext:lms:teach is a user scope', 'user', $scopes[Api::SCOPE]['audience'] ?? null);
check('the learner scopes stay', isset($scopes[ApiRoutes::READ], $scopes[ApiRoutes::WRITE]));
$schemas = Api::schemas();
pin('a student row is the fixed field list', array('id', 'name', 'enrolled_at', 'status', 'done', 'total', 'completed', 'completed_at'), $schemas['TeachStudent']['required']);
check('no schema names an e-mail, phone or order', !preg_match('/mail|phone|order|address/i', (string) json_encode(array_keys($schemas['TeachStudentDetail']['properties']))));

exit(harness_result());
