<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** A user's enrolments in the personal data export, and their removal with the account. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/MemoryEnrolments.php';

use mindstellar\lms\Course;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;
use mindstellar\lms\Products;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\TeacherPolicy;

fresh();
$enrol                  = new MemoryEnrolments();
Plugin::$enrolmentStore = $enrol;
Products::$finder       = static fn (array $ids): array => array_intersect_key(array(
    10 => array('title' => 'Spreadsheets', 'price' => 100, 'currency' => 'USD', 'live' => true, 'url' => 'u10', 'image' => ''),
    11 => array('title' => 'Spanish', 'price' => 0, 'currency' => 'USD', 'live' => false, 'url' => 'u11', 'image' => ''),
), array_flip($ids));

$lessons = Plugin::lessons();
$a       = $lessons->create(10, 'lesson', 'Cells');
$b       = $lessons->create(10, 'lesson', 'Sums');
$course  = Plugin::courses()->create(10);
$q       = $lessons->create(10, 'quiz', 'Check');
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id, $q->id)));
Plugin::courses()->save($course);
Plugin::courses()->create(11);

$t0   = gmmktime(9, 0, 0, 5, 1, 2026);
$tom  = $enrol->insert(7, 10, 31, $t0);
$enrol->rows[$tom->id]['progress']    = array($a->id => array('done' => $t0 + 3600), $b->id => array('done' => $t0 + 7200), 999 => array('score' => 4), $q->id => array(
    'attempts' => 2, 'score' => 75, 'right' => 6, 'total' => 8, 'passed' => true, 'done' => $t0 + 7000,
    'last'     => array('at' => $t0 + 7100, 'right' => 3, 'total' => 8, 'score' => 37, 'wrong' => array(41, 42, 43, 44, 45)),
));
$enrol->rows[$tom->id]['done']        = 3;
$enrol->rows[$tom->id]['completedAt'] = $t0 + 7200;
$enrol->rows[$tom->id]['certCode']    = 'ABCD1234EFGH5678';
$ended = $enrol->insert(7, 11, null, $t0 + 60);
$enrol->setStatus($ended->id, Enrolment::REVOKED, null);
$enrol->insert(8, 10, 32, $t0);
$enrol->insert(7, 12, null, $t0 - 60);

$owners        = array(10 => 3, 13 => 7, 14 => 7, 15 => 8);
$items         = new MemoryItems();
$items->owners = &$owners;
Privacy::$policy = new TeacherPolicy(Plugin::store(), $items, static fn (int $user): bool => $user === 7);

harness_section('export');
Privacy::$earnings = static fn (int $user): array => array();
$out = Privacy::export(array('data' => array('t_user' => array('rows' => array(1)))), 7);
check('other sections are left alone', ($out['data']['t_user'] ?? null) === array('rows' => array(1)));
$section = $out['data'][Privacy::SECTION] ?? array();
pin('the section key', 'lms_enrolments', Privacy::SECTION);
pin('retention and a reason', array('deleted', true), array($section['retention'] ?? null, is_string($section['why'] ?? null) && $section['why'] !== ''));
$rows = $section['rows'] ?? array();
pin('only this user\'s rows, newest first', array(11, 10, 12), array_column($rows, 'course_id'));
pin('a finished course', array(
    'course_id'        => 10,
    'course'           => 'Spreadsheets',
    'status'           => 'active',
    'enrolled'         => '2026-05-01 09:00:00',
    'completed'        => '2026-05-01 11:00:00',
    'lessons_done'     => 3,
    'lessons'          => array($a->id => '2026-05-01 10:00:00', $b->id => '2026-05-01 11:00:00'),
    'quizzes'          => array($q->id => array('score' => 75, 'attempts' => 2, 'passed' => true)),
    'certificate_code' => 'ABCD1234EFGH5678',
), $rows[1] ?? null);
pin('a revoked seat with nothing done', array(
    'course_id'        => 11,
    'course'           => 'Spanish',
    'status'           => 'revoked',
    'enrolled'         => '2026-05-01 09:01:00',
    'completed'        => null,
    'lessons_done'     => 0,
    'lessons'          => array(),
    'quizzes'          => array(),
    'certificate_code' => null,
), $rows[0] ?? null);
$enrol->rows[$ended->id]['progress'] = array(55 => array('attempts' => 0, 'score' => 50, 'right' => 1, 'total' => 2, 'passed' => false), 56 => array('attempts' => 'x', 'score' => 900, 'passed' => 1));
$tried = Privacy::export(array(), 7)['data'][Privacy::SECTION]['rows'][0] ?? array();
pin('a failed quiz given another try, and a damaged entry', array(55 => array('score' => 50, 'attempts' => 0, 'passed' => false), 56 => array('score' => 100, 'attempts' => 0, 'passed' => false)), $tried['quizzes'] ?? null);
pin('a quiz is not listed as a lesson', array(), $tried['lessons'] ?? null);
check('the export holds no answers and no question ids', !str_contains((string) json_encode($out), 'wrong') && !str_contains((string) json_encode($out), 'last'));
pin('a course whose product is gone keeps its row, with no title', array(12, ''), array($rows[2]['course_id'] ?? null, $rows[2]['course'] ?? null));
pin('a user with no seat gets an empty list', array(), Privacy::export(array(), 99)['data'][Privacy::SECTION]['rows'] ?? null);
pin('a text user id from the hook works', 3, count(Privacy::export(array(), '7')['data'][Privacy::SECTION]['rows'] ?? array()));
for ($i = 0; $i < 205; $i++) {
    $enrol->insert(6, 100 + $i, null, $t0);
}
pin('a user with more than 200 seats gets every one', 205, count(Privacy::export(array(), 6)['data'][Privacy::SECTION]['rows']));
$enrol->deleteForUser(6);
pin('a non-array comes back untouched', 'nope', Privacy::export('nope', 7));
pin('null too', null, Privacy::export(null, 7));

harness_section('the teacher section');
Plugin::courses()->save(new Course(13, false, array(), '', array(), Course::REFUSED, 'Please fix the title & photo'));
Plugin::courses()->save(new Course(14, false, array(), '', array(), Course::LIVE));
Plugin::courses()->save(new Course(15, false, array(), '', array(), Course::LIVE));
Products::$finder = static fn (array $ids): array => array_intersect_key(array(
    10 => array('title' => 'Spreadsheets', 'price' => 100, 'currency' => 'USD', 'live' => true, 'url' => 'u10', 'image' => ''),
    11 => array('title' => 'Spanish', 'price' => 0, 'currency' => 'USD', 'live' => false, 'url' => 'u11', 'image' => ''),
    13 => array('title' => 'Draft course', 'price' => 0, 'currency' => 'USD', 'live' => false, 'url' => 'u13', 'image' => ''),
    14 => array('title' => 'Live course', 'price' => 0, 'currency' => 'USD', 'live' => true, 'url' => 'u14', 'image' => ''),
    15 => array('title' => 'OTHER TEACHER COURSE', 'price' => 0, 'currency' => 'USD', 'live' => true, 'url' => 'u15', 'image' => ''),
), array_flip($ids));
Plugin::store()->set(Profile::GROUP, '7', array('headline' => 'Maths &amp; more'));
Plugin::store()->set(Profile::GROUP, '8', array('headline' => 'OTHER HEADLINE'));
$teacher = Privacy::export(array(), 7)['data'][Privacy::TEACHER_SECTION] ?? array();
pin('retention and a reason', array('deleted', true), array($teacher['retention'] ?? null, is_string($teacher['why'] ?? null) && $teacher['why'] !== ''));
pin('the headline, the own courses with state and the last note', array(array(
    'headline' => 'Maths & more',
    'courses'  => array(
        array('course_id' => 14, 'title' => 'Live course', 'state' => 'live', 'note' => ''),
        array('course_id' => 13, 'title' => 'Draft course', 'state' => 'refused', 'note' => 'Please fix the title & photo'),
    ),
)), $teacher['rows'] ?? null);
check('nothing of another teacher', !str_contains((string) json_encode($teacher), 'OTHER'), json_encode($teacher));
pin('a user with no headline and no course has no teacher section', false, isset(Privacy::export(array(), 99)['data'][Privacy::TEACHER_SECTION]));
pin('an admin-made course is not a teacher course', false, isset(Privacy::export(array(), 3)['data'][Privacy::TEACHER_SECTION]));

harness_section('the earnings section');
$mine = array(
    array('id' => 1, 'teacher' => 7, 'kind' => 'sale', 'order' => 900, 'line' => 21, 'item' => 10, 'gross' => 36000000, 'rate' => 7000, 'net' => 25200000, 'currency' => 'EUR', 'date' => '2026-12-02 10:00:00', 'note' => null),
    array('id' => 2, 'teacher' => 7, 'kind' => 'payout', 'order' => null, 'line' => null, 'item' => null, 'gross' => 0, 'rate' => 0, 'net' => -1000000, 'currency' => 'EUR', 'date' => '2026-12-09 00:00:00', 'note' => 'FH-04'),
);
$asked = array();
Privacy::$earnings = static function (int $user) use ($mine, &$asked): array {
    $asked[] = $user;

    return $user === 7 ? $mine : array();
};
$earn = Privacy::export(array(), 7)['data'][Privacy::EARNINGS_SECTION] ?? array();
pin('kept as an accounting record, with a reason', array('kept: accounting record', true), array($earn['retention'] ?? null, is_string($earn['why'] ?? null) && $earn['why'] !== ''));
pin('a sale row and a payout row, in plain amounts', array(
    array('date' => '2026-12-02 10:00:00', 'kind' => 'sale', 'order_id' => 900, 'course_id' => 10, 'amount' => '36.00', 'rate' => 70, 'share' => '25.20', 'currency' => 'EUR', 'reference' => null),
    array('date' => '2026-12-09 00:00:00', 'kind' => 'payout', 'order_id' => null, 'course_id' => null, 'amount' => null, 'rate' => null, 'share' => '-1.00', 'currency' => 'EUR', 'reference' => 'FH-04'),
), $earn['rows'] ?? null);
pin('only the exported user\'s rows are asked for', array(7), array_values(array_unique($asked)));
pin('a user with no rows gets no earnings section', false, isset(Privacy::export(array(), 8)['data'][Privacy::EARNINGS_SECTION]));
Privacy::$earnings = null;

harness_section('erase');
Privacy::erase('7');
pin('this user\'s rows are gone', array(), $enrol->forUser(7, false));
pin('and no one else\'s', array(8), array_values(array_map(static fn (array $r): int => $r['userId'], $enrol->rows)));
Privacy::erase(0);
Privacy::erase('x');
pin('an id that is no user removes nothing', 1, count($enrol->rows));
pin('the teacher headline is gone with the account', array(null, 'OTHER HEADLINE'), array(Plugin::store()->get(Profile::GROUP, '7'), Plugin::store()->get(Profile::GROUP, '8')['headline'] ?? null));
pin('forgetUser says how many', 1, Plugin::enrolments()->forgetUser(8));

exit(harness_result());
