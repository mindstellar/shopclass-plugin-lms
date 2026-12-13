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

/**
 * What a course or lesson change did. The caller picks where to go and how to say it.
 */
final class EditResult
{
    public const SAVED = 'saved';

    public const ADDED = 'added';

    public const REMOVED = 'removed';

    /** The same answer for a course or lesson that is missing and for one the editor may not change. */
    public const NOT_FOUND = 'not_found';

    public const REFUSED = 'refused';

    /** Another save holds the course's lock. */
    public const BUSY = 'busy';

    public const BAD_OUTLINE = 'bad_outline';

    /** The course holds the most sections, or lessons and quizzes, it can. */
    public const FULL = 'full';

    /** The form has errors; they are in $errors. */
    public const INVALID = 'invalid';

    /**
     * @param string[] $errors
     */
    public function __construct(
        public readonly bool $ok,
        public readonly string $code,
        public readonly string $message = '',
        public readonly int $courseId = 0,
        public readonly int $lessonId = 0,
        public readonly array $errors = array()
    ) {
    }

    public static function ok(string $code, string $message, int $courseId, int $lessonId = 0): self
    {
        return new self(true, $code, $message, $courseId, $lessonId);
    }

    /**
     * @param string[] $errors
     */
    public static function fail(string $code, string $message, int $courseId = 0, int $lessonId = 0, array $errors = array()): self
    {
        return new self(false, $code, $message, $courseId, $lessonId, $errors);
    }
}
