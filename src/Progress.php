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
 * The progress rule: which outline entries count as done, and when a course is complete.
 * It reads the s_progress map {lessonId: {done: UTC time, ...}}, where a quiz also keeps its tries, and stores nothing.
 */
final class Progress
{
    /**
     * A seat's progress against the course outline as it is now. Entries that left the outline
     * or have no stored lesson are not counted.
     *
     * @param array<int,Lesson>       $lessons  the course's lessons by id
     * @param array<int|string,mixed> $progress
     *
     * @return array{done:int,total:int,percent:int,doneIds:int[],complete:bool,lastAt:?int}
     */
    public static function summary(Course $course, array $lessons, array $progress): array
    {
        $total   = 0;
        $doneIds = array();
        $lastAt  = null;
        foreach (array_unique($course->lessonIds()) as $id) {
            $lesson = $lessons[$id] ?? null;
            if (!$lesson instanceof Lesson || $lesson->course !== $course->itemId) {
                continue;
            }
            $total++;
            $entry = is_array($progress[$id] ?? null) ? $progress[$id] : array();
            if (!self::isDone($lesson, $entry)) {
                continue;
            }
            $doneIds[] = $id;
            if (is_int($entry['done'] ?? null)) {
                $lastAt = max($lastAt ?? 0, $entry['done']);
            }
        }
        $done = count($doneIds);

        return array(
            'done'     => $done,
            'total'    => $total,
            'percent'  => $total > 0 ? intdiv($done * 100, $total) : 0,
            'doneIds'  => $doneIds,
            'complete' => $total > 0 && $done === $total,
            'lastAt'   => $lastAt,
        );
    }

    /**
     * A lesson is done once marked; a quiz only once passed.
     *
     * @param array<string,mixed> $entry the lesson's entry in the progress map
     */
    public static function isDone(Lesson $lesson, array $entry): bool
    {
        if ($lesson->type === Lesson::QUIZ) {
            return ($entry['passed'] ?? null) === true;
        }

        return is_int($entry['done'] ?? null) && $entry['done'] > 0;
    }

    /**
     * The map with one lesson marked or un-marked. A first mark keeps its time; un-marking keeps
     * the entry's other keys and drops an entry left empty.
     *
     * @param array<int|string,mixed> $progress
     *
     * @return array<int|string,mixed>
     */
    public static function withMark(array $progress, int $lessonId, bool $done, int $now): array
    {
        $entry = is_array($progress[$lessonId] ?? null) ? $progress[$lessonId] : array();
        if ($done) {
            if (!is_int($entry['done'] ?? null) || $entry['done'] < 1) {
                $entry['done'] = $now;
            }
        } else {
            unset($entry['done']);
        }
        if ($entry === array()) {
            unset($progress[$lessonId]);
        } else {
            $progress[$lessonId] = $entry;
        }

        return $progress;
    }

    /**
     * A quiz's entry as plain numbers, whatever is stored. left is null when the quiz has no limit.
     *
     * @param array<mixed> $entry the quiz's entry in the progress map
     * @param int          $limit attempts allowed; 0 is no limit
     *
     * @return array{attempts:int,score:int,right:int,total:int,passed:bool,left:?int,last:?array{at:int,right:int,total:int,score:int,wrong:int[],asked:?int[]}} asked is null for a try stored before 0.6.1
     */
    public static function quiz(array $entry, int $limit): array
    {
        $attempts = self::count($entry['attempts'] ?? null);
        $last     = is_array($entry['last'] ?? null) && self::count($entry['last']['at'] ?? null) > 0 ? $entry['last'] : null;

        return array(
            'attempts' => $attempts,
            'score'    => min(100, self::count($entry['score'] ?? null)),
            'right'    => self::count($entry['right'] ?? null),
            'total'    => self::count($entry['total'] ?? null),
            'passed'   => ($entry['passed'] ?? null) === true,
            'left'     => $limit > 0 ? max(0, $limit - $attempts) : null,
            'last'     => $last === null ? null : array(
                'at'    => $last['at'],
                'right' => self::count($last['right'] ?? null),
                'total' => self::count($last['total'] ?? null),
                'score' => min(100, self::count($last['score'] ?? null)),
                'wrong' => self::ids($last['wrong'] ?? null),
                'asked' => is_array($last['asked'] ?? null) ? self::ids($last['asked']) : null,
            ),
        );
    }

    /**
     * The map with one more try at a quiz: the count goes up, the better of the old and new best
     * stays, a first pass is kept for good, and last becomes this try.
     *
     * @param array<int|string,mixed>                                         $progress
     * @param array{right:int,total:int,score:int,passed:bool,wrong:int[],asked?:int[]} $result what Quiz::mark() answered, and the question ids asked
     *
     * @return array<int|string,mixed>
     */
    public static function withAttempt(array $progress, int $quizId, array $result, int $now): array
    {
        $entry = is_array($progress[$quizId] ?? null) ? $progress[$quizId] : array();
        $old   = self::quiz($entry, 0);
        $right = self::count($result['right'] ?? null);
        $total = self::count($result['total'] ?? null);
        $score = min(100, self::count($result['score'] ?? null));

        $entry['attempts'] = $old['attempts'] + 1;
        // Compared as fractions, so a best from before the quiz changed size is judged fairly.
        $better          = $old['total'] < 1 || $right * $old['total'] > $old['right'] * $total;
        $entry['score']  = $better ? $score : $old['score'];
        $entry['right']  = $better ? $right : $old['right'];
        $entry['total']  = $better ? $total : $old['total'];
        $entry['passed'] = $old['passed'] || ($result['passed'] ?? null) === true;
        if ($entry['passed'] && (!is_int($entry['done'] ?? null) || $entry['done'] < 1)) {
            $entry['done'] = $now;
        }
        $entry['last'] = array('at' => $now, 'right' => $right, 'total' => $total, 'score' => $score, 'wrong' => self::ids($result['wrong'] ?? null));
        if (isset($result['asked'])) {
            $entry['last']['asked'] = self::ids($result['asked']);
        }
        $progress[$quizId] = $entry;

        return $progress;
    }

    private static function count(mixed $value): int
    {
        return is_int($value) && $value > 0 ? $value : 0;
    }

    /** @return int[] the positive whole numbers in $value, once each */
    private static function ids(mixed $value): array
    {
        $out = array();
        foreach (is_array($value) ? $value : array() as $id) {
            if (is_int($id) && $id > 0) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }
}
