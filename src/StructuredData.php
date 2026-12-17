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

use mindstellar\seo\event\ListingTypesCollecting;
use mindstellar\seo\ListingFacts;

/**
 * Tells search engines a listing is a course (Course), through the core listing type registry.
 */
final class StructuredData
{
    public const TYPE = 'course';

    /** @var \WeakMap<ListingFacts,?Course> the course of each page's listing, read once */
    private static ?\WeakMap $courses = null;

    public static function register(ListingTypesCollecting $event): void
    {
        $event->add(
            self::TYPE,
            __('Course', 'lms'),
            static fn (ListingFacts $facts): ?array => self::node($facts, self::course($facts), (string) osc_page_title(), (string) osc_base_url()),
            static fn (ListingFacts $facts): bool => self::claims(self::course($facts))
        );
    }

    /** A published course belongs to this plugin, whatever the category says. */
    public static function claims(?Course $course): bool
    {
        return $course !== null && $course->published();
    }

    private static function course(ListingFacts $facts): ?Course
    {
        self::$courses ??= new \WeakMap();

        return self::$courses[$facts] ??= Plugin::courses()->find($facts->id);
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function node(ListingFacts $f, ?Course $course, string $siteName, string $homeUrl): ?array
    {
        if ($course === null || !$course->published()) {
            return null;
        }
        $price = $f->variants['highMinor'] ?? $f->priceMinor;
        $price = $price !== null && $price > 0 ? $price : 0;
        $offers = null;
        if ($f->currency !== '') {
            $decimals = max(0, min(6, $f->decimals));
            $offers   = [
                '@type'         => 'Offer',
                'url'           => $f->url,
                'price'         => number_format($price / (10 ** $decimals), $decimals, '.', ''),
                'priceCurrency' => $f->currency,
                'category'      => $price > 0 ? 'Paid' : 'Free',
            ];
        }
        $node = [
            '@type'             => 'Course',
            'name'              => $f->title,
            'description'       => $f->description,
            'url'               => $f->url,
            'image'             => array_slice($f->photos, 0, 6),
            'provider'          => array_filter(['@type' => 'Organization', 'name' => $siteName, 'url' => $homeUrl], static fn (string $v): bool => $v !== ''),
            'offers'            => $offers,
            'hasCourseInstance' => ['@type' => 'CourseInstance', 'courseMode' => 'Online'],
        ];

        return array_filter($node, static fn ($value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
