<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Lessons: the value object, the service, and what delete and remove take away. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Courses;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;

$store   = fresh();
$courses = new Courses($store);
$lessons = new Lessons($store);

harness_section('value object');
$l = Lesson::fromArray(4, array('v' => 1, 'course' => 9, 'type' => 'lesson', 'title' => 'Hello', 'body' => '<p>x</p>',
    'video' => array('provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'), 'seconds' => 90, 'drip' => 7, 'preview' => true, 'files' => array(3, 4), 'quiz' => null));
pin('fields read', array(4, 9, 'lesson', 'Hello', 90, 7, true, array(3, 4)), array($l->id, $l->course, $l->type, $l->title, $l->seconds, $l->drip, $l->preview, $l->files));
pin('toArray is the stored shape', array('v' => 1, 'course' => 9, 'type' => 'lesson', 'title' => 'Hello', 'body' => '<p>x</p>',
    'video' => array('provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'), 'seconds' => 90, 'drip' => 7, 'preview' => true, 'files' => array(3, 4), 'quiz' => null), $l->toArray());
$q = Lesson::fromArray(5, array('v' => 1, 'course' => 9, 'type' => 'quiz', 'title' => 'Q', 'quiz' => array('pass' => 70, 'questions' => array())));
pin('a quiz keeps its array as it is', array('pass' => 70, 'questions' => array()), $q->quiz);
pin('missing fields take defaults', array('', null, 0, 0, false, array()), array($q->body, $q->video, $q->seconds, $q->drip, $q->preview, $q->files));
$bad = Lesson::fromArray(6, array('v' => 1, 'course' => 9, 'type' => 'lesson', 'title' => 'X', 'video' => array('provider' => 'evil', 'id' => 'x')));
pin('a video from an unknown provider reads as none', null, $bad->video);
foreach (array(
    'a string'      => 'x',
    'no course'     => array('v' => 1, 'type' => 'lesson', 'title' => 'x'),
    'course zero'   => array('v' => 1, 'course' => 0, 'type' => 'lesson', 'title' => 'x'),
    'unknown type'  => array('v' => 1, 'course' => 9, 'type' => 'page', 'title' => 'x'),
    'title missing' => array('v' => 1, 'course' => 9, 'type' => 'lesson'),
    'newer version' => array('v' => 2, 'course' => 9, 'type' => 'lesson', 'title' => 'x'),
) as $label => $data) {
    pin('malformed: ' . $label, null, Lesson::fromArray(1, $data));
}

harness_section('service');
$course = $courses->create(9);
$a = $lessons->create(9, 'lesson', 'First');
$b = $lessons->create(9, 'quiz', 'Quiz one');
pin('create sets course, type and title', array(9, 'lesson', 'First', 9, 'quiz'), array($a->course, $a->type, $a->title, $b->course, $b->type));
pin('find reads it back', $a->toArray(), $lessons->find($a->id)->toArray());
pin('unknown id', null, $lessons->find(9999));
$a->title = 'Renamed';
$lessons->save($a);
pin('save keeps changes', 'Renamed', $lessons->find($a->id)->title);
$threw = false;
try {
    $lessons->create(9, 'page', 'x');
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('an unknown type is refused', $threw);
$long = $lessons->create(9, 'lesson', str_repeat('é', 300));
pin('a long title is cut at 200', 200, mb_strlen($long->title));
$store->setRaw('lms_lesson', '500', '{broken');
pin('damaged JSON reads as null', null, $lessons->find(500));
$many = $lessons->many(array($b->id, 9999, $a->id, 500));
pin('many keeps the asked order and skips what is missing', array($b->id, $a->id), array_keys($many));


harness_section('many reads a course in one go');
$ids = array();
for ($i = 1; $i <= 30; $i++) {
    $ids[] = $lessons->create(9, $i % 10 === 0 ? 'quiz' : 'lesson', 'L' . $i)->id;
}
$outline = array_reverse($ids);
$store->delete('lms_lesson', (string) $ids[3]);
$store->setRaw('lms_lesson', (string) $ids[7], '{broken');
$store->set('lms_lesson', (string) $ids[11], array('v' => 2, 'course' => 9, 'type' => 'lesson', 'title' => 'newer'));
$store->reads = array('get' => 0, 'getMany' => 0);
$many = $lessons->many($outline);
pin('30 ids are one read of the store', array('get' => 0, 'getMany' => 1), $store->reads);
pin('in outline order, without the missing, the damaged and the unknown shape', array_values(array_diff($outline, array($ids[3], $ids[7], $ids[11]))), array_keys($many));
pin('each is the lesson of its id', array('L1', 'L30', 'quiz'), array($many[$ids[0]]->title, $many[$ids[29]]->title, $many[$ids[29]]->type));
$store->reads = array('get' => 0, 'getMany' => 0);
pin('no ids, and ids below 1, ask the store nothing', array(array(), array(), array('get' => 0, 'getMany' => 0)), array($lessons->many(array()), $lessons->many(array(0, -4)), $store->reads));
pin('an id asked twice comes back once', array($ids[0]), array_keys($lessons->many(array($ids[0], $ids[0]))));

harness_section('delete takes the id out of the outline');
$course->sections = array(
    array('id' => 1, 'title' => 'S1', 'items' => array($a->id, $b->id)),
    array('id' => 2, 'title' => 'S2', 'items' => array()),
);
$courses->save($course);
$lessons->delete($a);
pin('the lesson row is gone', null, $lessons->find($a->id));
pin('and its id is out of the section', array($b->id), $courses->find(9)->sections[0]['items']);
pin('the other lesson stays', true, $lessons->find($b->id) !== null);
pin('the outline is written with the course locked', \mindstellar\lms\Courses::lockName(9), end($store->locks));

harness_section('remove deletes its lessons and no one else\'s');
$other  = $courses->create(10);
$mine   = $lessons->create(9, 'lesson', 'Mine');
$theirs = $lessons->create(10, 'lesson', 'Theirs');
$other->sections = array(array('id' => 1, 'title' => 'T', 'items' => array($theirs->id)));
$courses->save($other);
$c = $courses->find(9);
$c->sections[0]['items'][] = $mine->id;
// A damaged outline names a lesson that belongs to course 10; it must not be taken with course 9.
$c->sections[0]['items'][] = $theirs->id;
$courses->save($c);
$courses->remove(9);
pin('the course is gone', null, $courses->find(9));
pin('its lessons are gone', array(null, null), array($lessons->find($b->id), $lessons->find($mine->id)));
pin('another course\'s lesson stays, even when named in the outline', true, $lessons->find($theirs->id) !== null);
pin('the other course stays', true, $courses->find(10) !== null);
$courses->remove(12345);
check('removing a course that does not exist is quiet', true);

exit(harness_result());
