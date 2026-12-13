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

use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * Saves and deletes lessons and quizzes for the admin editors and the teacher's. The course is always the one the
 * stored lesson belongs to, never a request value; a teacher reaches only lessons of their own draft.
 */
final class LessonEditor
{
    public function __construct(
        private Courses $courses,
        private Lessons $lessons,
        private Store $store,
        private TeacherPolicy $policy
    ) {
    }

    /** The editor over the site's own stores. */
    public static function real(): self
    {
        return new self(Plugin::courses(), Plugin::lessons(), Plugin::store(), TeacherPolicy::real());
    }

    /** What every missing lesson, quiz or course answers. */
    public static function notFound(): string
    {
        return __('That lesson or quiz no longer exists.', 'lms');
    }

    /**
     * Read the editor's post into the stored lesson and save it. File ticks change only while Digital Goods can list the course's files.
     *
     * @param string              $type Lesson::LESSON or Lesson::QUIZ: what the editor posted for
     * @param array<string,mixed> $post the editor's fields, as LessonForm reads them
     */
    public function save(Editor $by, int $lessonId, string $type, array $post): EditResult
    {
        $lesson = $this->lessons->find($lessonId);
        if ($lesson === null || $lesson->type !== $type) {
            return self::missing();
        }

        return $this->courses->change(
            $lesson->course,
            function (?Course $course) use ($by, $lesson, $post): EditResult {
                if (!$this->may($by, $course)) {
                    return self::missing();
                }
                $files  = $lesson->type === Lesson::LESSON && Files::available() ? array_column(Files::ofCourse($course->itemId), 'id') : null;
                $result = LessonForm::read($post, $lesson, fn (): int => $this->store->nextId(), null, $files);
                if ($result['lesson'] === null) {
                    return EditResult::fail(EditResult::INVALID, '', $course->itemId, $lesson->id, $result['errors']);
                }
                $this->lessons->save($result['lesson']);

                return EditResult::ok(EditResult::SAVED, $lesson->type === Lesson::QUIZ ? __('The quiz is saved.', 'lms') : __('The lesson is saved.', 'lms'), $course->itemId, $lesson->id);
            },
            static fn (): EditResult => EditResult::fail(EditResult::BUSY, CourseEditor::busy(), $lesson->course, $lesson->id)
        );
    }

    /**
     * Delete a lesson or quiz and take it out of its course's outline.
     *
     * @param int $namedCourse the course the request names; a lesson of another course is not its to delete. 0 names none.
     */
    public function delete(Editor $by, int $lessonId, int $namedCourse = 0): EditResult
    {
        $lesson = $this->lessons->find($lessonId);
        if ($lesson === null || ($namedCourse > 0 && $namedCourse !== $lesson->course)) {
            return self::missing();
        }

        return $this->courses->change(
            $lesson->course,
            function (?Course $course) use ($by, $lesson): EditResult {
                if (!$this->may($by, $course)) {
                    return self::missing();
                }
                $this->lessons->drop($lesson, $course, $this->courses);

                return EditResult::ok(EditResult::REMOVED, $lesson->type === Lesson::QUIZ ? __('The quiz is deleted.', 'lms') : __('The lesson is deleted.', 'lms'), $course->itemId, $lesson->id);
            },
            static fn (): EditResult => EditResult::fail(EditResult::BUSY, CourseEditor::busy(), $lesson->course, $lesson->id)
        );
    }

    /** @phpstan-assert-if-true Course $course */
    private function may(Editor $by, ?Course $course): bool
    {
        return $course !== null && ($by->isAdmin() || $this->policy->mayEdit($by->userId(), $course));
    }

    private static function missing(): EditResult
    {
        return EditResult::fail(EditResult::NOT_FOUND, self::notFound());
    }
}
