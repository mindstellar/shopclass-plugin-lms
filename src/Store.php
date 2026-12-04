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
 * Where courses, lessons and the id counter live: core's key-value store.
 */
interface Store
{
    /** The stored value, or null when the key is absent. */
    public function get(string $group, string $key): mixed;

    /**
     * The stored values of these keys, by key, in one read. A key that is absent is left out.
     *
     * @param list<string> $keys
     *
     * @return array<string,mixed>
     */
    public function getMany(string $group, array $keys): array;

    public function set(string $group, string $key, mixed $value): void;

    /** Remove a key; false when it was not there. */
    public function delete(string $group, string $key): bool;

    /**
     * One page of a group in key order (keys sort as text). Pass the last key as $after for the next page.
     *
     * @return list<array{key:string,value:mixed}>
     */
    public function page(string $group, int $limit, ?string $after = null): array;

    /** The next id for a lesson, quiz or section. Never repeats. */
    public function nextId(): int;

    /** Remove every key of a group; returns how many. */
    public function deleteGroup(string $group): int;

    /**
     * Run $fn while holding a lock of this name, so two requests take turns. When the lock is not
     * free within a few seconds, $busy answers instead.
     */
    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed;
}
