<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Outline::apply: what a posted outline may and may not do. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Outline;

/** @return array<int,array<int,int>> section id => item ids */
function shape(Course $c): array
{
    $out = array();
    foreach ($c->sections as $s) {
        $out[$s['id']] = $s['items'];
    }

    return $out;
}

function base(): Course
{
    return new Course(9, false, false, array(
        array('id' => 1, 'title' => 'Start', 'items' => array(10, 11, 12)),
        array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
    ));
}

$store = fresh();
$store->counter = 100;

harness_section('reorder and move');
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array(12, 10, 11)),
    array('id' => 2, 'title' => 'Next', 'items' => array(14, 13)),
));
pin('reorder inside a section', array(1 => array(12, 10, 11), 2 => array(14, 13)), shape($c));
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array(10, 13, 11)),
    array('id' => 2, 'title' => 'Next', 'items' => array(12, 14)),
));
pin('move between sections', array(1 => array(10, 13, 11), 2 => array(12, 14)), shape($c));
pin('titles are kept', array('Start', 'Next'), array_column($c->sections, 'title'));
pin('the course keeps its id and switches', array(9, false, false), array($c->itemId, $c->free, $c->certificate));

harness_section('what the post may not do');
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array(10, 999, 11, 12)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
));
pin('an id from another course is dropped', array(1 => array(10, 11, 12), 2 => array(13, 14)), shape($c));
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array(10, 11, 12, 10)),
    array('id' => 2, 'title' => 'Next', 'items' => array(11, 13, 14)),
));
pin('a repeated id is kept once, where it first stands', array(1 => array(10, 11, 12), 2 => array(13, 14)), shape($c));
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array('10', 'x', -3, 0, 1.5, null, array(1), 11, 12)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
));
pin('only whole positive ids count', array(1 => array(10, 11, 12), 2 => array(13, 14)), shape($c));
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'Start', 'items' => array(10)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13)),
));
pin('ids the post left out land in the last section, in course order', array(1 => array(10), 2 => array(13, 11, 12, 14)), shape($c));
$c = Outline::apply(base(), array());
pin('an empty post puts every lesson in one new section', array(101 => array(10, 11, 12, 13, 14)), shape($c));

harness_section('sections');
$c = Outline::apply(base(), array(
    array('id' => 0, 'title' => 'New one', 'items' => array(10, 11, 12)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
));
pin('a new section gets an id from the counter', array(102, 2), array_column($c->sections, 'id'));
$c = Outline::apply(base(), array(
    array('id' => 77, 'title' => 'Made up', 'items' => array(10, 11, 12)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
));
check('a section id the course never had is replaced', $c->sections[0]['id'] !== 77);
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => 'A', 'items' => array(10, 11, 12)),
    array('id' => 1, 'title' => 'B', 'items' => array(13, 14)),
));
check('a repeated section id is replaced', $c->sections[0]['id'] === 1 && $c->sections[1]['id'] !== 1);
$c = Outline::apply(base(), array(
    array('id' => 1, 'title' => '  <b>Start</b>  ' . str_repeat('x', 300), 'items' => array(10, 11, 12)),
    array('id' => 2, 'title' => 'Next', 'items' => array(13, 14)),
));
pin('a title loses tags and is cut at 200', 200, mb_strlen($c->sections[0]['title']));
check('no tag left in the title', strpos($c->sections[0]['title'], '<') === false);
$c = Outline::apply(new Course(9, false, false, array(array('id' => 1, 'title' => 'A', 'items' => array()), array('id' => 2, 'title' => 'B', 'items' => array()))), array(
    array('id' => 1, 'title' => 'A', 'items' => array()),
));
pin('an empty section can be dropped', array(1 => array()), shape($c));

harness_section('limits');
$big = array(array('id' => 1, 'title' => 'Big', 'items' => range(1, 501)));
$held = new Course(9, false, false, array(array('id' => 1, 'title' => 'Big', 'items' => range(1, 500))));
$threw = false;
try {
    Outline::apply($held, $big);
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('more than 500 entries are refused', $threw);
$ok = Outline::apply($held, array(array('id' => 1, 'title' => 'Big', 'items' => range(1, 500))));
pin('exactly 500 pass', 500, count($ok->sections[0]['items']));
$many = array();
for ($i = 1; $i <= 101; $i++) {
    $many[] = array('id' => 0, 'title' => 'S' . $i, 'items' => array());
}
$threw = false;
try {
    Outline::apply(base(), $many);
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('more than 100 sections are refused', $threw);
$threw = false;
try {
    Outline::apply(base(), array(array('id' => 1, 'title' => 'x', 'items' => 'nope')));
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('items that are not a list are refused', $threw);

exit(harness_result());
