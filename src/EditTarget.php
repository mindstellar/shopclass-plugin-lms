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

/** The destination chosen under the course lock for one edit. */
final class EditTarget
{
    public ?array $product = null;

    public function __construct(private Store $store, private Lessons $lessons, private ?DraftStore $draft)
    {
    }

    public function lesson(int $id): ?Lesson
    {
        return $this->draft?->lesson($id) ?? $this->lessons->find($id);
    }

    public function saveLesson(Lesson $lesson): void
    {
        if ($this->draft !== null) {
            $this->draft->saveLesson($lesson);
        } else {
            $this->lessons->save($lesson);
        }
    }

    public function removeLesson(int $id): void
    {
        if ($this->draft !== null) {
            $this->draft->removeLesson($id);
        } else {
            $this->store->delete(Lesson::GROUP, (string) $id);
        }
    }

    public function immediate(Course $course): bool
    {
        return $course->published() && $this->draft === null;
    }

    /** @param \Closure():EditResult $write Update the listing only when no private copy is needed. */
    public function saveProduct(int $itemId, array $in, ?string $photo, \Closure $write): EditResult
    {
        if ($this->draft === null) {
            return $write();
        }
        $this->product = [
            'title' => trim(strip_tags((string) $in['title'])),
            'description' => osc_sanitize_html((string) ($in['description'] ?? '')),
            'category' => (int) $in['category'],
            'price' => trim((string) $in['price']),
            'locale' => osc_current_user_locale(),
        ];
        if (mb_strlen(trim(strip_tags($this->product['description']))) < 3) {
            return self::invalid(['description' => __('Add a course description.', 'lms')], $itemId);
        }
        if ($photo !== null) {
            if (filesize($photo) > 10 * 1024 * 1024) {
                return self::invalid(['photo' => __('Choose a photo under 10 MB.', 'lms')], $itemId);
            }
            $this->product['cover'] = DraftCover::store($itemId, $photo);
            if ($this->product['cover'] === null) {
                return self::invalid(['photo' => __('The photo could not be saved.', 'lms')], $itemId);
            }
        }

        return EditResult::ok(EditResult::SAVED, '', $itemId);
    }

    private static function invalid(array $errors, int $itemId): EditResult
    {
        return EditResult::fail(EditResult::INVALID, (string) reset($errors), $itemId, 0, $errors);
    }
}
