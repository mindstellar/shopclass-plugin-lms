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

    /**
     * The enable_item hook: a teacher's draft goes live when its product is put live, so the teacher can no longer edit it.
     * Other courses and products are left alone.
     */
    public static function onItemEnabled(mixed $itemId): void
    {
        $id      = (int) $itemId;
        $courses = Plugin::courses();
        if ($courses->find($id)?->state !== Course::DRAFT) {
            return;
        }
        $live = static function (?Course $course) use ($courses): bool {
            if ($course === null || $course->state !== Course::DRAFT) {
                return false;
            }
            $course->state = Course::LIVE;
            $courses->save($course);

            return true;
        };
        // The product is live already, so a held lock must not leave the course editable.
        $courses->change($id, $live, static fn (): bool => $live($courses->find($id)));
    }
}
