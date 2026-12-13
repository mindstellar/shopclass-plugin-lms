<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** LessonEditor as an admin and as a teacher, with stand-in role and owner lookups. */

require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/BusyStore.php';

use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Files;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Lessons;
use mindstellar\lms\Store;
use mindstellar\lms\Teacher\TeacherPolicy;

/** Core's rich-text cleaner is tested in lesson-form.php; here it only has to run. */
function osc_sanitize_html($html)
{
    return strip_tags((string) $html, '<p><strong>');
}

const TESS = 7;
const TARA = 8;
const TIM  = 9;
const ABE  = 10;

/** @var array<int,?int> $owners product id => owner */
$owners   = array();
$teachers = array(TESS, TARA);

function editor(Store $store): LessonEditor
{
    $items         = new MemoryItems();
    $items->owners = &$GLOBALS['owners'];
    $policy        = new TeacherPolicy($store, $items, static fn (int $user): bool => in_array($user, $GLOBALS['teachers'], true));

    return new LessonEditor(new Courses($store), new Lessons($store), $store, $policy);
}

/** A course whose one section holds a lesson and a quiz; returns their ids. */
function course(Store $store, int $id, string $state, ?int $owner): array
{
    $GLOBALS['owners'][$id] = $owner;
    $lessons = new Lessons($store);
    $lesson  = $lessons->create($id, Lesson::LESSON, 'Lesson of ' . $id);
    $quiz    = $lessons->create($id, Lesson::QUIZ, 'Quiz of ' . $id);
    (new Courses($store))->save(new Course($id, false, array(array('id' => $store->nextId(), 'title' => 'Start', 'items' => array($lesson->id, $quiz->id))), '', array(), $state));

    return array($lesson->id, $quiz->id);
}

/** @return array<string,mixed> */
function lessonPost(string $title, array $more = array()): array
{
    return $more + array('title' => $title, 'body' => '<p>Text</p><script>x()</script>', 'video' => '', 'length' => '1:30', 'drip' => '0', 'preview' => '', 'files' => array());
}

/** @return array<string,mixed> */
function quizPost(string $title): array
{
    return array('title' => $title, 'intro' => '', 'pass' => '70', 'attempts' => '', 'shuffle' => '', 'reveal' => '', 'questions' => (string) json_encode(array(
        array('type' => 'bool', 'text' => 'Sky is blue?', 'options' => array(array('text' => 'True', 'right' => true), array('text' => 'False', 'right' => false))),
    )));
}

$store = fresh();
$ed    = editor($store);
[$l10, $q10] = course($store, 10, Course::DRAFT, TESS);
[$l11, $q11] = course($store, 11, Course::LIVE, TESS);
[$l12, $q12] = course($store, 12, '', null);
[$l20, $q20] = course($store, 20, Course::DRAFT, TARA);
[$l30, $q30] = course($store, 30, Course::DRAFT, TIM);
[$l40, $q40] = course($store, 40, Course::DRAFT, ABE);
$lessons = new Lessons($store);
$courses = new Courses($store);
$admin   = Editor::admin();
$tess    = Editor::teacher(TESS);

harness_section('as an admin: what the admin actions gave');
$r = $ed->save($admin, $l12, Lesson::LESSON, lessonPost('Renamed'));
pin('a lesson is saved', array(true, EditResult::SAVED, 'The lesson is saved.', 12, $l12), array($r->ok, $r->code, $r->message, $r->courseId, $r->lessonId));
pin('with the fields read and cleaned', array('Renamed', 90, '<p>Text</p>x()'), array($lessons->find($l12)->title, $lessons->find($l12)->seconds, $lessons->find($l12)->body));
$r = $ed->save($admin, $q12, Lesson::QUIZ, quizPost('Check'));
pin('a quiz is saved', array(true, 'The quiz is saved.', 'Check', 1), array($r->ok, $r->message, $lessons->find($q12)->title, count($lessons->find($q12)->quiz['questions'])));
$r = $ed->save($admin, $l12, Lesson::LESSON, lessonPost('Bad', array('video' => 'https://evil.test/x')));
pin('a refused save says why and saves nothing', array(false, EditResult::INVALID, 'Renamed'), array($r->ok, $r->code, $lessons->find($l12)->title));
check('with the reasons', $r->errors !== array(), json_encode($r->errors));
$r = $ed->save($admin, $l12, Lesson::QUIZ, quizPost('Wrong type'));
pin('a lesson saved as a quiz is not found', array(false, EditResult::NOT_FOUND, 'That lesson or quiz no longer exists.', 'Renamed'), array($r->ok, $r->code, $r->message, $lessons->find($l12)->title));
pin('a lesson that never was', EditResult::NOT_FOUND, $ed->save($admin, 987654, Lesson::LESSON, lessonPost('x'))->code);
$r = $ed->delete($admin, $q12, 20);
pin('a delete naming another course is not found', array(EditResult::NOT_FOUND, true), array($r->code, $lessons->find($q12) !== null));
$r = $ed->delete($admin, $q12, 12);
pin('a delete', array(true, EditResult::REMOVED, 'The quiz is deleted.', 12), array($r->ok, $r->code, $r->message, $r->courseId));
pin('takes the key and the outline entry away', array(null, array($l12)), array($lessons->find($q12), $courses->find(12)->sections[0]['items']));
pin('a lesson says lesson', 'The lesson is deleted.', $ed->delete($admin, $l12)->message);
$orphan = $lessons->create(99, Lesson::LESSON, 'Course gone');
pin('a lesson whose course is gone is not found, for save and delete', array(EditResult::NOT_FOUND, EditResult::NOT_FOUND, true), array($ed->save($admin, $orphan->id, Lesson::LESSON, lessonPost('x'))->code, $ed->delete($admin, $orphan->id)->code, $lessons->find($orphan->id) !== null));

harness_section('as a teacher, on an own draft');
$r = $ed->save($tess, $l10, Lesson::LESSON, lessonPost('Mixing'));
pin('a lesson is saved', array(true, 'Mixing'), array($r->ok, $lessons->find($l10)->title));
$r = $ed->save($tess, $q10, Lesson::QUIZ, quizPost('Dough check'));
pin('a quiz is saved', array(true, 'Dough check'), array($r->ok, $lessons->find($q10)->title));
pin('the course is the stored lesson\'s', 10, $lessons->find($l10)->course);

harness_section('file ticks');
Files::$on     = true;
Files::$finder = static fn (int $itemId): array => array(
    array('pk_i_id' => $itemId * 10 + 1, 'fk_i_item_id' => $itemId, 's_name' => 'a.pdf', 'i_size' => 1, 's_token' => str_repeat('a', 32)),
    array('pk_i_id' => $itemId * 10 + 2, 'fk_i_item_id' => $itemId, 's_name' => 'b.pdf', 'i_size' => 1, 's_token' => str_repeat('b', 32)),
);
$ed->save($admin, $l10, Lesson::LESSON, lessonPost('Mixing', array('files' => array('102', '201', '101'))));
pin('only files of the course\'s product are ticked', array(102, 101), $lessons->find($l10)->files);
$ed->save($tess, $l10, Lesson::LESSON, lessonPost('Mixing', array('files' => array('101'))));
pin('a teacher cannot change file ticks', array(102, 101), $lessons->find($l10)->files);
Files::$on = false;
$ed->save($tess, $l10, Lesson::LESSON, lessonPost('Mixing', array('files' => array())));
pin('without Digital Goods the ticks stay', array(102, 101), $lessons->find($l10)->files);
Files::$on     = null;
Files::$finder = null;

harness_section('as a teacher, on lessons that are not theirs to change');
$cases = array(
    'another teacher\'s draft'        => array(TESS, $l20, $q20, 20),
    'an own live course'              => array(TESS, $l11, $q11, 11),
    'a course made by the admin'      => array(TESS, $l12, 0, 12),
    'an own draft, the role taken'    => array(TIM, $l30, $q30, 30),
    'an own draft, the role asked'    => array(ABE, $l40, $q40, 40),
    'user 0'                          => array(0, $l10, $q10, 10),
);
foreach ($cases as $label => [$user, $lesson, $quiz, $course]) {
    $by      = Editor::teacher($user);
    $before  = $store->rows;
    $counter = $store->counter;
    $codes   = array(
        $ed->save($by, $lesson, Lesson::LESSON, lessonPost('Taken over'))->code,
        $quiz > 0 ? $ed->save($by, $quiz, Lesson::QUIZ, quizPost('Taken over'))->code : EditResult::NOT_FOUND,
        $ed->delete($by, $lesson)->code,
        $ed->delete($by, $lesson, $course)->code,
    );
    pin($label . ': each answers not_found', array_fill(0, 4, EditResult::NOT_FOUND), $codes);
    pin($label . ': and no row changes', $before, $store->rows);
    pin($label . ': and no id is used', $counter, $store->counter);
}

harness_section('a lesson of another course');
$before = $store->rows;
pin('a delete naming an own draft is refused', EditResult::NOT_FOUND, $ed->delete($tess, $l20, 10)->code);
pin('and a save of it', EditResult::NOT_FOUND, $ed->save($tess, $l20, Lesson::LESSON, lessonPost('Mine now'))->code);
pin('neither course changes', $before, $store->rows);

harness_section('a teacher deletes from an own draft');
$r = $ed->delete($tess, $q10, 10);
pin('the quiz goes', array(true, null, array($l10)), array($r->ok, $lessons->find($q10), $courses->find(10)->sections[0]['items']));
pin('the course keeps its state', Course::DRAFT, $courses->find(10)->state);

harness_section('a held lock');
$locked = editor(new BusyStore($store));
$before = $store->rows;
foreach (array('admin' => $admin, 'teacher' => $tess) as $who => $by) {
    pin($who . ': save and delete answer busy', array(EditResult::BUSY, EditResult::BUSY), array($locked->save($by, $l10, Lesson::LESSON, lessonPost('Later'))->code, $locked->delete($by, $l10)->code));
}
pin('and nothing changes', $before, $store->rows);
$ed->save($tess, $l10, Lesson::LESSON, lessonPost('Locked'));
pin('a save takes the course lock', Courses::lockName(10), end($store->locks));

harness_section('other stores');
$main  = fresh();
$other = new MemoryStore();
[$l70, $q70] = course($other, 70, Course::DRAFT, TESS);
$side = editor($other);
$side->save($tess, $l70, Lesson::LESSON, lessonPost('Elsewhere'));
$side->save($tess, $q70, Lesson::QUIZ, quizPost('Elsewhere quiz'));
$side->delete($tess, $l70, 70);
pin('the editor wrote to the store it was given', array('Elsewhere quiz', null, array($q70)), array((new Lessons($other))->find($q70)->title, (new Lessons($other))->find($l70), (new Courses($other))->find(70)->sections[0]['items']));
pin('the site\'s store is not touched', array(array(), 0), array($main->rows, $main->counter));

exit(harness_result());
