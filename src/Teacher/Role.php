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

use mindstellar\listing\event\ListingEnabling;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;

/**
 * The teacher role: holders make and sell their own courses. How users get it is core's Roles setting.
 */
final class Role
{
    public const ID = 'lms_teacher';

    /** The route of the Teaching home, where a holder starts. */
    public const HOME = 'lms-teach';

    /** The register_user_roles hook. */
    public static function register(): void
    {
        osc_register_user_role(self::ID, array(
            'label'          => static fn (): string => __('Teacher', 'lms'),
            'about'          => static fn (): string => __('Make and sell your own courses.', 'lms'),
            'plugin'         => 'LMS',
            'public'         => true,
            'posts_products' => true,
            'link'           => static fn (): string => (string) osc_route_url(self::HOME),
            'link_label'     => static fn (): string => __('Go to Teaching', 'lms'),
            'note_hint'      => static fn (): string => __('What you teach and for how long.', 'lms'),
        ));
    }

    /** A bulk product action cannot approve a teacher's first submission. */
    public static function beforeEnable(ListingEnabling $event): void
    {
        $course = Plugin::courses()->find($event->itemId());
        if ($course !== null && $course->state !== '' && !$course->published()) {
            $event->veto(match ($course->state) {
                Course::WAITING => __('Approve the course in LMS → Courses → Waiting before enabling this product.', 'lms'),
                Course::REFUSED => __('The teacher must resubmit this course for approval before you can enable it.', 'lms'),
                default         => __('The teacher must submit this draft for approval before you can enable it.', 'lms'),
            });
        }
    }
}
