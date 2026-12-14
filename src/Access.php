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

use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * Decides who may read a lesson and fetch a course file. It is the only class that reads an
 * enrolment to decide; the course always comes from the stored lesson, never from the request.
 */
final class Access
{
    /** Replaces the clock of Access::lesson() and Access::file() in tests: fn(): int. */
    public static ?\Closure $clock = null;

    /** Replaces the owner lookup of Access::file() in tests: fn(int $userId, int $itemId): bool. */
    public static ?\Closure $owner = null;

    /** @var \Closure fn(): int */
    private \Closure $now;

    /** @param \Closure(int,int):bool|null $owns whether the user owns the course's product; null knows no owner */
    public function __construct(
        private Courses $courses,
        private Lessons $lessons,
        private Enrolments $enrolments,
        ?\Closure $clock = null,
        private \DateTimeZone $zone = new \DateTimeZone('UTC'),
        private ?\Closure $owns = null
    ) {
        $this->now = $clock ?? static fn (): int => time();
    }

    /** What this lesson is to the user, on the site's clock and time zone. */
    public static function lesson(int $userId, int $lessonId, bool $admin = false, ?int $now = null): Decision
    {
        return self::make()->decide($userId, $lessonId, $admin, $now);
    }

    /** Whether the request carries an administrator's session; moderators do not count. */
    public static function viewerIsAdmin(): bool
    {
        return Screens::allowed();
    }

    /**
     * Whether a user may fetch a course product's files: the listing as a whole when $fileId is null.
     */
    public static function file(int $userId, int $itemId, ?int $fileId, ?int $now = null): bool
    {
        return self::make()->download($userId, $itemId, $fileId, $now);
    }

    public function decide(int $userId, int $lessonId, bool $admin = false, ?int $now = null): Decision
    {
        $found = $this->find($lessonId, $admin);
        if ($found === null) {
            return new Decision(Decision::NOT_FOUND);
        }
        [$lesson, $course, $live] = $found;
        $seat  = $live ? $this->enrolments->active($userId, $course->itemId) : null;
        $opens = $seat === null ? null : self::opensAt($seat->enrolledAt, $lesson->drip, $this->zone);
        $state = self::state($opens, $live && $lesson->preview, $admin, $now ?? ($this->now)());
        if ($state === Decision::NOT_ENROLLED && $userId < 1) {
            $state = Decision::SIGN_IN;
        }

        return new Decision($state, $lesson, $course, $state === Decision::LOCKED ? $opens : null);
    }

    /**
     * The rule for one lesson, shared by decide() and the course outline. $opensAt is null
     * when the visitor holds no active seat.
     */
    public static function state(?int $opensAt, bool $preview, bool $admin, int $now): string
    {
        if ($opensAt !== null && $opensAt <= $now) {
            return Decision::OPEN;
        }
        if ($preview) {
            return Decision::PREVIEW;
        }
        if ($admin) {
            return Decision::ADMIN;
        }

        return $opensAt === null ? Decision::NOT_ENROLLED : Decision::LOCKED;
    }

    /**
     * The course owner gets every file, with or without the Teacher role, as Digital Goods lets any seller. An active student of a live course gets a file that is not waiting for review:
     * one ticked on lessons opens once one of them is open for the student; one ticked on none is open at once.
     */
    public function download(int $userId, int $itemId, ?int $fileId, ?int $now = null): bool
    {
        $course = $this->courses->find($itemId);
        if ($course === null || $userId < 1) {
            return false;
        }
        if (!$this->student($userId, $itemId, $fileId, $course, $now)) {
            return $this->owns !== null && ($this->owns)($userId, $itemId);
        }

        return true;
    }

    private function student(int $userId, int $itemId, ?int $fileId, Course $course, ?int $now): bool
    {
        $product = Products::find($itemId);
        $seat    = $this->enrolments->active($userId, $itemId);
        if ($product === null || !$product['live'] || $seat === null) {
            return false;
        }
        if ($fileId === null) {
            return true;
        }
        if (in_array($fileId, (new DraftStore(Plugin::store()))->files($itemId)['added'], true)) {
            return false;
        }
        $now ??= ($this->now)();
        $ticked = false;
        foreach ($this->lessons->many($course->lessonIds()) as $lesson) {
            if ($lesson->course !== $itemId || !in_array($fileId, $lesson->files, true)) {
                continue;
            }
            $ticked = true;
            if (self::opensAt($seat->enrolledAt, $lesson->drip, $this->zone) <= $now) {
                return true;
            }
        }

        return !$ticked;
    }

    /** When a lesson with drip $days opens: the start of day enrol-date + $days in the site zone. */
    public static function opensAt(int $enrolledAt, int $days, \DateTimeZone $zone): int
    {
        if ($days < 1) {
            return $enrolledAt;
        }

        return (new \DateTimeImmutable('@' . $enrolledAt))->setTimezone($zone)->setTime(0, 0)->modify('+' . $days . ' days')->getTimestamp();
    }

    /** A time zone by name; UTC for an empty or unknown one. */
    public static function zone(string $name): \DateTimeZone
    {
        try {
            return new \DateTimeZone($name === '' ? 'UTC' : $name);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }

    /**
     * The lesson, its course and whether the product is live. Null when any is gone, the lesson is
     * not in its course's outline, or the product is hidden from a visitor who is not an admin.
     *
     * @return array{0:Lesson,1:Course,2:bool}|null
     */
    private function find(int $lessonId, bool $admin): ?array
    {
        $lesson = $this->lessons->find($lessonId);
        $course = $lesson === null ? null : $this->courses->find($lesson->course);
        if ($lesson === null || $course === null || !in_array($lesson->id, $course->lessonIds(), true)) {
            return null;
        }
        $product = Products::find($course->itemId);
        if ($product === null || (!$product['live'] && !$admin)) {
            return null;
        }

        return array($lesson, $course, $product['live']);
    }

    private static function make(): self
    {
        $zone = function_exists('osc_timezone') ? (string) osc_timezone() : '';

        $owns = self::$owner ?? static fn (int $userId, int $itemId): bool => TeacherPolicy::real()->owns($userId, $itemId);

        return new self(Plugin::courses(), Plugin::lessons(), Plugin::enrolments(), self::$clock, self::zone($zone), $owns);
    }
}
