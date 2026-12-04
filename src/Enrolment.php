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
 * One student's seat in one course. Times are UTC timestamps.
 */
final readonly class Enrolment
{
    public const ACTIVE = 'active';

    public const REVOKED = 'revoked';

    /**
     * @param array<int|string,mixed> $progress per lesson, filled in from 0.3.0
     */
    public function __construct(
        public int $id,
        public int $userId,
        public int $itemId,
        public ?int $orderId,
        public string $status,
        public int $enrolledAt,
        public ?int $completedAt = null,
        public ?string $certCode = null,
        public int $done = 0,
        public array $progress = array()
    ) {
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** @param array<string,mixed> $row a t_lms_enrolment row */
    public static function fromRow(array $row): self
    {
        $progress = is_string($row['s_progress'] ?? null) ? json_decode($row['s_progress'], true) : null;

        return new self(
            (int) $row['pk_i_id'],
            (int) $row['fk_i_user_id'],
            (int) $row['fk_i_item_id'],
            isset($row['fk_i_order_id']) ? (int) $row['fk_i_order_id'] : null,
            (string) $row['s_status'],
            self::time((string) $row['dt_enrolled']),
            isset($row['dt_completed']) ? self::time((string) $row['dt_completed']) : null,
            isset($row['s_cert_code']) ? (string) $row['s_cert_code'] : null,
            (int) ($row['i_done'] ?? 0),
            is_array($progress) ? $progress : array()
        );
    }

    /** A stored UTC date as a timestamp. */
    private static function time(string $date): int
    {
        return (int) (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp();
    }
}
