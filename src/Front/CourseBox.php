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

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Progress;
use mindstellar\lms\Syllabus;
use mindstellar\lms\Teacher\Byline;

/**
 * The course box on the product page: show_item decides whether the product is a course and loads
 * the style and script, and item_detail prints it. Other pages and products pay nothing.
 */
final class CourseBox
{
    public const ENROL = 'enrol';

    public const SIGN_IN = 'sign_in';

    public const GO = 'go';

    /** What item_detail prints, set by show_item. */
    public static ?array $current = null;

    /** Set to false in tests to skip the style and script. */
    public static bool $assets = true;

    public static function register(): void
    {
        osc_add_hook('show_item', array(self::class, 'prepare'));
        osc_add_hook('item_detail', array(self::class, 'render'));
    }

    public static function prepare(mixed $item): void
    {
        self::$current = null;
        $itemId        = is_array($item) ? (int) ($item['pk_i_id'] ?? 0) : 0;
        if ($itemId < 1) {
            return;
        }
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $url    = (string) osc_item_url_ns($itemId);
        $view   = self::view($itemId, $userId, $url);
        if ($view === null) {
            return;
        }
        self::$current = $view;
        if (self::$assets) {
            self::assets(false);
        }
    }

    public static function render(mixed $item = null): void
    {
        $view = self::$current;
        if ($view === null || (is_array($item) && (int) ($item['pk_i_id'] ?? 0) !== $view['item'])) {
            return;
        }
        self::$current = null;
        echo self::html($view);
    }

    /**
     * What the box shows for a course, or null for a product that is not one.
     *
     * @return array{item:int,syllabus:array,certificate:bool,teacher:string,teacherUrl:string,learn:string[],students:int,action:string,progress:?array{done:int,total:int},enrol:string,signIn:string,go:string}|null
     */
    public static function view(int $itemId, int $userId, string $itemUrl): ?array
    {
        $course = Plugin::courses()->find($itemId);
        if ($course === null) {
            return null;
        }
        $product  = Products::many(array($itemId), false)[$itemId] ?? null;
        $lessons  = Plugin::lessons()->many($course->lessonIds());
        $byline   = Byline::real()->of(array($itemId => $course), array($itemId => !empty($product['live'])))[$itemId] ?? null;
        $seat     = $userId > 0 ? Plugin::enrolments()->active($userId, $itemId) : null;
        $action   = '';
        $progress = null;
        if ($seat !== null) {
            $action   = self::GO;
            $summary  = Progress::summary($course, $lessons, $seat->progress);
            $progress = array('done' => $summary['done'], 'total' => $summary['total']);
        } elseif (Syllabus::isFree($product)) {
            $action = $userId > 0 ? self::ENROL : self::SIGN_IN;
        }

        return array(
            'item'        => $itemId,
            'syllabus'    => Syllabus::of($course, $lessons),
            'certificate' => $course->certificate,
            'teacher'     => $byline['name'] ?? $course->teacher,
            'teacherUrl'  => $byline['url'] ?? '',
            'learn'       => $course->learn,
            'students'    => Plugin::enrolments()->shownCounts(array($itemId))[$itemId] ?? 0,
            'action'      => $action,
            'progress'    => $progress,
            'enrol'       => Routes::url(Routes::ENROL),
            'signIn'      => (string) osc_user_login_url($itemUrl),
            'go'          => Routes::url(Routes::COURSE, array('id' => $itemId)),
        );
    }

    /**
     * The public outline of a course on the shop, for a theme to draw: the product's title and the sections of Syllabus::of().
     * Null for a product that is not a course or is off the shop.
     *
     * @return array{title:string,sections:list<array<string,mixed>>}|null
     */
    public static function outline(int $itemId): ?array
    {
        $course  = $itemId > 0 ? Plugin::courses()->find($itemId) : null;
        $product = $course === null ? null : (Products::many(array($itemId), false)[$itemId] ?? null);
        if ($product === null || !$product['live']) {
            return null;
        }

        return array('title' => $product['title'], 'sections' => Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()))['sections']);
    }

    /** @param array<string,mixed> $view */
    public static function html(array $view): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/views/box.php';

        return (string) ob_get_clean();
    }

    /**
     * Link the style and queue the script. In the page body the link is printed, as the head is done.
     */
    public static function assets(bool $inBody): void
    {
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        if ($inBody) {
            static $printed = false;
            if (!$printed) {
                $printed = true;
                echo '<link rel="stylesheet" href="' . osc_esc_html(osc_asset_url_versioned($base . 'lms.css')) . '">';
            }
        } else {
            osc_register_style('lms-front', osc_asset_url_versioned($base . 'lms.css'));
            osc_enqueue_style('lms-front');
        }
        osc_register_script('lms-front', osc_asset_url_versioned($base . 'lms.js'));
        osc_enqueue_script('lms-front');
    }
}
