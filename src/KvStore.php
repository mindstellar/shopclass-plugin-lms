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

use mindstellar\database\Db;
use mindstellar\database\UtcDatetime;
use mindstellar\model\KeyValue;

/**
 * The store over core's osc_kv_* helpers. Each call is one primary-key statement.
 */
final class KvStore implements Store
{
    public const META = 'lms_meta';

    /** The most keys one getMany() statement asks for. */
    public const CHUNK = 500;

    /** Seconds withLock() waits for a lock. */
    public const LOCK_WAIT = 10;

    public function get(string $group, string $key): mixed
    {
        return osc_kv_get($group, $key);
    }

    /**
     * Core has no read of several keys, so this asks t_key_value itself: one statement per 500 keys.
     * Values and expiry are read as osc_kv_get() reads them.
     */
    public function getMany(string $group, array $keys): array
    {
        $keys = array_values(array_unique(array_map('strval', $keys)));
        foreach ($keys as $key) {
            KeyValue::check($group, $key);
        }
        $out = array();
        $now = time();
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $rows = Db::select(
                'SELECT s_key, s_value, dt_expires FROM ' . DB_TABLE_PREFIX . KeyValue::TABLE
                . ' WHERE s_group = ? AND s_key IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ')',
                array_merge(array($group), $chunk)
            );
            foreach ($rows as $row) {
                $expires = UtcDatetime::parse($row['dt_expires']);
                if ($expires !== null && $expires <= $now) {
                    continue;
                }
                $out[(string) $row['s_key']] = $row['s_value'] === null ? null : json_decode((string) $row['s_value'], true);
            }
        }

        return $out;
    }

    public function set(string $group, string $key, mixed $value): void
    {
        osc_kv_set($group, $key, $value);
    }

    public function delete(string $group, string $key): bool
    {
        return osc_kv_delete($group, $key);
    }

    public function page(string $group, int $limit, ?string $after = null): array
    {
        $out = array();
        foreach (osc_kv_list($group, max(1, min(100, $limit)), null, $after) as $row) {
            $out[] = array('key' => (string) $row['key'], 'value' => $row['value']);
        }

        return $out;
    }

    public function nextId(): int
    {
        return osc_kv_increment(self::META, 'next_id', 1);
    }

    public function deleteGroup(string $group): int
    {
        return osc_kv_delete_group($group);
    }

    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed
    {
        return Db::withNamedLock($name, self::LOCK_WAIT, $fn, static fn (): mixed => $busy());
    }
}
