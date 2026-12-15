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

use mindstellar\lms\Course;

/**
 * What the Teaching home prints: live courses, students and the drafts that need the teacher.
 */
final class Home
{
    /** Replaces the profile the home card reads, in tests. */
    public static ?Profile $profile = null;

    public function __construct(private CourseRows $rows, private ?StudentsPage $students = null, private ?EarningsPage $earnings = null)
    {
    }

    /**
     * The "Your teacher page" card: the saved headline, the form's address and the public page ('' while it would answer 404).
     *
     * @return array{headline:string,max:int,saveUrl:string,pageUrl:string}
     */
    public static function profileCard(int $userId): array
    {
        $profile = self::$profile ?? Profile::real();

        return array(
            'headline' => $profile->headline($userId),
            'max'      => Profile::MAX_HEADLINE,
            'saveUrl'  => Routes::url(Routes::PROFILE_SAVE),
            'pageUrl'  => $profile->url($userId),
        );
    }

    /** @return array<string,mixed> */
    public function build(int $userId): array
    {
        $rows  = $this->rows->page($userId, PHP_INT_MAX, 0)['rows'];
        $needs = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['state'], array(Course::DRAFT, Course::REFUSED, Course::CHANGES), true)));

        return array(
            'page'        => 'home',
            'first'       => $rows === array(),
            'live'        => count(array_filter($rows, static fn (array $row): bool => $row['published'])),
            'students'    => array_sum(array_column($rows, 'students')),
            'needs'       => $needs,
            'newUrl'      => Routes::url(Routes::COURSE, array('id' => 0)),
            'listUrl'     => Routes::url(Routes::COURSES),
            'recent'      => $rows === array() ? array() : ($this->students ?? StudentsPage::real())->recent($userId),
            'studentsUrl' => Routes::url(Routes::STUDENTS),
            'earned'      => $this->earnings?->earned($userId),
            'earningsUrl' => Routes::url(Routes::EARNINGS),
        );
    }
}
