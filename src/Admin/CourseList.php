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

use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Teacher\DbItemStore;
use mindstellar\user\UserStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Text;
use mindstellar\listing\ListingQuery;
use mindstellar\listing\ListingStore;

/**
 * What the Courses screen shows: the product behind each course, the tabs, the find box (title or teacher) and the pages.
 */
final class CourseList
{
    public const PER_PAGE = 20;

    public const TABS = array('all', 'waiting', 'published', 'hidden', 'free');

    /** The most products the Add a course list shows. */
    public const PICK = 100;

    /** The most courses one screen reads. */
    private const SCAN = 2000;

    /** @var \Closure|null replaces the product lookup in tests: fn(int[] $ids): array */
    public static ?\Closure $facts = null;

    /**
     * What the shop says about each product that exists. A site that is not a shop has none.
     *
     * @param int[] $ids
     *
     * @return array<int,array{title:string,price:?int,currency:string,live:bool}>
     */
    public static function facts(array $ids): array
    {
        return self::$facts !== null ? (self::$facts)($ids) : Products::many($ids, false);
    }

    /** @return array{title:string,price:?int,currency:string,live:bool}|null null for a product that is not there */
    public static function product(int $id): ?array
    {
        return $id < 1 ? null : (self::facts(array($id))[$id] ?? null);
    }

    /**
     * The first photo of each product that has one, as a thumbnail address, for the rows of one page.
     *
     * @param int[] $ids
     *
     * @return array<int,string>
     */
    public static function images(array $ids): array
    {
        return array_filter(array_map(static fn (array $fact): string => (string) ($fact['image'] ?? ''), Products::many($ids)), static fn (string $url): bool => $url !== '');
    }

    /**
     * The plugin's admin style, and for the builder its script. The head is drawn before the screen runs,
     * so the style is linked here; scripts print in the footer and can still be queued.
     */
    public static function assets(bool $builder): void
    {
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php');
        echo '<link rel="stylesheet" href="' . osc_esc_html(osc_asset_url_versioned($base . 'assets/admin.css')) . '">';
        if ($builder) {
            osc_enqueue_script('sortablejs');
            osc_register_script('lms-outline', osc_asset_url_versioned($base . 'assets/outline.js'), array('admin-ui-osc', 'sortablejs'));
            osc_enqueue_script('lms-outline');
        }
    }

    /** Every course, read a page at a time. */
    public static function all(Courses $courses): array
    {
        $out   = array();
        $after = null;
        do {
            $page  = $courses->page(100, $after);
            $out   = array_merge($out, $page['items']);
            $after = $page['next'];
        } while ($after !== null && count($out) < self::SCAN);

        return $out;
    }

    /** Include older submissions even when the catalogue exceeds the scan limit. */
    public static function catalogue(): array
    {
        $courses = self::all(Plugin::courses());
        if (count($courses) < self::SCAN) {
            return $courses;
        }
        return array_merge($courses, self::waiting(array_column($courses, 'itemId')));
    }

    /** Read only submitted courses, skipping any already listed on the other tabs. */
    public static function waiting(array $seen = []): array
    {
        $store = Plugin::store();
        $after = null;
        $keys = [];
        do {
            $page = $store->page(CourseReview::GROUP, 100, $after);
            foreach ($page as $row) {
                $keys[] = $row['key'];
            }
            $after = $page[99]['key'] ?? null;
        } while ($after !== null);

        $courses = [];
        foreach ($store->getMany(Course::GROUP, array_values(array_diff($keys, $seen))) as $id => $value) {
            $course = Course::fromArray((int) $id, $value);
            if ($course?->state === Course::WAITING) {
                $courses[] = $course;
            }
        }

        return $courses;
    }

    /** Read teacher account names in batches. Admin courses keep their free-text byline. */
    public static function withTeachers(array $courses): array
    {
        $facts = self::facts(array_column($courses, 'itemId'));
        $owned = array_filter($courses, static fn (Course $c): bool => $c->state !== '');
        $items = (new DbItemStore())->facts(array_column($owned, 'itemId'));
        $names = UserStore::displayNames(array_column($items, 'owner'));
        foreach ($items as $id => $item) {
            if (isset($facts[$id], $names[$item['owner']])) {
                $facts[$id]['owner'] = $item['owner'];
                $facts[$id]['teacher'] = $names[$item['owner']];
            }
        }

        return $facts;
    }

    /**
     * Waiting submissions come first by time sent. The other tabs show the newest product first.
     *
     * @param Course[]                                                   $courses
     * @param array<int,array{title:string,price:?int,currency:string,live:bool}> $facts by product id
     *
     * @return array{rows:array<int,array{course:Course,fact:?array}>,counts:array<string,int>,total:int,page:int,pages:int}
     */
    public static function view(array $courses, array $facts, string $tab, string $find, int $page, int $per = self::PER_PAGE): array
    {
        $tab  = in_array($tab, self::TABS, true) ? $tab : 'all';
        $find = trim($find);
        usort($courses, static fn (Course $a, Course $b): int => $tab === 'waiting'
            ? $a->submittedAt <=> $b->submittedAt ?: $a->itemId <=> $b->itemId
            : $b->itemId <=> $a->itemId);

        $counts = array('all' => 0, 'waiting' => 0, 'published' => 0, 'hidden' => 0, 'free' => 0);
        $kept   = array();
        foreach ($courses as $course) {
            $fact = $facts[$course->itemId] ?? null;
            if ($find !== '' && mb_stripos($fact['title'] ?? '', $find) === false && mb_stripos(Text::typed($fact['teacher'] ?? $course->teacher), $find) === false) {
                continue;
            }
            $live = $fact !== null && $fact['live'];
            $counts['all']++;
            $waiting = $course->state === Course::WAITING;
            $counts['waiting'] += $waiting ? 1 : 0;
            $counts[$live ? 'published' : 'hidden']++;
            $free = ($fact['price'] ?? null) === 0;
            $counts['free'] += $free ? 1 : 0;
            $in = match ($tab) {
                'waiting' => $waiting,
                'published' => $live,
                'hidden'    => !$live,
                'free'      => $free,
                default     => true,
            };
            if ($in) {
                $kept[] = array('course' => $course, 'fact' => $fact);
            }
        }
        $per   = max(1, $per);
        $total = count($kept);
        $pages = max(1, (int) ceil($total / $per));
        $page  = min(max(1, $page), $pages);

        return array('rows' => array_slice($kept, ($page - 1) * $per, $per), 'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => $pages);
    }

    /** "3 lessons · 1 quiz": the quiz part only when there is one. */
    public static function contentText(int $lessons, int $quizzes): string
    {
        $out = sprintf(_n('%d lesson', '%d lessons', $lessons, 'lms'), $lessons);

        return $quizzes > 0 ? $out . ' · ' . sprintf(_n('%d quiz', '%d quizzes', $quizzes, 'lms'), $quizzes) : $out;
    }

    /**
     * The tally texts of 0 to $max lessons and quizzes, as JSON for the builder script, so each count keeps its own plural form.
     */
    public static function countTexts(int $max): string
    {
        $out = array('lesson' => array(), 'quiz' => array());
        for ($n = 0; $n <= max(0, $max); $n++) {
            $out['lesson'][] = sprintf(_n('%d lesson', '%d lessons', $n, 'lms'), $n);
            $out['quiz'][]   = sprintf(_n('%d quiz', '%d quizzes', $n, 'lms'), $n);
        }

        return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_APOS);
    }

    /** Video length to the nearest minute: "12 min" or "1 h 05 min". */
    public static function durationText(int $seconds): string
    {
        $m = (int) round($seconds / 60);

        return $m >= 60 ? sprintf(__('%1$d h %2$02d min', 'lms'), intdiv($m, 60), $m % 60) : sprintf(__('%d min', 'lms'), $m);
    }

    /**
     * Products that are not courses yet, newest first, for the Add course list.
     *
     * @return array<int,string> product id => title
     */
    public static function candidates(string $find, int $limit = self::PICK): array
    {
        if (!osc_is_shop_mode()) {
            return array();
        }
        $courses = Plugin::courses();
        $ids     = array();
        $before  = null;
        for ($round = 0; $round < 10 && count($ids) < $limit; $round++) {
            $rows = (new ListingQuery())->newest(array(), array(), array(), trim($find), $before, 100);
            foreach ($rows as $row) {
                $id = (int) $row['pk_i_id'];
                if (empty($row['b_spam']) && $courses->find($id) === null) {
                    $ids[] = $id;
                }
            }
            if (count($rows) < 100) {
                break;
            }
            $before = (int) $rows[count($rows) - 1]['pk_i_id'];
        }
        $ids    = array_slice($ids, 0, $limit);
        $titles = ListingStore::titles($ids);
        $out    = array();
        foreach ($ids as $id) {
            $out[$id] = $titles[$id] ?? sprintf(__('Product %d', 'lms'), $id);
        }

        return $out;
    }
}
