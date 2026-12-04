<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Enrolment;
use mindstellar\lms\EnrolmentStore;

/** The enrolment table in memory, with the same unique student and course pair. */
final class MemoryEnrolments implements EnrolmentStore
{
    /** @var array<int,array<string,mixed>> by id */
    public array $rows = array();

    /** How many times byCode() was asked. */
    public int $codeReads = 0;

    private int $next = 1;

    public function find(int $userId, int $itemId): ?Enrolment
    {
        foreach ($this->rows as $row) {
            if ($row['userId'] === $userId && $row['itemId'] === $itemId) {
                return self::make($row);
            }
        }

        return null;
    }

    public function get(int $id): ?Enrolment
    {
        return isset($this->rows[$id]) ? self::make($this->rows[$id]) : null;
    }

    public function byCode(string $code): ?Enrolment
    {
        $this->codeReads++;
        foreach ($this->rows as $row) {
            if ($row['certCode'] === $code) {
                return self::make($row);
            }
        }

        return null;
    }

    /** No second request in memory: the callback runs straight through. */
    public function locked(int $id, \Closure $fn): ?Enrolment
    {
        if (!isset($this->rows[$id])) {
            return null;
        }
        $set = $fn(self::make($this->rows[$id]));
        if ($set !== null) {
            $code            = $this->rows[$id]['certCode'] ?? $set['certCode'] ?? null;
            $this->rows[$id] = array('progress' => $set['progress'], 'done' => $set['done'], 'completedAt' => $set['completedAt'], 'certCode' => $code) + $this->rows[$id];
        }

        return self::make($this->rows[$id]);
    }

    public function lockedStatus(int $id, \Closure $fn): ?Enrolment
    {
        if (!isset($this->rows[$id])) {
            return null;
        }
        $set = $fn(self::make($this->rows[$id]));
        if ($set !== null) {
            $this->setStatus($id, $set['status'], $set['orderId'] ?? null);
        }

        return self::make($this->rows[$id]);
    }

    public function resetForItem(int $itemId): int
    {
        $n = 0;
        foreach ($this->rows as $id => $r) {
            if ($r['itemId'] === $itemId) {
                $this->rows[$id] = array('progress' => array(), 'done' => 0, 'completedAt' => null, 'certCode' => null) + $r;
                $n++;
            }
        }

        return $n;
    }

    public function forUser(int $userId, bool $activeOnly = true, int $limit = 200): array
    {
        $out = array_filter($this->rows, static fn (array $r): bool => $r['userId'] === $userId && (!$activeOnly || $r['status'] === Enrolment::ACTIVE));
        usort($out, static fn (array $a, array $b): int => array($b['enrolledAt'], $b['id']) <=> array($a['enrolledAt'], $a['id']));

        return array_map(array(self::class, 'make'), array_slice($out, 0, $limit > 0 ? $limit : null));
    }

    public function forOrder(int $orderId): array
    {
        return array_values(array_map(array(self::class, 'make'), array_filter($this->rows, static fn (array $r): bool => $r['orderId'] === $orderId)));
    }

    public function countActive(array $itemIds): array
    {
        $out = array();
        foreach ($this->rows as $r) {
            if ($r['status'] === Enrolment::ACTIVE && in_array($r['itemId'], $itemIds, true)) {
                $out[$r['itemId']] = ($out[$r['itemId']] ?? 0) + 1;
            }
        }

        return $out;
    }

    public function insert(int $userId, int $itemId, ?int $orderId, int $now): Enrolment
    {
        $found = $this->find($userId, $itemId);
        if ($found !== null) {
            return $found;
        }
        $id              = $this->next++;
        $this->rows[$id] = array('id' => $id, 'userId' => $userId, 'itemId' => $itemId, 'orderId' => $orderId, 'status' => Enrolment::ACTIVE, 'enrolledAt' => $now, 'progress' => array(), 'done' => 0, 'completedAt' => null, 'certCode' => null);

        return self::make($this->rows[$id]);
    }

    public function setStatus(int $id, string $status, ?int $orderId): void
    {
        if (isset($this->rows[$id])) {
            $this->rows[$id]['status']  = $status;
            $this->rows[$id]['orderId'] = $orderId ?? $this->rows[$id]['orderId'];
        }
    }

    public function deleteForItem(int $itemId): int
    {
        $before     = count($this->rows);
        $this->rows = array_filter($this->rows, static fn (array $r): bool => $r['itemId'] !== $itemId);

        return $before - count($this->rows);
    }

    public function deleteForUser(int $userId): int
    {
        $before     = count($this->rows);
        $this->rows = array_filter($this->rows, static fn (array $r): bool => $r['userId'] !== $userId);

        return $before - count($this->rows);
    }

    /** @param array<string,mixed> $r */
    private static function make(array $r): Enrolment
    {
        return new Enrolment($r['id'], $r['userId'], $r['itemId'], $r['orderId'], $r['status'], $r['enrolledAt'], $r['completedAt'], $r['certCode'], $r['done'], $r['progress']);
    }
}
