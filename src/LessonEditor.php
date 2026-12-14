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
    public function __construct(private Store $store, private TeacherPolicy $policy)
    {
    }

    /** The editor over the site's own stores. */
    public static function real(): self
    {
        return new self(Plugin::store(), TeacherPolicy::real());
    }

    /** What every missing lesson, quiz or course answers. */
    public static function notFound(): string
    {
        return __('That lesson or quiz no longer exists.', 'lms');
    }

    /**
     * Read the editor's post into the stored lesson and save it. File ticks change only while Digital Goods can list the course's files.
     * A teacher's lesson also takes new files and drops one: on the draft they wait for review, on a live course they apply at once.
     *
     * @param string              $type    Lesson::LESSON or Lesson::QUIZ: what the editor posted for
     * @param array<string,mixed> $post    the editor's fields, as LessonForm reads them
     * @param array<string,mixed> $uploads a $_FILES entry of the teacher's file input
     * @param int                 $remove  a file of this lesson the teacher removes; 0 for none
     *
     * @return EditResult refused files are in $errors of a saved result
     */
    public function save(Editor $by, int $lessonId, string $type, array $post, array $uploads = array(), int $remove = 0): EditResult
    {
        $review = new CourseReview($this->store, $this->policy);
        $lesson = $review->lessonFor($by, $lessonId);
        if ($lesson === null || $lesson->type !== $type) {
            return self::missing();
        }
        $stored = array('item' => 0, 'ids' => array(), 'keys' => array());
        $teacherFiles = !$by->isAdmin() && $type === Lesson::LESSON && Files::canUpload();

        try {
            $result = $review->edit($by, $lesson->course,
                function (Course $course, EditTarget $target) use ($by, $lessonId, $type, $post, $uploads, $remove, $review, $teacherFiles, &$stored): EditResult {
                    $lesson = $target->lesson($lessonId);
                    if (!$lesson || $lesson->type !== $type || $lesson->course !== $course->itemId || !in_array($lessonId, $course->lessonIds(), true)) {
                        return self::missing();
                    }
                    if ($teacherFiles && $remove > 0 && !in_array($remove, $lesson->files, true)) {
                        return self::missing();
                    }
                    $files  = $by->isAdmin() && $lesson->type === Lesson::LESSON && Files::available() ? array_column(Files::ofCourse($course->itemId), 'id') : null;
                    $result = LessonForm::read($post, $lesson, fn (): int => $this->store->nextId(), null, $files);
                    if ($result['lesson'] === null) {
                        return EditResult::fail(EditResult::INVALID, '', $course->itemId, $lesson->id, $result['errors']);
                    }
                    $next     = $result['lesson'];
                    $problems = array();
                    if ($teacherFiles) {
                        $problems = $this->changeFiles($course, $target, $review, $next, $uploads, $remove, $stored);
                    }
                    $target->saveLesson($next);
                    $message = $lesson->type === Lesson::QUIZ ? __('The quiz is saved.', 'lms') : __('The lesson is saved.', 'lms');

                    return new EditResult(true, EditResult::SAVED, $message, $course->itemId, $lesson->id, $problems);
                }
            );
        } catch (\Throwable $e) {
            Files::dropStored($stored['keys']);
            throw $e;
        }
        if (!$result->ok) {
            foreach ($stored['ids'] as $id) {
                Files::detach($stored['item'], $id);
            }
        }

        return $result;
    }

    /**
     * Apply a teacher's new files and removed file to $next. Pending lists live under the course lock with the lesson.
     *
     * @param array<string,mixed>                          $uploads
     * @param array{item:int,ids:list<int>,keys:list<string>} $stored  what this request stored, for undoing a failed save
     *
     * @return list<string> one line per refused file
     */
    private function changeFiles(Course $course, EditTarget $target, CourseReview $review, Lesson $next, array $uploads, int $remove, array &$stored): array
    {
        $itemId  = $course->itemId;
        $drafts  = new DraftStore($this->store);
        $pending = $drafts->files($itemId);
        $draft   = $target->isDraft();
        if ($remove > 0) {
            $next->files = array_values(array_diff($next->files, array($remove)));
            $others      = array_filter($review->lessons($course), static fn (Lesson $other): bool => $other->id !== $next->id);
            $elsewhere   = Files::unticked(array($remove), $others) === array();
            if (!$draft || in_array($remove, $pending['added'], true)) {
                $pending['added'] = array_values(array_diff($pending['added'], array($remove)));
                if (!$elsewhere) {
                    Files::detachLater($itemId, array($remove));
                }
            } else {
                $pending['removed'][] = $remove;
            }
        }
        $result = Files::upload($itemId, $uploads);
        $stored = array('item' => $itemId, 'ids' => $result['added'], 'keys' => $result['keys']);
        foreach ($result['added'] as $id) {
            $next->files[] = $id;
            if ($draft) {
                $pending['added'][] = $id;
            }
        }
        if ($draft) {
            $drafts->saveFiles($itemId, $pending['added'], $pending['removed']);
        }

        return $result['problems'];
    }

    /**
     * Delete a lesson or quiz and take it out of its course's outline.
     *
     * @param int $namedCourse the course the request names; a lesson of another course is not its to delete. 0 names none.
     */
    public function delete(Editor $by, int $lessonId, int $namedCourse = 0, int $confirmed = -1): EditResult
    {
        $review = new CourseReview($this->store, $this->policy);
        $lesson = $review->lessonFor($by, $lessonId);
        if ($lesson === null || ($namedCourse > 0 && $namedCourse !== $lesson->course)) {
            return self::missing();
        }

        return $review->edit($by, $lesson->course,
            function (Course $course, EditTarget $target) use ($by, $lesson, $review, $confirmed): EditResult {
                if (!in_array($lesson->id, $course->lessonIds(), true)) {
                    return self::missing();
                }
                if (!$by->isAdmin() && $target->immediate($course)) {
                    $count = $review->finished($course->itemId, $lesson->id);
                    if ($count > 0 && $confirmed !== $count) {
                        return EditResult::fail(EditResult::INVALID, __('Confirm removal after checking student progress.', 'lms'), $course->itemId, $lesson->id);
                    }
                }
                $target->removeLesson($lesson->id);
                Lessons::removeFromOutline($course, $lesson->id);
                if (!$by->isAdmin() && !$target->isDraft() && $lesson->files !== array()) {
                    Files::detachLater($course->itemId, Files::unticked($lesson->files, $review->lessons($course)));
                }

                return EditResult::ok(EditResult::REMOVED, $lesson->type === Lesson::QUIZ ? __('The quiz is deleted.', 'lms') : __('The lesson is deleted.', 'lms'), $course->itemId, $lesson->id);
            }
        );
    }

    private static function missing(): EditResult
    {
        return EditResult::fail(EditResult::NOT_FOUND, self::notFound());
    }
}
