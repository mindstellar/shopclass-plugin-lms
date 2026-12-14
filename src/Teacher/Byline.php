<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms\Teacher;

use mindstellar\database\Db;
use mindstellar\lms\Course;
use mindstellar\lms\Front\TeacherPage;
use mindstellar\user\UserStore;

/**
 * Who taught a course, for the places that name the teacher: the box, the cards and the API. Only a course made
 * as a teacher, whose owner has a page, gets one; every course is looked up together, never one by one.
 */
final class Byline
{
    private static ?self $override = null;

    /** @param \Closure(int[]):array<int,array{name:string,username:string,live:bool}> $accounts accounts by id */
    public function __construct(
        private ItemStore $items,
        private TeacherPolicy $policy,
        private Profile $profile,
        private \Closure $accounts
    ) {
    }

    public static function real(): self
    {
        return self::$override ?? new self(
            new DbItemStore(),
            TeacherPolicy::real(),
            Profile::real(),
            static function (array $ids): array {
                $out = array();
                foreach (Db::select(
                    'SELECT pk_i_id, s_name, s_username, b_enabled, b_active FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                    $ids
                ) as $row) {
                    $out[(int) $row['pk_i_id']] = array('name' => UserStore::displayName($row), 'username' => (string) $row['s_username'], 'live' => UserStore::isLive($row));
                }

                return $out;
            }
        );
    }

    /** Tests use this to stand in for the database; null puts the real one back. */
    public static function use(?self $byline): void
    {
        self::$override = $byline;
    }

    /**
     * The teacher of each course that has a page. Texts are in their stored form.
     *
     * @param array<int,Course> $courses course by product id
     * @param array<int,bool>   $live    whether the product is on the shop, by product id
     *
     * @return array<int,array{name:string,url:string,headline:string,about:string}> by product id; a course without a teacher page is left out
     */
    public function of(array $courses, array $live): array
    {
        $ids = array_keys(array_filter($courses, static fn (Course $course): bool => $course->state !== ''));
        if ($ids === array()) {
            return array();
        }
        $owners = array();
        foreach ($this->items->facts($ids) as $id => $facts) {
            if ($facts['owner'] > 0) {
                $owners[$id] = $facts['owner'];
            }
        }
        $people = $owners === array() ? array() : ($this->accounts)(array_values(array_unique($owners)));
        $roles  = array();
        $shown  = array();
        foreach ($owners as $id => $owner) {
            $user = $people[$owner] ?? null;
            if ($user === null || !$user['live']) {
                continue;
            }
            // A live course keeps its teacher's page; for any other the role must still be held.
            if (empty($live[$id])) {
                $roles[$owner] ??= $this->policy->isTeacher($owner);
            }
            if (!empty($live[$id]) || $roles[$owner]) {
                $shown[$id] = $owner;
            }
        }
        if ($shown === array()) {
            return array();
        }
        $who      = array_values(array_unique($shown));
        $locale   = function_exists('osc_current_user_locale') ? (string) osc_current_user_locale() : '';
        $headline = $this->profile->headlines($who);
        $about    = $this->profile->about($who, $locale);
        $out      = array();
        foreach ($shown as $id => $owner) {
            $out[$id] = array(
                'name'     => $people[$owner]['name'],
                'url'      => TeacherPage::url($people[$owner]['username']),
                'headline' => $headline[$owner] ?? '',
                'about'    => $about[$owner] ?? '',
            );
        }

        return $out;
    }
}
