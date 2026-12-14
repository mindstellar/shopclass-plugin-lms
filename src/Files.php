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

    /** Digital Goods' upload service from 2.6.0. */
    private const DG_UPLOADS = 'mindstellar\\digitalgoods\\Uploads';

    private const DG_PLUGIN = 'mindstellar\\digitalgoods\\Plugin';

    private const DG_STORAGE = 'mindstellar\\digitalgoods\\Storage';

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

    /** Whether a teacher can upload: Digital Goods 2.6.0 or later is on. */
    public static function canUpload(): bool
    {
        return self::available() && method_exists(self::DG_UPLOADS, 'attach');
    }

    /**
     * The files uploaded on a course's product. Files a teacher added to a draft are left out unless $pending.
     *
     * @return list<array{id:int,name:string,size:int,token:string}>
     */
    public static function ofCourse(int $itemId, bool $pending = false): array
    {
        if ($itemId < 1 || !self::available()) {
            return array();
        }
        $rows = self::$finder !== null ? (self::$finder)($itemId) : (class_exists(self::DG_FILES) ? (self::DG_FILES)::forItem($itemId) : array());
        $skip = $pending ? array() : self::pending($itemId);
        $out  = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            if (is_array($row) && (int) ($row['fk_i_item_id'] ?? 0) === $itemId && !in_array((int) $row['pk_i_id'], $skip, true)) {
                $out[] = array('id' => (int) $row['pk_i_id'], 'name' => (string) $row['s_name'], 'size' => (int) ($row['i_size'] ?? 0), 'token' => (string) $row['s_token']);
            }
        }

        return $out;
    }

    /**
     * Ids of files a teacher uploaded to a draft that waits for review.
     *
     * @return list<int>
     */
    public static function pending(int $itemId): array
    {
        return (new DraftStore(Plugin::store()))->files($itemId)['added'];
    }

    /**
     * What Digital Goods accepts: file endings, bytes per file and files per course.
     *
     * @return array{types:list<string>,bytes:int,count:int}
     */
    public static function limits(): array
    {
        if (!self::canUpload()) {
            return array('types' => array(), 'bytes' => 0, 'count' => 0);
        }

        return array(
            'types' => array_values(array_map('strval', (self::DG_UPLOADS)::allowedExtensions())),
            'bytes' => (int) (self::DG_PLUGIN)::maxSizeBytes(),
            'count' => (int) (self::DG_PLUGIN)::maxFiles(),
        );
    }

    /** The limits as one line: "PDF, MP3 · up to 50 MB each · 10 files per course". */
    public static function limitsLine(): string
    {
        $limits = self::limits();
        if ($limits['types'] === array()) {
            return '';
        }

        return sprintf(
            _n('%1$s · up to %2$s each · %3$d file per course', '%1$s · up to %2$s each · %3$d files per course', $limits['count'], 'lms'),
            strtoupper(implode(', ', $limits['types'])),
            self::size($limits['bytes']),
            $limits['count']
        );
    }

    /**
     * Store uploaded files on a course's product, one by one, so each refusal names its file.
     * The caller has checked who may; Digital Goods checks the bytes, the billing and the count.
     *
     * @param array<string,mixed> $files a $_FILES entry of a multiple input
     *
     * @return array{added:list<int>,keys:list<string>,problems:list<string>} keys name the stored bytes, for undoing a failed save
     */
    public static function upload(int $itemId, array $files): array
    {
        $out = array('added' => array(), 'keys' => array(), 'problems' => array());
        if ($itemId < 1 || !self::canUpload() || !is_array($files['error'] ?? null)) {
            return $out;
        }
        $limits = self::limits();
        foreach ($files['error'] as $i => $error) {
            $error = (int) $error;
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $raw  = is_string($files['name'][$i] ?? null) ? $files['name'][$i] : '';
            $name = (string) (self::DG_UPLOADS)::safeLabel($raw);
            $size = (int) ($files['size'][$i] ?? 0);
            $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) || ($error === UPLOAD_ERR_OK && $size > $limits['bytes'])) {
                $out['problems'][] = $size > 0
                    ? sprintf(__('%1$s is %2$s. The limit is %3$s.', 'lms'), $name, self::size($size), self::size($limits['bytes']))
                    : sprintf(__('%1$s is too big. The limit is %2$s.', 'lms'), $name, self::size($limits['bytes']));
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                $out['problems'][] = sprintf(__('%s did not upload. Try again.', 'lms'), $name);
                continue;
            }
            if (!in_array($ext, $limits['types'], true)) {
                $out['problems'][] = sprintf(__('%s: this file type is not allowed.', 'lms'), $name);
                continue;
            }
            $one    = array('name' => array($raw), 'type' => array(''), 'tmp_name' => array((string) ($files['tmp_name'][$i] ?? '')), 'error' => array($error), 'size' => array($size));
            $result = (self::DG_UPLOADS)::attach($itemId, $one);
            foreach ($result['added'] as $id) {
                $out['added'][] = (int) $id;
            }
            foreach ($result['problems'] as $problem) {
                $out['problems'][] = sprintf(__('%1$s: %2$s', 'lms'), $name, $problem);
            }
        }
        foreach ($out['added'] === array() ? array() : (self::DG_FILES)::forItem($itemId) as $row) {
            if (in_array((int) $row['pk_i_id'], $out['added'], true)) {
                $out['keys'][] = (string) $row['s_key'];
            }
        }

        return $out;
    }

    /**
     * Delete stored bytes whose rows a rolled-back save took with it.
     *
     * @param list<string> $keys
     */
    public static function dropStored(array $keys): void
    {
        foreach (self::canUpload() ? $keys : array() as $key) {
            (self::DG_STORAGE)::delete($key);
        }
    }

    /**
     * The ids that none of the lessons ticks.
     *
     * @param list<int>    $ids
     * @param array<Lesson> $lessons
     *
     * @return list<int>
     */
    public static function unticked(array $ids, array $lessons): array
    {
        foreach ($lessons as $lesson) {
            $ids = array_diff($ids, $lesson->files);
        }

        return array_values($ids);
    }

    /** Delete one file of the product, bytes and row. */
    public static function detach(int $itemId, int $fileId): bool
    {
        return self::canUpload() && (self::DG_UPLOADS)::detach($itemId, $fileId);
    }

    /**
     * Delete files of the product once the open transaction commits.
     *
     * @param list<int> $ids
     */
    public static function detachLater(int $itemId, array $ids): void
    {
        if ($ids === array() || !self::canUpload()) {
            return;
        }
        Db::afterCommit(static function () use ($itemId, $ids): void {
            foreach ($ids as $id) {
                self::detach($itemId, $id);
            }
        });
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
     * The digital_goods_access filter. For a course the LMS answer replaces Digital Goods' rule, and the course owner
     * may fetch every file; any other listing keeps $allowed as it came.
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
        foreach ($token === '' ? array() : self::ofCourse($itemId, true) as $row) {
            if (hash_equals($row['token'], $token)) {
                return $row['id'];
            }
        }

        return null;
    }
}
