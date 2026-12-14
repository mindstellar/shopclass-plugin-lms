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
use mindstellar\database\DbException;

/**
 * Enrolments in the plugin's own table.
 */
final class DbEnrolmentStore implements EnrolmentStore
{
    public const TABLE = 't_lms_enrolment';

    /** MySQL's duplicate-key error. */
    public const DUPLICATE = 1062;

    /** The most bytes s_progress (MEDIUMTEXT) holds. */
    public const MAX_PROGRESS = 16777215;

    /**
     * Read active students once, in pages, even when a review removes several lessons.
     *
     * @param list<int> $lessons
     * @return array<int,int>
     */
    public static function finishedCounts(int $itemId, array $lessons): array
    {
        $counts = array_fill_keys($lessons, 0);
        $targets = array_filter(Plugin::lessons()->many($lessons), static fn (Lesson $lesson): bool => $lesson->course === $itemId);
        if (!$targets) {
            return $counts;
        }
        $after = 0;
        do {
            $rows = Db::select(
                'SELECT pk_i_id, s_progress FROM ' . self::table()
                . ' WHERE fk_i_item_id = ? AND s_status = ? AND pk_i_id > ? AND s_progress IS NOT NULL ORDER BY pk_i_id LIMIT 100',
                [$itemId, Enrolment::ACTIVE, $after]
            );
            foreach ($rows as $row) {
                $after = (int) $row['pk_i_id'];
                $progress = json_decode($row['s_progress'], true);
                foreach ($targets as $id => $lesson) {
                    $entry = $progress[$id] ?? [];
                    if (is_array($entry) && Progress::isDone($lesson, $entry)) {
                        $counts[$id]++;
                    }
                }
            }
        } while (count($rows) === 100);

        return $counts;
    }

    public static function table(): string
    {
        return DB_TABLE_PREFIX . self::TABLE;
    }

    /** Uninstall: the table and every row in it. */
    public static function drop(): void
    {
        Db::execute('DROP TABLE IF EXISTS ' . self::table());
    }

    public function find(int $userId, int $itemId): ?Enrolment
    {
        $row = Db::selectOne('SELECT * FROM ' . self::table() . ' WHERE fk_i_user_id = ? AND fk_i_item_id = ?', array($userId, $itemId));

        return $row === null ? null : Enrolment::fromRow($row);
    }

    public function get(int $id): ?Enrolment
    {
        $row = Db::selectOne('SELECT * FROM ' . self::table() . ' WHERE pk_i_id = ?', array($id));

        return $row === null ? null : Enrolment::fromRow($row);
    }

    public function byCode(string $code): ?Enrolment
    {
        $row = Db::selectOne('SELECT * FROM ' . self::table() . ' WHERE s_cert_code = ?', array($code));

        return $row === null ? null : Enrolment::fromRow($row);
    }

    public function locked(int $id, \Closure $fn): ?Enrolment
    {
        return Db::transaction(function () use ($id, $fn): ?Enrolment {
            $row = $this->lockRow($id);
            if ($row === null) {
                return null;
            }
            $set = $fn(Enrolment::fromRow($row));
            if ($set === null) {
                return Enrolment::fromRow($row);
            }
            $progress = $set['progress'] === array() ? null : json_encode($set['progress'], JSON_THROW_ON_ERROR);
            if ($progress !== null && strlen($progress) > self::MAX_PROGRESS) {
                // Stored, it would be cut and read back as no progress at all.
                error_log('LMS: the progress of enrolment ' . $id . ' is too large to store; nothing was written.');

                return null;
            }
            Db::execute(
                'UPDATE ' . self::table() . ' SET s_progress = ?, i_done = ?, dt_completed = ?, s_cert_code = COALESCE(s_cert_code, ?) WHERE pk_i_id = ?',
                array(
                    $progress,
                    max(0, $set['done']),
                    $set['completedAt'] === null ? null : gmdate('Y-m-d H:i:s', $set['completedAt']),
                    $set['certCode'] ?? null,
                    $id,
                )
            );

            return $this->get($id);
        });
    }

    public function lockedStatus(int $id, \Closure $fn): ?Enrolment
    {
        return Db::transaction(function () use ($id, $fn): ?Enrolment {
            $row = $this->lockRow($id);
            if ($row === null) {
                return null;
            }
            $set = $fn(Enrolment::fromRow($row));
            if ($set === null) {
                return Enrolment::fromRow($row);
            }
            $this->setStatus($id, $set['status'], $set['orderId'] ?? null);

            return $this->get($id);
        });
    }

    public function resetForItem(int $itemId): int
    {
        return Db::execute('UPDATE ' . self::table() . ' SET s_progress = NULL, i_done = 0, dt_completed = NULL, s_cert_code = NULL WHERE fk_i_item_id = ?', array($itemId));
    }

    /**
     * The row, read FOR UPDATE inside the caller's transaction, so a second request waits here and reads the first one's write.
     *
     * @return array<string,mixed>|null
     */
    private function lockRow(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM ' . self::table() . ' WHERE pk_i_id = ? FOR UPDATE', array($id));
    }

    public function forUser(int $userId, bool $activeOnly = true, int $limit = 200): array
    {
        $rows = Db::select(
            'SELECT * FROM ' . self::table() . ' WHERE fk_i_user_id = ?' . ($activeOnly ? ' AND s_status = ?' : '')
            . ' ORDER BY dt_enrolled DESC, pk_i_id DESC' . ($limit > 0 ? ' LIMIT ' . min(1000, $limit) : ''),
            $activeOnly ? array($userId, Enrolment::ACTIVE) : array($userId)
        );

        return array_map(static fn (array $row): Enrolment => Enrolment::fromRow($row), $rows);
    }

    public function forOrder(int $orderId): array
    {
        $rows = Db::select('SELECT * FROM ' . self::table() . ' WHERE fk_i_order_id = ?', array($orderId));

        return array_map(static fn (array $row): Enrolment => Enrolment::fromRow($row), $rows);
    }

    public function countActive(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        if ($itemIds === array()) {
            return array();
        }
        $rows = Db::select(
            'SELECT fk_i_item_id AS item, COUNT(*) AS n FROM ' . self::table()
            . ' WHERE fk_i_item_id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ') AND s_status = ? GROUP BY fk_i_item_id',
            array_merge($itemIds, array(Enrolment::ACTIVE))
        );

        return array_map('intval', array_column($rows, 'n', 'item'));
    }

    public function insert(int $userId, int $itemId, ?int $orderId, int $now): Enrolment
    {
        try {
            Db::execute(
                'INSERT INTO ' . self::table() . ' (fk_i_user_id, fk_i_item_id, fk_i_order_id, s_status, dt_enrolled) VALUES (?, ?, ?, ?, ?)',
                array($userId, $itemId, $orderId, Enrolment::ACTIVE, gmdate('Y-m-d H:i:s', $now))
            );
        } catch (DbException $e) {
            // Another request enrolled the same student first: theirs is the seat.
            if ((int) $e->getCode() !== self::DUPLICATE) {
                throw $e;
            }
        }
        $row = $this->find($userId, $itemId);
        if ($row === null) {
            throw new \RuntimeException('The enrolment was not stored.');
        }

        return $row;
    }

    public function setStatus(int $id, string $status, ?int $orderId): void
    {
        if ($orderId === null) {
            Db::execute('UPDATE ' . self::table() . ' SET s_status = ? WHERE pk_i_id = ?', array($status, $id));

            return;
        }
        Db::execute('UPDATE ' . self::table() . ' SET s_status = ?, fk_i_order_id = ? WHERE pk_i_id = ?', array($status, $orderId, $id));
    }

    public function deleteForItem(int $itemId): int
    {
        return Db::execute('DELETE FROM ' . self::table() . ' WHERE fk_i_item_id = ?', array($itemId));
    }

    public function deleteForUser(int $userId): int
    {
        return Db::execute('DELETE FROM ' . self::table() . ' WHERE fk_i_user_id = ?', array($userId));
    }
}
