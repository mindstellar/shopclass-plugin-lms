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

namespace mindstellar\lms\Front;

use mindstellar\lms\Plugin;

/**
 * The student pages under learn/, the certificate and its check, and the enrol, Mark done and quiz posts. The admin screens own the lms/ paths.
 */
final class Routes
{
    public const MINE   = 'lms-learn';
    public const COURSE = 'lms-learn-course';
    public const LESSON = 'lms-learn-lesson';
    public const ENROL  = 'lms-enrol';

    /** The Mark done post. */
    public const COMPLETE = 'lms-complete';

    /** The post of a quiz's answers; the quiz page itself is the lesson address. */
    public const QUIZ = 'lms-learn-quiz';

    /** The printable certificate of the signed-in student, by course product id. */
    public const CERTIFICATE = 'lms-learn-certificate';

    /** The public check of a certificate code. */
    public const CHECK = 'lms-learn-check';

    /** Route values that go into the path; the rest go in the query string. */
    private const PATH_ARGS = array(
        self::COURSE      => array('id'),
        self::LESSON      => array('id'),
        self::CERTIFICATE => array('id'),
        self::CHECK       => array('code'),
    );

    /** Replaces the request's route in tests. */
    public static ?string $current = null;

    public static function register(string $folder): void
    {
        $end = '(?:\?.*)?$';
        osc_add_route(self::MINE, 'learn/?' . $end, 'learn', $folder . 'views/courses.php', true, 'custom', 'custom', self::menuLabel());
        osc_add_route(self::COURSE, 'learn/course/([0-9]+)/?' . $end, 'learn/course/{id}', $folder . 'views/course.php');
        osc_add_route(self::LESSON, 'learn/lesson/([0-9]+)/?' . $end, 'learn/lesson/{id}', $folder . 'views/lesson.php');
        osc_add_route(self::CERTIFICATE, 'learn/course/([0-9]+)/certificate/?' . $end, 'learn/course/{id}/certificate', $folder . 'views/certificate.php');
        osc_add_route(self::CHECK, 'learn/certificate/([0-9A-Za-z]{1,40})/?' . $end, 'learn/certificate/{code}', $folder . 'views/certificate-check.php');
        osc_add_route_hook(self::ENROL, 'learn/enrol/?' . $end, 'learn/enrol');
        osc_add_route_hook(self::COMPLETE, 'learn/complete/?' . $end, 'learn/complete');
        osc_add_route_hook(self::QUIZ, 'learn/quiz/?' . $end, 'learn/quiz');
        osc_add_filter('user_menu_filter', array(self::class, 'menu'));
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

    /** The LMS route of this request, or ''. */
    public static function current(): string
    {
        $route = self::$current ?? (class_exists('Params') ? \Params::getParamString('route') : '');

        return in_array($route, array(self::MINE, self::COURSE, self::LESSON, self::ENROL, self::COMPLETE, self::QUIZ, self::CERTIFICATE, self::CHECK), true) ? $route : '';
    }

    /** The account menu entry for My courses. */
    public static function menu(mixed $items): mixed
    {
        if (!is_array($items)) {
            return $items;
        }
        $items[] = array(
            'name'  => self::menuLabel(),
            'url'   => self::url(self::MINE),
            'class' => 'opt_lms',
            'group' => '',
            'order' => 35,
            'icon'  => 'graduation',
            'match' => array_map(static fn (string $r): string => 'route:' . $r, array(self::MINE, self::COURSE, self::LESSON, self::ENROL, self::COMPLETE, self::QUIZ, self::CERTIFICATE, self::CHECK)),
        );

        return $items;
    }

    private static function menuLabel(): string
    {
        $label = trim((string) osc_get_preference('account_menu', Plugin::PAGE));

        return $label !== '' ? $label : __('My courses', 'lms');
    }
}
