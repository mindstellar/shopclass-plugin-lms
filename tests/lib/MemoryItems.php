<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Teacher\ItemStore;

/**
 * Product rows in memory. Tests bind $owners and $enabled to their own arrays by reference and read $calls.
 */
final class MemoryItems implements ItemStore
{
    /** @var array<int,?int> product id => owner, null for none */
    public array $owners = array();

    /** @var array<int,bool> product id => on the shop */
    public array $enabled = array();

    /** @var array{facts:int,ids:int} */
    public array $calls = array('facts' => 0, 'ids' => 0);

    public function facts(array $ids): array
    {
        $this->calls['facts']++;
        $out = array();
        foreach ($ids as $id) {
            if (array_key_exists($id, $this->owners)) {
                $out[$id] = array('owner' => (int) $this->owners[$id], 'enabled' => (bool) ($this->enabled[$id] ?? false));
            }
        }

        return $out;
    }

    public function idsOf(int $userId): array
    {
        $this->calls['ids']++;
        $ids = array_keys(array_filter($this->owners, static fn (?int $owner): bool => $owner === $userId));
        rsort($ids);

        return $ids;
    }

    public function ownedBy(array $userIds): array
    {
        return array_map('intval', array_filter($this->owners, static fn (?int $owner): bool => $owner !== null && in_array($owner, $userIds, true)));
    }
}
