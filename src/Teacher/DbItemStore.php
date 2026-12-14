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

use mindstellar\database\Db;

/**
 * The product rows in the site's t_item table.
 */
final class DbItemStore implements ItemStore
{
    public function facts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === array()) {
            return array();
        }
        $rows = Db::select(
            'SELECT pk_i_id, fk_i_user_id, b_enabled FROM ' . DB_TABLE_PREFIX . 't_item WHERE pk_i_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        );
        $out = array();
        foreach ($rows as $row) {
            $out[(int) $row['pk_i_id']] = array('owner' => (int) $row['fk_i_user_id'], 'enabled' => (int) $row['b_enabled'] === 1);
        }

        return $out;
    }

    public function idsOf(int $userId): array
    {
        if ($userId < 1) {
            return array();
        }

        return array_map(
            static fn (array $row): int => (int) $row['pk_i_id'],
            Db::select('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_item WHERE fk_i_user_id = ? ORDER BY pk_i_id DESC', array($userId))
        );
    }

    public function ownedBy(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if ($userIds === array()) {
            return array();
        }
        $out = array();
        foreach (Db::select(
            'SELECT pk_i_id, fk_i_user_id FROM ' . DB_TABLE_PREFIX . 't_item WHERE fk_i_user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')',
            $userIds
        ) as $row) {
            $out[(int) $row['pk_i_id']] = (int) $row['fk_i_user_id'];
        }

        return $out;
    }
}
