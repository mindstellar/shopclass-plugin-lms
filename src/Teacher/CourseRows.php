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

use mindstellar\currency\CurrencyService;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;

/**
 * A teacher's courses as the pages draw them. Products, students and dates are read for the whole page at once,
 * so the number of queries does not grow with the number of courses.
 */
final class CourseRows
{
    /**
     * How a row is shown. It reads the product too, so it is not Course::state: a draft whose product is on the shop
     * shows as on the shop.
     */
    public const ROW_DRAFT    = 'draft';
    public const ROW_ON_SHOP  = 'live';
    public const ROW_OFF_SHOP = 'off';

    /**
     * @param \Closure(int[]):array<int,array<string,mixed>> $products the shop's view of the products, as Products::many()
     * @param \Closure(int[]):array<int,int>                 $students active seats by course id
     * @param \Closure(string):string                        $date     a stored date, ready to print
     * @param \Closure(int,string):string                    $money    an amount in millionths and a currency code, ready to print
     */
    public function __construct(
        private TeacherPolicy $policy,
        private ItemStore $items,
        private \Closure $products,
        private \Closure $students,
        private \Closure $date,
        private \Closure $money
    ) {
    }

    /** The rows that read core and the site's database. */
    public static function real(?TeacherPolicy $policy = null): self
    {
        return new self(
            $policy ?? TeacherPolicy::real(),
            new DbItemStore(),
            static fn (array $ids): array => Products::many($ids),
            static fn (array $ids): array => Plugin::enrolmentStore()->countActive($ids),
            static fn (string $date): string => (string) osc_format_date($date),
            static fn (int $micros, string $code): string => CurrencyService::make()->money($micros, $code)
        );
    }

    /**
     * One page of the user's courses, newest first, and how many they have.
     *
     * @return array{total:int,rows:list<array<string,mixed>>}
     */
    public function page(int $userId, int $limit, int $offset): array
    {
        $all = $this->policy->coursesOf($userId);

        return array('total' => count($all), 'rows' => $this->rows(array_slice($all, max(0, $offset), max(0, $limit), true)));
    }

    /**
     * @param array<int,Course> $courses by product id
     *
     * @return list<array<string,mixed>>
     */
    private function rows(array $courses): array
    {
        if ($courses === array()) {
            return array();
        }
        $ids      = array_keys($courses);
        $products = ($this->products)($ids);
        $students = ($this->students)($ids);
        $facts    = $this->items->facts($ids);
        $out      = array();
        foreach ($courses as $id => $course) {
            $product = $products[$id] ?? null;
            $draft   = $course->state === Course::DRAFT && !($facts[$id]['enabled'] ?? false);
            $off     = !$draft && !($product['live'] ?? false);
            $price   = $product['price'] ?? null;
            $edited  = (string) ($facts[$id]['edited'] ?? '');
            $out[]   = array(
                'id'      => $id,
                'title'   => (string) ($product['title'] ?? sprintf(__('Course %d', 'lms'), $id)),
                'state'   => $draft ? self::ROW_DRAFT : ($off ? self::ROW_OFF_SHOP : self::ROW_ON_SHOP),
                'label'   => $draft ? __('Draft', 'lms') : ($off ? __('Off the shop', 'lms') : __('Live', 'lms')),
                'students' => $students[$id] ?? 0,
                'price'   => $price === null ? __('No price yet', 'lms') : ($price === 0 ? __('Free', 'lms') : ($this->money)($price, (string) ($product['currency'] ?? ''))),
                'priced'  => $price !== null,
                'edited'  => $edited === '' ? '' : ($this->date)($edited),
                'image'   => (string) ($product['image'] ?? ''),
                'editUrl' => $draft ? Routes::url(Routes::COURSE, array('id' => $id)) : '',
                'viewUrl' => !$draft && !$off ? (string) ($product['url'] ?? '') : '',
            );
        }

        return $out;
    }
}
