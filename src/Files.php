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
 * Course files from Digital Goods, opened by enrolment. Digital Goods keeps and serves the bytes;
 * the LMS only answers its access filter and lists download links.
 */
final class Files
{
    public const FILTER = 'digital_goods_access';

    /** Digital Goods' class that carries the filter constant from 2.5.0. */
    private const DG_ACCESS = 'mindstellar\\digitalgoods\\Access';

    private const DG_FILES = 'mindstellar\\digitalgoods\\Files';

    /** Replaces Digital Goods' file lookup in tests: fn(int $itemId): array of rows. */
    public static ?\Closure $finder = null;

    /** Replaces the Digital Goods check in tests. */
    public static ?bool $on = null;

    public static function register(): void
    {
        osc_add_filter(self::FILTER, array(self::class, 'allow'), 10);
    }

    /** Whether Digital Goods is on and asks the LMS about course files. */
    public static function available(): bool
    {
        return self::$on ?? defined(self::DG_ACCESS . '::FILTER');
    }

    /**
     * The files uploaded on a course's product.
     *
     * @return list<array{id:int,name:string,size:int,token:string}>
     */
    public static function ofCourse(int $itemId): array
    {
        if ($itemId < 1 || !self::available()) {
            return array();
        }
        $rows = self::$finder !== null ? (self::$finder)($itemId) : (class_exists(self::DG_FILES) ? (self::DG_FILES)::forItem($itemId) : array());
        $out  = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            if (is_array($row) && (int) ($row['fk_i_item_id'] ?? 0) === $itemId) {
                $out[] = array('id' => (int) $row['pk_i_id'], 'name' => (string) $row['s_name'], 'size' => (int) ($row['i_size'] ?? 0), 'token' => (string) $row['s_token']);
            }
        }

        return $out;
    }

    /**
     * The files ticked on a lesson. Links go to Digital Goods' download route only when the lesson
     * is open for the student; a preview or an admin view gets the names alone.
     *
     * @return list<array{id:int,name:string,size:int,url:string}>
     */
    public static function ofLesson(Lesson $lesson, Decision $decision): array
    {
        if (!$decision->readable() || $decision->lesson?->id !== $lesson->id || $lesson->files === array()) {
            return array();
        }
        $out = array();
        foreach (self::ofCourse($lesson->course) as $file) {
            if (!in_array($file['id'], $lesson->files, true)) {
                continue;
            }
            $out[] = array(
                'id'   => $file['id'],
                'name' => $file['name'],
                'size' => $file['size'],
                'url'  => $decision->state === Decision::OPEN ? (string) osc_route_url('digital-goods-download', array('key' => $file['token'])) : '',
            );
        }

        return $out;
    }

    /** A file size for people: "820 B", "14 KB", "2.5 MB". */
    public static function size(int $bytes): string
    {
        if ($bytes < 1024) {
            return max(0, $bytes) . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024) . ' KB';
        }

        return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.') . ' MB';
    }

    /** The line under a file's name: "XLSX · 14 KB", or the size alone for a name with no usable ending. */
    public static function kind(string $name, int $bytes): string
    {
        $ending = pathinfo($name, PATHINFO_EXTENSION);

        return preg_match('/^[A-Za-z0-9]{1,5}$/', $ending) === 1 ? strtoupper($ending) . ' · ' . self::size($bytes) : self::size($bytes);
    }

    /**
     * The digital_goods_access filter. For a course the LMS answer replaces Digital Goods' rule;
     * any other listing keeps $allowed as it came.
     */
    public static function allow(mixed $allowed, mixed $itemId = 0, mixed $userId = 0, mixed $file = null): mixed
    {
        $itemId = is_numeric($itemId) ? (int) $itemId : 0;
        if ($itemId < 1 || Plugin::courses()->find($itemId) === null) {
            return $allowed;
        }
        $userId = is_numeric($userId) ? (int) $userId : 0;
        if (!is_array($file)) {
            return Access::file($userId, $itemId, null);
        }
        $fileId = self::fileId($itemId, $file);

        return $fileId !== null && Access::file($userId, $itemId, $fileId);
    }

    /**
     * A file row's id. Rows without one are found by their token among the course's files.
     *
     * @param array<mixed> $file
     */
    private static function fileId(int $itemId, array $file): ?int
    {
        if (isset($file['fk_i_item_id']) && (int) $file['fk_i_item_id'] !== $itemId) {
            return null;
        }
        if (isset($file['pk_i_id']) && is_numeric($file['pk_i_id'])) {
            return (int) $file['pk_i_id'];
        }
        $token = is_string($file['s_token'] ?? null) ? $file['s_token'] : '';
        foreach ($token === '' ? array() : self::ofCourse($itemId) as $row) {
            if (hash_equals($row['token'], $token)) {
                return $row['id'];
            }
        }

        return null;
    }
}
