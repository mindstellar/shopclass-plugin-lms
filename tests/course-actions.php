<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The Courses list and course builder actions, and what the list screen shows. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Admin\CourseActions;
use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;

if (!function_exists('osc_sanitize_text')) {
    function osc_sanitize_text($value)
    {
        // As core's cleaner: no tags, and entities for what is left.
        return htmlspecialchars(strip_tags((string) $value), ENT_QUOTES, 'UTF-8', false);
    }
}

/** The request, as core's Params reads it. */
final class Params
{
    /** @var array<string,mixed> */
    public static array $request = array();

    public static string $method = 'POST';

    public static function existParam($name)
    {
        return isset(self::$request[$name]);
    }

    public static function getParamString($name, $html = false, $xss = true, $quotes = true)
    {
        return is_string(self::$request[$name] ?? null) ? self::$request[$name] : '';
    }

    public static function getParamInt($name, $default = 0)
    {
        return is_scalar(self::$request[$name] ?? null) ? (int) self::$request[$name] : $default;
    }

    public static function getParamBool($name, $default = false)
    {
        return isset(self::$request[$name]) ? (bool) self::$request[$name] : $default;
    }

    public static function getServerParam($name)
    {
        return $name === 'REQUEST_METHOD' ? self::$method : '';
    }
}

/** Thrown where core would end the request. */
final class RequestEnded extends RuntimeException
{
}

function osc_csrf_check()
{
    if ((Params::$request['CSRFToken'] ?? '') !== 'good-token') {
        throw new RequestEnded('csrf');
    }
}
function osc_is_admin_user_logged_in()
{
    return true;
}
function osc_is_moderator()
{
    return false;
}
function osc_add_flash_ok_message($message, $section = 'pubMessages')
{
    $GLOBALS['flash'][] = array('ok', $message);
}
function osc_add_flash_error_message($message, $section = 'pubMessages')
{
    $GLOBALS['flash'][] = array('error', $message);
}
function osc_route_admin_url($id, $args = array())
{
    return 'https://example.test/admin/' . $id;
}
function osc_redirect_to($url)
{
    throw new RequestEnded('redirect');
}

/** Send a post through the admin's post handler; answers how the request ended. */
function request(array $post): string
{
    Params::$request = $post;
    try {
        Screens::handlePost();
    } catch (RequestEnded $e) {
        return $e->getMessage();
    }

    return 'none';
}

/** Products 10 (free), 11 (39.00) and 12 (hidden, 5.00) exist in the shop. */
CourseList::$facts = static function (array $ids): array {
    $all = array(
        10 => array('title' => 'Spanish for Travellers', 'price' => 0, 'currency' => 'EUR', 'live' => true),
        11 => array('title' => 'Spreadsheets for Everyday Work', 'price' => 39000000, 'currency' => 'EUR', 'live' => true),
        12 => array('title' => 'SQL: First Steps', 'price' => 5000000, 'currency' => 'EUR', 'live' => false),
    );

    return array_intersect_key($all, array_flip($ids));
};

/** @return array{course:int,section:int,outline:string,free:bool,certificate:bool} */
function post(int $course, array $over = array()): array
{
    return $over + array('course' => $course, 'section' => 0, 'outline' => '', 'free' => false, 'certificate' => false);
}

function form(Course $c, array $edit = array()): string
{
    $out = array();
    foreach ($c->sections as $s) {
        $out[] = array('id' => $s['id'], 'title' => $s['title'], 'items' => $s['items']);
    }

    return json_encode($edit + $out);
}

$store = fresh();

harness_section('add-course');
$r = CourseActions::run('add-course', post(999));
pin('a product that does not exist is refused', false, $r['ok']);
pin('and no course is made', null, Plugin::courses()->find(999));
$r = CourseActions::run('add-course', post(0));
pin('product 0 is refused', false, $r['ok']);
$r = CourseActions::run('add-course', post(11));
pin('a shop product becomes a course', true, $r['ok']);
pin('and the builder opens', array(Screens::COURSE, array('course' => 11)), array($r['route'], $r['args']));
check('the course is stored', Plugin::courses()->find(11) !== null);

$r = CourseActions::run('add-section', post(11));
pin('a section is added', true, $r['ok']);
$sectionId = Plugin::courses()->find(11)->sections[0]['id'];
$r         = CourseActions::run('add-lesson', post(11, array('section' => $sectionId)));
pin('a lesson is added', true, $r['ok']);
pin('the builder saves with the course locked', array(\mindstellar\lms\Courses::lockName(11), \mindstellar\lms\Courses::lockName(11)), array_slice(Plugin::$store->locks, -2));
$before = Plugin::courses()->find(11)->toArray();
$r      = CourseActions::run('add-course', post(11));
pin('adding the same product again says so', true, $r['ok']);
pin('and keeps its outline', $before, Plugin::courses()->find(11)->toArray());

harness_section('add-section, add-lesson, add-quiz');
$course = Plugin::courses()->find(11);
pin('the new section has a name and no items', array('Section 1', array()), array($course->sections[0]['title'], array_slice($course->sections[0]['items'], 1)));
$lessonId = $course->sections[0]['items'][0];
$lesson   = Plugin::lessons()->find($lessonId);
pin('the lesson belongs to the course and is a lesson', array(11, Lesson::LESSON), array($lesson->course, $lesson->type));
$again = CourseActions::run('add-lesson', post(11, array('section' => $sectionId)));
pin('its editor opens', array(Screens::LESSON, array('course' => 11, 'lesson' => Plugin::courses()->find(11)->sections[0]['items'][1])), array($again['route'], $again['args']));
$r = CourseActions::run('add-quiz', post(11, array('section' => $sectionId)));
pin('a quiz opens the quiz editor', Screens::QUIZ, $r['route']);
$items = Plugin::courses()->find(11)->sections[0]['items'];
pin('it is added at the end of its section', 3, count($items));
pin('and stored as a quiz', Lesson::QUIZ, Plugin::lessons()->find($items[2])->type);

$count = count($store->rows['lms_lesson']);
$r     = CourseActions::run('add-lesson', post(11, array('section' => 99999)));
pin('a lesson on an unknown section is refused', false, $r['ok']);
pin('and nothing is made', $count, count($store->rows['lms_lesson']));
pin('add-lesson for an unknown course is refused', false, CourseActions::run('add-lesson', post(777, array('section' => $sectionId)))['ok']);

harness_section('save-outline');
$store = fresh();
CourseActions::run('add-course', post(11));
CourseActions::run('add-course', post(10));
CourseActions::run('add-section', post(11));
CourseActions::run('add-section', post(10));
$a = Plugin::courses()->find(10)->sections[0]['id'];
$b = Plugin::courses()->find(11)->sections[0]['id'];
CourseActions::run('add-lesson', post(10, array('section' => $a)));
CourseActions::run('add-lesson', post(11, array('section' => $b)));
$foreign = Plugin::courses()->find(10)->sections[0]['items'][0];
$own     = Plugin::courses()->find(11)->sections[0]['items'][0];

$c = Plugin::courses()->find(11);
$r = CourseActions::run('save-outline', post(11, array('outline' => json_encode(array(array('id' => $b, 'title' => 'Start <b>here</b>', 'items' => array($foreign, $own)))))));
pin('save-outline is accepted', true, $r['ok']);
pin('a lesson of another course is not placed', array($own), Plugin::courses()->find(11)->sections[0]['items']);
pin('the lesson of the other course stays where it was', array($foreign), Plugin::courses()->find(10)->sections[0]['items']);
pin('and still belongs to its course', 10, Plugin::lessons()->find($foreign)->course);
pin('the section name has no markup', 'Start here', Plugin::courses()->find(11)->sections[0]['title']);

$r = CourseActions::run('add-section', post(11));
$two = Plugin::courses()->find(11)->sections[1]['id'];
CourseActions::run('add-lesson', post(11, array('section' => $two)));
$moved = Plugin::courses()->find(11)->sections[1]['items'][0];
CourseActions::run('save-outline', post(11, array('outline' => json_encode(array(
    array('id' => $two, 'title' => 'Second', 'items' => array($moved, $own)),
    array('id' => $b, 'title' => 'First', 'items' => array()),
)), 'certificate' => true)));
$c = Plugin::courses()->find(11);
pin('sections and rows reorder', array(array($two, array($moved, $own)), array($b, array())), array_map(static fn ($s) => array($s['id'], $s['items']), $c->sections));
pin('the certificate switch is saved', true, $c->certificate);

$c = Plugin::courses()->find(11);
$r = CourseActions::run('save-outline', post(11, array('outline' => 'not json')));
pin('an outline that is not JSON is refused', false, $r['ok']);
$r = CourseActions::run('save-outline', post(11, array('outline' => '{"a":1}')));
pin('an outline that is not a list is refused', false, $r['ok']);
$r = CourseActions::run('save-outline', post(11, array('outline' => json_encode(array_fill(0, 101, array('id' => 0, 'title' => 'x', 'items' => array()))))));
pin('more than 100 sections is refused', false, $r['ok']);
pin('and the stored course is unchanged', $c->toArray(), Plugin::courses()->find(11)->toArray());
pin('save-outline on an unknown course is refused', false, CourseActions::run('save-outline', post(404, array('outline' => '[]')))['ok']);

harness_section('teacher and what students will learn');
$facts = static fn (): array => array(Plugin::courses()->find(11)->teacher, Plugin::courses()->find(11)->learn);
$r     = CourseActions::run('save-outline', post(11, array(
    'outline' => form(Plugin::courses()->find(11)),
    'teacher' => '  Priya <b>Raman</b> ',
    'learn'   => "Build a budget\r\n\r\n  <i>Read</i> a chart  \nPlan a month",
)));
pin('save stores both, one point per line, without markup', array(true, 'Priya Raman', array('Build a budget', 'Read a chart', 'Plan a month')), array_merge(array($r['ok']), $facts()));
$outline = array_map(static fn ($s) => $s['items'], Plugin::courses()->find(11)->sections);
CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'certificate' => true)));
pin('a post without the fields keeps them', array('Priya Raman', array('Build a budget', 'Read a chart', 'Plan a month')), $facts());
CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'teacher' => 'Tom & Ann', 'learn' => "Cut & paste\nSave")));
pin('both go through core\'s text cleaner on the way in', array('Tom &amp; Ann', array('Cut &amp; paste', 'Save')), $facts());
CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'teacher' => 'Priya Raman', 'learn' => "Build a budget\nRead a chart\nPlan a month")));
pin('and the outline', $outline, array_map(static fn ($s) => $s['items'], Plugin::courses()->find(11)->sections));
CourseActions::run('add-section', post(11, array('outline' => form(Plugin::courses()->find(11)))));
pin('adding a section keeps them', 'Priya Raman', $facts()[0]);
CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'teacher' => str_repeat('n', 90), 'learn' => implode("\n", range(1, 12)))));
pin('over-long input is cut', array(80, 8), array(mb_strlen($facts()[0]), count($facts()[1])));
CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'teacher' => '', 'learn' => " \n")));
pin('posted empty, both are cleared', array('', array()), $facts());

harness_section('the post, through the admin handler');
$sent = static fn (array $more = array()): array => $more + array(
    'route'   => Screens::COURSE,
    'lms_do'  => 'save-outline',
    'course'  => '11',
    'outline' => form(Plugin::courses()->find(11)),
    'teacher' => 'Tom Okafor',
    'learn'   => "Ask the way\nOrder a meal",
);
$stored = Plugin::courses()->find(11)->toArray();
pin('a post without a token stops at the check', 'csrf', request($sent()));
pin('and changes nothing', $stored, Plugin::courses()->find(11)->toArray());
pin('a post with a wrong token changes nothing', array('csrf', $stored), array(request($sent(array('CSRFToken' => 'bad'))), Plugin::courses()->find(11)->toArray()));
pin('with the token the save runs', 'redirect', request($sent(array('CSRFToken' => 'good-token'))));
pin('and stores both', array('Tom Okafor', array('Ask the way', 'Order a meal')), $facts());
$form = $sent(array('CSRFToken' => 'good-token', 'certificate' => '1'));
unset($form['teacher'], $form['learn']);
pin('a form without the two inputs keeps them', array('redirect', 'Tom Okafor', array('Ask the way', 'Order a meal')), array_merge(array(request($form)), $facts()));
Params::$method = 'GET';
pin('a GET is not a post', 'none', request($sent(array('CSRFToken' => 'good-token', 'teacher' => 'Someone Else'))));
pin('and changes nothing', 'Tom Okafor', $facts()[0]);
Params::$method = 'POST';

harness_section('free switch');
$r = CourseActions::run('save-outline', post(11, array('outline' => form(Plugin::courses()->find(11)), 'free' => true)));
pin('free is refused on a priced product', false, $r['ok']);
pin('and the course is not free', false, Plugin::courses()->find(11)->free);
$r = CourseActions::run('save-outline', post(10, array('outline' => form(Plugin::courses()->find(10)), 'free' => true)));
pin('free is accepted when the price is 0', array(true, true), array($r['ok'], Plugin::courses()->find(10)->free));
$r = CourseActions::run('save-outline', post(10, array('outline' => form(Plugin::courses()->find(10)))));
pin('and can be switched off', false, Plugin::courses()->find(10)->free);
$c11       = Plugin::courses()->find(11);
$c11->free = true;
Plugin::courses()->save($c11);
$r = CourseActions::run('save-outline', post(11, array('outline' => form($c11), 'free' => true)));
pin('a free course whose product now has a price loses the switch on save', array(true, false), array($r['ok'], Plugin::courses()->find(11)->free));

harness_section('remove-course');
require_once __DIR__ . '/lib/MemoryEnrolments.php';
$seats = new MemoryEnrolments();
Plugin::$enrolmentStore = $seats;
$finished = $seats->insert(7, 10, null, 1770000000);
$seats->locked($finished->id, static fn (): array => array('progress' => array(5 => array('done' => 1770000100)), 'done' => 3, 'completedAt' => 1770000200, 'certCode' => 'abcdef0123456789'));
$elsewhere = $seats->insert(7, 11, null, 1770000000);
$seats->locked($elsewhere->id, static fn (): array => array('progress' => array(6 => array('done' => 1770000100)), 'done' => 1, 'completedAt' => null));
$lessonOfTen = Plugin::courses()->find(10)->sections[0]['items'][0];
$r           = CourseActions::run('remove-course', post(10));
pin('a course is removed', array(true, null), array($r['ok'], Plugin::courses()->find(10)));
$after = $seats->get($finished->id);
pin('its students keep access, with progress, done count, date and certificate cleared', array('active', array(), 0, null, null), array($after->status, $after->progress, $after->done, $after->completedAt, $after->certCode));
pin('the old certificate no longer reads', null, $seats->byCode('abcdef0123456789'));
pin('a seat in another course keeps its progress', array(1, array(6 => array('done' => 1770000100))), array($seats->get($elsewhere->id)->done, $seats->get($elsewhere->id)->progress));
pin('with its lessons', null, Plugin::lessons()->find($lessonOfTen));
check('another course stays', Plugin::courses()->find(11) !== null);
pin('removing an unknown course is refused', false, CourseActions::run('remove-course', post(10))['ok']);
pin('an action that is not ours is left alone', null, CourseActions::run('save-lesson', post(11)));

harness_section('the list');
$mk      = static fn (int $id, bool $free = false): Course => new Course($id, $free);
$courses = array($mk(10, true), $mk(11), $mk(12));
$facts   = CourseList::facts(array(10, 11, 12));
$v       = CourseList::view($courses, $facts, 'all', '', 1);
pin('every course is listed, newest product first', array(12, 11, 10), array_map(static fn ($r) => $r['course']->itemId, $v['rows']));
pin('the tab counts', array('all' => 3, 'published' => 2, 'hidden' => 1, 'free' => 1), $v['counts']);
pin('Hidden shows the hidden product', array(12), array_map(static fn ($r) => $r['course']->itemId, CourseList::view($courses, $facts, 'hidden', '', 1)['rows']));
pin('Free shows the free course', array(10), array_map(static fn ($r) => $r['course']->itemId, CourseList::view($courses, $facts, 'free', '', 1)['rows']));
pin('an unknown tab is All', 3, CourseList::view($courses, $facts, 'zzz', '', 1)['total']);
pin('find matches a title, any case', array(11), array_map(static fn ($r) => $r['course']->itemId, CourseList::view($courses, $facts, 'all', 'spreadsheet', 1)['rows']));
pin('and the counts follow the find', 1, CourseList::view($courses, $facts, 'all', 'spreadsheet', 1)['counts']['all']);
$courses[2]->teacher = 'Tom &amp; Ann';
pin('find matches a teacher as typed', array(12), array_map(static fn ($r) => $r['course']->itemId, CourseList::view($courses, $facts, 'all', 'tom & ann', 1)['rows']));
$p = CourseList::view($courses, $facts, 'all', '', 2, 2);
pin('paging: page 2 of 2 holds the last course', array(10, 2, 2), array($p['rows'][0]['course']->itemId, $p['page'], $p['pages']));
pin('a page past the end is the last page', 2, CourseList::view($courses, $facts, 'all', '', 9, 2)['page']);
$gone = CourseList::view(array($mk(55)), $facts, 'all', '', 1);
pin('a course whose product is gone counts as hidden', array(1, null), array($gone['counts']['hidden'], $gone['rows'][0]['fact']));

exit(harness_result());
