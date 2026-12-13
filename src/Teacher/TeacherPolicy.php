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

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;

/**
 * What a teacher may do. The role and the owner of a product are always read from the database, never from the request.
 */
final class TeacherPolicy
{
    /** The teacher may edit the course. */
    public const EDIT = 'edit';

    /** The teacher's own course, but it is on the shop or not a draft any more. */
    public const LOCKED = 'locked';

    /** Not the teacher's course, or no course at all. */
    public const NONE = 'none';

    /** @param \Closure(int):bool $hasRole whether the user holds the teacher role now */
    public function __construct(
        private Store $store,
        private ItemStore $items,
        private \Closure $hasRole
    ) {
    }

    /** The policy that asks core and the site's database. */
    public static function real(): self
    {
        return new self(Plugin::store(), new DbItemStore(), static fn (int $userId): bool => osc_user_has_role(Role::ID, $userId));
    }

    public function isTeacher(int $userId): bool
    {
        return $userId > 0 && ($this->hasRole)($userId);
    }

    /** Whether the product is a course and its owner in the database is this user. */
    public function owns(int $userId, int $itemId): bool
    {
        return $this->product($userId, $itemId) !== null && $this->course($itemId) !== null;
    }

    /** Review freezes an unpublished copy. Disabled live products stay under admin control. */
    public function mayEdit(int $userId, Course $course): bool
    {
        $product = $this->product($userId, $course->itemId);

        return $product !== null && $this->isTeacher($userId) && self::editable($course, $product['enabled']);
    }

    private static function editable(Course $course, bool $enabled): bool
    {
        return $enabled === $course->published
            && in_array($course->state, [Course::DRAFT, Course::LIVE, Course::CHANGES, Course::REFUSED], true);
    }

    public function isWaiting(int $itemId): bool
    {
        return $this->course($itemId)?->state === Course::WAITING;
    }

    /** EDIT, LOCKED or NONE for a teacher opening a course. */
    public function verdict(int $userId, int $itemId): string
    {
        $course = $this->course($itemId);
        if ($course === null || !$this->isTeacher($userId)) {
            return self::NONE;
        }
        $product = $this->product($userId, $itemId);
        if ($product === null) {
            return self::NONE;
        }

        return self::editable($course, $product['enabled']) ? self::EDIT : self::LOCKED;
    }

    /**
     * The user's courses by product id, newest first: one query for the products and one read of their courses.
     *
     * @return array<int,Course>
     */
    public function coursesOf(int $userId): array
    {
        if ($userId < 1) {
            return array();
        }
        $ids = $this->items->idsOf($userId);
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

    /** Not a teacher but owns a course made as a teacher: the role was taken away. */
    public function closed(int $userId): bool
    {
        if ($userId < 1 || $this->isTeacher($userId)) {
            return false;
        }
        foreach ($this->coursesOf($userId) as $course) {
            if ($course->state !== '') {
                return true;
            }
        }

        return false;
    }

    /** @return array{owner:int,enabled:bool,edited:string}|null the product when this user owns it */
    private function product(int $userId, int $itemId): ?array
    {
        if ($userId < 1 || $itemId < 1) {
            return null;
        }
        $product = $this->items->facts(array($itemId))[$itemId] ?? null;

        return $product !== null && $product['owner'] === $userId ? $product : null;
    }

    private function course(int $itemId): ?Course
    {
        return $itemId > 0 ? Course::fromArray($itemId, $this->store->get(Course::GROUP, (string) $itemId)) : null;
    }
}
