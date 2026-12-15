<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The teacher pages with stand-in role, owner and shop lookups: the menu, who gets which answer, the home numbers and the list. */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\CourseRows;
use mindstellar\lms\Teacher\Pages;
use mindstellar\lms\Teacher\Routes;
use mindstellar\lms\Teacher\Students;
use mindstellar\lms\Teacher\StudentsPage;
use mindstellar\lms\Teacher\TeacherPolicy;

const TEACHER_A = 7;
const TEACHER_B = 8;
const MEMBER    = 9;
const FORMER    = 10;

$store = fresh();
/** @var array<int,int> $owners product id => owner */
$owners = array();
$add    = static function (int $id, int $owner, string $state) use (&$owners): void {
    Plugin::courses()->save(new Course($id, false, array(), '', array(), $state));
    $owners[$id] = $owner;
};
$add(10, TEACHER_A, Course::DRAFT);
$add(11, TEACHER_A, Course::DRAFT);
$add(12, TEACHER_A, Course::LIVE);
$add(20, TEACHER_B, Course::DRAFT);
$add(30, TEACHER_A, '');
$add(40, FORMER, Course::LIVE);
$owners[50] = TEACHER_A;
$teachers   = array(TEACHER_A, TEACHER_B);
$items         = new MemoryItems();
$items->owners = &$owners;
$items->enabled[12] = true;
$edited = Plugin::courses()->find(12);
$edited->editedAt = '2026-12-09';
Plugin::courses()->save($edited);
$policy        = new TeacherPolicy(
    $store,
    $items,
    static function (int $user) use (&$teachers): bool {
        return in_array($user, $teachers, true);
    }
);

$reads = array('products' => 0, 'students' => 0);
$shop  = array(
    10 => array('title' => 'Draft <b>one</b>', 'price' => null, 'currency' => 'EUR', 'live' => false, 'url' => 'https://example.test/p/10', 'image' => ''),
    11 => array('title' => 'Draft two', 'price' => 25000000, 'currency' => 'EUR', 'live' => false, 'url' => 'https://example.test/p/11', 'image' => ''),
    12 => array('title' => 'Live one', 'price' => 39000000, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/12', 'image' => 'https://example.test/i/12.jpg'),
    20 => array('title' => 'OTHER TEACHER TITLE', 'price' => 0, 'currency' => 'EUR', 'live' => false, 'url' => '', 'image' => ''),
    30 => array('title' => 'Admin made', 'price' => 0, 'currency' => 'EUR', 'live' => false, 'url' => 'https://example.test/p/30', 'image' => ''),
    40 => array('title' => 'FORMER TEACHER COURSE', 'price' => 1000000, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/40', 'image' => ''),
);
$seats = array(12 => 3);
$rows  = new CourseRows(
    $policy,
    $items,
    static function (array $ids) use (&$reads, &$shop): array {
        $reads['products']++;

        return array_intersect_key($shop, array_flip($ids));
    },
    static function (array $ids) use (&$reads, &$seats): array {
        $reads['students']++;

        return array_intersect_key($seats, array_flip($ids));
    },
    static fn (string $date): string => $date === '2026-12-09' ? '9 Dec' : $date,
    static fn (int $micros, string $code): string => $code . ' ' . number_format($micros / 1000000, 2)
);
$recentCalls = 0;
$recent      = array(array('name' => 'Mia <i>K</i>', 'course' => 'Live one', 'item' => 12, 'enrolled' => 1765000000));
$studentsPage = new StudentsPage(new Students($policy, Plugin::lessons()), static function (int $teacher) use (&$recentCalls, &$recent): array {
    $recentCalls++;

    return $teacher === TEACHER_A ? $recent : array();
});
$pages = new Pages($policy, $rows, $studentsPage);

$login = static fn (string $route, int $id = 0): array => $pages->resolve($route, $id, 0);
$as    = static fn (int $user, string $route, int $id = 0, int $number = 1): array => $pages->resolve($route, $id, $user, $number);

harness_section('the account menu');
$GLOBALS['lmsUser'] = TEACHER_A;
$menu = Routes::menu(array(array('name' => 'Dashboard', 'class' => 'opt_dashboard')), $policy);
pin('a teacher sees the four entries after the others', array('opt_dashboard', 'opt_lms_teach', 'opt_lms_teach_courses', 'opt_lms_teach_students', 'opt_lms_teach_earnings'), array_column($menu, 'class'));
pin('all sit in the Teaching group', array_fill(0, 4, array('teaching', 'Teaching')), array_map(static fn (array $e): array => array($e['group'], $e['group_label']), array_slice($menu, 1)));
pin('and light up on their own pages', array(array('route:lms-teach'), array('route:lms-teach-courses', 'route:lms-teach-course', 'route:lms-teach-outline', 'route:lms-teach-lesson', 'route:lms-teach-quiz'), array('route:lms-teach-students'), array('route:lms-teach-earnings')), array_column(array_slice($menu, 1), 'match'));
pin('and their addresses', array('https://example.test/lms-teach', 'https://example.test/lms-teach-courses', 'https://example.test/lms-teach-students', 'https://example.test/lms-teach-earnings'), array_column($menu, 'url'));
$GLOBALS['lmsUser'] = MEMBER;
pin('a member sees none', 1, count(Routes::menu(array(array('class' => 'opt_dashboard')), $policy, static fn (int $id): bool => false)));
$GLOBALS['lmsUser'] = 0;
pin('a signed-out visitor sees none', 1, count(Routes::menu(array(array('class' => 'opt_dashboard')), $policy, static fn (int $id): bool => true)));
$teachers = array(TEACHER_B);
$GLOBALS['lmsUser'] = TEACHER_A;
pin('a user whose role is not held (asked, refused or taken away) sees none', 1, count(Routes::menu(array(array('class' => 'opt_dashboard')), $policy, static fn (int $id): bool => false)));
pin('a former teacher with earnings rows sees Earnings alone', array('opt_dashboard', 'opt_lms_teach_earnings'), array_column(Routes::menu(array(array('class' => 'opt_dashboard')), $policy, static fn (int $id): bool => $id === TEACHER_A), 'class'));
$teachers = array(TEACHER_A, TEACHER_B);
pin('a menu that is not a list is returned as it came', 'x', Routes::menu('x'));

harness_section('who gets which answer');
$quizLogin = $login('lms-teach-quiz', 73);
check('a guest returns to the requested quiz after sign in', str_contains(rawurldecode($quizLogin['to'] ?? ''), 'lms-teach-quiz/73'), json_encode($quizLogin));
foreach (array(Routes::HOME, Routes::COURSES, Routes::COURSE, Routes::OUTLINE) as $route) {
    $r = $login($route, 10);
    check($route . ': signed out goes to sign in', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return='), json_encode($r));
    pin($route . ': a member gets 404', 'not_found', $as(MEMBER, $route, 10)['kind']);
    pin($route . ': a former teacher with no course gets 404', 'not_found', $as(99, $route, 10)['kind']);
    $r = $as(FORMER, $route, 40);
    pin($route . ': the role taken away with a course shows the closed page', array('show', 'closed'), array($r['kind'], $r['view']['page'] ?? ''));
    check($route . ': and not the course', !str_contains(json_encode($r), 'FORMER TEACHER COURSE'), json_encode($r));
}
pin('the home shows for a teacher', 'home', $as(TEACHER_A, Routes::HOME)['view']['page']);
pin('the list shows for a teacher', 'courses', $as(TEACHER_A, Routes::COURSES)['view']['page']);
pin('a new course form shows for a teacher', array('show', 'course', 0), array_values(array($as(TEACHER_A, Routes::COURSE, 0)['kind'], $as(TEACHER_A, Routes::COURSE, 0)['view']['page'], $as(TEACHER_A, Routes::COURSE, 0)['view']['id'])));
pin('there is no new outline', 'not_found', $as(TEACHER_A, Routes::OUTLINE, 0)['kind']);
foreach (array(Routes::COURSE, Routes::OUTLINE) as $route) {
    pin($route . ': an own draft shows', array('show', 10), array($as(TEACHER_A, $route, 10)['kind'], $as(TEACHER_A, $route, 10)['view']['id']));
    pin($route . ': another teacher\'s draft is 404, not refused', 'not_found', $as(TEACHER_A, $route, 20)['kind']);
    pin($route . ': a course of nobody the teacher knows is 404', 'not_found', $as(TEACHER_B, $route, 10)['kind']);
    pin($route . ': a product that is no course is 404', 'not_found', $as(TEACHER_A, $route, 50)['kind']);
    pin($route . ': an id that is not there is 404', 'not_found', $as(TEACHER_A, $route, 999999)['kind']);
    $r = $as(TEACHER_A, $route, 12);
    pin($route . ': an own live course opens', 'show', $r['kind']);
    pin($route . ': an own admin-made course is read only too', 'redirect', $as(TEACHER_A, $route, 30)['kind']);
}
$add(60, 0, '');
pin('an admin-made course with no owner is 404', 'not_found', $as(TEACHER_A, Routes::COURSE, 60)['kind']);

harness_section('the students page gates');
$recentCalls = 0;
$r = $login(Routes::STUDENTS);
check('signed out goes to sign in', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return='), json_encode($r));
pin('a member gets 404', 'not_found', $as(MEMBER, Routes::STUDENTS)['kind']);
pin('a former teacher with no course gets 404', 'not_found', $as(99, Routes::STUDENTS)['kind']);
$r = $as(FORMER, Routes::STUDENTS);
pin('the role taken away shows the closed page', array('show', 'closed'), array($r['kind'], $r['view']['page'] ?? ''));
pin('and no student is read for any of them', 0, $recentCalls);

harness_section('home numbers');
$home = $as(TEACHER_B, Routes::HOME)['view'];
pin('one draft: no live course, no student', array(0, 0, 1, false), array($home['live'], $home['students'], count($home['needs']), $home['first']));
$home = $as(TEACHER_A, Routes::HOME)['view'];
pin('two drafts and a live course: 1 live, 3 students, 2 need you', array(1, 3, array(11, 10)), array($home['live'], $home['students'], array_column($home['needs'], 'id')));
pin('the home lists the newest enrolments with the page of the course', array(1, 'https://example.test/lms-teach-students'), array(count($home['recent']), $home['studentsUrl']));
pin('and a teacher with no student gets none', array(), $as(TEACHER_B, Routes::HOME)['view']['recent']);
$teachers[] = 55;
$home = $as(55, Routes::HOME)['view'];
pin('a teacher with no course is new and has nothing to do', array(true, 0, 0, array()), array($home['first'], $home['live'], $home['students'], $home['needs']));
$seats = array(12 => 0);
pin('seats that are not active are not counted', 0, $as(TEACHER_A, Routes::HOME)['view']['students']);
$seats = array(12 => 3);

harness_section('the list');
$list = $as(TEACHER_A, Routes::COURSES)['view'];
pin('only the teacher\'s own courses, newest first', array(30, 12, 11, 10), array_column($list['rows'], 'id'));
check('another teacher\'s title is nowhere', !str_contains(json_encode($list), 'OTHER TEACHER TITLE'));
$byId = array_column($list['rows'], null, 'id');
pin('chips', array('draft', 'live', 'off'), array($byId[10]['state'], $byId[12]['state'], $byId[30]['state']));
pin('a draft without a price says so', 'No price yet', $byId[10]['price']);
pin('a priced course shows the price', 'EUR 39.00', $byId[12]['price']);
pin('a free course says Free', 'Free', $byId[30]['price']);
pin('Edit on teacher drafts and live courses', array(true, true, false), array($byId[10]['editUrl'] !== '', $byId[12]['editUrl'] !== '', $byId[30]['editUrl'] !== ''));
pin('View only on live courses that are on the shop', array(false, true, false), array($byId[10]['viewUrl'] !== '', $byId[12]['viewUrl'] !== '', $byId[30]['viewUrl'] !== ''));
pin('the draft has no edit date', '', $byId[10]['edited']);
pin('students and date', array(3, '9 Dec'), array($byId[12]['students'], $byId[12]['edited']));

harness_section('pages and queries');
$ids = array();
for ($i = 100; $i < 121; $i++) {
    $add($i, TEACHER_B, Course::DRAFT);
    $shop[$i] = array('title' => 'Course ' . $i, 'price' => null, 'currency' => 'EUR', 'live' => false, 'url' => '', 'image' => '');
}
$store->reads = array('get' => 0, 'getMany' => 0);
$reads        = array('products' => 0, 'students' => 0);
$items->calls = array('facts' => 0, 'ids' => 0);
$page1        = $as(TEACHER_B, Routes::COURSES)['view'];
$readsMany    = $store->reads['getMany'] + array_sum($reads) + array_sum($items->calls);
pin('21 courses: 20 on the first page, two pages', array(20, 22, 2, ''), array(count($page1['rows']), $page1['total'], $page1['last'], $page1['prev']));
check('and a link to the next', str_contains($page1['next'], 'iPage=2'), $page1['next']);
$page2 = $as(TEACHER_B, Routes::COURSES, 0, 2)['view'];
pin('page 2 holds the rest', array(2, 2), array(count($page2['rows']), $page2['number']));
pin('a page past the end shows the last', 2, $as(TEACHER_B, Routes::COURSES, 0, 9)['view']['number']);
$store->reads = array('get' => 0, 'getMany' => 0);
$reads        = array('products' => 0, 'students' => 0);
$items->calls = array('facts' => 0, 'ids' => 0);
$as(TEACHER_A, Routes::COURSES);
$readsFew = $store->reads['getMany'] + array_sum($reads) + array_sum($items->calls);
pin('the same number of reads for 4 courses as for 22', $readsFew, $readsMany);

harness_section('a draft put on the shop without the enable hook');
$items->enabled[11] = true;
$row11 = array_values(array_filter($as(TEACHER_A, Routes::COURSES)['view']['rows'], static fn (array $r): bool => $r['id'] === 11))[0] ?? array();
pin('its row is no draft and has no Edit link', array(true, ''), array(($row11['state'] ?? '') !== CourseRows::ROW_DRAFT, $row11['editUrl'] ?? 'x'));
pin('its details page sends the teacher back to the list', 'redirect', $as(TEACHER_A, Routes::COURSE, 11)['kind']);
$items->enabled[11] = false;

harness_section('the view files');
\mindstellar\lms\Teacher\Home::$profile = new \mindstellar\lms\Teacher\Profile(
    $store,
    $policy,
    static fn (array $ids): array => array_fill_keys($ids, array('name' => 'Teacher', 'username' => 'teacher', 'live' => true)),
    static fn (array $ids): array => array(),
    static fn (int $userId): array => array()
);
$print = static function (array $view, string $file): string {
    Pages::$view = $view;
    ob_start();
    require dirname(__DIR__) . '/views/teach/' . $file . '.php';

    return (string) ob_get_clean();
};
$html = $print($as(TEACHER_A, Routes::COURSES)['view'], 'courses');
check('a title with markup is escaped', str_contains($html, 'Draft &lt;b&gt;one&lt;/b&gt;') && !str_contains($html, 'Draft <b>one</b>'), $html);
check('the list shows the three chips', str_contains($html, 'Draft') && str_contains($html, 'Live') && str_contains($html, 'Off the shop'));
check('Edit for the two drafts and the live course', substr_count($html, '>Edit<') === 3, (string) substr_count($html, '>Edit<'));
$html = $print($as(TEACHER_A, Routes::HOME)['view'], 'home');
check('the home prints its numbers and the drafts', str_contains($html, 'Needs you') && str_contains($html, 'Draft two'), $html);
$html = $print($as(FORMER, Routes::HOME)['view'], 'home');
check('the closed page names no course', str_contains($html, 'no longer have the teacher role') && !str_contains($html, 'FORMER TEACHER COURSE'), $html);
$html = $print($as(FORMER, Routes::COURSES)['view'], 'courses');
check('the list route closes the same way', str_contains($html, 'no longer have the teacher role'), $html);
$html = $print($as(55, Routes::COURSES)['view'], 'courses');
check('a teacher with no course gets the quiet line', str_contains($html, 'You have no courses yet.'), $html);
$html = $print($as(TEACHER_A, Routes::HOME)['view'], 'home');
check('the home lists recent enrolments, escaped, with All students', str_contains($html, 'Recent enrolments') && str_contains($html, 'Mia &lt;i&gt;K&lt;/i&gt;') && !str_contains($html, '<i>K</i>') && str_contains($html, 'All students'), $html);
$html = $print($as(FORMER, Routes::STUDENTS)['view'], 'students');
check('the students route closes the same way', str_contains($html, 'no longer have the teacher role'), $html);

$studentsView = array(
    'page' => 'students', 'action' => 'https://example.test/s', 'course' => 12, 'find' => '"><b>x', 'total' => 2, 'from' => 1, 'to' => 2, 'number' => 1, 'last' => 1, 'prev' => '', 'next' => '', 'openId' => 5,
    'courses' => array(array('id' => 12, 'title' => 'Live <u>one</u>', 'students' => 2, 'selected' => true)),
    'rows' => array(
        array('id' => 5, 'name' => 'Ann <b>A</b>', 'initials' => 'A', 'enrolled' => '1 Dec 2026', 'done' => 1, 'total' => 2, 'percent' => 50, 'completed' => false, 'finished' => '', 'off' => false, 'url' => 'https://example.test/s?student=5'),
        array('id' => 6, 'name' => 'Kev', 'initials' => 'K', 'enrolled' => '2 Dec 2026', 'done' => 2, 'total' => 2, 'percent' => 100, 'completed' => true, 'finished' => '4 Dec 2026', 'off' => true, 'url' => ''),
    ),
    'student' => array('name' => 'Ann <b>A</b>', 'initials' => 'A', 'enrolled' => '1 Dec 2026', 'done' => 1, 'total' => 2, 'last' => '3 Dec', 'finished' => '', 'closeUrl' => 'https://example.test/s?course=12',
        'sections' => array(array('title' => 'One', 'items' => array(
            array('title' => 'Hello', 'done' => true, 'note' => '', 'pass' => false),
            array('title' => 'Quiz', 'done' => false, 'note' => 'Not passed · best 55% · pass mark 70%', 'pass' => false),
        ))),
    ),
);
$html = $print($studentsView, 'students');
check('the students page escapes names, titles and the find box', !str_contains($html, '<b>A</b>') && !str_contains($html, '<u>one</u>') && !str_contains($html, '"><b>x') && str_contains($html, 'Ann &lt;b&gt;A&lt;/b&gt;'), $html);
check('a taken-away seat is greyed, says so and is not a link', str_contains($html, 'is-off') && str_contains($html, 'No longer enrolled') && !str_contains($html, 'student=6'), $html);
check('the open student shows done marks, the quiz line and a Close link', str_contains($html, 'Not passed · best 55% · pass mark 70%') && str_contains($html, '>Close<') && substr_count($html, 'lms-t-mark done') === 1, $html);
$html = $print(array('page' => 'students', 'courses' => array(), 'rows' => array(), 'student' => null), 'students');
check('a teacher with no course gets a quiet line and no form', str_contains($html, 'no students') && !str_contains($html, '<form'), $html);
$html = $print(array('page' => 'students', 'action' => 'x', 'course' => 12, 'find' => '', 'courses' => $studentsView['courses'], 'rows' => array(), 'student' => null), 'students');
check('a course with no students gets a quiet line', str_contains($html, 'No students in this course yet.') && !str_contains($html, '<table'), $html);

exit(harness_result());
