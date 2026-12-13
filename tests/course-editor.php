<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** CourseEditor as an admin and as a teacher, with stand-in role and owner lookups. */

require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/MemoryEnrolments.php';
require_once __DIR__ . '/lib/BusyStore.php';

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Course;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\Courses;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Text;

const TESS = 7;
const TARA = 8;
const TIM  = 9;
const ABE  = 10;

/** Products of the shop: 50 and 51 are plain products. */
CourseList::$facts = static fn (array $ids): array => array_intersect_key(array(
    50 => array('title' => 'Bread', 'price' => 0, 'currency' => 'EUR', 'live' => true),
    51 => array('title' => 'Cakes', 'price' => 0, 'currency' => 'EUR', 'live' => true),
), array_flip($ids));

/** @var array<int,?int> $owners product id => owner */
$owners   = array();
$teachers = array(TESS, TARA);

function policy(Store $store): TeacherPolicy
{
    return new TeacherPolicy(
        $store,
        static fn (int $user): bool => in_array($user, $GLOBALS['teachers'], true),
        static fn (int $item): ?int => $GLOBALS['owners'][$item] ?? null,
        static fn (int $user): array => array_keys(array_filter($GLOBALS['owners'], static fn (?int $o): bool => $o === $user))
    );
}

function editor(Store $store): CourseEditor
{
    return new CourseEditor(new Courses($store), new Lessons($store), $store, policy($store));
}

/** A course with one section holding one lesson; returns the section and lesson ids. */
function course(Store $store, int $id, string $state, ?int $owner): array
{
    $GLOBALS['owners'][$id] = $owner;
    $lesson = (new Lessons($store))->create($id, Lesson::LESSON, 'Lesson of ' . $id);
    $section = $store->nextId();
    (new Courses($store))->save(new Course($id, false, array(array('id' => $section, 'title' => 'Start', 'items' => array($lesson->id))), 'Kept name', array('Kept point'), $state));

    return array($section, $lesson->id);
}

function outline(Store $store, int $id, array $extra = array()): string
{
    $c = (new Courses($store))->find($id);

    return (string) json_encode(array_map(static fn (array $s): array => array('id' => $s['id'], 'title' => $s['title'], 'items' => array_merge($s['items'], $extra)), $c->sections));
}

$store = fresh();
Plugin::$enrolmentStore = new MemoryEnrolments();
$ed = editor($store);
$admin = Editor::admin();

harness_section('as an admin: what the admin actions gave');
$r = $ed->addCourse($admin, 999);
pin('a product that does not exist', array(false, EditResult::NOT_FOUND, 'That product does not exist, or it is not a product of this shop.', null), array($r->ok, $r->code, $r->message, Plugin::courses()->find(999)));
$r = $ed->addCourse($admin, 50);
pin('a product becomes a course', array(true, EditResult::ADDED, 'The course is added. Build its outline.', 50), array($r->ok, $r->code, $r->message, $r->courseId));
pin('again: it says so', 'That product is a course already.', $ed->addCourse($admin, 50)->message);
$r = $ed->addSection($admin, 50, array());
pin('a section', array(true, EditResult::ADDED, 'The section is added.', 'Section 1'), array($r->ok, $r->code, $r->message, Plugin::courses()->find(50)->sections[0]['title']));
$sec = Plugin::courses()->find(50)->sections[0]['id'];
$r   = $ed->addEntry($admin, 50, $sec, Lesson::LESSON, array());
$new = Plugin::lessons()->find($r->lessonId);
pin('a lesson, named New lesson, in the section', array(true, 'The lesson is added. Write it.', 'New lesson', 50, array($r->lessonId)), array($r->ok, $r->message, $new->title, $new->course, Plugin::courses()->find(50)->sections[0]['items']));
$r = $ed->addEntry($admin, 50, $sec, Lesson::QUIZ, array());
pin('a quiz', array('The quiz is added. Write its questions.', Lesson::QUIZ), array($r->message, Plugin::lessons()->find($r->lessonId)->type));
$r = $ed->addEntry($admin, 50, 424242, Lesson::LESSON, array());
pin('an unknown section', array(false, EditResult::INVALID, 'That section does not exist. Nothing was added.'), array($r->ok, $r->code, $r->message));
$r = $ed->addEntry($admin, 50, $sec, 'page', array());
pin('a type that is neither', array(false, EditResult::INVALID), array($r->ok, $r->code));
$r = $ed->saveOutline($admin, 50, array('outline' => outline($store, 50), 'certificate' => true, 'teacher' => ' Ann  Lee ', 'learn' => "One\n\nTwo"));
$c = Plugin::courses()->find(50);
pin('the outline, with the switch, the name and the points', array(true, EditResult::SAVED, 'The outline is saved.', true, 'Ann Lee', array('One', 'Two')), array($r->ok, $r->code, $r->message, $c->certificate, $c->teacher, $c->learn));
$r = $ed->saveOutline($admin, 50, array('outline' => 'not json'));
pin('an outline that is not JSON', array(false, EditResult::BAD_OUTLINE), array($r->ok, $r->code));
check('says the limits', str_contains($r->message, '100 sections and 500 lessons'), $r->message);
pin('an unknown course', array(false, EditResult::NOT_FOUND, 'That course does not exist.'), (static fn ($r) => array($r->ok, $r->code, $r->message))($ed->saveOutline($admin, 404, array())));
$r = $ed->removeCourse($admin, 50);
pin('remove', array(true, EditResult::REMOVED, null), array($r->ok, $r->code, Plugin::courses()->find(50)));
pin('remove again', EditResult::NOT_FOUND, $ed->removeCourse($admin, 50)->code);

harness_section('limits');
$big = new Course(60, false, array_map(static fn (int $i): array => array('id' => 9000 + $i, 'title' => 'S', 'items' => array()), range(1, Course::MAX_SECTIONS)));
Plugin::courses()->save($big);
$r = $ed->addSection($admin, 60, array());
pin('the 101st section is refused', array(false, EditResult::FULL, 'The course has the most sections it can hold.', 100), array($r->ok, $r->code, $r->message, count(Plugin::courses()->find(60)->sections)));
$full = new Course(61, false, array(array('id' => 1, 'title' => 'S', 'items' => range(1, Course::MAX_ITEMS))));
Plugin::courses()->save($full);
$r = $ed->addEntry($admin, 61, 1, Lesson::LESSON, array());
pin('the 501st entry is refused', array(false, EditResult::FULL, 'A course has at most 500 lessons and quizzes.'), array($r->ok, $r->code, $r->message));

harness_section('as a teacher, on an own draft');
$store = fresh();
$ed    = editor($store);
[$s10, $l10] = course($store, 10, Course::DRAFT, TESS);
[$s11, $l11] = course($store, 11, Course::LIVE, TESS);
[$s12, $l12] = course($store, 12, '', TESS);
[$s20, $l20] = course($store, 20, Course::DRAFT, TARA);
[$s30, $l30] = course($store, 30, Course::DRAFT, TIM);
[$s40, $l40] = course($store, 40, Course::DRAFT, ABE);
$tess = Editor::teacher(TESS);

$r = $ed->addSection($tess, 10, array());
pin('a section is added', array(true, EditResult::ADDED), array($r->ok, $r->code));
$r = $ed->addEntry($tess, 10, $s10, Lesson::LESSON, array(), '  Mixing <b>dough</b> ');
pin('a lesson with the typed title', array(true, 'Mixing <b>dough</b>', 10), array($r->ok, Text::typed(Plugin::lessons()->find($r->lessonId)->title), Plugin::lessons()->find($r->lessonId)->course));
$typed = $r->lessonId;
$r     = $ed->addEntry($tess, 10, $s10, Lesson::QUIZ, array(), '');
pin('a quiz with no title is New quiz', 'New quiz', Plugin::lessons()->find($r->lessonId)->title);
$r = $ed->saveOutline($tess, 10, array('outline' => json_encode(array(array('id' => $s10, 'title' => 'Begin', 'items' => array($typed, $l10)))), 'certificate' => true, 'learn' => "Knead\nShape"));
$c = Plugin::courses()->find(10);
pin('the outline is saved', array(true, 'Begin', true, array('Knead', 'Shape')), array($r->ok, $c->sections[0]['title'], $c->certificate, $c->learn));
pin('a teacher cannot add a course', array(false, EditResult::REFUSED, null), array($ed->addCourse($tess, 51)->ok, $ed->addCourse($tess, 51)->code, Plugin::courses()->find(51)));
pin('or remove one, not even an own draft', array(EditResult::REFUSED, true), array($ed->removeCourse($tess, 10)->code, Plugin::courses()->find(10) !== null));

harness_section('a posted teacher name is ignored for a teacher');
$ed->saveOutline($tess, 10, array('outline' => outline($store, 10), 'teacher' => 'Somebody Else'));
pin('the stored name stays', 'Kept name', Plugin::courses()->find(10)->teacher);

harness_section('an outline save keeps state, teacher and points');
$ed->saveOutline($tess, 10, array('outline' => outline($store, 10)));
$c = Plugin::courses()->find(10);
pin('state, name and points', array(Course::DRAFT, 'Kept name', array('Knead', 'Shape')), array($c->state, $c->teacher, $c->learn));
pin('the certificate switch stays when the form does not post it', true, $c->certificate);
$ed->saveOutline(Editor::admin(), 12, array('outline' => outline($store, 12), 'certificate' => false));
pin('an admin save keeps a course with no state as it is', array('', 'Kept name', array('Kept point')), array(Plugin::courses()->find(12)->state, Plugin::courses()->find(12)->teacher, Plugin::courses()->find(12)->learn));

harness_section('foreign lesson ids in a posted outline');
$before20 = Plugin::courses()->find(20)->toArray();
$ed->saveOutline($tess, 10, array('outline' => outline($store, 10, array($l20, $l11))));
pin('they are not placed', false, in_array($l20, Plugin::courses()->find(10)->lessonIds(), true) || in_array($l11, Plugin::courses()->find(10)->lessonIds(), true));
pin('and the other course is unchanged', $before20, Plugin::courses()->find(20)->toArray());
pin('and its lesson still belongs to it', 20, Plugin::lessons()->find($l20)->course);

harness_section('as a teacher, on what is not theirs to change');
$cases = array(
    'another teacher\'s draft'      => array(TESS, 20, $s20),
    'an own live course'            => array(TESS, 11, $s11),
    'an own course made by the admin' => array(TESS, 12, $s12),
    'an own draft, the role taken'  => array(TIM, 30, $s30),
    'an own draft, the role asked'  => array(ABE, 40, $s40),
    'a course that does not exist'  => array(TESS, 404, 1),
    'user 0'                        => array(0, 10, $s10),
);
foreach ($cases as $label => [$user, $course, $section]) {
    $by      = Editor::teacher($user);
    $before  = $store->rows;
    $counter = $store->counter;
    $codes   = array(
        $ed->saveOutline($by, $course, array('outline' => '[]', 'certificate' => true, 'learn' => 'x'))->code,
        $ed->addSection($by, $course, array())->code,
        $ed->addEntry($by, $course, $section, Lesson::LESSON, array(), 'Sneaky')->code,
        $ed->addEntry($by, $course, $section, Lesson::QUIZ, array())->code,
    );
    pin($label . ': every method answers not_found', array_fill(0, 4, EditResult::NOT_FOUND), $codes);
    pin($label . ': and no row changes', $before, $store->rows);
    pin($label . ': and no id is used', $counter, $store->counter);
}
$r = $ed->saveOutline(Editor::teacher(TESS), 20, array());
pin('the answer is the same as for a course that does not exist', array($r->message, $r->courseId), array($ed->saveOutline($tess, 404, array())->message, $ed->saveOutline($tess, 404, array())->courseId));

harness_section('a held lock');
$busy = new BusyStore($store);
$locked = editor($busy);
$before = $store->rows;
foreach (array('admin' => Editor::admin(), 'teacher' => $tess) as $who => $by) {
    $codes = array(
        $locked->saveOutline($by, 10, array('outline' => '[]'))->code,
        $locked->addSection($by, 10, array())->code,
        $locked->addEntry($by, 10, $s10, Lesson::LESSON, array())->code,
    );
    pin($who . ': each answers busy', array_fill(0, 3, EditResult::BUSY), $codes);
}
pin('with the message', 'Another save of this course is running. Try again in a moment.', $locked->addSection($tess, 10, array())->message);
pin('and nothing changes', $before, $store->rows);
$ed->addSection($tess, 10, array());
pin('every change takes the course lock', Courses::lockName(10), end($store->locks));

harness_section('other stores');
$main  = fresh();
$other = new MemoryStore();
course($other, 70, Course::DRAFT, TESS);
$side = editor($other);
$sec  = (new Courses($other))->find(70)->sections[0]['id'];
$side->addSection($tess, 70, array());
$r = $side->addEntry($tess, 70, $sec, Lesson::LESSON, array(), 'Elsewhere');
$side->saveOutline($tess, 70, array('outline' => outline($other, 70), 'learn' => 'Point'));
pin('the editor wrote to the store it was given', array(2, 'Point'), array(count((new Courses($other))->find(70)->sections), (new Courses($other))->find(70)->learn[0]));
pin('and its ids come from that store', true, $r->lessonId > 0 && (new Lessons($other))->find($r->lessonId) !== null);
pin('the site\'s store is not touched', array(array(), 0), array($main->rows, $main->counter));

exit(harness_result());
