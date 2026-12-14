<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The teacher's outline post and page with stand-in role and owner lookups: the order of the checks, what each action calls and what the page prints. */

/** Every text the page asks to translate, so a check can see how a sentence is split. */
function __($text, $domain = '')
{
    $GLOBALS['lmsAsked'][] = $text;

    return $text;
}

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\Courses;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Teacher\OutlineActions;
use mindstellar\lms\Teacher\Pages;
use mindstellar\lms\Teacher\TeacherPolicy;

const TESS = 7;
const TARA = 8;
const MEMBER = 9;

$store  = fresh();
$owners = array();
$items         = new MemoryItems();
$items->owners = &$owners;
$items->enabled[12] = true;
$policy        = new TeacherPolicy($store, $items, static fn (int $user): bool => in_array($user, array(TESS, TARA), true));
$tokens        = 0;
$actions       = new OutlineActions(
    new CourseEditor($store, $policy),
    new LessonEditor($store, $policy),
    static function () use (&$tokens): void {
        $tokens++;
    }
);
Products::$finder = static fn (array $ids): array => array_intersect_key(array(
    10 => array('title' => 'Bread <b>at home</b>', 'price' => 0, 'currency' => 'EUR', 'live' => false),
), array_flip($ids));

/** A course with one section holding the given lessons; returns array(section id, lesson ids by title). */
$make = static function (int $id, int $owner, string $state, array $titles) use ($store, &$owners): array {
    $owners[$id] = $owner;
    $ids         = array();
    foreach ($titles as $title) {
        $ids[$title] = (new Lessons($store))->create($id, str_starts_with($title, 'Quiz') ? Lesson::QUIZ : Lesson::LESSON, $title)->id;
    }
    $section = $store->nextId();
    (new Courses($store))->save(new Course($id, false, array(array('id' => $section, 'title' => 'Start', 'items' => array_values($ids))), 'Kept name', array('Kept point'), $state));

    return array($section, $ids);
};
[$secA, $a] = $make(10, TESS, Course::DRAFT, array('First', 'Quiz one'));
[$secB, $b] = $make(20, TARA, Course::DRAFT, array('Other'));
[$secL, $l] = $make(30, TESS, Course::LIVE, array('Live'));
$titles = static fn (int $id): array => array_map(static fn (int $lid): string => Plugin::lessons()->find($lid)->title, array_merge(...array_column(Plugin::courses()->find($id)->sections, 'items') ?: array(array())));
$submit = static function (string $method, int $user, int $course, string $do, array $form = array('outline' => ''), string $title = '') use ($actions): array {
    $section = 0;
    if (preg_match('/^(add-lesson|add-quiz)-(\d+)$/', $do, $m) === 1) {
        [$do, $section] = array($m[1], (int) $m[2]);
    }

    return $actions->submit($method, $user, $course, $do, $section, $form, $title);
};

harness_section('the order of the checks');
$tokens = 0;
$r      = $submit('GET', TESS, 10, 'add-section');
check('a GET goes to the list and changes nothing', $r['kind'] === 'redirect' && $r['to'] === 'https://example.test/lms-teach-courses' && $tokens === 0 && count(Plugin::courses()->find(10)->sections) === 1, json_encode($r));
$r = $submit('POST', 0, 10, 'add-section');
check('a signed-out post checks the token, then goes to sign in', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return=') && $tokens === 1 && count(Plugin::courses()->find(10)->sections) === 1, json_encode($r));
pin('a member gets 404', 'not_found', $submit('POST', MEMBER, 10, 'add-section')['kind']);
pin('an action it does not know gets 404', 'not_found', $submit('POST', TESS, 10, 'wipe')['kind']);

harness_section('each action reaches its editor method');
$r = $submit('POST', TESS, 10, 'add-section');
check('add-section stores a section and goes back to the outline', $r['kind'] === 'redirect' && $r['to'] === 'https://example.test/lms-teach-outline/10' && $r['ok'] && $r['flash'] === 'The section is added.' && count(Plugin::courses()->find(10)->sections) === 2, json_encode($r));
$r = $submit('POST', TESS, 10, 'add-lesson-' . $secA, array('outline' => ''), '  Hello   there ');
check('add-lesson names the lesson as typed', $r['flash'] === 'The lesson is added. Write it.' && in_array('Hello there', $titles(10), true), json_encode($r));
$r = $submit('POST', TESS, 10, 'add-quiz-' . $secA, array('outline' => ''), 'Quiz two');
check('add-quiz makes a quiz', $r['flash'] === 'The quiz is added. Write its questions.' && Plugin::lessons()->find(Plugin::courses()->find(10)->sections[0]['items'][3])->type === Lesson::QUIZ, json_encode($r));
$r = $submit('POST', TESS, 10, 'add-lesson-424242');
check('an unknown section is an error line, not a 404', $r['kind'] === 'redirect' && $r['ok'] === false && $r['flash'] === 'That section does not exist. Nothing was added.', json_encode($r));
$outline = (string) json_encode(array(array('id' => $secA, 'title' => 'Renamed', 'items' => array($a['Quiz one'], $a['First']))));
$r       = $submit('POST', TESS, 10, 'save-outline', array('outline' => $outline));
check('save-outline renames and reorders', $r['flash'] === 'The outline is saved.' && Plugin::courses()->find(10)->sections[0]['title'] === 'Renamed' && array_slice(Plugin::courses()->find(10)->sections[0]['items'], 0, 2) === array($a['Quiz one'], $a['First']), json_encode($r));
$r = $submit('POST', TESS, 10, 'save-outline', array('outline' => 'not json'));
check('an outline that is not readable is an error line', $r['ok'] === false && str_contains($r['flash'], 'could not be read'), json_encode($r));
$r = $submit('POST', TESS, 10, 'remove-' . $a['First']);
check('remove deletes the lesson', $r['flash'] === 'The lesson is deleted.' && Plugin::lessons()->find($a['First']) === null && !in_array($a['First'], Plugin::courses()->find(10)->lessonIds(), true), json_encode($r));
pin('the course is still a draft and keeps its name and points', array(Course::DRAFT, 'Kept name', array('Kept point')), array(Plugin::courses()->find(10)->state, Plugin::courses()->find(10)->teacher, Plugin::courses()->find(10)->learn));

harness_section('a course that is not theirs');
$before = array(Plugin::courses()->find(20)->toArray(), Plugin::courses()->find(30)->toArray());
foreach (array('another teacher\'s draft' => 20, 'a disabled live course' => 30, 'an id that is not there' => 999) as $label => $id) {
    foreach (array('add-section', 'save-outline', 'add-lesson-' . $secB, 'add-quiz-' . $secB, 'remove-' . $b['Other'], 'remove-' . $l['Live']) as $do) {
        pin($label . ': ' . $do . ' is 404', 'not_found', $submit('POST', TESS, $id, $do, array('outline' => $outline))['kind']);
    }
}
pin('a lesson of another course named through an own course is 404', 'not_found', $submit('POST', TESS, 10, 'remove-' . $b['Other'])['kind']);
pin('and nothing changed', $before, array(Plugin::courses()->find(20)->toArray(), Plugin::courses()->find(30)->toArray()));
check('the other lessons are still there', Plugin::lessons()->find($b['Other']) !== null && Plugin::lessons()->find($l['Live']) !== null);

harness_section('the post route reads the form');
$GLOBALS['lmsUser'] = TESS;
Params::$server     = array('REQUEST_METHOD' => 'POST');
Params::$params     = array('course' => 10, 'do' => 'add-lesson-' . $secA, 'outline' => '', 'new_title_' . $secA => 'From the form', 'new_title_0' => 'Not this one');
$GLOBALS['flashes'] = array();
try {
    $actions->respond();
    check('handle redirects', false);
} catch (Redirected $e) {
    check('it opens the new lesson', str_starts_with($e->getMessage(), 'https://example.test/lms-teach-lesson/'), $e->getMessage());
}
check('the title typed beside the pressed button is the one used', in_array('From the form', $titles(10), true) && !in_array('Not this one', $titles(10), true) && $GLOBALS['flashes'] === array('ok:The lesson is added. Write it.'), json_encode($GLOBALS['flashes']));
OutlineActions::register();
pin('the post route is hooked to handle', array(OutlineActions::class, 'handle'), $GLOBALS['added']['lms-teach-outline-save']);

harness_section('the page');
Pages::$view = array('page' => 'outline', 'id' => 10);
$GLOBALS['enqueued'] = array();
ob_start();
require __DIR__ . '/../views/teach/outline.php';
$html = (string) ob_get_clean();
check('it names the course, escaped', str_contains($html, 'Bread &lt;b&gt;at home&lt;/b&gt;') && !str_contains($html, '<b>at home'), substr($html, 0, 300));
check('it draws the sections and rows with a token and the course id', str_contains($html, 'FORMTOKEN') && str_contains($html, 'name="course" value="10"') && substr_count($html, 'data-sort-item') === count(Plugin::courses()->find(10)->lessonIds()), $html);
check('a row with lessons cannot be removed as a section', preg_match('~data-section-remove disabled~', $html) === 1);
check('a row\'s remove button asks first', str_contains($html, 'data-confirm="Remove &quot;Quiz one&quot;?'), $html);
check('lesson and quiz editors are linked', str_contains($html, '>Edit<') && str_contains($html, 'lms-teach-lesson/') && str_contains($html, 'lms-teach-quiz/'));
check('the script is loaded; the sheet is queued on init', in_array('script:lms-teach-outline', $GLOBALS['enqueued'], true) && !in_array('style:lms-teach-outline', $GLOBALS['enqueued'], true));
$encoded = (new Lessons($store))->create(10, Lesson::LESSON, 'Tom &amp; "Jerry" <i>');
$course  = Plugin::courses()->find(10);
$course->sections[] = array('id' => $store->nextId(), 'title' => 'A &amp; B', 'items' => array($encoded->id));
Plugin::courses()->save($course);
ob_start();
require __DIR__ . '/../views/teach/outline.php';
$html = (string) ob_get_clean();
check('stored text shows as typed and is escaped once', str_contains($html, 'value="A &amp; B"') && str_contains($html, 'Tom &amp; &quot;Jerry&quot; &lt;i&gt;') && !str_contains($html, '<i>'), $html);
preg_match('~name="outline" value="([^"]*)"~', $html, $m);
$field = json_decode(html_entity_decode($m[1]), true);
check('the outline field holds the ids and the titles as typed', is_array($field) && end($field)['title'] === 'A & B' && end($field)['items'] === array($encoded->id), $m[1] ?? '');
Pages::$view = array('page' => 'closed', 'contact' => 'https://example.test/contact');
ob_start();
require __DIR__ . '/../views/teach/outline.php';
$html = (string) ob_get_clean();
check('a former teacher sees only the closed line', str_contains($html, 'no longer have the teacher role') && !str_contains($html, 'data-sort-root'));
$GLOBALS['lmsAsked'] = array();
ob_start();
require __DIR__ . '/../views/teach/outline.php';
$html = (string) ob_get_clean();
check('with one sentence that links contact us', str_contains($html, 'If you think this is a mistake, <a href="https://example.test/contact">contact us</a>.'), $html);
check('translated as one text, not a sentence and a loose link', !in_array('contact us', $GLOBALS['lmsAsked'], true), implode(' | ', $GLOBALS['lmsAsked']));

exit(harness_result());
