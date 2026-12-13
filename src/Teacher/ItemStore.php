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

/**
 * The product rows the teacher pages read: who owns a product, whether it is on the shop and when it was last edited.
 */
interface ItemStore
{
    /**
     * The products that exist among $ids, by id. owner is 0 for none; edited is the stored date.
     *
     * @param int[] $ids
     *
     * @return array<int,array{owner:int,enabled:bool,edited:string}>
     */
    public function facts(array $ids): array;

    /**
     * The ids of the user's products, newest first.
     *
     * @return list<int>
     */
    public function idsOf(int $userId): array;
}
