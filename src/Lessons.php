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

/**
 * Reads and writes lessons and quizzes.
 */
final class Lessons
{
    public function __construct(private Store $store)
    {
    }

    public function find(int $id): ?Lesson
    {
        return $id < 1 ? null : Lesson::fromArray($id, $this->store->get(Lesson::GROUP, (string) $id));
    }

    /**
     * The lessons that exist, keyed by id, in the order asked. One read of the store, however many ids.
     *
     * @param int[] $ids
     *
     * @return array<int,Lesson>
     */
    public function many(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($ids === array()) {
            return array();
        }
        $rows = $this->store->getMany(Lesson::GROUP, array_map('strval', $ids));
        $out  = array();
        foreach ($ids as $id) {
            $lesson = Lesson::fromArray($id, $rows[$id] ?? null);
            if ($lesson !== null) {
                $out[$id] = $lesson;
            }
        }

        return $out;
    }

    /**
     * Make and store a lesson or quiz. It is not put in the outline: the caller does that.
     *
     * @throws \InvalidArgumentException on a type that is neither lesson nor quiz
     */
    public function create(int $courseId, string $type, string $title): Lesson
    {
        if (!in_array($type, array(Lesson::LESSON, Lesson::QUIZ), true)) {
            throw new \InvalidArgumentException('A lesson is a lesson or a quiz.');
        }
        $lesson = new Lesson($this->store->nextId(), $courseId, $type, mb_substr($title, 0, Course::MAX_TITLE));
        $this->save($lesson);

        return $lesson;
    }

    public function save(Lesson $lesson): void
    {
        $this->store->set(Lesson::GROUP, (string) $lesson->id, $lesson->toArray());
    }

    /** Delete a lesson and take its id out of its course's outline, with the course locked. False when another save holds it. */
    public function delete(Lesson $lesson): bool
    {
        $courses = new Courses($this->store);

        return $courses->change($lesson->course, function (?Course $course) use ($courses, $lesson): bool {
            $this->drop($lesson, $course, $courses);

            return true;
        }, static fn (): bool => false);
    }

    /** Delete a lesson and take it out of $course, whose lock the caller holds. A course of null deletes the lesson only. */
    public function drop(Lesson $lesson, ?Course $course, Courses $courses): void
    {
        $this->store->delete(Lesson::GROUP, (string) $lesson->id);
        if ($course === null) {
            return;
        }
        self::removeFromOutline($course, $lesson->id);
        $courses->save($course);
    }

    public static function removeFromOutline(Course $course, int $lessonId): void
    {
        foreach ($course->sections as $i => $section) {
            $course->sections[$i]['items'] = array_values(array_filter($section['items'], static fn (int $id): bool => $id !== $lessonId));
        }
    }
}
