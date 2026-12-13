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

/**
 * What the Teaching home prints: live courses, students and the drafts that need the teacher.
 */
final class Home
{
    public function __construct(private CourseRows $rows)
    {
    }

    /** @return array<string,mixed> */
    public function build(int $userId): array
    {
        $rows  = $this->rows->page($userId, PHP_INT_MAX, 0)['rows'];
        $needs = array_values(array_filter($rows, static fn (array $row): bool => $row['state'] === CourseRows::ROW_DRAFT));

        return array(
            'page'     => 'home',
            'first'    => $rows === array(),
            'live'     => count(array_filter($rows, static fn (array $row): bool => $row['state'] === CourseRows::ROW_ON_SHOP)),
            'students' => array_sum(array_column($rows, 'students')),
            'needs'    => $needs,
            'newUrl'   => Routes::url(Routes::COURSE, array('id' => 0)),
            'listUrl'  => Routes::url(Routes::COURSES),
        );
    }
}
