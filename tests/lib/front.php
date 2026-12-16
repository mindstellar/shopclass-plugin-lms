<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Stand-ins for the core helpers the front markup calls. */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/MemoryEnrolments.php';

if (!defined('ABS_PATH')) {
    define('ABS_PATH', __DIR__);
}

function osc_language_field(): string
{
    return '<input type="hidden" name="lang" value="es">';
}

function osc_route_url($id, $args = array())
{
    return 'https://example.test/' . $id . ($args === array() ? '' : '/' . implode('/', $args));
}
function osc_esc_html($s)
{
    // As core's: an entity that is there already stays.
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false);
}
function _n($one, $many, $count, $domain = '')
{
    return $count === 1 ? $one : $many;
}
function osc_user_login_url($return = '')
{
    return 'https://example.test/login?return=' . rawurlencode((string) $return);
}
function osc_item_url_ns($id)
{
    return 'https://example.test/p/' . $id;
}
function osc_search_url($p = null)
{
    return 'https://example.test/catalogue';
}
function osc_is_web_user_logged_in()
{
    return ($GLOBALS['lmsUser'] ?? 0) > 0;
}
function osc_logged_user_id()
{
    return $GLOBALS['lmsUser'] ?? 0;
}

use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;

/** A fresh store with one course (item 10): two sections, three lessons, one quiz. Returns the enrolment store. */
function lms_world(?int $price = 3900): MemoryEnrolments
{
    $store = fresh();
    $enrol = new MemoryEnrolments();
    Plugin::$enrolmentStore = $enrol;
    $lessons = new Lessons($store);
    $a = $lessons->create(10, Lesson::LESSON, 'Welcome <b>all</b>');
    $a->preview = true;
    $a->seconds = 180;
    $a->body = 'SECRET BODY';
    $a->video = array('provider' => 'youtube', 'id' => 'SECRETVIDEO1');
    $a->files = array(7, 8);
    $lessons->save($a);
    $b = $lessons->create(10, Lesson::LESSON, 'Typing data');
    $b->seconds = 540;
    $b->drip = 7;
    $b->files = array(8);
    $lessons->save($b);
    $q = $lessons->create(10, Lesson::QUIZ, 'Quiz one');
    $q->quiz = array('questions' => array(array('q' => 'SECRET QUESTION')));
    $lessons->save($q);
    $c = $lessons->create(10, Lesson::LESSON, 'Formulas');
    $c->seconds = 3600;
    $lessons->save($c);
    $course = new Course(10, true, array(
        array('id' => 1, 'title' => 'Start', 'items' => array($a->id, $b->id, $q->id)),
        array('id' => 2, 'title' => '', 'items' => array($c->id, 9999)),
    ));
    (new Courses($store))->save($course);
    Products::$finder = static function (array $ids) use ($price): array {
        $out = array();
        foreach ($ids as $id) {
            if ($id === 10) {
                $out[10] = array('title' => 'Spreadsheets <i>101</i>', 'price' => $price, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/10', 'image' => 'https://example.test/i/10.jpg');
            }
        }

        return $out;
    };
    $GLOBALS['lmsUser'] = 0;

    return $enrol;
}
