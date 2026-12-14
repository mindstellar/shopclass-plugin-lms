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

use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Rates;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * A user's enrolments in core's personal data export, and their removal with the account.
 */
final class Privacy
{
    /** Key of the plugin's section in the export. */
    public const SECTION = 'lms_enrolments';

    /** Key of the teacher section. */
    public const TEACHER_SECTION = 'lms_teacher';

    /** Key of the earnings section. */
    public const EARNINGS_SECTION = 'lms_earnings';

    /** Replaces the read of a user's earnings rows, in tests. @var (\Closure(int):list<array<string,mixed>>)|null */
    public static ?\Closure $earnings = null;

    /** Replaces the policy that finds a user's courses, in tests. */
    public static ?TeacherPolicy $policy = null;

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
        $teacher = self::teacherRows(is_numeric($userId) ? (int) $userId : 0);
        if ($teacher !== array()) {
            $out['data'][self::TEACHER_SECTION] = array(
                'retention' => 'deleted',
                'why'       => 'Your teacher headline and the courses you made as a teacher, with their state and the last note from the admin. Removed when the account is deleted.',
                'rows'      => $teacher,
            );
        }

        $earnings = self::earningRows(is_numeric($userId) ? (int) $userId : 0);
        if ($earnings !== array()) {
            $out['data'][self::EARNINGS_SECTION] = array(
                'retention' => 'kept: accounting record',
                'why'       => 'What you earned from course sales, refunds and the payouts you received. Kept for the site\'s accounts when the account is deleted.',
                'rows'      => $earnings,
            );
        }

        return $out;
    }

    /** The delete_user hook, which core fires before the account row is removed. Earnings rows stay, as the site's accounting record. */
    public static function erase(mixed $userId): void
    {
        Plugin::enrolments()->forgetUser(is_numeric($userId) ? (int) $userId : 0);
        Profile::real()->forget(is_numeric($userId) ? (int) $userId : 0);
    }

    /** @return array<int,array<string,mixed>> */
    private static function earningRows(int $userId): array
    {
        if ($userId < 1) {
            return array();
        }
        $found = self::$earnings !== null ? (self::$earnings)($userId) : (new EarningStore())->ofTeacher($userId);
        $rows  = array();
        foreach ($found as $r) {
            $payout = $r['kind'] === EarningStore::PAYOUT;
            $rows[] = array(
                'date'      => (string) $r['date'],
                'kind'      => (string) $r['kind'],
                'course_id' => $r['item'],
                'amount'    => $payout ? null : self::money((int) $r['gross']),
                'rate'      => $payout ? null : (int) $r['rate'] / (Rates::FULL / 100),
                'share'     => self::money((int) $r['net']),
                'currency'  => (string) $r['currency'],
                'reference' => $r['note'],
            );
        }

        return $rows;
    }

    /** Micros as a plain amount with at least two decimals, so no currency's cents are cut. */
    private static function money(int $micros): string
    {
        $text = rtrim(number_format($micros / 1000000, 6, '.', ''), '0');

        return str_ends_with($text, '.') ? $text . '00' : (strlen($text) - strpos($text, '.') === 2 ? $text . '0' : $text);
    }

    /** @return array<int,array<string,mixed>> */
    private static function teacherRows(int $userId): array
    {
        $profile = Profile::real();
        $courses = array_filter((self::$policy ?? TeacherPolicy::real())->coursesOf($userId), static fn (Course $course): bool => $course->state !== '');
        $headline = $profile->headline($userId);
        if ($courses === array() && $headline === '') {
            return array();
        }
        $titles = Products::many(array_keys($courses), false);
        $rows   = array();
        foreach ($courses as $id => $course) {
            $rows[] = array('course_id' => $id, 'title' => (string) ($titles[$id]['title'] ?? ''), 'state' => $course->status(), 'note' => Text::typed($course->note));
        }

        return array(array('headline' => Text::typed($headline), 'courses' => $rows));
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
