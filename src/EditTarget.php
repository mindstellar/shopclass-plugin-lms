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
    private ?array $product = null;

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
        return $course->published() && !$this->isDraft();
    }

    public function isDraft(): bool
    {
        return $this->draft !== null;
    }

    public function setProduct(array $product): void
    {
        $this->product = $product;
    }

    public function saveDraft(Course $course): void
    {
        $this->draft?->save($course, $this->product);
    }
}
