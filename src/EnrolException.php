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
 * An enrolment that was refused, with the reason in a word a page can act on.
 */
final class EnrolException extends \RuntimeException
{
    public const NOT_COURSE  = 'not_course';
    public const NOT_FREE    = 'not_free';
    public const PRICED      = 'priced';
    public const UNAVAILABLE = 'unavailable';
    public const SIGN_IN     = 'sign_in';

    public function __construct(private string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /** The plain sentence a visitor sees for this refusal. */
    public function text(): string
    {
        return match ($this->reason) {
            self::SIGN_IN     => __('Sign in to enrol in this course.', 'lms'),
            self::PRICED      => __('This course has a price. Buy it to enrol.', 'lms'),
            self::NOT_FREE    => __('This course is not free. Buy it to enrol.', 'lms'),
            self::NOT_COURSE  => __('This product is not a course.', 'lms'),
            default           => __('This course is not open for enrolment.', 'lms'),
        };
    }
}
