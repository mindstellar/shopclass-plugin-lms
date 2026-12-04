<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Core's key-value store in memory, with the same JSON round trip and key-order paging. */
final class MemoryStore implements \mindstellar\lms\Store
{
    /** @var array<string,array<string,string>> */
    public array $rows = array();

    public int $counter = 0;

    /** @var list<string> names withLock() was asked for, in order */
    public array $locks = array();

    /** @var array{get:int,getMany:int} how many reads of each kind were made */
    public array $reads = array('get' => 0, 'getMany' => 0);

    public function get(string $group, string $key): mixed
    {
        $this->reads['get']++;

        return isset($this->rows[$group][$key]) ? json_decode($this->rows[$group][$key], true) : null;
    }

    public function getMany(string $group, array $keys): array
    {
        $this->reads['getMany']++;
        $out = array();
        foreach ($keys as $key) {
            if (isset($this->rows[$group][$key])) {
                $out[(string) $key] = json_decode($this->rows[$group][$key], true);
            }
        }

        return $out;
    }

    public function set(string $group, string $key, mixed $value): void
    {
        $this->rows[$group][$key] = json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** Store raw text, to stand in for a row someone damaged. */
    public function setRaw(string $group, string $key, string $json): void
    {
        $this->rows[$group][$key] = $json;
    }

    public function delete(string $group, string $key): bool
    {
        $had = isset($this->rows[$group][$key]);
        unset($this->rows[$group][$key]);

        return $had;
    }

    public function page(string $group, int $limit, ?string $after = null): array
    {
        $keys = array_map('strval', array_keys($this->rows[$group] ?? array()));
        sort($keys, SORT_STRING);
        $out = array();
        foreach ($keys as $key) {
            if ($after !== null && strcmp($key, $after) <= 0) {
                continue;
            }
            $out[] = array('key' => $key, 'value' => $this->get($group, $key));
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    public function nextId(): int
    {
        return ++$this->counter;
    }

    /** One request at a time in memory: $fn runs straight through. */
    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed
    {
        $this->locks[] = $name;

        return $fn();
    }

    public function deleteGroup(string $group): int
    {
        $n = count($this->rows[$group] ?? array());
        unset($this->rows[$group]);

        return $n;
    }
}
