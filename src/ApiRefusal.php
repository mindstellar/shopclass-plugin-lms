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
 * An API call that was refused: the problem code, the sentence and the extra members of the answer.
 */
final class ApiRefusal extends \RuntimeException
{
    /**
     * @param array<string,mixed> $extra
     */
    public function __construct(public readonly string $problem, string $detail, public readonly array $extra = array())
    {
        parent::__construct($detail);
    }
}
