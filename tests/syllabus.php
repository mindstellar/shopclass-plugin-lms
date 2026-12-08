<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Syllabus::of: the public facts of a course and nothing else. */

require __DIR__ . '/lib/front.php';

use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Syllabus;

lms_world();
$course = Plugin::courses()->find(10);
$s      = Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()));

harness_section('totals');
pin('lessons', 3, $s['totals']['lessons']);
pin('quizzes', 1, $s['totals']['quizzes']);
pin('sections', 2, $s['totals']['sections']);
pin('seconds', 180 + 540 + 3600, $s['totals']['seconds']);
pin('files count distinct', 2, $s['totals']['files']);
check('drip noticed', $s['totals']['drip']);

harness_section('rows');
pin('a lesson missing from the store is skipped', 1, count($s['sections'][1]['rows']));
pin('first section rows', 3, count($s['sections'][0]['rows']));
$row = $s['sections'][0]['rows'][0];
pin('row keys', array('drip', 'id', 'kind', 'preview', 'questions', 'seconds', 'title', 'type'), (function (array $r) { ksort($r); return array_keys($r); })($row));
check('preview flag', $row['preview']);
pin('drip days', 7, $s['sections'][0]['rows'][1]['drip']);
pin('section counts', array(2, 1), array($s['sections'][0]['lessons'], $s['sections'][0]['quizzes']));

$facts = static function (): array {
    $course = Plugin::courses()->find(10);
    $out    = array();
    foreach (Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()))['sections'] as $section) {
        foreach ($section['rows'] as $r) {
            $out[$r['title']] = array($r['kind'], $r['questions']);
        }
    }

    return $out;
};
pin('each row says what it is', array('Welcome <b>all</b>' => array('video', 0), 'Typing data' => array('read', 0), 'Quiz one' => array('quiz', 0), 'Formulas' => array('read', 0)), $facts());
foreach (Plugin::lessons()->many(Plugin::courses()->find(10)->lessonIds()) as $entry) {
    if ($entry->type === 'quiz') {
        $option      = static fn (int $id): array => array('id' => $id, 'text' => 'SECRET OPTION', 'right' => $id === 1);
        $entry->quiz = array('questions' => array(
            array('id' => 1, 'type' => 'single', 'text' => 'SECRET QUESTION', 'options' => array($option(1), $option(2))),
            array('id' => 2, 'type' => 'single', 'text' => 'SECRET QUESTION', 'options' => array($option(1), $option(2))),
        ));
        Plugin::lessons()->save($entry);
    }
}
pin('a quiz row says how many questions it has', array('quiz', 2), $facts()['Quiz one']);
$course = Plugin::courses()->find(10);
$s      = Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()));

harness_section('nothing private');
$json = json_encode($s);
foreach (array('SECRET BODY', 'SECRETVIDEO1', 'SECRET QUESTION', 'SECRET OPTION', 'youtube', 'right') as $needle) {
    check("no $needle", !str_contains($json, $needle));
}

harness_section('duration');
pin('none', '', Syllabus::duration(0));
pin('minutes', '9 min', Syllabus::duration(540));
pin('rounds up', '1 min', Syllabus::duration(10));
pin('hours', '3 h 40 min', Syllabus::duration(13200));
pin('whole hours', '2 h', Syllabus::duration(7200));

harness_section('free');
$variants = static fn (?int ...$prices): array => array_map(static fn (?int $p): array => array('i_price' => $p), $prices);
$free     = static fn (?int $listing, array $variants = array(), bool $live = true): bool => Syllabus::isFree(array('price' => Products::price($listing, $variants), 'live' => $live));
pin('a price of 0, sold online or not', array(true, true), array($free(0), $free(0, $variants(null))));
pin('a price', array(false, false), array($free(100), $free(100, $variants(null))));
pin('no price at all', array(false, false), array($free(null), $free(null, $variants(null))));
pin('options: free only when every one is 0', array(true, true, false, false, false), array($free(0, $variants(0, null)), $free(500, $variants(0, 0)), $free(0, $variants(0, 500)), $free(0, $variants(null, 500)), $free(null, $variants(0, null))));
pin('off the shop, and no product', array(false, false), array($free(0, array(), false), Syllabus::isFree(null)));

exit(harness_result());
