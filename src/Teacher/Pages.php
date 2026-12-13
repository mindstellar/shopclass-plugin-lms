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

use mindstellar\lms\Front\Pages as FrontPages;
use mindstellar\lms\Plugin;

/**
 * The init hook of the teacher pages. It reads the role and the owner from the database, then redirects,
 * answers 404 or keeps the data the view files print. A course that is not the teacher's answers 404.
 */
final class Pages
{
    public const PER_PAGE = 20;

    /** What the view files print; null on a page that has none. */
    public static ?array $view = null;

    /** Replaces the policy and the rows in tests. */
    public static ?TeacherPolicy $policy = null;
    public static ?CourseRows $rows      = null;

    public static function register(): void
    {
        osc_add_hook('init', array(self::class, 'prepare'));
    }

    public static function policy(): TeacherPolicy
    {
        return self::$policy ??= TeacherPolicy::real();
    }

    /** The init hook: only the teacher pages do anything. */
    public static function prepare(): void
    {
        $route = Routes::current();
        if (!in_array($route, Routes::PAGES, true)) {
            return;
        }
        FrontPages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $out    = self::resolve($route, \Params::getParamInt('id'), $userId, \Params::getParamInt('iPage'));
        if ($out['kind'] === 'redirect') {
            if (($out['flash'] ?? '') !== '') {
                osc_add_flash_info_message($out['flash']);
            }
            osc_redirect_to($out['to']);

            return;
        }
        if ($out['kind'] === 'not_found') {
            FrontPages::notFound();
        }
        self::$view = $out['view'];
        $base       = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        osc_register_style('lms-teach', osc_asset_url_versioned($base . 'teach.css'));
        osc_enqueue_style('lms-teach');
    }

    /**
     * What a request for a teacher page leads to.
     *
     * @return array{kind:string,to?:string,flash?:string,view?:array<string,mixed>} kind is "show", "redirect" or "not_found"
     */
    public static function resolve(string $route, int $id, int $userId, int $number = 1): array
    {
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url(Routes::url($route, in_array($route, array(Routes::COURSE, Routes::OUTLINE), true) ? array('id' => $id) : array())));
        }
        $policy = self::policy();
        if ($policy->closed($userId)) {
            return array('kind' => 'show', 'view' => array('page' => 'closed', 'contact' => (string) osc_contact_url()));
        }
        if (!$policy->isTeacher($userId)) {
            return array('kind' => 'not_found');
        }
        $rows = self::$rows ?? CourseRows::real($policy);
        switch ($route) {
            case Routes::HOME:
                return array('kind' => 'show', 'view' => (new Home($rows))->build($userId));
            case Routes::COURSES:
                return array('kind' => 'show', 'view' => self::list($rows, $userId, $number));
            case Routes::COURSE:
            case Routes::OUTLINE:
                if ($id === 0 && $route === Routes::COURSE) {
                    return array('kind' => 'show', 'view' => array('page' => 'course', 'id' => 0));
                }
                $course = $policy->owns($userId, $id) ? Plugin::courses()->find($id) : null;
                if ($course === null) {
                    return array('kind' => 'not_found');
                }
                if (!$policy->mayEdit($userId, $course)) {
                    return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSES), 'flash' => __('This course is live. It cannot be edited here.', 'lms'));
                }

                return array('kind' => 'show', 'view' => array('page' => $route === Routes::COURSE ? 'course' : 'outline', 'id' => $id));
        }

        return array('kind' => 'not_found');
    }

    /** @return array<string,mixed> */
    private static function list(CourseRows $rows, int $userId, int $number): array
    {
        $now  = max(1, $number);
        $page = $rows->page($userId, self::PER_PAGE, ($now - 1) * self::PER_PAGE);
        $last = max(1, (int) ceil($page['total'] / self::PER_PAGE));
        if ($now > $last) {
            $now  = $last;
            $page = $rows->page($userId, self::PER_PAGE, ($now - 1) * self::PER_PAGE);
        }

        return array(
            'page'   => 'courses',
            'rows'   => $page['rows'],
            'total'  => $page['total'],
            'number' => $now,
            'last'   => $last,
            'prev'   => $now > 1 ? Routes::url(Routes::COURSES, array('iPage' => $now - 1)) : '',
            'next'   => $now < $last ? Routes::url(Routes::COURSES, array('iPage' => $now + 1)) : '',
            'newUrl' => Routes::url(Routes::COURSE, array('id' => 0)),
        );
    }
}
