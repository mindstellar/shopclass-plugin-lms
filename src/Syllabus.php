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
 * The public facts of a course: sections, rows and totals. Never a body, a video id or a quiz's questions.
 */
final class Syllabus
{
    /**
     * @param array<int,Lesson> $lessons the course's lessons by id; ids missing from it are skipped
     *
     * @return array{sections:list<array{id:int,title:string,lessons:int,quizzes:int,seconds:int,rows:list<array{id:int,title:string,type:string,kind:string,questions:int,seconds:int,preview:bool,drip:int}>}>,totals:array{sections:int,lessons:int,quizzes:int,seconds:int,files:int,drip:bool}}
     */
    public static function of(Course $course, array $lessons): array
    {
        $sections = array();
        $totals   = array('sections' => 0, 'lessons' => 0, 'quizzes' => 0, 'seconds' => 0, 'files' => 0, 'drip' => false);
        $files    = array();
        foreach ($course->sections as $section) {
            $out = array('id' => $section['id'], 'title' => $section['title'], 'lessons' => 0, 'quizzes' => 0, 'seconds' => 0, 'rows' => array());
            foreach ($section['items'] as $id) {
                $lesson = $lessons[$id] ?? null;
                if ($lesson === null) {
                    continue;
                }
                $quiz = $lesson->type === Lesson::QUIZ;
                $out[$quiz ? 'quizzes' : 'lessons']++;
                $out['seconds'] += $lesson->seconds;
                $out['rows'][]   = array(
                    'id'        => $lesson->id,
                    'title'     => $lesson->title,
                    'type'      => $lesson->type,
                    'kind'      => LessonView::kind($lesson),
                    'questions' => $quiz ? Quiz::count($lesson->quiz) : 0,
                    'seconds'   => $lesson->seconds,
                    'preview'   => $lesson->preview,
                    'drip'      => $lesson->drip,
                );
                foreach ($lesson->files as $file) {
                    $files[$file] = true;
                }
                $totals['drip'] = $totals['drip'] || $lesson->drip > 0;
            }
            $totals['lessons']  += $out['lessons'];
            $totals['quizzes']  += $out['quizzes'];
            $totals['seconds']  += $out['seconds'];
            $sections[]          = $out;
        }
        $totals['sections'] = count($sections);
        $totals['files']    = count($files);

        return array('sections' => $sections, 'totals' => $totals);
    }

    /**
     * The first lesson with the Free preview tick, in outline order; 0 when there is none.
     *
     * @param array{sections:list<array{rows:list<array{id:int,type:string,preview:bool}>}>} $syllabus what of() answered
     */
    public static function previewId(array $syllabus): int
    {
        foreach ($syllabus['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ($row['preview'] && $row['type'] === Lesson::LESSON) {
                    return $row['id'];
                }
            }
        }

        return 0;
    }

    /** "9 min", "3 h 40 min", "2 h"; empty for no time. A part minute counts as a minute. */
    public static function duration(int $seconds): string
    {
        if ($seconds < 1) {
            return '';
        }
        $minutes = (int) ceil($seconds / 60);
        $hours   = intdiv($minutes, 60);
        $minutes %= 60;
        if ($hours < 1) {
            return sprintf(__('%d min', 'lms'), $minutes);
        }

        return $minutes === 0 ? sprintf(__('%d h', 'lms'), $hours) : sprintf(__('%1$d h %2$d min', 'lms'), $hours, $minutes);
    }

    /**
     * True when a student may enrol with one click: the Free switch is on and the product costs
     * nothing and is live right now. The same rule as Enrolments::enrolFree().
     *
     * @param array{price?:?int,live?:bool}|null $product
     */
    public static function isFree(Course $course, ?array $product): bool
    {
        return $course->free && $product !== null && !empty($product['live']) && ($product['price'] ?? null) === 0;
    }
}
