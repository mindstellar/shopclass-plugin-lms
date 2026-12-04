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
 * A user's enrolments in core's personal data export, and their removal with the account.
 */
final class Privacy
{
    /** Key of the plugin's section in the export. */
    public const SECTION = 'lms_enrolments';

    /** The personal_data_export filter. */
    public static function export(mixed $out, mixed $userId = 0): mixed
    {
        if (!is_array($out)) {
            return $out;
        }
        $out['data'][self::SECTION] = array(
            'retention' => 'deleted',
            'why'       => 'The courses they enrolled in, the lessons they marked done and their quiz results. Removed when the account is deleted.',
            'rows'      => self::rows(is_numeric($userId) ? (int) $userId : 0),
        );

        return $out;
    }

    /** The delete_user hook, which core fires before the account row is removed. */
    public static function erase(mixed $userId): void
    {
        Plugin::enrolments()->forgetUser(is_numeric($userId) ? (int) $userId : 0);
    }

    /** @return array<int,array<string,mixed>> */
    private static function rows(int $userId): array
    {
        $seats  = Plugin::enrolments()->all($userId, 0);
        $titles = Products::many(array_map(static fn (Enrolment $e): int => $e->itemId, $seats), false);
        $rows   = array();
        foreach ($seats as $seat) {
            $lessons = array();
            $quizzes = array();
            foreach ($seat->progress as $id => $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                // Only a quiz entry counts tries.
                if (array_key_exists('attempts', $entry)) {
                    $quiz               = Progress::quiz($entry, 0);
                    $quizzes[(int) $id] = array('score' => $quiz['score'], 'attempts' => $quiz['attempts'], 'passed' => $quiz['passed']);
                } elseif (is_int($entry['done'] ?? null)) {
                    $lessons[(int) $id] = self::date($entry['done']);
                }
            }
            $rows[] = array(
                'course_id'        => $seat->itemId,
                'course'           => (string) ($titles[$seat->itemId]['title'] ?? ''),
                'status'           => $seat->status,
                'enrolled'         => self::date($seat->enrolledAt),
                'completed'        => $seat->completedAt === null ? null : self::date($seat->completedAt),
                'lessons_done'     => $seat->done,
                'lessons'          => $lessons,
                'quizzes'          => $quizzes,
                'certificate_code' => $seat->certCode,
            );
        }

        return $rows;
    }

    /** A UTC date as the table stores it. */
    private static function date(int $time): string
    {
        return gmdate('Y-m-d H:i:s', $time);
    }
}
