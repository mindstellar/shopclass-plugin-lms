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

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

/**
 * What the outline page prints for a course the gate already let through: its sections and rows with the line under each title.
 */
final class OutlineView
{
    /** @return array<string,mixed>|null null when the course is gone */
    public static function build(int $courseId, int $remove = 0): ?array
    {
        $review = CourseReview::real();
        $course = $review->course($courseId);
        if ($course === null) {
            return null;
        }
        $status   = ReviewActions::view($course);
        $entries  = $review->lessons($course);
        $staged   = $status['published'] && !$status['immediate'];
        $liveIds  = $staged ? array_flip(Plugin::courses()->find($courseId)?->lessonIds() ?? array()) : array();
        $details  = $staged ? $review->details($courseId) : Products::find($courseId);
        $confirm  = $status['immediate'] && isset($entries[$remove]) ? $review->finished($courseId, $remove) : null;
        $sections = array();
        $field    = array();
        foreach ($course->sections as $section) {
            $rows = array();
            foreach ($section['items'] as $lessonId) {
                $entry = $entries[$lessonId] ?? null;
                if ($entry === null) {
                    continue;
                }
                $rows[] = array(
                    'id'    => $entry->id,
                    'title' => Text::typed($entry->title),
                    'quiz'  => $entry->type === Lesson::QUIZ,
                    'meta'  => self::meta($entry),
                    'new'   => $staged && !isset($liveIds[$entry->id]),
                    'edit'  => Routes::url($entry->type === Lesson::QUIZ ? Routes::QUIZ : Routes::LESSON, array('id' => $entry->id)),
                    'ask'   => $status['immediate'] ? Routes::url(Routes::OUTLINE, array('id' => $courseId, 'remove' => $entry->id)) . '#remove-' . $entry->id : '',
                    'count' => $remove === $entry->id ? $confirm : null,
                );
            }
            $quizzes    = count(array_filter($rows, static fn (array $row): bool => $row['quiz']));
            $sections[] = array('id' => (int) $section['id'], 'title' => Text::typed((string) $section['title']), 'count' => CourseList::contentText(count($rows) - $quizzes, $quizzes), 'rows' => $rows);
            $field[]    = array('id' => (int) $section['id'], 'title' => Text::typed((string) $section['title']), 'items' => array_column($rows, 'id'));
        }

        return array(
            'page'       => 'outline',
            'id'         => $courseId,
            'review'     => $status,
            'cancel'     => Routes::url(Routes::OUTLINE, array('id' => $courseId)),
            'title'      => $details['title'] ?? sprintf(__('Course %d', 'lms'), $courseId),
            'sections'   => $sections,
            'counts'     => CourseList::countTexts(count($course->lessonIds())),
            'field'      => (string) json_encode($field, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_APOS),
            'detailsUrl' => Routes::url(Routes::COURSE, array('id' => $courseId)),
            'listUrl'    => Routes::url(Routes::COURSES),
            'saveUrl'    => Routes::url(Routes::OUTLINE_SAVE),
        );
    }

    private static function meta(Lesson $entry): string
    {
        if ($entry->type === Lesson::QUIZ) {
            $questions = Quiz::count($entry->quiz);

            return sprintf(_n('%d question', '%d questions', $questions, 'lms'), $questions);
        }
        if ($entry->seconds < 1) {
            return $entry->video !== null ? __('Video', 'lms') : __('Text', 'lms');
        }
        $length = CourseList::durationText($entry->seconds);

        return $entry->video !== null ? sprintf(__('Video · %s', 'lms'), $length) : sprintf(__('%s read', 'lms'), $length);
    }
}
