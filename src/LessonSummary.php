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

final class LessonSummary
{
    /** The teacher's outline, with access details and pass marks added in the admin review. */
    public static function of(Lesson $lesson, bool $review = false): string
    {
        if ($lesson->type === Lesson::QUIZ) {
            $parts = [self::questions(Quiz::count($lesson->quiz))];
            if ($review) {
                $parts[] = sprintf(__('Pass at %d%%', 'lms'), Quiz::passMark($lesson->quiz));
            }
        } else {
            $parts = [self::length($lesson->seconds, LessonView::kind($lesson), showType: true)];
            if ($review && $lesson->preview) {
                $parts[] = __('Preview', 'lms');
            }
            if ($review && $lesson->files) {
                $files = count($lesson->files);
                $parts[] = sprintf(_n('%d file', '%d files', $files, 'lms'), $files);
            }
        }
        if ($review && $lesson->drip > 0) {
            $parts[] = sprintf(_n('Opens after %d day', 'Opens after %d days', $lesson->drip, 'lms'), $lesson->drip);
        }

        return implode(' · ', $parts);
    }

    public static function questions(int $count): string
    {
        return sprintf(_n('%d question', '%d questions', $count, 'lms'), $count);
    }

    /** The student view already has an icon for the type. */
    public static function length(int $seconds, string $kind, bool $showType = false): string
    {
        $video = $kind === LessonView::VIDEO;
        if ($seconds < 1) {
            return $showType ? ($video ? __('Video', 'lms') : __('Text', 'lms')) : '';
        }
        $length = Syllabus::duration($seconds);
        if ($video) {
            return $showType ? sprintf(__('Video · %s', 'lms'), $length) : $length;
        }

        return sprintf(__('%s read', 'lms'), $length);
    }
}
