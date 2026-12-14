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
 * Who changes a course: an admin, whose screen already checked the admin's rights, or a teacher by user id.
 */
final class Editor
{
    private function __construct(private bool $admin, private int $userId, public readonly bool $privateCopy = false)
    {
    }

    /** Only for a caller that checked Admin\Screens::allowed(). */
    public static function admin(): self
    {
        return new self(true, 0);
    }

    /** The signed-in user; the services check the role and the owner, so a user id of 0 may do nothing. */
    public static function teacher(int $userId, bool $privateCopy = false): self
    {
        return new self(false, max(0, $userId), $privateCopy);
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    /** 0 for an admin. */
    public function userId(): int
    {
        return $this->userId;
    }
}
