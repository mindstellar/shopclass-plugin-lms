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

use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Progress;
use mindstellar\lms\Teacher\Byline;

/**
 * The student's course cards: the Continue strip a theme prints, and the My courses page with its tabs.
 */
final class ContinueLearning
{
    public const STRIP = 3;

    public const ALL = 'all';

    public const PROGRESS = 'progress';

    public const DONE = 'done';

    public const ENDED = 'ended';

    public static function register(): void
    {
        osc_add_hook('lms_continue_learning', array(self::class, 'strip'));
    }

    /** Prints the newest courses a signed-in student can carry on with; nothing for anyone else or when there is none. */
    public static function strip(): void
    {
        if (!osc_is_web_user_logged_in()) {
            return;
        }
        $cards = self::cards((int) osc_logged_user_id(), self::STRIP);
        if ($cards === array()) {
            return;
        }
        CourseBox::assets(true);
        echo self::html($cards, true);
    }

    /**
     * The strip's cards: active seats that are not completed and have a lesson open to carry on with, newest first.
     *
     * @return list<array<string,mixed>>
     */
    public static function cards(int $userId, int $limit = 0, ?int $now = null): array
    {
        $now ??= time();
        $cards = array();
        foreach (self::seats(Plugin::enrolments()->mine($userId)) as $row) {
            if ($row['state'] !== self::PROGRESS) {
                continue;
            }
            $card = self::card($row, $now, true);
            if (!$card['resumable']) {
                continue;
            }
            $cards[] = $card;
            if ($limit > 0 && count($cards) >= $limit) {
                break;
            }
        }

        return $cards;
    }

    /**
     * My courses: the four tabs with their counts, the cards of the tab asked for and the line a
     * tab with no card prints. An unknown $show is All.
     *
     * @return array{show:string,tabs:list<array{key:string,label:string,count:int,url:string,current:bool}>,cards:list<array<string,mixed>>,empty:string}
     */
    public static function mine(int $userId, string $show = self::ALL, ?int $now = null): array
    {
        $now ??= time();
        $labels = array(
            self::ALL      => __('All', 'lms'),
            self::PROGRESS => __('In progress', 'lms'),
            self::DONE     => __('Completed', 'lms'),
            self::ENDED    => __('Access ended', 'lms'),
        );
        $show   = isset($labels[$show]) ? $show : self::ALL;
        $counts = array_fill_keys(array_keys($labels), 0);
        $cards  = array();
        foreach (self::seats(Plugin::enrolments()->all($userId)) as $row) {
            $counts[self::ALL]++;
            $counts[$row['state']]++;
            if ($show === self::ALL || $show === $row['state']) {
                $cards[] = self::card($row, $now, false);
            }
        }
        $tabs = array();
        foreach ($labels as $key => $label) {
            $tabs[] = array(
                'key'     => $key,
                'label'   => $label,
                'count'   => $counts[$key],
                'url'     => Routes::url(Routes::MINE, $key === self::ALL ? array() : array('show' => $key)),
                'current' => $key === $show,
            );
        }

        $empty = match (true) {
            $cards !== array()        => '',
            $counts[self::ALL] === 0  => __('You are not enrolled in any course yet.', 'lms'),
            $show === self::PROGRESS  => __('You have no course in progress.', 'lms'),
            $show === self::DONE      => __('You have not completed a course yet.', 'lms'),
            default                   => __('You have no course whose access has ended.', 'lms'),
        };

        return array('show' => $show, 'tabs' => $tabs, 'cards' => $cards, 'empty' => $empty);
    }

    /** @param list<array<string,mixed>> $cards */
    public static function html(array $cards, bool $strip = false): string
    {
        ob_start();
        require dirname(__DIR__, 2) . '/views/cards.php';

        return (string) ob_get_clean();
    }

    /**
     * Each seat with its course, product and state, in the order given; the pages and the API list these.
     * A seat whose course or product is gone is left out; a product off the shop stays only for its certificate.
     *
     * @param Enrolment[] $seats
     *
     * @return \Generator<int,array{seat:Enrolment,course:Course,product:array<string,mixed>,live:bool,state:string,byline:?array{name:string,url:string,headline:string,about:string}}>
     */
    public static function seats(array $seats): \Generator
    {
        $products = $seats === array() ? array() : Products::many(array_map(static fn (Enrolment $s): int => $s->itemId, $seats));
        $rows     = array();
        foreach ($seats as $seat) {
            $product = $products[$seat->itemId] ?? null;
            $kept    = $product !== null && ($product['live'] || ($seat->isActive() && $seat->completedAt !== null));
            $course  = $kept ? Plugin::courses()->find($seat->itemId) : null;
            if ($course === null || (!$product['live'] && !Certificates::available($seat, $course))) {
                continue;
            }
            $rows[] = array(
                'seat'    => $seat,
                'course'  => $course,
                'product' => $product,
                'live'    => (bool) $product['live'],
                'state'   => match (true) {
                    !$seat->isActive()           => self::ENDED,
                    $seat->completedAt !== null  => self::DONE,
                    default                      => self::PROGRESS,
                },
            );
        }
        $courses = array();
        $live    = array();
        foreach ($rows as $row) {
            $courses[$row['seat']->itemId] = $row['course'];
            $live[$row['seat']->itemId]    = $row['live'];
        }
        $bylines = Byline::real()->of($courses, $live);
        foreach ($rows as $row) {
            yield $row + array('byline' => $bylines[$row['seat']->itemId] ?? null);
        }
    }

    /**
     * What one card prints. An ended card links only to the product, and a completed course that is
     * off the shop only to its certificate.
     *
     * @param array{seat:Enrolment,course:Course,product:array<string,mixed>,live:bool,state:string,byline:?array{name:string,url:string,headline:string,about:string}} $row
     *
     * @return array<string,mixed>
     */
    private static function card(array $row, int $now, bool $strip): array
    {
        $seat      = $row['seat'];
        $courseUrl = Routes::url(Routes::COURSE, array('id' => $seat->itemId));
        $card      = array(
            'item'      => $seat->itemId,
            'state'     => $row['state'],
            'title'     => (string) $row['product']['title'],
            'image'     => (string) ($row['product']['image'] ?? ''),
            'teacher'   => $strip ? '' : ($row['byline']['name'] ?? $row['course']->teacher),
            'teacherUrl' => $strip ? '' : ($row['byline']['url'] ?? ''),
            'url'       => $courseUrl,
            'done'      => 0,
            'total'     => 0,
            'percent'   => 0,
            'next'      => '',
            'resumable' => false,
            'note'      => '',
            'completed' => '',
            'action'    => '',
            'actionUrl' => $courseUrl,
            'certificateUrl' => '',
        );
        if ($row['state'] === self::ENDED) {
            $card['url']       = (string) ($row['product']['url'] ?? '');
            $card['actionUrl'] = $card['url'];
            $card['action']    = __('View course', 'lms');

            return $card;
        }
        $card['certificateUrl'] = Certificates::urlFor($seat, $row['course']);
        if (!$row['live']) {
            $card['completed'] = PageData::date((int) $seat->completedAt, 'j F Y');
            $card['image']     = '';
            $card['url']       = $card['certificateUrl'];

            return $card;
        }
        $lessons = Plugin::lessons()->many($row['course']->lessonIds());
        $resume  = PageData::resume(PageData::items($row['course'], $seat, false, $now, true, $lessons));
        if ($row['state'] === self::DONE) {
            $card['completed'] = PageData::date((int) $seat->completedAt, 'j F Y');
            $card['action']    = __('Review lessons', 'lms');
            $card['actionUrl'] = $resume['first'] !== '' ? $resume['first'] : $courseUrl;

            return $card;
        }
        $summary           = Progress::summary($row['course'], $lessons, $seat->progress);
        $card['done']      = $summary['done'];
        $card['total']     = $summary['total'];
        $card['percent']   = $summary['percent'];
        $card['next']      = $resume['title'];
        $card['resumable'] = $resume['url'] !== '';
        $card['actionUrl'] = $resume['url'] !== '' ? $resume['url'] : $courseUrl;
        /* translators: %s: a date, like 14 November 2026 */
        $card['note']      = $summary['lastAt'] !== null
            ? sprintf(__('Last studied %s', 'lms'), PageData::date($summary['lastAt'], 'j F Y'))
            : sprintf(__('Enrolled %s', 'lms'), PageData::date($seat->enrolledAt, 'j F Y'));
        $card['action'] = match (true) {
            $summary['done'] > 0 => __('Resume', 'lms'),
            $strip               => __('Start', 'lms'),
            default              => __('Start course', 'lms'),
        };

        return $card;
    }
}
