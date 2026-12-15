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

namespace mindstellar\lms\Earnings;

use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\TeacherSettings;

/**
 * The share a teacher gets: their own rate when the admin set one, else the site rate. Read in basis points.
 */
final class Rates
{
    /** 100 % in basis points. */
    public const FULL = 10000;

    public function __construct(private Profile $profile, private TeacherSettings $settings)
    {
    }

    public static function real(): self
    {
        return new self(Profile::real(), new TeacherSettings());
    }

    /**
     * The share of each teacher in basis points (7000 = 70 %), in one read.
     *
     * @param int[] $ids
     *
     * @return array<int,int>
     */
    public function forTeachers(array $ids): array
    {
        $ids  = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        $own  = $this->profile->rates($ids);
        $site = $this->settings->share();
        $out  = array();
        foreach ($ids as $id) {
            $out[$id] = self::points($own[$id] ?? $site);
        }

        return $out;
    }

    /** Saves the typed whole percent as the teacher's own rate; empty goes back to the site rate. Returns an error or null. */
    public function set(int $teacher, ?string $typed): ?string
    {
        $typed = trim((string) $typed);
        $error = TeacherSettings::shareError($typed);
        if ($error !== null) {
            return $error;
        }
        $this->profile->setRate($teacher, $typed === '' ? null : (int) $typed);

        return null;
    }

    /** A whole percent in basis points. */
    public static function points(int $percent): int
    {
        return intdiv($percent * self::FULL, 100);
    }

    /** Basis points as a whole percent, rounded down. */
    public static function percent(int $points): int
    {
        return intdiv($points * 100, self::FULL);
    }

    public function isCustom(int $teacher): bool
    {
        return $this->profile->rate($teacher) !== null;
    }
}
