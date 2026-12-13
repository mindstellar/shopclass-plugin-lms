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

namespace mindstellar\lms\Admin;

use mindstellar\currency\Money;
use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Editor;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;

/** The submitted course and the version students see, for the two read-only review screens. */
final readonly class ReviewView
{
    private function __construct(
        public Course $course,
        public array $details,
        public array $lessons,
        public array $teacher,
        public ?Course $live,
        public array $previous,
        public array $oldLessons
    ) {
    }

    public static function load(int $id): ?self
    {
        if (!Screens::allowed() || (int) osc_logged_admin_id() < 1 || $id < 1) {
            return null;
        }
        $review = CourseReview::real();
        $course = $review->course($id);
        if ($course?->state !== Course::WAITING) {
            return null;
        }
        $teacher = CourseList::withTeachers(array($course))[$id] ?? array();
        $row = Plugin::store()->get(CourseReview::GROUP, (string) $id);
        if (empty($teacher['owner']) || ($row['teacher'] ?? null) !== $teacher['owner'] || ($row['at'] ?? null) !== $course->submittedAt) {
            return null;
        }
        $details = $review->details($id);
        if ($details === null) {
            return null;
        }
        $live = $course->published ? Plugin::courses()->find($id) : null;
        $old = $live ? Plugin::lessons()->many($live->lessonIds()) : array();

        return new self(
            $course,
            $details,
            $review->lessons($course),
            $teacher,
            $live,
            $live ? CourseDetails::real()->read(Editor::admin(), $id) ?? array() : array(),
            array_filter($old, static fn (Lesson $lesson): bool => $lesson->course === $id)
        );
    }

    public function url(int $lesson = 0): string
    {
        $args = array('course' => $this->course->itemId);
        if ($lesson > 0) {
            $args['lesson'] = $lesson;
        }

        return osc_route_admin_url(Screens::PREVIEW, $args);
    }

    public function change(Lesson $lesson): string
    {
        if ($this->live === null) {
            return '';
        }
        $before = $this->oldLessons[$lesson->id] ?? null;
        if ($before === null) {
            return __('Added', 'lms');
        }

        return $before->toArray() !== $lesson->toArray() ? __('Edited', 'lms') : '';
    }

    public static function price(array $details): string
    {
        if ($details['price'] === '') {
            return '—';
        }
        $micros = Money::toMicros($details['price']);

        return $micros === 0 ? __('Free', 'lms') : osc_admin_money($micros, $details['currency']);
    }

    public static function summary(Lesson $lesson): string
    {
        if ($lesson->type === Lesson::QUIZ) {
            $n = Quiz::count($lesson->quiz);
            $parts = array(
                sprintf(_n('%d question', '%d questions', $n, 'lms'), $n),
                sprintf(__('Pass at %d%%', 'lms'), Quiz::passMark($lesson->quiz)),
            );
        } else {
            $parts = array($lesson->video ? __('Video', 'lms') : __('Reading', 'lms'));
            if ($lesson->seconds > 0) {
                $parts[] = CourseList::durationText($lesson->seconds);
            }
            if ($lesson->preview) {
                $parts[] = __('Preview', 'lms');
            }
            $files = count($lesson->files);
            if ($files > 0) {
                $parts[] = sprintf(_n('%d file', '%d files', $files, 'lms'), $files);
            }
        }
        if ($lesson->drip > 0) {
            $parts[] = sprintf(_n('Opens after %d day', 'Opens after %d days', $lesson->drip, 'lms'), $lesson->drip);
        }

        return implode(' · ', $parts);
    }
}
