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
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonSummary;
use mindstellar\lms\Plugin;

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
            $live ? CourseDetails::real()->live($id) ?? array() : array(),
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

    /** Submission and edit times are stored in UTC. */
    public static function date(string $utc): string
    {
        $stamp = $utc === '' ? false : strtotime($utc . ' UTC');
        if ($stamp === false) {
            return '';
        }
        $date = (string) osc_date_format() ?: 'Y-m-d';
        $time = (string) osc_time_format() ?: 'H:i';

        return PageData::date($stamp, $date . ' ' . $time) . ' ' . (osc_timezone() ?: 'UTC');
    }

    public static function price(array $details): string
    {
        if ($details['price'] === '') {
            return '—';
        }
        $micros = Money::parse($details['price']);

        return $micros === 0 ? __('Free', 'lms') : osc_admin_money($micros, $details['currency']);
    }

    public static function summary(Lesson $lesson): string
    {
        return LessonSummary::of($lesson, review: true);
    }
}
