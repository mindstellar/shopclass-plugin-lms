<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Teacher courses with stand-in owners, accounts and About texts, and a count of the reads. */

require_once __DIR__ . '/front.php';

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Byline;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * Makes courses 21.. as teacher courses owned by $owners (item => user) and installs the Byline over them.
 *
 * @param array<int,int>                                      $owners   item => owner
 * @param array<int,array{name:string,username:string,live:bool}> $accounts user => account
 * @param int[]                                               $roles    users who hold the teacher role
 * @param array<int,string>                                   $about    user => About text
 *
 * @return object{items:MemoryItems,reads:array<string,int>}
 */
function byline_world(array $owners, array $accounts, array $roles, array $about = array(), array $headlines = array()): object
{
    $store = Plugin::store();
    $world = new stdClass();
    $world->reads = array('accounts' => 0, 'infos' => 0);
    $world->items = new MemoryItems();
    $world->items->owners = $owners;
    foreach ($owners as $item => $owner) {
        $course = Plugin::courses()->find($item) ?? new Course($item, false, array(), '', array(), Course::LIVE);
        $course->state = Course::LIVE;
        Plugin::courses()->save($course);
    }
    foreach ($headlines as $user => $text) {
        $store->set(Profile::GROUP, (string) $user, array('headline' => $text));
    }
    $policy  = new TeacherPolicy($store, $world->items, static fn (int $user): bool => in_array($user, $roles, true));
    $profile = new Profile(
        $store,
        $policy,
        static fn (array $ids): array => array(),
        static function (array $ids) use ($about, $world): array {
            $world->reads['infos']++;

            return array_map(static fn (string $text): array => array('en_US' => $text), array_intersect_key($about, array_flip($ids)));
        },
        static fn (int $user): array => array()
    );
    Byline::use(new Byline($world->items, $policy, $profile, static function (array $ids) use ($accounts, $world): array {
        $world->reads['accounts']++;

        return array_intersect_key($accounts, array_flip($ids));
    }));

    return $world;
}
