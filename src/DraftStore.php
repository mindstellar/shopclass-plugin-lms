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

use mindstellar\currency\Money;
use mindstellar\database\Db;

/**
 * One private outline and product change per course. Lessons use the live row until the teacher changes them.
 */
final class DraftStore
{
    public const GROUP = 'lms_draft';

    public function __construct(private Store $store)
    {
    }

    public function course(Course $live): Course
    {
        $row = $this->store->get(self::GROUP, self::courseKey($live->itemId));
        $draft = Course::fromArray($live->itemId, $row['course'] ?? null);
        if ($draft === null) {
            return clone $live;
        }
        $draft->state = $live->state;
        $draft->note = $live->note;
        $draft->submittedAt = $live->submittedAt;
        $draft->editedAt = $live->editedAt;

        return $draft;
    }

    private static function courseKey(int $id): string
    {
        return 'c' . $id;
    }

    private static function lessonKey(int $id): string
    {
        return 'l' . $id;
    }

    /** Omit the product when only the course or its lessons changed. */
    public function save(Course $course, ?array $product = null): void
    {
        $id = $course->itemId;
        $old = $this->store->get(self::GROUP, self::courseKey($id))['product'] ?? null;
        if ($product === null) {
            $product = $old;
        } else {
            $product['priceMicros'] = Money::parse($product['price'], Money::decimals());
            unset($product['price']);
        }
        if (isset($old['cover'])) {
            $product['cover'] ??= $old['cover'];
        }
        $this->store->set(self::GROUP, self::courseKey($id), ['course' => $course->toArray(), 'product' => $product]);
        if (isset($old['cover']) && $old['cover'] !== $product['cover']) {
            Db::afterCommit(static fn () => DraftCover::remove($id, $old['cover']));
        }
    }

    public function cover(int $id): string
    {
        return (string) ($this->store->get(self::GROUP, self::courseKey($id))['product']['cover'] ?? '');
    }

    public function product(int $itemId): ?array
    {
        $product = $this->store->get(self::GROUP, self::courseKey($itemId))['product'] ?? null;
        if ($product === null) {
            return null;
        }
        $product['price'] = CourseDetails::priceInput($product['priceMicros'] ?? null, Money::decimals());
        unset($product['priceMicros']);
        if (isset($product['cover'])) {
            $product['photo'] = DraftCover::url($itemId);
        }

        return $product;
    }

    public function lesson(int $id): ?Lesson
    {
        return Lesson::fromArray($id, $this->store->get(self::GROUP, self::lessonKey($id)));
    }

    public function saveLesson(Lesson $lesson): void
    {
        $this->store->set(self::GROUP, self::lessonKey($lesson->id), $lesson->toArray());
    }

    public function removeLesson(int $id): void
    {
        $this->store->delete(self::GROUP, self::lessonKey($id));
    }

    /** @return array<int,Lesson> */
    public function changed(Course $course): array
    {
        $rows = $this->store->getMany(self::GROUP, array_map(self::lessonKey(...), $course->lessonIds()));
        $out = [];
        foreach ($rows as $key => $row) {
            $id = (int) substr($key, 1);
            $lesson = Lesson::fromArray($id, $row);
            if ($lesson !== null && $lesson->course === $course->itemId) {
                $out[$id] = $lesson;
            }
        }

        return $out;
    }

    public function clear(Course $draft): void
    {
        foreach ($this->changed($draft) as $lesson) {
            $this->removeLesson($lesson->id);
        }
        $cover = $this->cover($draft->itemId);
        if ($cover !== '') {
            Db::afterCommit(static fn () => DraftCover::remove($draft->itemId, $cover));
        }
        $this->store->delete(self::GROUP, self::courseKey($draft->itemId));
    }
}
