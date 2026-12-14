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

/**
 * The init hook of the teacher pages. It reads the role and the owner from the database, then redirects,
 * answers 404 or keeps the data the view files print. A course that is not the teacher's answers 404.
 */
final class Pages
{
    public const PER_PAGE = 20;

    /** What the view files print; null on a page that has none. */
    public static ?array $view = null;

    public function __construct(private TeacherPolicy $policy, private CourseRows $rows, private ?StudentsPage $students = null, private ?EarningsPage $earnings = null)
    {
    }

    public static function real(): self
    {
        $policy = TeacherPolicy::real();

        return new self($policy, CourseRows::real($policy), null, EarningsPage::real());
    }

    public static function register(): void
    {
        osc_add_hook('init', array(self::class, 'prepare'));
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
        $ask    = array('course' => \Params::getParamInt('course'), 'student' => \Params::getParamInt('student'), 'q' => \Params::getParamString('q'), 'month' => \Params::getParamString('month'));
        $out    = self::real()->resolve($route, \Params::getParamInt('id'), $userId, \Params::getParamInt('iPage'), $ask);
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
        // Styles print in the header, before the view runs, so each page's sheet is queued here.
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        osc_register_style('lms-teach', osc_asset_url_versioned($base . 'teach.css'));
        osc_enqueue_style('lms-teach');
        if ($route === Routes::LESSON || $route === Routes::QUIZ) {
            foreach (array('teach-details', 'teach-content') as $name) {
                osc_register_style('lms-' . $name, osc_asset_url_versioned($base . $name . '.css'));
                osc_enqueue_style('lms-' . $name);
            }
            $scripts = $route === Routes::QUIZ ? array('admin-quiz') : array('teach-course', 'admin-lesson');
            foreach ($scripts as $name) {
                osc_register_script('lms-' . $name, osc_asset_url_versioned($base . $name . '.js'));
                osc_enqueue_script('lms-' . $name);
            }
        }
        if ($route === Routes::OUTLINE) {
            osc_register_style('lms-teach-outline', osc_asset_url_versioned($base . 'teach-outline.css'));
            osc_enqueue_style('lms-teach-outline');
        }
    }

    /**
     * What a request for a teacher page leads to.
     *
     * @param array{course?:int,student?:int,q?:string,month?:string} $ask the Students page's course, student and find, and the Earnings page's month
     *
     * @return array{kind:string,to?:string,flash?:string,view?:array<string,mixed>} kind is "show", "redirect" or "not_found"
     */
    public function resolve(string $route, int $id, int $userId, int $number = 1, array $ask = array()): array
    {
        if ($userId < 1) {
            $args = in_array($route, array(Routes::HOME, Routes::COURSES, Routes::STUDENTS, Routes::EARNINGS), true) ? array() : array('id' => $id);

            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url(Routes::url($route, $args)));
        }
        if ($route === Routes::EARNINGS && $this->earnings !== null && $this->earnings->mayOpen($this->policy->isTeacher($userId), $userId)) {
            return array('kind' => 'show', 'view' => $this->earnings->build($userId, (string) ($ask['month'] ?? ''), $number));
        }
        if ($this->policy->closed($userId)) {
            return array('kind' => 'show', 'view' => array('page' => 'closed', 'contact' => (string) osc_contact_url()));
        }
        if (!$this->policy->isTeacher($userId)) {
            return array('kind' => 'not_found');
        }
        switch ($route) {
            case Routes::HOME:
                return array('kind' => 'show', 'view' => (new Home($this->rows, $this->students, $this->earnings))->build($userId));
            case Routes::COURSES:
                return array('kind' => 'show', 'view' => $this->list($userId, $number));
            case Routes::STUDENTS:
                $view = ($this->students ?? StudentsPage::real())->build($userId, (int) ($ask['course'] ?? 0), (int) ($ask['student'] ?? 0), (string) ($ask['q'] ?? ''), $number);

                return $view === null ? array('kind' => 'not_found') : array('kind' => 'show', 'view' => $view);
            case Routes::LESSON:
            case Routes::QUIZ:
                return ContentActions::resolve($route, $id, $userId, $this->policy);
            case Routes::COURSE:
            case Routes::OUTLINE:
                if ($id === 0 && $route === Routes::COURSE) {
                    return array('kind' => 'show', 'view' => array('page' => 'course', 'id' => 0));
                }

                $verdict = $this->policy->verdict($userId, $id);
                $waiting = $verdict === TeacherPolicy::WAITING;
                if ($verdict === TeacherPolicy::EDIT || $waiting) {
                    $view = array('page' => $route === Routes::COURSE ? 'course' : 'outline', 'id' => $id);
                    if ($waiting) {
                        $view['waiting'] = true;
                    }

                    return array('kind' => 'show', 'view' => $view);
                }
                if ($verdict === TeacherPolicy::LOCKED) {
                    return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSES), 'flash' => __('This course cannot be edited here.', 'lms'));
                }
        }

        return array('kind' => 'not_found');
    }

    /** @return array<string,mixed> */
    private function list(int $userId, int $number): array
    {
        $now  = max(1, $number);
        $page = $this->rows->page($userId, self::PER_PAGE, ($now - 1) * self::PER_PAGE);
        $last = max(1, (int) ceil($page['total'] / self::PER_PAGE));
        if ($now > $last) {
            $now  = $last;
            $page = $this->rows->page($userId, self::PER_PAGE, ($now - 1) * self::PER_PAGE);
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
