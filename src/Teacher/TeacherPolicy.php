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
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;

/**
 * What a teacher may do. The role and the owner of a product are always read from the database, never from the request.
 */
final class TeacherPolicy
{
    /**
     * @param \Closure(int):bool      $hasRole whether the user holds the teacher role now
     * @param \Closure(int):?int      $ownerOf the product's owner, or null for no product or no owner
     * @param \Closure(int):list<int> $itemsOf the ids of the user's products, newest first
     */
    public function __construct(
        private Store $store,
        private \Closure $hasRole,
        private \Closure $ownerOf,
        private \Closure $itemsOf
    ) {
    }

    /** The policy that asks core and the site's database. */
    public static function real(): self
    {
        return new self(
            Plugin::store(),
            static fn (int $userId): bool => osc_user_has_role(Role::ID, $userId),
            static function (int $itemId): ?int {
                $owner = Db::scalar('SELECT fk_i_user_id FROM ' . DB_TABLE_PREFIX . 't_item WHERE pk_i_id = ?', array($itemId));

                return $owner === null || $owner === false ? null : (int) $owner;
            },
            static fn (int $userId): array => array_map(
                static fn (array $row): int => (int) $row['pk_i_id'],
                Db::select('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_item WHERE fk_i_user_id = ? ORDER BY pk_i_id DESC', array($userId))
            )
        );
    }

    public function isTeacher(int $userId): bool
    {
        return $userId > 0 && ($this->hasRole)($userId);
    }

    public function mayCreate(int $userId): bool
    {
        return $this->isTeacher($userId);
    }

    /** Whether the product is a course and its owner in the database is this user. */
    public function owns(int $userId, int $itemId): bool
    {
        return $this->ownedBy($userId, $itemId) && Course::fromArray($itemId, $this->store->get(Course::GROUP, (string) $itemId)) !== null;
    }

    /** A teacher edits only their own course, and only while it is a draft. */
    public function mayEdit(int $userId, Course $course): bool
    {
        return $course->state === Course::DRAFT && $this->isTeacher($userId) && $this->ownedBy($userId, $course->itemId);
    }

    /**
     * Product ids of the user's courses, newest first: one query for the products and one read of their courses.
     *
     * @return int[]
     */
    public function coursesOf(int $userId, int $limit, int $offset): array
    {
        return array_slice(array_keys($this->courses($userId)), max(0, $offset), max(0, $limit));
    }

    /** Not a teacher but owns a course made as a teacher: the role was taken away. */
    public function closed(int $userId): bool
    {
        if ($userId < 1 || $this->isTeacher($userId)) {
            return false;
        }
        foreach ($this->courses($userId) as $course) {
            if ($course->state !== '') {
                return true;
            }
        }

        return false;
    }

    private function ownedBy(int $userId, int $itemId): bool
    {
        return $userId > 0 && $itemId > 0 && ($this->ownerOf)($itemId) === $userId;
    }

    /** @return array<int,Course> the user's courses by product id, newest first */
    private function courses(int $userId): array
    {
        if ($userId < 1) {
            return array();
        }
        $ids = ($this->itemsOf)($userId);
        if ($ids === array()) {
            return array();
        }
        $rows = $this->store->getMany(Course::GROUP, array_map('strval', $ids));
        $out  = array();
        foreach ($ids as $id) {
            $course = isset($rows[(string) $id]) ? Course::fromArray($id, $rows[(string) $id]) : null;
            if ($course !== null) {
                $out[$id] = $course;
            }
        }

        return $out;
    }
}
