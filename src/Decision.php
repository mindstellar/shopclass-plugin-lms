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
 * What Access answered for one lesson. Only Access makes one.
 */
final readonly class Decision
{
    /** The lesson, its course or its product is gone, or the product is hidden. */
    public const NOT_FOUND = 'not_found';

    /** A lesson with the Free preview tick: anyone reads it, its files stay closed. */
    public const PREVIEW = 'preview';

    /** A signed-in administrator previews it. */
    public const ADMIN = 'admin';

    public const SIGN_IN = 'sign_in';

    /** No enrolment in this course, or a revoked one. */
    public const NOT_ENROLLED = 'not_enrolled';

    /** Enrolled, but the lesson's drip day has not come; $opensAt says when. */
    public const LOCKED = 'locked';

    public const OPEN = 'open';

    /**
     * @param Lesson|null $lesson  null only for NOT_FOUND
     * @param int|null    $opensAt UTC timestamp the lesson opens at, set for LOCKED
     */
    public function __construct(
        public string $state,
        public ?Lesson $lesson = null,
        public ?Course $course = null,
        public ?int $opensAt = null
    ) {
    }

    /** Whether a page may show the lesson's text and video. */
    public function readable(): bool
    {
        return in_array($this->state, array(self::OPEN, self::PREVIEW, self::ADMIN), true);
    }
}
