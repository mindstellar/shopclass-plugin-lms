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
 * The product rows the teacher pages read: who owns each product and whether it is enabled.
 */
interface ItemStore
{
    /**
     * The products that exist among $ids, by id. owner is 0 for none.
     *
     * @param int[] $ids
     *
     * @return array<int,array{owner:int,enabled:bool}>
     */
    public function facts(array $ids): array;

    /**
     * The ids of the user's products, newest first.
     *
     * @return list<int>
     */
    public function idsOf(int $userId): array;

    /**
     * The products the users own, by product id.
     *
     * @param int[] $userIds
     *
     * @return array<int,int> product id => owner id
     */
    public function ownedBy(array $userIds): array;
}
