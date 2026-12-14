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

use mindstellar\lms\Earnings\EarningStore;
/**
 * The teacher pages under learn/teach/, beside the learner pages, and the account menu entries that lead to them.
 */
final class Routes
{
    public const HOME    = Role::HOME;
    public const COURSES = 'lms-teach-courses';

    /** The details of one course; id 0 is a new one. */
    public const COURSE = 'lms-teach-course';

    public const OUTLINE = 'lms-teach-outline';

    /** Students of the teacher's courses; one student opens on the same page. */
    public const STUDENTS = 'lms-teach-students';

    /** The teacher's own earnings, read only. */
    public const EARNINGS = 'lms-teach-earnings';

    public const LESSON = 'lms-teach-lesson';
    public const QUIZ   = 'lms-teach-quiz';

    public const CONTENT_SAVE = 'lms-teach-content-save';

    /** The post of the details form. */
    public const COURSE_SAVE = 'lms-teach-course-save';

    /** The post of the outline page. */
    public const OUTLINE_SAVE = 'lms-teach-outline-save';

    /** The post of the headline form on the Teaching home. */
    public const PROFILE_SAVE = 'lms-teach-profile-save';

    /** The routes that draw a page. */
    public const PAGES = array(self::HOME, self::COURSES, self::COURSE, self::OUTLINE, self::LESSON, self::QUIZ, self::STUDENTS, self::EARNINGS);

    /** Route values that go into the path; the rest go in the query string. */
    private const PATH_ARGS = array(
        self::COURSE  => array('id'),
        self::OUTLINE => array('id'),
        self::LESSON  => array('id'),
        self::QUIZ    => array('id'),
    );

    /** Replaces the request's route in tests. */
    public static ?string $current = null;

    public static function register(string $folder): void
    {
        $end = '(?:\?.*)?$';
        osc_add_route(self::HOME, 'learn/teach/?' . $end, 'learn/teach', $folder . 'views/teach/home.php', true, 'custom', 'custom', __('Teaching', 'lms'));
        osc_add_route(self::COURSES, 'learn/teach/courses/?' . $end, 'learn/teach/courses', $folder . 'views/teach/courses.php', true, 'custom', 'custom', __('Courses I teach', 'lms'));
        osc_add_route(self::STUDENTS, 'learn/teach/students/?' . $end, 'learn/teach/students', $folder . 'views/teach/students.php', true, 'custom', 'custom', __('Students', 'lms'));
        osc_add_route(self::EARNINGS, 'learn/teach/earnings/?' . $end, 'learn/teach/earnings', $folder . 'views/teach/earnings.php', true, 'custom', 'custom', __('Earnings', 'lms'));
        osc_add_route(self::COURSE, 'learn/teach/course/([0-9]+)/?' . $end, 'learn/teach/course/{id}', $folder . 'views/teach/course.php', true, 'custom', 'custom', __('Course details', 'lms'));
        osc_add_route(self::OUTLINE, 'learn/teach/course/([0-9]+)/outline/?' . $end, 'learn/teach/course/{id}/outline', $folder . 'views/teach/outline.php', true, 'custom', 'custom', __('Lessons and quizzes', 'lms'));
        osc_add_route(self::LESSON, 'learn/teach/lesson/([0-9]+)/?' . $end, 'learn/teach/lesson/{id}', $folder . 'views/teach/content.php', true, 'custom', 'custom', __('Edit lesson', 'lms'));
        osc_add_route(self::QUIZ, 'learn/teach/quiz/([0-9]+)/?' . $end, 'learn/teach/quiz/{id}', $folder . 'views/teach/content.php', true, 'custom', 'custom', __('Edit quiz', 'lms'));
        osc_add_route_hook(self::CONTENT_SAVE, 'learn/teach/content/save/?' . $end, 'learn/teach/content/save');
        osc_add_hook(self::CONTENT_SAVE, array(ContentActions::class, 'handle'));
        osc_add_route_hook(self::COURSE_SAVE, 'learn/teach/course/save/?' . $end, 'learn/teach/course/save');
        osc_add_route_hook(self::OUTLINE_SAVE, 'learn/teach/outline/save/?' . $end, 'learn/teach/outline/save');
        osc_add_route_hook(self::PROFILE_SAVE, 'learn/teach/profile/save/?' . $end, 'learn/teach/profile/save');
        osc_add_filter('user_menu_filter', array(self::class, 'menu'));
        Pages::register();
        DetailsActions::register();
        OutlineActions::register();
        ProfileActions::register();
    }

    /**
     * A route's address with $args added, encoded.
     *
     * @param array<string,scalar> $args
     */
    public static function url(string $route, array $args = array()): string
    {
        $path = array();
        foreach (self::PATH_ARGS[$route] ?? array() as $name) {
            if (isset($args[$name])) {
                $path[$name] = rawurlencode((string) $args[$name]);
                unset($args[$name]);
            }
        }
        $url = (string) osc_route_url($route, $path);
        if ($args === array() || $url === '') {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($args, '', '&', PHP_QUERY_RFC3986);
    }

    /** The teacher route of this request, or ''. */
    public static function current(): string
    {
        $route = self::$current ?? (class_exists('Params') ? \Params::getParamString('route') : '');

        return in_array($route, array_merge(self::PAGES, array(self::COURSE_SAVE, self::OUTLINE_SAVE, self::CONTENT_SAVE, self::PROFILE_SAVE)), true) ? $route : '';
    }

    /**
     * The account menu entries of a teacher. A former teacher with earnings rows sees Earnings alone; nobody else sees any.
     *
     * @param \Closure(int):bool|null $hasRows whether the user has earnings rows; null reads the table
     */
    public static function menu(mixed $items, ?TeacherPolicy $policy = null, ?\Closure $hasRows = null): mixed
    {
        if (!is_array($items) || !osc_is_web_user_logged_in()) {
            return $items;
        }
        $user    = (int) osc_logged_user_id();
        $teacher = ($policy ?? TeacherPolicy::real())->isTeacher($user);
        if (!$teacher && !($hasRows ?? static fn (int $id): bool => (new EarningStore())->hasRows($id))($user)) {
            return $items;
        }
        $group = array('group' => 'teaching', 'group_label' => __('Teaching', 'lms'), 'icon' => 'graduation');
        if ($teacher) {
            $items[] = $group + array(
                'name'  => __('Teaching', 'lms'),
                'url'   => self::url(self::HOME),
                'class' => 'opt_lms_teach',
                'order' => 10,
                'match' => array('route:' . self::HOME),
            );
            $items[] = $group + array(
                'name'  => __('Courses I teach', 'lms'),
                'url'   => self::url(self::COURSES),
                'class' => 'opt_lms_teach_courses',
                'order' => 20,
                'match' => array_map(static fn (string $r): string => 'route:' . $r, array(self::COURSES, self::COURSE, self::OUTLINE, self::LESSON, self::QUIZ)),
            );
            $items[] = $group + array(
                'name'  => __('Students', 'lms'),
                'url'   => self::url(self::STUDENTS),
                'class' => 'opt_lms_teach_students',
                'order' => 30,
                'match' => array('route:' . self::STUDENTS),
            );
        }
        $items[] = $group + array(
            'name'  => __('Earnings', 'lms'),
            'url'   => self::url(self::EARNINGS),
            'class' => 'opt_lms_teach_earnings',
            'order' => 40,
            'match' => array('route:' . self::EARNINGS),
        );

        return $items;
    }
}
