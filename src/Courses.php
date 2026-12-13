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

namespace mindstellar\lms;

use mindstellar\database\Db;
use mindstellar\lms\Admin\CourseNotices;

/**
 * Reads and writes courses. A course is keyed by its product id.
 */
final class Courses
{
    public function store(): Store
    {
        return $this->store;
    }

    public function __construct(private Store $store)
    {
    }

    public function find(int $itemId): ?Course
    {
        return $itemId < 1 ? null : Course::fromArray($itemId, $this->store->get(Course::GROUP, (string) $itemId));
    }

    /** Make an empty course for a product; one that exists is returned as it is. */
    public function create(int $itemId): Course
    {
        $course = $this->find($itemId);
        if ($course === null) {
            $course = new Course($itemId);
            $this->save($course);
        }

        return $course;
    }

    public function save(Course $course): void
    {
        $this->store->set(Course::GROUP, (string) $course->itemId, $course->toArray());
    }

    /**
     * Read a course fresh and change it while holding its lock, so two admins saving at once take
     * turns and neither save drops the other's lesson. $fn gets the course or null; $busy answers when the lock stays taken.
     */
    public function change(int $itemId, \Closure $fn, \Closure $busy): mixed
    {
        return $this->store->withLock(self::lockName($itemId), fn (): mixed => $fn($this->find($itemId)), $busy);
    }

    /** The lock name of one course, scoped to this site: lock names are shared by every database on the server. */
    public static function lockName(int $itemId): string
    {
        $site = (defined('DB_NAME') ? DB_NAME : '') . '|' . (defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '');

        return 'lms_course_' . substr(md5($site), 0, 12) . '_' . $itemId;
    }

    /** Delete a course and the lessons that belong to it. Lessons of another course are left alone. */
    public function remove(int $itemId): void
    {
        $course = $this->find($itemId);
        if ($course === null) {
            return;
        }
        if ($course->published && $course->state !== Course::LIVE) {
            $drafts = new DraftStore($this->store);
            $drafts->clear($drafts->course($course));
        }
        if ($course->state === Course::WAITING && $this->store->delete(CourseReview::GROUP, (string) $itemId)) {
            Db::afterCommit(static fn () => CourseNotices::changed());
        }
        foreach ($course->lessonIds() as $id) {
            $lesson = Lesson::fromArray($id, $this->store->get(Lesson::GROUP, (string) $id));
            if ($lesson !== null && $lesson->course === $itemId) {
                $this->store->delete(Lesson::GROUP, (string) $id);
            }
        }
        $this->store->delete(Course::GROUP, (string) $itemId);
    }

    /**
     * One page of courses in key order (keys sort as text, so 10 comes before 9). Damaged rows are skipped.
     *
     * @return array{items:Course[],next:?string} next is the key to pass as $after, or null at the end
     */
    public function page(int $limit, ?string $after = null): array
    {
        $limit = max(1, $limit);
        $rows  = $this->store->page(Course::GROUP, $limit, $after);
        $items = array();
        foreach ($rows as $row) {
            $course = ctype_digit($row['key']) ? Course::fromArray((int) $row['key'], $row['value']) : null;
            if ($course !== null) {
                $items[] = $course;
            }
        }
        $last = $rows === array() ? null : $rows[count($rows) - 1]['key'];

        return array('items' => $items, 'next' => count($rows) >= $limit ? $last : null);
    }
}
