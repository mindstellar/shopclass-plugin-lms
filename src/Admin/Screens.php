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

namespace mindstellar\lms\Admin;

use mindstellar\lms\CourseReview;
use mindstellar\lms\Earnings\Csv;
use mindstellar\lms\Editor;
use mindstellar\lms\Plugin;
use Params;

/**
 * The menu entries, the page headers and the posts for the course and student screens. Only an administrator
 * reaches them, and every post checks the CSRF token first.
 */
final class Screens
{
    public const COURSES = 'lms-courses';

    public const REVIEW = 'lms-review';

    public const PREVIEW = 'lms-preview';

    public const COURSE = 'lms-course';

    public const LESSON = 'lms-lesson';

    public const QUIZ = 'lms-quiz';

    public const STUDENTS = 'lms-students';

    public const TEACHERS = 'lms-teachers';

    /** The POST field that names the action. */
    public const DO = 'lms_do';

    /** @var array{post:array<string,string>,errors:string[]}|null a refused save, for the editor to show again */
    public static ?array $retry = null;

    /** Plugins > LMS > Courses, Students and Settings; Courses stays lit on the builder and editors. The admin_menu_init hook. */
    public static function menu(): void
    {
        osc_add_admin_submenu_divider('plugins', __('LMS', 'lms'), 'lms', 'administrator');
        osc_add_admin_submenu_page(
            'plugins',
            __('Courses', 'lms'),
            osc_route_admin_url(self::COURSES),
            self::COURSES,
            'administrator',
            null,
            array(osc_route_admin_url(self::COURSE), osc_route_admin_url(self::LESSON), osc_route_admin_url(self::QUIZ), osc_route_admin_url(self::REVIEW), osc_route_admin_url(self::PREVIEW))
        );
        osc_add_admin_submenu_page('plugins', __('Students', 'lms'), osc_route_admin_url(self::STUDENTS), self::STUDENTS, 'administrator');
        osc_add_admin_submenu_page('plugins', __('Teachers', 'lms'), osc_route_admin_url(self::TEACHERS), self::TEACHERS, 'administrator');
        osc_add_admin_submenu_page('plugins', __('Settings', 'lms'), osc_settings_page_url(Plugin::PAGE), 'settings-page-' . Plugin::PAGE, 'administrator');
    }

    /** The header core draws around each screen: the init_admin hook. */
    public static function pages(): void
    {
        osc_admin_plugin_page(self::COURSES, array(
            'title'   => __('Courses', 'lms'),
            'actions' => array(array('icon' => 'bi-plus-lg', 'url' => osc_route_admin_url(self::COURSES) . '&add=1', 'title' => __('Add course', 'lms'))),
            'help'    => static function () {
                echo '<p>' . osc_esc_html(__('A course is a product with sections, lessons and quizzes. Add a course, then build its outline.', 'lms')) . '</p>';
            },
        ));
        osc_admin_plugin_page(self::REVIEW, array('title' => __('Review a course', 'lms')));
        osc_admin_plugin_page(self::PREVIEW, array('title' => __('Review preview', 'lms')));
        osc_admin_plugin_page(self::COURSE, array(
            'title' => self::courseName(),
            'help'  => static function () {
                echo '<p>' . osc_esc_html(__('Add sections, then lessons and quizzes inside them. Changes to the order reach students when you save.', 'lms')) . '</p>';
            },
        ));
        osc_admin_plugin_page(self::LESSON, array('title' => __('Lesson', 'lms'), 'heading' => __('Edit lesson', 'lms')));
        osc_admin_plugin_page(self::QUIZ, array('title' => __('Quiz', 'lms'), 'heading' => __('Edit quiz', 'lms')));
        osc_admin_plugin_page(self::STUDENTS, array(
            'title' => __('Students', 'lms'),
            'help'  => static function () {
                echo '<p>' . osc_esc_html(__('Everyone enrolled in a course. A paid order enrols the buyer once the payment is confirmed; a full refund ends their access.', 'lms')) . '</p>';
            },
        ));
        osc_admin_plugin_page(self::TEACHERS, array(
            'title' => __('Teachers', 'lms'),
            'help'  => static function () {
                echo '<p>' . osc_esc_html(__('Everyone who teaches here, with what they sold and what they are owed. You pay teachers yourself, then record the payout here.', 'lms')) . '</p>';
            },
        ));
    }

    /** The builder's title: the product name of the course in the request, else "Course". */
    private static function courseName(): string
    {
        $id   = Params::getParamString('route') === self::COURSE ? Params::getParamInt('course') : 0;
        $fact = $id > 0 && Plugin::courses()->find($id) !== null ? CourseList::product($id) : null;

        return $fact['title'] ?? __('Course', 'lms');
    }

    /** Whether the signed-in user may manage courses. */
    public static function allowed(): bool
    {
        return osc_is_admin_user_logged_in() && !osc_is_moderator();
    }

    /** Act on a post to one of the screens: the init_admin hook. */
    public static function handlePost(): void
    {
        $route = Params::getParamString('route');
        if (!in_array($route, array(self::COURSES, self::COURSE, self::REVIEW, self::LESSON, self::QUIZ, self::STUDENTS, self::TEACHERS), true)
            || Params::getServerParam('REQUEST_METHOD') !== 'POST'
            || Params::getParamString(self::DO) === ''
        ) {
            return;
        }
        osc_csrf_check();
        if (!self::allowed() || ($route === self::REVIEW && (int) osc_logged_admin_id() < 1)) {
            osc_add_flash_error_message(__('Only an administrator can manage courses and students.', 'lms'), 'admin');
            osc_redirect_to(osc_admin_base_url(true));

            return;
        }
        $do = Params::getParamString(self::DO);
        if ($route === self::REVIEW) {
            self::review($do);
        } elseif ($route === self::STUDENTS) {
            StudentActions::handle($do);
        } elseif ($route === self::TEACHERS) {
            TeacherActions::handle($do);
        } elseif ($route === self::COURSES || $route === self::COURSE) {
            CourseActions::handle($do);
        } else {
            ContentActions::handle($do);
        }
    }

    /** The month's earnings as a CSV download: the init_admin hook. A GET of the Teachers screen with csv=YYYY-MM changes nothing. */
    public static function download(): void
    {
        $typed = Params::getParamString('csv');
        if (Params::getParamString('route') !== self::TEACHERS || $typed === '' || Params::getServerParam('REQUEST_METHOD') !== 'GET') {
            return;
        }
        if (!self::allowed()) {
            osc_add_flash_error_message(__('Only an administrator can manage courses and students.', 'lms'), 'admin');
            osc_redirect_to(osc_admin_base_url(true));

            return;
        }
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $typed) === 1 && $typed <= date('Y-m') ? $typed : date('Y-m');
        foreach (self::downloadHeaders($ym) as $line) {
            header($line);
        }
        $out = fopen('php://output', 'w');
        Csv::real()->stream($ym, $out);
        fclose($out);
        exit;
    }

    /**
     * The headers of the month's CSV: a file named for the month, never kept by a cache.
     *
     * @return list<string>
     */
    public static function downloadHeaders(string $ym): array
    {
        return array(
            'Content-Type: text/csv; charset=utf-8',
            'Content-Disposition: attachment; filename="teacher-earnings-' . $ym . '.csv"',
            'Cache-Control: no-store',
        );
    }

    private static function review(string $do): void
    {
        $id = Params::getParamInt('course');
        $admin = (int) osc_logged_admin_id();
        $at = Params::getParamString('submitted_at');
        $review = CourseReview::real();
        $result = match ($do) {
            'approve' => $review->approve($id, $admin, $at, Params::getParamString('approval_price')),
            'cancel' => $review->cancel($id, $admin, $at),
            'refuse' => $review->refuse($id, $admin, Params::getParamString('note', false, false, false), $at),
            'discard' => Params::getParamInt('confirm') === 1 ? $review->discard(Editor::admin(), $id) : null,
            'unpublish' => $review->unpublish($id, $admin),
            default => null,
        };
        if ($result === null) {
            return;
        }
        if ($result->ok) {
            osc_add_flash_ok_message($result->message, 'admin');
        } else {
            osc_add_flash_error_message(osc_esc_html($result->message), 'admin');
        }
        $args = in_array($do, ['unpublish', 'discard'], true) ? array() : array('tab' => 'waiting');
        osc_redirect_to(osc_route_admin_url(self::COURSES, $args));
    }
}
