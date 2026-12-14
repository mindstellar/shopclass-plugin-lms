<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** My courses (tabs and cards by state) and the Continue strip. */

require __DIR__ . '/lib/pages-kit.php';
require __DIR__ . '/lib/byline-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\CourseBox;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Store;
use mindstellar\lms\Teacher\Byline;

/** Counts the reads that reach the store behind it. */
final class CountingStore implements Store
{
    public int $reads = 0;

    public function __construct(private Store $inner)
    {
    }

    public function get(string $group, string $key): mixed
    {
        $this->reads++;

        return $this->inner->get($group, $key);
    }

    public function getMany(string $group, array $keys): array
    {
        $this->reads++;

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
        return $this->inner->withLock($name, $fn, $busy);
    }
}

const T0  = 1794787200; // 2026-11-16 00:00 UTC
const NOW = T0 + 86400;

/** A course with one section of plain lessons; returns the lesson ids. */
function cards_course(int $itemId, array $titles): array
{
    $lessons = new Lessons(Plugin::store());
    $ids     = array();
    foreach ($titles as $title) {
        $ids[] = $lessons->create($itemId, Lesson::LESSON, $title)->id;
    }
    (new Courses(Plugin::store()))->save(new Course($itemId, true, array(array('id' => $itemId, 'title' => 'One', 'items' => $ids))));

    return $ids;
}

/**
 * User 5 with a seat in: 10 (one of four done, a locked lesson and a quiz next), 20 (completed), 30 (revoked),
 * 40 (product hidden), 50 (not started), 77 (no course).
 */
function cards_world(): MemoryEnrolments
{
    $enrol = lms_world(0);
    $c20   = cards_course(20, array('Bars', 'Lines'));
    cards_course(30, array('Light'));
    cards_course(40, array('Hidden one'));
    cards_course(50, array('First <b>steps</b>', 'Second'));
    $titles = array(10 => 'Spreadsheets <i>101</i>', 20 => 'Charts', 30 => 'Photo "basics"', 40 => 'Hidden', 50 => 'SQL');
    Products::$finder = static function (array $ids) use ($titles): array {
        $out = array();
        foreach ($ids as $id) {
            if (isset($titles[$id])) {
                $out[$id] = array('title' => $titles[$id], 'price' => 0, 'currency' => 'EUR', 'live' => $id !== 40, 'url' => 'https://example.test/p/' . $id, 'image' => 'https://example.test/i/' . $id . '.jpg');
            }
        }

        return $out;
    };
    foreach (array(10 => 0, 20 => 10, 30 => 20, 40 => 30, 50 => 40, 77 => 50) as $item => $plus) {
        $enrol->insert(5, $item, null, T0 + $plus);
    }
    $enrol->rows[1]['progress']    = array(lms_lesson_id('Welcome <b>all</b>') => array('done' => T0 + 3600));
    $enrol->rows[2]['progress']    = array($c20[0] => array('done' => T0 + 100), $c20[1] => array('done' => T0 + 200));
    $enrol->rows[2]['completedAt'] = T0 + 200;
    $enrol->setStatus(3, 'revoked', null);
    $GLOBALS['lmsUser'] = 5;

    return $enrol;
}

/** The card of one course out of a list. */
function card_of(array $cards, int $item): ?array
{
    foreach ($cards as $card) {
        if ($card['item'] === $item) {
            return $card;
        }
    }

    return null;
}

/** My courses as the route's view file prints it. */
function mine_page(string $show = ''): string
{
    Params::$params = $show === '' ? array() : array('show' => $show);
    ob_start();
    require dirname(__DIR__) . '/views/courses.php';

    return (string) ob_get_clean();
}

/** One card's markup cut out of a page. */
function article(string $html, string $title): string
{
    foreach (explode('<article', $html) as $part) {
        if (str_contains($part, $title)) {
            return (string) strstr($part, '</article>', true);
        }
    }

    return '';
}

/** A lesson of course 50 by title. */
function lms_lesson_id50(string $title): int
{
    foreach (Plugin::lessons()->many(Plugin::courses()->find(50)->lessonIds()) as $lesson) {
        if ($lesson->title === $title) {
            return $lesson->id;
        }
    }

    return 0;
}

CourseBox::$assets = false;

harness_section('tabs');
cards_world();
$mine = ContinueLearning::mine(5, '', NOW);
pin('tab keys', array('all', 'progress', 'done', 'ended'), array_column($mine['tabs'], 'key'));
pin('tab counts leave out the hidden product and the lost course', array(4, 2, 1, 1), array_column($mine['tabs'], 'count'));
pin('All is current', array(true, false, false, false), array_column($mine['tabs'], 'current'));
pin('All lists newest first', array(50, 30, 20, 10), array_column($mine['cards'], 'item'));
check('tab links carry show', str_ends_with($mine['tabs'][1]['url'], 'lms-learn?show=progress') && str_ends_with($mine['tabs'][0]['url'], 'lms-learn'));
pin('In progress', array(50, 10), array_column(ContinueLearning::mine(5, 'progress', NOW)['cards'], 'item'));
pin('Completed', array(20), array_column(ContinueLearning::mine(5, 'done', NOW)['cards'], 'item'));
pin('Access ended', array(30), array_column(ContinueLearning::mine(5, 'ended', NOW)['cards'], 'item'));
$junk = ContinueLearning::mine(5, '"><script>', NOW);
pin('a junk show value is All', array('all', 4), array($junk['show'], count($junk['cards'])));
pin('counts stay the same on another tab', array(4, 2, 1, 1), array_column(ContinueLearning::mine(5, 'ended', NOW)['tabs'], 'count'));
pin('another student has none', array(0, array()), array(ContinueLearning::mine(6, '', NOW)['tabs'][0]['count'], ContinueLearning::mine(6, '', NOW)['cards']));

harness_section('card facts');
$cards = $mine['cards'];
$c10   = card_of($cards, 10);
pin('in progress: counts', array('progress', 1, 4, 25), array($c10['state'], $c10['done'], $c10['total'], $c10['percent']));
check('in progress: resumes at the next open lesson, past the locked one and the quiz', $c10['actionUrl'] === 'https://example.test/lms-learn-lesson/' . lms_lesson_id('Formulas'));
pin('in progress: next lesson title', 'Formulas', $c10['next']);
pin('in progress: last studied', 'Last studied 16 November 2026', $c10['note']);
pin('in progress: Resume', 'Resume', $c10['action']);
$c50 = card_of($cards, 50);
pin('not started: Start course, Enrolled date', array('Start course', 'Enrolled 16 November 2026', 0), array($c50['action'], $c50['note'], $c50['percent']));
check('not started: starts at the first lesson', str_contains($c50['actionUrl'], 'lms-learn-lesson/') && $c50['next'] === 'First <b>steps</b>');
$c20 = card_of($cards, 20);
pin('completed: state, date, action', array('done', '16 November 2026', 'Review lessons'), array($c20['state'], $c20['completed'], $c20['action']));
check('completed: review opens the first lesson', str_contains($c20['actionUrl'], 'lms-learn-lesson/'));
$c30 = card_of($cards, 30);
pin('ended: state and links', array('ended', 'https://example.test/p/30', 'https://example.test/p/30', 'View course'), array($c30['state'], $c30['url'], $c30['actionUrl'], $c30['action']));

harness_section('a completed seat that was revoked');
$enrol = cards_world();
$enrol->setStatus(2, 'revoked', null);
pin('reads Access ended, not Completed', array(4, 2, 0, 2), array_column(ContinueLearning::mine(5, '', NOW)['tabs'], 'count'));

harness_section('everything done but the quiz');
$enrol = cards_world();
$ids   = array();
foreach (array('Welcome <b>all</b>', 'Typing data', 'Formulas') as $title) {
    $ids[lms_lesson_id($title)] = array('done' => T0 + 50);
}
$enrol->rows[1]['progress'] = $ids;
$card = card_of(ContinueLearning::mine(5, '', NOW)['cards'], 10);
pin('still in progress, never 100', array('progress', 3, 4, 75), array($card['state'], $card['done'], $card['total'], $card['percent']));
pin('nothing open to resume: the course page', array('https://example.test/lms-learn-course/10', ''), array($card['actionUrl'], $card['next']));

harness_section('a real mark moves the card');
cards_world();
Plugin::enrolments()->mark(5, 50, lms_lesson_id50('Second'), true);
$card = card_of(ContinueLearning::mine(5, '', time())['cards'], 50);
pin('one of two done', array(1, 2, 50, 'Resume'), array($card['done'], $card['total'], $card['percent'], $card['action']));
check('last studied replaces the enrolled date', str_starts_with($card['note'], 'Last studied '));

harness_section('my courses page');
cards_world();
$page = mine_page();
check('tabs nav', (bool) preg_match('~<nav class="lms-tabs" aria-label="[^"]+">~', $page));
check('All tab is current with its count', (bool) preg_match('~<a href="https://example\.test/lms-learn" aria-current="page">All<small>4</small></a>~', $page));
check('other tabs are plain links', (bool) preg_match('~<a href="https://example\.test/lms-learn\?show=ended">Access ended<small>1</small></a>~', $page) && substr_count($page, 'aria-current') === 1);
pin('four cards', 4, substr_count($page, '<article class="lms-card '));
check('the cards sit in lms-cards', str_contains($page, '<div class="lms-cards">') && !str_contains($page, 'lms-continue'));

$a = article($page, 'Spreadsheets');
check('progress card: class', str_contains($a, 'class="lms-card is-progress"'));
check('progress card: bar', str_contains($a, 'class="lms-progress" role="progressbar" aria-valuenow="25"') && str_contains($a, 'style="width:25%"'));
check('progress card: label with percent', (bool) preg_match('~<span class="lms-progress-label"><b>1</b> of 4 done · 25%</span>~', $a));
check('progress card: last studied and Resume', str_contains($a, 'Last studied 16 November 2026') && (bool) preg_match('~<div class="lms-card-acts"><a class="lms-btn" href="[^"]+lms-learn-lesson/\d+">Resume</a></div>~', $a));
check('progress card: none of the other states', !str_contains($a, 'lms-done-badge') && !str_contains($a, 'lms-ended-badge') && !str_contains($a, 'Review lessons') && !str_contains($a, 'View course'));
check('progress card: no Next line on My courses', !str_contains($a, 'lms-next'));
check('title is escaped', str_contains($a, 'Spreadsheets &lt;i&gt;101&lt;/i&gt;') && !str_contains($a, '<i>101'));

$a = article($page, 'Charts');
check('completed card: class and badge', str_contains($a, 'class="lms-card is-done"') && (bool) preg_match('~<span class="lms-done-badge">.*Completed on 16 November 2026</span>~', $a));
check('completed card: Review lessons', (bool) preg_match('~<a class="lms-btn lms-btn-2" href="[^"]+lms-learn-lesson/\d+">Review lessons</a>~', $a));
check('completed card: none of the others', !str_contains($a, 'lms-progress') && !str_contains($a, 'lms-ended-badge') && !str_contains($a, 'Resume') && !str_contains($a, 'Last studied') && !str_contains($a, 'Enrolled '));

$a = article($page, 'Photo');
check('ended card: class, badge and line', str_contains($a, 'class="lms-card is-ended"') && (bool) preg_match('~<span class="lms-ended-badge">.*Access ended</span>~', $a) && str_contains($a, 'Your access to this course has ended. Your progress is kept.'));
check('ended card: every link is the product', preg_match_all('~href="([^"]+)"~', $a, $m) === 3 && array_unique($m[1]) === array('https://example.test/p/30'));
check('ended card: no lesson link, none of the others', !str_contains($a, 'lms-learn') && !str_contains($a, 'lms-progress') && !str_contains($a, 'lms-done-badge') && !str_contains($a, 'Resume'));
check('ended card: quoted title is escaped', str_contains($a, 'Photo &quot;basics&quot;'));

harness_section('certificate button');
$enrol   = cards_world();
$sheet   = 'https://example.test/lms-learn-certificate/20';
$cards   = ContinueLearning::mine(5, '', NOW)['cards'];
pin('only the completed card of a course with certificates carries the address', array(50 => '', 30 => '', 20 => $sheet, 10 => ''), array_column($cards, 'certificateUrl', 'item'));
$page = mine_page();
$a    = article($page, 'Charts');
check('completed card: Certificate before Review lessons', (bool) preg_match('~<div class="lms-card-acts"><a class="lms-btn lms-btn-2 lms-cert-link" href="' . preg_quote($sheet, '~') . '"><span class="lms-ico lms-ico-award" aria-hidden="true"></span>Certificate</a>\s*<a class="lms-btn lms-btn-2" href="[^"]+lms-learn-lesson/\d+">Review lessons</a></div>~', $a), $a);
pin('one button on the page', 1, substr_count($page, 'lms-cert-link'));
check('a card in progress and an ended card have none', !str_contains(article($page, 'Spreadsheets'), 'certificate') && !str_contains(article($page, 'Photo'), 'certificate'));
check('the strip has none', !str_contains(ContinueLearning::html(ContinueLearning::cards(5, 0, NOW), true), 'lms-cert-link'));
$with = Plugin::courses()->find(20);
Plugin::courses()->save(new Course(20, false, $with->sections));
check('a course without certificates: no button, Review lessons stays', !str_contains(mine_page(), 'lms-cert-link') && str_contains(article(mine_page(), 'Charts'), 'Review lessons'));
pin('and no address in the card', '', card_of(ContinueLearning::mine(5, '', NOW)['cards'], 20)['certificateUrl']);
Plugin::courses()->save($with);
check('the button is back with the switch', str_contains(mine_page(), 'lms-cert-link'));
$enrol->setStatus(2, 'revoked', null);
check('a completed seat that was revoked has none', !str_contains(mine_page(), 'lms-cert-link') && !str_contains(mine_page(), 'lms-learn-certificate'));
cards_world();

harness_section('my courses tabs and empty lines');
$page = mine_page('done');
check('Completed tab: one card, tab lit', substr_count($page, '<article') === 1 && str_contains($page, 'Charts') && (bool) preg_match('~show=done" aria-current="page">Completed<small>1</small>~', $page));
$page = mine_page('<junk>');
check('junk show: All, and the value is not printed', substr_count($page, '<article') === 4 && !str_contains($page, 'junk'));
$enrol = cards_world();
$enrol->setStatus(3, 'active', null);
$page = mine_page('ended');
check('empty tab: a quiet line and the tabs stay', substr_count($page, '<article') === 0 && str_contains($page, '<p class="lms-empty">') && str_contains($page, 'lms-tabs') && !str_contains($page, 'not enrolled in any'));
lms_world(0);
$GLOBALS['lmsUser'] = 5;
$page = mine_page();
check('no seats: the browse line and no tabs', str_contains($page, 'You are not enrolled in any course yet.') && str_contains($page, 'https://example.test/catalogue') && !str_contains($page, 'lms-tabs'));
check('every class starts with lms- or is-', !preg_match('~class="(?:[^"]* )?(?!lms-|is-)[a-z]~', mine_page() . (cards_world() ? mine_page() : '')));
check('no comment in the page', !str_contains(mine_page(), '<!--'));

harness_section('continue strip');
$enrol = cards_world();
$strip = ContinueLearning::cards(5, ContinueLearning::STRIP, NOW);
pin('only active, not completed, live courses', array(50, 10), array_column($strip, 'item'));
pin('strip words', array('Start', 'Resume'), array_column($strip, 'action'));
$html = ContinueLearning::html($strip, true);
check('strip markup', str_contains($html, '<div class="lms-continue">') && substr_count($html, '<article class="lms-card is-progress">') === 2);
check('strip: Next line, escaped', str_contains($html, '<span class="lms-next">Next: First &lt;b&gt;steps&lt;/b&gt;</span>') && str_contains($html, 'Next: Formulas'));
check('strip: bar and count, no percent or date', str_contains($html, 'aria-valuenow="25"') && str_contains($html, '><b>1</b> of 4 done</span>') && !str_contains($html, '25%</span>') && !str_contains($html, 'Last studied'));
foreach (array(60, 61, 62) as $n => $item) {
    cards_course($item, array('L' . $item));
    $enrol->insert(5, $item, null, T0 + 1000 + $n);
}
$before = Products::$finder;
Products::$finder = static fn (array $ids): array => $before($ids) + array_fill_keys(array_intersect($ids, array(60, 61, 62)), array('title' => 'More', 'price' => 0, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/x', 'image' => ''));
pin('stops at 3, newest first', array(62, 61, 60), array_column(ContinueLearning::cards(5, ContinueLearning::STRIP, NOW), 'item'));
check('a card without an image prints no image link', !str_contains(ContinueLearning::html(ContinueLearning::cards(5, 1, NOW), true), 'lms-card-img'));
ob_start();
ContinueLearning::strip();
$out = (string) ob_get_clean();
check('the hook prints the strip for the signed-in student', substr_count($out, '<article') === 3 && str_contains($out, 'lms-continue'));
$GLOBALS['lmsUser'] = 0;
ob_start();
ContinueLearning::strip();
pin('signed out: nothing', '', (string) ob_get_clean());
$GLOBALS['lmsUser'] = 6;
ob_start();
ContinueLearning::strip();
pin('no courses: nothing', '', (string) ob_get_clean());

harness_section('a completed course whose product is off the shop');
$enrol = cards_world();
$enrol->rows[4]['completedAt'] = T0 + 500;
$sheet = 'https://example.test/lms-learn-certificate/40';
$mine  = ContinueLearning::mine(5, 'done', NOW);
pin('it is listed under Completed', array(array(40, 20), array(5, 2, 2, 1)), array(array_column($mine['cards'], 'item'), array_column($mine['tabs'], 'count')));
$c40 = card_of($mine['cards'], 40);
pin('the card leads only to the certificate', array($sheet, $sheet, '', ''), array($c40['url'], $c40['certificateUrl'], $c40['action'], $c40['image']));
$a = article(mine_page('done'), 'Hidden');
check('one button: Certificate', preg_match_all('~<a class="lms-btn[^"]*" href="([^"]+)"~', $a, $m) === 1 && $m[1] === array($sheet), $a);
check('no lesson, course or product link', !str_contains($a, 'lms-learn-lesson') && !str_contains($a, 'lms-learn-course') && !str_contains($a, '/p/40'));
$with = Plugin::courses()->find(40);
Plugin::courses()->save(new Course(40, false, $with->sections));
pin('without certificates it is left out', array(20), array_column(ContinueLearning::mine(5, 'done', NOW)['cards'], 'item'));
$enrol = cards_world();
$enrol->rows[4]['completedAt'] = T0 + 500;
$enrol->setStatus(4, 'revoked', null);
pin('a revoked one is left out', array(50, 30, 20, 10), array_column(ContinueLearning::mine(5, '', NOW)['cards'], 'item'));

harness_section('a completed seat that was revoked has no certificate');
$enrol = cards_world();
$enrol->setStatus(2, 'revoked', null);
pin('the ended card carries no address', '', card_of(ContinueLearning::mine(5, '', NOW)['cards'], 20)['certificateUrl']);

harness_section('the teacher line on My courses');
cards_world();
$taught          = Plugin::courses()->find(10);
$taught->teacher = 'Priya &amp; "Raman"';
Plugin::courses()->save($taught);
$page = mine_page();
check('a course with a teacher names them under the title, escaped once', (bool) preg_match('~</h3>\s*<p class="lms-meta lms-by">Priya &amp; &quot;Raman&quot;</p>~', article($page, 'Spreadsheets')), article($page, 'Spreadsheets'));
pin('a course with no teacher has no line', 1, substr_count($page, 'lms-by'));
$ended          = Plugin::courses()->find(30);
$ended->teacher = 'Tom';
Plugin::courses()->save($ended);
check('an ended card names the teacher too', str_contains(article(mine_page(), 'Photo'), '<p class="lms-meta lms-by">Tom</p>'));
check('the Continue strip has no teacher line', !str_contains(ContinueLearning::html(ContinueLearning::cards(5, ContinueLearning::STRIP, NOW), true), 'lms-by'));
$counting      = new CountingStore(Plugin::store());
$memory        = Plugin::$enrolmentStore;
Plugin::reset();
Plugin::$store          = $counting;
Plugin::$enrolmentStore = $memory;
$cards = ContinueLearning::mine(5, '', NOW)['cards'];
$reads = $counting->reads;
ContinueLearning::html($cards);
pin('drawing the cards reads nothing more', 0, $counting->reads - $reads);

harness_section('teacher link');
cards_world();
$free          = Plugin::courses()->find(10);
$free->teacher = 'Free Name';
Plugin::courses()->save($free);
$world = byline_world(array(20 => 7, 30 => 8), array(7 => array('name' => 'Ana <López>', 'username' => 'ana', 'live' => true), 8 => array('name' => 'Off', 'username' => 'off', 'live' => false)), array(7, 8));
$cards = ContinueLearning::mine(5, 'all', NOW)['cards'];
pin('a teacher course: the account name and page', array('Ana <López>', 'https://example.test/lms-teacher-page/ana'), array(card_of($cards, 20)['teacher'], card_of($cards, 20)['teacherUrl']));
pin('an admin course: the free text, no page', array('Free Name', ''), array(card_of($cards, 10)['teacher'], card_of($cards, 10)['teacherUrl']));
pin('a teacher whose page would 404: no page', '', card_of($cards, 30)['teacherUrl']);
$html = ContinueLearning::html($cards);
check('the name is a link, escaped', str_contains($html, '<p class="lms-meta lms-by"><a href="https://example.test/lms-teacher-page/ana">Ana &lt;López&gt;</a></p>'));
check('an admin name stays plain text', str_contains($html, '<p class="lms-meta lms-by">Free Name</p>'));
$reads = array($world->items->calls['facts'], $world->reads['accounts']);
pin('the strip names no teacher', '', ContinueLearning::cards(5, 0, NOW)[0]['teacherUrl'] ?? '');
pin('one read of items and accounts for the whole list', array(1, 1), $reads);
Byline::use(null);

harness_section('reads');
cards_world();
$counting      = new CountingStore(Plugin::store());
$memory        = Plugin::$enrolmentStore;
Plugin::reset();
Plugin::$store          = $counting;
Plugin::$enrolmentStore = $memory;
ContinueLearning::mine(5, 'progress', NOW);
// Seats 10, 20, 30 and 50 read one course key each; the two cards shown read their lessons in one read each.
pin('one course key per listed seat and each shown card\'s lessons once', 4 + 2, $counting->reads);

exit(harness_result());
