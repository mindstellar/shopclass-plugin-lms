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
use mindstellar\lms\CourseReview;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Pages as FrontPages;

final class ReviewActions
{
    public const ROUTE = 'lms-teach-review';

    public static function register(): void
    {
        osc_add_route_hook(self::ROUTE, 'learn/teach/course/review/?(?:\?.*)?$', 'learn/teach/course/review');
        osc_add_hook(self::ROUTE, array(self::class, 'handle'));
    }

    /** Sending for review goes through the details form so it includes the latest edits. */
    public static function handle(): void
    {
        FrontPages::noStore();
        if (strtoupper((string) \Params::getServerParam('REQUEST_METHOD')) !== 'POST') {
            osc_redirect_to(Routes::url(Routes::COURSES));
        }
        osc_csrf_check();
        if (!osc_is_web_user_logged_in()) {
            osc_redirect_to(osc_user_login_url(Routes::url(Routes::COURSES)));
        }
        $id     = \Params::getParamInt('id');
        $by     = Editor::teacher((int) osc_logged_user_id());
        $review = CourseReview::real();
        $result = match (\Params::getParamString('do')) {
            'withdraw' => $review->withdraw($by, $id),
            'discard'  => $review->discard($by, $id),
            default    => null,
        };
        if ($result === null || $result->code === EditResult::NOT_FOUND) {
            FrontPages::notFound();
        }
        $result->ok ? osc_add_flash_ok_message($result->message) : osc_add_flash_error_message($result->message);
        osc_redirect_to(Routes::url(Routes::COURSE, array('id' => $id)));
    }

    /** @return array<string,mixed> The status and actions shared by both course tabs. */
    public static function view(Course $course): array
    {
        $state = $course->state;
        $sent  = $course->submittedAt === '' ? false : strtotime($course->submittedAt . ' UTC');

        return array(
            'id'        => $course->itemId,
            'state'     => $state,
            'label'     => CourseRows::label($state, $course->published),
            'published' => $course->published,
            'waiting'   => $state === Course::WAITING,
            'since'     => $sent === false ? '' : PageData::date($sent, (string) osc_date_format() ?: 'j M Y'),
            'note'      => $course->note,
            'discard'   => $course->published && in_array($state, array(Course::CHANGES, Course::REFUSED), true),
            'immediate' => $course->published && CourseReview::real()->targetFor($course) === 'live',
            'publish'   => $course->published && $state === Course::REFUSED && (new TeacherSettings())->immediate(),
            'url'       => Routes::url(self::ROUTE),
        );
    }
}
