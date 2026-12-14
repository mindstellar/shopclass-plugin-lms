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

use mindstellar\database\Db;
use mindstellar\lms\Plugin;
use mindstellar\lms\Syllabus;
use mindstellar\lms\Text;
use mindstellar\lms\Teacher\Profile;

/**
 * The public page of a teacher at learn/teacher/{username}: photo, headline, About and the live courses.
 * A user who is disabled, not confirmed, or neither holds the role nor owns a live course made as a teacher answers 404.
 */
final class TeacherPage
{
    public const ROUTE = 'lms-teacher-page';

    /** What the view file prints; null on other pages. */
    public static ?array $view = null;

    /** Replaces the request's route in tests. */
    public static ?string $current = null;

    /** @param \Closure(string):int $find the id of the account with this username, or 0 */
    public function __construct(private Profile $profile, private \Closure $find)
    {
    }

    public static function real(): self
    {
        return new self(Profile::real(), static function (string $username): int {
            return $username === '' ? 0 : (int) Db::scalar('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_user WHERE s_username = ? LIMIT 1', array($username));
        });
    }

    public static function register(string $folder): void
    {
        osc_add_route(self::ROUTE, 'learn/teacher/([^/?#]+)/?(?:\?.*)?$', 'learn/teacher/{username}', $folder . 'views/teacher.php', false, 'custom', 'custom', __('Teacher', 'lms'));
        osc_add_hook('init', array(self::class, 'prepare'));
        osc_add_filter('meta_title_filter', array(self::class, 'title'));
    }

    /** The address of a teacher's page. */
    public static function url(string $username): string
    {
        return (string) osc_route_url(self::ROUTE, array('username' => rawurlencode($username)));
    }

    /** The init hook: only this route does anything. */
    public static function prepare(): void
    {
        $route = self::$current ?? (class_exists('Params') ? \Params::getParamString('route') : '');
        if ($route !== self::ROUTE) {
            return;
        }
        $view = self::real()->resolve(rawurldecode(\Params::getParamString('username')));
        if ($view === null) {
            Pages::notFound();
        }
        self::$view = $view;
        $base       = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        osc_register_style('lms-teacher', osc_asset_url_versioned($base . 'teacher.css'));
        osc_enqueue_style('lms-teacher');
    }

    /** The meta_title_filter filter: the page is named after the teacher. */
    public static function title(mixed $text): mixed
    {
        $name = self::$view['name'] ?? '';

        return is_string($name) && $name !== '' ? $name . ' - ' . osc_page_title() : $text;
    }

    /**
     * What the view prints, or null when the page answers 404.
     *
     * @return array<string,mixed>|null
     */
    public function resolve(string $username): ?array
    {
        $id   = ($this->find)(trim($username));
        $user = $this->profile->user($id);
        if ($user === null || !$user['live']) {
            return null;
        }
        $listings = $this->profile->courses($id);
        if ($listings === array() && !$this->profile->shows($id)) {
            return null;
        }
        $locale  = function_exists('osc_current_user_locale') ? (string) osc_current_user_locale() : '';
        $courses = array_map(array(self::class, 'card'), $listings);
        $show    = (string) osc_get_preference('show_students', Plugin::PAGE) !== '0';
        $people  = 0;
        $rated   = 0;
        $sum     = 0.0;
        foreach ($listings as $listing) {
            $people += (int) ($listing['ext'][Plugin::PAGE]['course']['students'] ?? 0);
            $count   = (int) ($listing['rating']['count'] ?? 0);
            if ($count > 0 && is_numeric($listing['rating']['average'] ?? null)) {
                $rated += $count;
                $sum   += (float) $listing['rating']['average'] * $count;
            }
        }
        $counts = array(array('label' => __('Courses', 'lms'), 'value' => (string) count($courses)));
        if ($show && $people > 0) {
            $counts[] = array('label' => __('Students', 'lms'), 'value' => (string) $people);
        }
        $counts[] = array('label' => __('Rating', 'lms'), 'value' => $rated > 0 ? number_format($sum / $rated, 1) : '—');

        return array(
            'page'     => 'teacher',
            'name'     => $user['name'],
            'initials' => self::initials($user['name']),
            'photo'    => function_exists('osc_has_user_avatar') && osc_has_user_avatar($id) ? osc_user_avatar_url($id, 'preview') : '',
            'headline' => $this->profile->headline($id),
            'about'    => $this->profile->about(array($id), $locale)[$id] ?? '',
            'counts'   => $counts,
            'courses'  => $courses,
        );
    }

    /**
     * One course card from a core listing.
     *
     * @param array<string,mixed> $listing
     *
     * @return array{id:int,title:string,url:string,image:string,price:string,rating:string,votes:int,meta:string}
     */
    private static function card(array $listing): array
    {
        $field   = $listing['ext'][Plugin::PAGE]['course'] ?? array();
        $lessons = (int) ($field['lessons'] ?? 0);
        $quizzes = (int) ($field['quizzes'] ?? 0);
        $bits    = array();
        if ($lessons > 0) {
            $bits[] = sprintf(_n('%d lesson', '%d lessons', $lessons, 'lms'), $lessons);
        }
        if ($quizzes > 0) {
            $bits[] = sprintf(_n('%d quiz', '%d quizzes', $quizzes, 'lms'), $quizzes);
        }
        if ((int) ($field['seconds'] ?? 0) > 0) {
            $bits[] = Syllabus::duration((int) $field['seconds']);
        }
        $votes = (int) ($listing['rating']['count'] ?? 0);

        return array(
            'id'     => (int) ($listing['id'] ?? 0),
            'title'  => Text::store((string) ($listing['title'] ?? ''), 200),
            'url'    => (string) ($listing['url'] ?? ''),
            'image'  => (string) ($listing['photos'][0]['preview'] ?? ''),
            'price'  => ($field['free'] ?? false) === true ? __('Free', 'lms') : Text::store((string) ($listing['price']['formatted'] ?? ''), 60),
            'rating' => $votes > 0 && is_numeric($listing['rating']['average'] ?? null) ? number_format((float) $listing['rating']['average'], 1) : '',
            'votes'  => $votes,
            'meta'   => implode(' · ', $bits),
        );
    }

    private static function initials(string $name): string
    {
        $out = '';
        foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: array(), 0, 2) as $word) {
            $out .= mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8');
        }

        return $out;
    }
}
