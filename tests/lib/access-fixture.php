<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Two live courses, a hidden one and stray lessons on a memory store, with students in every
 * state. The site clock runs in Asia/Kolkata (UTC+05:30) so day starts differ from UTC.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/MemoryEnrolments.php';

use mindstellar\lms\Access;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Enrolments;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;

/**
 * @return array{access:Access,enrol:MemoryEnrolments,zone:DateTimeZone,enrolledAt:int,ids:array<string,int>,users:array<string,int>,products:array<int,array>}
 */
function lms_access_fixture(): array
{
    $store                  = fresh();
    $enrol                  = new MemoryEnrolments();
    Plugin::$enrolmentStore = $enrol;
    $courses                = Plugin::courses();
    $lessons                = Plugin::lessons();

    $products = array(
        10 => array('title' => 'Paid', 'price' => 39000000, 'currency' => 'USD', 'live' => true, 'url' => 'u10', 'image' => ''),
        13 => array('title' => 'Hidden', 'price' => 0, 'currency' => 'USD', 'live' => false, 'url' => 'u13', 'image' => ''),
        14 => array('title' => 'Other', 'price' => 9000000, 'currency' => 'USD', 'live' => true, 'url' => 'u14', 'image' => ''),
        20 => array('title' => 'A mug', 'price' => 5000000, 'currency' => 'USD', 'live' => true, 'url' => 'u20', 'image' => ''),
    );
    Products::$finder = static function (array $ids) use (&$products): array {
        return array_intersect_key($products, array_flip($ids));
    };

    $make = static function (int $course, string $title, array $set = array(), string $type = Lesson::LESSON) use ($lessons): Lesson {
        $l = $lessons->create($course, $type, $title);
        foreach ($set as $k => $v) {
            $l->$k = $v;
        }
        $lessons->save($l);

        return $l;
    };
    $open    = $make(10, 'Open', array('body' => '<p>Secret body</p>', 'video' => array('provider' => 'youtube', 'id' => 'abcDEF12345'), 'seconds' => 300, 'files' => array(501)));
    $drip    = $make(10, 'Week two', array('body' => '<p>Drip body</p>', 'video' => array('provider' => 'vimeo', 'id' => '123456789'), 'drip' => 7, 'files' => array(502)));
    $preview = $make(10, 'Taster', array('body' => '<p>Preview body</p>', 'preview' => true, 'drip' => 30, 'files' => array(503)));
    $quiz    = $make(10, 'Check', array('quiz' => array('pass' => 70, 'questions' => array(array('id' => 1, 'type' => 'single', 'text' => 'Sky?', 'options' => array(array('id' => 2, 'text' => 'Blue', 'right' => true), array('id' => 3, 'text' => 'Red', 'right' => false)))))), Lesson::QUIZ);
    $both    = $make(10, 'Shared file late', array('drip' => 7, 'files' => array(505)));
    $both2   = $make(10, 'Shared file now', array('files' => array(505)));
    $orphan  = $make(10, 'Not placed', array('body' => '<p>Orphan</p>'));
    $other   = $make(14, 'Other course', array('body' => '<p>Other body</p>'));
    $stray   = $make(14, 'Listed in the wrong course', array('body' => '<p>Stray</p>', 'files' => array(502)));
    $hidden  = $make(13, 'Hidden product', array('body' => '<p>Hidden</p>', 'preview' => true));
    $noCourse = $make(99, 'No course', array('body' => '<p>None</p>'));

    $c10           = $courses->create(10);
    $c10->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($open->id, $drip->id, $preview->id, $quiz->id, $both->id, $both2->id, $stray->id)));
    $courses->save($c10);
    $c14           = $courses->create(14);
    $c14->sections = array(array('id' => 2, 'title' => 'One', 'items' => array($other->id)));
    $courses->save($c14);
    $c13           = $courses->create(13);
    $c13->sections = array(array('id' => 3, 'title' => 'One', 'items' => array($hidden->id)));
    $courses->save($c13);

    // 2026-03-10 20:00 UTC is 2026-03-11 01:30 in Kolkata: drip 7 opens 2026-03-18 00:00 there.
    $enrolledAt = gmmktime(20, 0, 0, 3, 10, 2026);
    $users      = array('student' => 7, 'revoked' => 8, 'otherStudent' => 9, 'stranger' => 11, 'hiddenStudent' => 12);
    $enrol->insert(7, 10, 1, $enrolledAt);
    $r = $enrol->insert(8, 10, 2, $enrolledAt);
    $enrol->setStatus($r->id, Enrolment::REVOKED, null);
    $enrol->insert(9, 14, 3, $enrolledAt);
    $enrol->insert(12, 13, 4, $enrolledAt);

    $zone   = new DateTimeZone('Asia/Kolkata');
    $access = new Access($courses, $lessons, Plugin::enrolments(), static fn (): int => $enrolledAt + 30 * 86400, $zone);

    return array(
        'access'     => $access,
        'enrol'      => $enrol,
        'zone'       => $zone,
        'enrolledAt' => $enrolledAt,
        'products'   => &$products,
        'users'      => $users,
        'ids'        => array(
            'open' => $open->id, 'drip' => $drip->id, 'preview' => $preview->id, 'quiz' => $quiz->id, 'both' => $both->id, 'both2' => $both2->id,
            'orphan' => $orphan->id, 'other' => $other->id, 'stray' => $stray->id, 'hidden' => $hidden->id, 'noCourse' => $noCourse->id,
        ),
    );
}
