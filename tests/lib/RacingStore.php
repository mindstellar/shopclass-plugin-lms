<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** A store that runs $before on the way into each lock, as another request would, then takes the lock of the inner store. */
final class RacingStore implements \mindstellar\lms\Store
{
    public ?\Closure $before = null;

    public function __construct(private \mindstellar\lms\Store $inner)
    {
    }

    public function get(string $group, string $key): mixed
    {
        return $this->inner->get($group, $key);
    }

    public function getMany(string $group, array $keys): array
    {
        return $this->inner->getMany($group, $keys);
    }

    public function set(string $group, string $key, mixed $value): void
    {
        $this->inner->set($group, $key, $value);
    }

    public function delete(string $group, string $key): bool
    {
        return $this->inner->delete($group, $key);
    }

    public function page(string $group, int $limit, ?string $after = null): array
    {
        return $this->inner->page($group, $limit, $after);
    }

    public function nextId(): int
    {
        return $this->inner->nextId();
    }

    public function deleteGroup(string $group): int
    {
        return $this->inner->deleteGroup($group);
    }

    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed
    {
        if ($this->before !== null) {
            ($this->before)();
        }

        return $this->inner->withLock($name, $fn, $busy);
    }
}
