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

namespace mindstellar\lms;

use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Teacher\Byline;

/**
 * The ext.lms.course listing field: what a client may know about a course without being enrolled.
 * The ext/lms routes are in ApiRoutes.
 */
final class Api
{
    public const FIELD = 'course';

    /** @var array<int,array<string,mixed>|null> product id => the public facts, or null for a product that is not a course */
    private static array $facts = array();

    /** @var array<int,array<string,mixed>> product id => the product row */
    private static array $products = array();

    public static function register(): void
    {
        if (!function_exists('osc_api_register_field')) {
            return;
        }
        osc_api_register_field('listing', Plugin::PAGE, self::FIELD, self::schema(), array('public'));
        osc_add_hook('api_listings_prefetch', array(self::class, 'prefetch'));
        osc_add_filter('api_listing', array(self::class, 'listing'));
        ApiRoutes::register();
    }

    /** @return array<string,mixed> */
    public static function schema(): array
    {
        return array(
            'type'                 => 'object',
            'description'          => 'Whether the product is a course, and its public facts. No titles or content. A product that is not a course has only is_course.',
            'required'             => array('is_course'),
            'properties'           => array(
                'is_course'   => array('type' => 'boolean'),
                'lessons'     => array('type' => 'integer'),
                'quizzes'     => array('type' => 'integer'),
                'seconds'     => array('type' => 'integer', 'description' => 'Video and reading time in seconds.'),
                'free'        => array('type' => 'boolean', 'description' => 'The product price is 0, for every option: a signed-in user enrols without the cart.'),
                'certificate' => array('type' => 'boolean', 'description' => 'Students who complete the course get a certificate.'),
                'teacher'     => array('type' => 'string', 'description' => 'The teacher\'s name, plain text; only when set. For a teacher with a page it is the account name.'),
                'teacher_url' => array('type' => 'string', 'format' => 'uri', 'description' => 'The teacher\'s public page; only when the course was made by a teacher who has one.'),
                'teacher_headline' => array('type' => 'string', 'description' => 'The teacher\'s one-line headline, plain text; only when set.'),
                'teacher_about' => array('type' => 'string', 'description' => 'The start of the teacher\'s About text, plain text, at most 300 characters; only when set.'),
                'learn'       => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'What a student will learn, one plain-text point each; only when set.'),
                'students'    => array('type' => 'integer', 'description' => 'Students with access now; only when the shop shows the count and it is 1 or more.'),
                'files'       => array('type' => 'integer', 'description' => 'Files students can download; only when there is one or more.'),
                'preview_url' => array('type' => 'string', 'format' => 'uri', 'description' => 'The first lesson anyone may read; only when the course has one.'),
                'enrolled'    => array('type' => 'boolean', 'description' => 'Signed-in caller only.'),
                'url'         => array('type' => 'string', 'format' => 'uri', 'description' => 'Where Continue leads: the next open lesson that is not done, else the course page. Only when enrolled.'),
                'done'        => array('type' => 'integer', 'description' => 'Lessons and quizzes the caller has done; only when enrolled.'),
                'total'       => array('type' => 'integer', 'description' => 'Lessons and quizzes in the course; only when enrolled.'),
                'completed'   => array('type' => 'boolean', 'description' => 'The caller has completed the course; only when enrolled.'),
                'enrol_url'   => array('type' => 'string', 'format' => 'uri', 'description' => 'POST target to enrol; only when free and not enrolled.'),
                'certificate_url' => array('type' => 'string', 'format' => 'uri', 'description' => 'The caller\'s certificate page; only when enrolled, completed and the course gives certificates.'),
            ),
            'additionalProperties' => false,
        );
    }

    /** The api_listings_prefetch hook: load the courses and prices of a page of listings, once. */
    public static function prefetch(mixed $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : array()), static fn (int $id): bool => $id > 0));
        self::load($ids);
    }

    /** @param int[] $ids */
    private static function load(array $ids): void
    {
        $ids = array_values(array_filter($ids, static fn (int $id): bool => !array_key_exists($id, self::$facts)));
        if ($ids === array()) {
            return;
        }
        $courses = array();
        foreach ($ids as $id) {
            $courses[$id] = Plugin::courses()->find($id);
        }
        $found    = array_keys(array_filter($courses));
        $rows     = $found === array() ? array() : Products::many($found, false);
        $students = Plugin::enrolments()->shownCounts($found);
        $live     = array();
        foreach ($found as $id) {
            $live[$id] = !empty($rows[$id]['live']);
        }
        $bylines  = Byline::real()->of(array_filter($courses), $live);
        foreach ($ids as $id) {
            $course = $courses[$id];
            if ($course === null) {
                self::$facts[$id] = null;
                continue;
            }
            self::$products[$id] = $rows[$id] ?? array();
            $syllabus            = Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()));
            $totals              = $syllabus['totals'];
            // A preview lesson opens only while the product is on the shop.
            $preview             = empty(self::$products[$id]['live']) ? 0 : Syllabus::previewId($syllabus);
            self::$facts[$id]    = array(
                'is_course'   => true,
                'lessons'     => $totals['lessons'],
                'quizzes'     => $totals['quizzes'],
                'seconds'     => $totals['seconds'],
                'free'        => Syllabus::isFree(self::$products[$id] ?: null),
                'certificate' => $course->certificate,
            ) + array_filter(array(
                'teacher'     => isset($bylines[$id]) ? Text::typed($bylines[$id]['name']) : Text::typed($course->teacher),
                'teacher_url' => $bylines[$id]['url'] ?? '',
                'teacher_headline' => Text::typed($bylines[$id]['headline'] ?? ''),
                'teacher_about'    => mb_substr(Text::typed($bylines[$id]['about'] ?? ''), 0, 300, 'UTF-8'),
                'learn'       => array_map(array(Text::class, 'typed'), $course->learn),
                'students'    => $students[$id] ?? 0,
                'files'       => $totals['files'],
                'preview_url' => $preview > 0 ? Routes::url(Routes::LESSON, array('id' => $preview)) : '',
            ), static fn (mixed $fact): bool => $fact !== '' && $fact !== array() && $fact !== 0);
        }
    }

    /**
     * The field for one product. The enrolment is read only for a signed-in caller.
     *
     * @return array<string,mixed>
     */
    public static function value(int $itemId, int $userId): array
    {
        self::load(array($itemId));
        $facts = self::$facts[$itemId] ?? null;
        if ($facts === null) {
            return array('is_course' => false);
        }
        if ($userId < 1) {
            return $facts;
        }
        $seat              = Plugin::enrolments()->active($userId, $itemId);
        $facts['enrolled'] = $seat !== null;
        if ($seat !== null) {
            return $facts + self::progress($seat);
        }
        if ($facts['free']) {
            $facts['enrol_url'] = Routes::url(Routes::ENROL);
        }

        return $facts;
    }

    /**
     * An enrolled caller's progress and where Continue leads.
     *
     * @return array{url:string,done:int,total:int,completed:bool,certificate_url?:string}
     */
    private static function progress(Enrolment $seat): array
    {
        $page    = Routes::url(Routes::COURSE, array('id' => $seat->itemId));
        $course  = Plugin::courses()->find($seat->itemId);
        $lessons = $course === null ? array() : Plugin::lessons()->many($course->lessonIds());
        $summary = Progress::summary($course ?? new Course($seat->itemId), $lessons, $seat->progress);
        $next    = $course === null ? '' : PageData::resume(PageData::items($course, $seat, false, time(), true, $lessons))['url'];

        return array(
            'url'       => $next !== '' ? $next : $page,
            'done'      => $summary['done'],
            'total'     => $summary['total'],
            'completed' => $seat->completedAt !== null,
        ) + array_filter(array('certificate_url' => Certificates::urlFor($seat, $course)));
    }

    /** The api_listing filter; $context is a ViewContext. */
    public static function listing(mixed $data, mixed $context = null): mixed
    {
        if (!is_array($data) || !isset($data['id'])) {
            return $data;
        }
        $fields = is_object($context) && method_exists($context, 'fields') ? $context->fields() : null;
        if ($fields !== null && !$fields->wants('ext')) {
            return $data;
        }
        $data['ext'][Plugin::PAGE][self::FIELD] = self::value((int) $data['id'], self::viewerId($context));

        return $data;
    }

    /** Forget what was loaded; tests call this between cases. */
    public static function reset(): void
    {
        self::$facts    = array();
        self::$products = array();
    }

    private static function viewerId(mixed $context): int
    {
        if (!is_object($context) || !method_exists($context, 'viewer')) {
            return 0;
        }
        $viewer = $context->viewer();

        return $viewer->isUser() ? (int) $viewer->userId() : 0;
    }
}
