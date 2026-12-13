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
use mindstellar\database\Db;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Store;

/**
 * A teacher's courses as the pages draw them. Products, students and dates are read for the whole page at once,
 * so the number of queries does not grow with the number of courses.
 */
final class CourseRows
{
    public const DRAFT = 'draft';
    public const LIVE  = 'live';
    public const OFF   = 'off';

    /**
     * @param \Closure(int[]):array<int,array<string,mixed>> $products the shop's view of the products, as Products::many()
     * @param \Closure(int[]):array<int,int>                 $students active seats by course id
     * @param \Closure(int[]):array<int,string>              $edited   the last edit of each product, ready to print
     * @param \Closure(int,string):string                    $money    an amount in millionths and a currency code, ready to print
     */
    public function __construct(
        private TeacherPolicy $policy,
        private Store $store,
        private \Closure $products,
        private \Closure $students,
        private \Closure $edited,
        private \Closure $money
    ) {
    }

    /** The rows that read core and the site's database. */
    public static function real(?TeacherPolicy $policy = null): self
    {
        return new self(
            $policy ?? TeacherPolicy::real(),
            Plugin::store(),
            static fn (array $ids): array => Products::many($ids),
            static fn (array $ids): array => Plugin::enrolmentStore()->countActive($ids),
            static function (array $ids): array {
                $rows = Db::select(
                    'SELECT pk_i_id, COALESCE(dt_mod_date, dt_pub_date) AS edited FROM ' . DB_TABLE_PREFIX . 't_item WHERE pk_i_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                    $ids
                );

                return array_map(static fn (mixed $date): string => (string) osc_format_date((string) $date), array_column($rows, 'edited', 'pk_i_id'));
            },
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
        $all = $this->policy->coursesOf($userId, PHP_INT_MAX, 0);

        return array('total' => count($all), 'rows' => $this->rows(array_slice($all, max(0, $offset), max(0, $limit))));
    }

    /**
     * @param int[] $ids
     *
     * @return list<array<string,mixed>>
     */
    private function rows(array $ids): array
    {
        if ($ids === array()) {
            return array();
        }
        $courses  = $this->store->getMany(Course::GROUP, array_map('strval', $ids));
        $products = ($this->products)($ids);
        $students = ($this->students)($ids);
        $edited   = ($this->edited)($ids);
        $out      = array();
        foreach ($ids as $id) {
            $course = Course::fromArray($id, $courses[(string) $id] ?? null);
            if ($course === null) {
                continue;
            }
            $product = $products[$id] ?? null;
            $draft   = $course->state === Course::DRAFT;
            $off     = !$draft && !($product['live'] ?? false);
            $price   = $product['price'] ?? null;
            $out[]   = array(
                'id'      => $id,
                'title'   => (string) ($product['title'] ?? sprintf(__('Course %d', 'lms'), $id)),
                'state'   => $draft ? self::DRAFT : ($off ? self::OFF : self::LIVE),
                'label'   => $draft ? __('Draft', 'lms') : ($off ? __('Off the shop', 'lms') : __('Live', 'lms')),
                'students' => $students[$id] ?? 0,
                'price'   => $price === null ? __('No price yet', 'lms') : ($price === 0 ? __('Free', 'lms') : ($this->money)($price, (string) ($product['currency'] ?? ''))),
                'priced'  => $price !== null,
                'edited'  => $edited[$id] ?? '',
                'image'   => (string) ($product['image'] ?? ''),
                'editUrl' => $draft ? Routes::url(Routes::COURSE, array('id' => $id)) : '',
                'viewUrl' => !$draft && !$off ? (string) ($product['url'] ?? '') : '',
            );
        }

        return $out;
    }
}
