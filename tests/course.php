<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Course: the value object, the Courses service and the stored shape. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;

$store   = fresh();
$courses = new Courses($store);
$lessons = new Lessons($store);

harness_section('value object');
$c = new Course(5, true, false, array(array('id' => 1, 'title' => 'One', 'items' => array(3, 4)), array('id' => 2, 'title' => 'Two', 'items' => array(7))));
pin('toArray is the stored shape', array(
    'v' => 1, 'free' => true, 'certificate' => false,
    'sections' => array(array('id' => 1, 'title' => 'One', 'items' => array(3, 4)), array('id' => 2, 'title' => 'Two', 'items' => array(7))),
), $c->toArray());
pin('round trip', $c->toArray(), Course::fromArray(5, $c->toArray())->toArray());
pin('lessonIds is every id in order', array(3, 4, 7), $c->lessonIds());
pin('counts without lessons', array('sections' => 2, 'items' => 3, 'lessons' => 3, 'quizzes' => 0), $c->counts());
$q = $lessons->create(5, 'quiz', 'Check');
$a = $lessons->create(5, 'lesson', 'Read');
$c2 = new Course(5, false, false, array(array('id' => 1, 'title' => 'S', 'items' => array($a->id, $q->id))));
pin('counts split lessons and quizzes', array('sections' => 1, 'items' => 2, 'lessons' => 1, 'quizzes' => 1), $c2->counts(array($a->id => $a, $q->id => $q)));

harness_section('teacher and what you will learn');
$t = new Course(5, false, false, array(), 'Priya Raman', array('Build a budget', 'Read a chart'));
pin('both are stored with the course', array('Priya Raman', array('Build a budget', 'Read a chart')), array($t->toArray()['teacher'] ?? null, $t->toArray()['learn'] ?? null));
$back = Course::fromArray(5, $t->toArray());
pin('round trip', array('Priya Raman', array('Build a budget', 'Read a chart')), array($back->teacher, $back->learn));
pin('the version stays 1', 1, $t->toArray()['v']);
$old = Course::fromArray(5, array('v' => 1, 'free' => false, 'certificate' => false, 'sections' => array()));
pin('a value stored before the fields reads with both empty', array('', array()), array($old->teacher, $old->learn));
check('and an empty course stores neither', !array_key_exists('teacher', $old->toArray()) && !array_key_exists('learn', $old->toArray()));
$odd = Course::fromArray(5, array('v' => 1, 'sections' => array(), 'teacher' => array('x'), 'learn' => 'text'));
pin('a teacher or list of another shape reads as empty', array('', array()), array($odd->teacher, $odd->learn));
$long  = new Course(5, false, false, array(), "  <b>Priya</b>\n<script>x()</script> Raman " . str_repeat('é', 100), array_merge(
    array('<i>One</i> <a href="#">point</a>', '', "   \t ", str_repeat('ü', 200), 'two' . "\n" . 'lines', array('not text')),
    array('five', 'six', 'seven', 'eight', 'nine', 'ten')
));
$clean = $long->toArray();
check('the teacher has no markup and is one line', str_starts_with($clean['teacher'], 'Priya x() Raman ') && !str_contains($clean['teacher'], '<'), $clean['teacher']);
pin('and is cut at 80 characters', 80, mb_strlen($clean['teacher']));
pin('a point has no markup', 'One point', $clean['learn'][0]);
pin('a point is cut at 140 characters', 140, mb_strlen($clean['learn'][1]));
pin('a line break inside a point becomes a space', 'two lines', $clean['learn'][2]);
pin('empty lines and values that are not text are dropped, and the ninth line too', array('five', 'six', 'seven', 'eight', 'nine'), array_slice($clean['learn'], 3));
$read = Course::fromArray(5, array('teacher' => $long->teacher, 'learn' => $long->learn) + $clean);
pin('a stored value over the limits reads cut the same way', array($clean['teacher'], $clean['learn']), array($read->teacher, $read->learn));
pin('typed text comes back from its stored form', 'Tom & Ann O\'Hara <b>', Course::typed('Tom &amp; Ann O&#039;Hara &lt;b&gt;'));
$made = (new Courses(fresh()))->create(8);
$made->teacher = 'Tom Okafor';
$made->learn   = array('Ask for directions');
Plugin::courses()->save($made);
pin('the service saves and reads them', array('Tom Okafor', array('Ask for directions')), array(Plugin::courses()->find(8)->teacher, Plugin::courses()->find(8)->learn));

harness_section('malformed input reads as null');
foreach (array(
    'a string'             => 'oops',
    'no sections key'      => array('v' => 1, 'free' => false, 'certificate' => false),
    'sections not a list'  => array('v' => 1, 'free' => false, 'certificate' => false, 'sections' => 'x'),
    'section without id'   => array('v' => 1, 'free' => false, 'certificate' => false, 'sections' => array(array('title' => 'a', 'items' => array()))),
    'items not ids'        => array('v' => 1, 'free' => false, 'certificate' => false, 'sections' => array(array('id' => 1, 'title' => 'a', 'items' => array('x')))),
    'a newer version'      => array('v' => 2, 'free' => false, 'certificate' => false, 'sections' => array()),
) as $label => $data) {
    pin($label, null, Course::fromArray(5, $data));
}

harness_section('service');
pin('no course yet', null, $courses->find(5));
$made = $courses->create(5);
pin('create makes an empty course', array(5, false, false, array()), array($made->itemId, $made->free, $made->certificate, $made->sections));
pin('find reads it back', $made->toArray(), $courses->find(5)->toArray());
$made->free     = true;
$made->sections = array(array('id' => 1, 'title' => 'S', 'items' => array(1)));
$courses->save($made);
pin('save keeps changes', true, $courses->find(5)->free);
pin('a second create does not wipe the outline', 1, count($courses->create(5)->sections));
pin('stored under the course group, key = product id', true, isset($store->rows['lms_course']['5']));
$store->setRaw('lms_course', '6', '{not json');
pin('damaged JSON reads as null', null, $courses->find(6));
$store->setRaw('lms_course', '7', '"text"');
pin('a stored string reads as null', null, $courses->find(7));
$store->setRaw('lms_course', '8', 'null');
pin('a stored null reads as null', null, $courses->find(8));

harness_section('page');
$s2 = fresh();
$cs = new Courses($s2);
foreach (array(3, 10, 9, 21) as $id) {
    $cs->create($id);
}
$s2->setRaw('lms_course', '15', '{bad');
$ids = static fn (array $p): array => array_map(static fn (Course $c): int => $c->itemId, $p['items']);
$p1 = $cs->page(2, null);
pin('first page, key order as text; a damaged row uses a place', array(10), $ids($p1));
pin('the next page starts after the last key read', '15', $p1['next']);
$p2 = $cs->page(2, $p1['next']);
pin('second page', array(21, 3), $ids($p2));
$p3 = $cs->page(2, $p2['next']);
pin('third page', array(9), $ids($p3));
pin('no next page when the rows ran out', null, $p3['next']);

harness_section('ids never repeat');
$s3  = fresh();
$ids = array();
$ls  = new Lessons($s3);
for ($i = 0; $i < 20; $i++) {
    $ids[] = $ls->create(1, 'lesson', 'L' . $i)->id;
}
$ids[] = $s3->nextId();
pin('twenty-one different ids', 21, count(array_unique($ids)));
pin('meta group is used for the counter', true, Plugin::store() === $s3);

exit(harness_result());
