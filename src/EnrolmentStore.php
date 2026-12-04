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
 * Where enrolments live: one row per student and course.
 */
interface EnrolmentStore
{
    public function find(int $userId, int $itemId): ?Enrolment;

    public function get(int $id): ?Enrolment;

    /** The row that holds this certificate code. */
    public function byCode(string $code): ?Enrolment;

    /** @return Enrolment[] newest first; a $limit of 0 reads every row */
    public function forUser(int $userId, bool $activeOnly = true, int $limit = 200): array;

    /** @return Enrolment[] */
    public function forOrder(int $orderId): array;

    /**
     * How many students have access to each course now, in one read.
     *
     * @param int[] $itemIds
     *
     * @return array<int,int> course id => count; a course with no student is left out
     */
    public function countActive(array $itemIds): array;

    /** A new row; when the student already has one for this course, that row comes back unchanged. */
    public function insert(int $userId, int $itemId, ?int $orderId, int $now): Enrolment;

    /** A null order id keeps the stored one. */
    public function setStatus(int $id, string $status, ?int $orderId): void;

    /**
     * Change one row's progress with the row locked, so two requests take turns. $fn gets the row
     * as it is under the lock and answers the new values, or null to leave it. A certCode is stored
     * only when the row has none.
     *
     * @param \Closure $fn fn(Enrolment): ?array{progress:array<int|string,mixed>,done:int,completedAt:?int,certCode?:string}
     *
     * @return Enrolment|null the row as stored after; null when it is gone
     */
    public function locked(int $id, \Closure $fn): ?Enrolment;

    /**
     * Change one row's status and order with the row locked. $fn gets the row as it is under the
     * lock and answers the new status and order (a null order keeps the stored one), or null to leave it.
     *
     * @param \Closure $fn fn(Enrolment): ?array{status:string,orderId:?int}
     *
     * @return Enrolment|null the row as stored after; null when it is gone
     */
    public function lockedStatus(int $id, \Closure $fn): ?Enrolment;

    /**
     * Clear the progress, done count, completion date and certificate code of every seat in a course.
     * Access stays as it is.
     *
     * @return int rows changed
     */
    public function resetForItem(int $itemId): int;

    /** @return int rows removed */
    public function deleteForItem(int $itemId): int;

    /** @return int rows removed */
    public function deleteForUser(int $userId): int;
}
