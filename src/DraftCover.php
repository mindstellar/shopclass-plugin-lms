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
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Teacher\Routes;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\storage\UploadMimes;

/** Private photos are stored under random names. Only the preview route sends them to a browser. */
final class DraftCover
{
    private const FILE_PATTERN = '/^cover-([0-9]+)-[0-9a-f]{32}\.image$/D';
    private const ROUTE = 'lms-teach-cover';

    public static function register(): void
    {
        osc_add_route_hook(self::ROUTE, 'learn/teach/course/cover/?(?:\?.*)?$', 'learn/teach/course/cover');
        osc_add_hook(self::ROUTE, [self::class, 'preview']);
    }

    public static function url(int $id): string
    {
        return Routes::url(self::ROUTE, ['id' => $id]);
    }

    public static function preview(): never
    {
        Pages::noStore();
        $id = \Params::getParamInt('id');
        if ($id > 0 && \Params::getServerParam('REQUEST_METHOD') === 'GET' && self::mayView($id)) {
            $cover = (new DraftStore(Plugin::store()))->cover($id);
            $path = self::path($id, $cover);
            if ($path !== null && UploadMimes::isAllowedImage($path)) {
                header('X-Content-Type-Options: nosniff');
                header('Content-Type: ' . UploadMimes::detect($path));
                readfile($path);
                exit;
            }
        }
        http_response_code(404);
        exit;
    }

    private static function mayView(int $id): bool
    {
        $policy = TeacherPolicy::real();
        if (osc_is_web_user_logged_in() && in_array($policy->verdict((int) osc_logged_user_id(), $id), [TeacherPolicy::EDIT, TeacherPolicy::WAITING], true)) {
            return true;
        }
        $course = Screens::allowed() ? Plugin::courses()->find($id) : null;

        return $course !== null && CourseReview::real()->submission($course) !== null;
    }

    /** The listing service writes image variants beside its input file and consumes that input. */
    public static function workingCopy(string $source): ?string
    {
        return self::copy($source, 0);
    }

    public static function store(int $id, string $source): ?string
    {
        $path = self::copy($source, $id);
        if ($path === null) {
            return null;
        }
        $key = basename($path);
        if (Db::inTransaction()) {
            // If the surrounding transaction rolls back, no draft will point at this file.
            $committed = false;
            Db::afterCommit(static function () use (&$committed): void {
                $committed = true;
            });
            register_shutdown_function(static function () use (&$committed, $id, $key): void {
                if (!$committed) {
                    self::remove($id, $key);
                }
            });
        }

        return $key;
    }

    private static function directory(): ?string
    {
        if (!defined('CONTENT_PATH') || CONTENT_PATH === '') {
            return null;
        }
        $dir = osc_plugin_data_path(Plugin::FOLDER);

        return $dir !== '' && !is_link(rtrim($dir, '/')) ? $dir : null;
    }

    private static function copy(string $source, int $id): ?string
    {
        if (is_link($source) || !UploadMimes::isAllowedImage($source)) {
            return null;
        }
        $dir = self::directory();
        if ($dir === null) {
            return null;
        }
        $path = $dir . 'cover-' . $id . '-' . bin2hex(random_bytes(16)) . '.image';
        if (!@copy($source, $path)) {
            @unlink($path);

            return null;
        }

        return $path;
    }

    /** A stored path can only select a file under this course's prefix. */
    public static function path(int $id, string $key): ?string
    {
        if (!preg_match(self::FILE_PATTERN, $key, $match) || $match[1] !== (string) $id) {
            return null;
        }
        $dir = self::directory();
        if ($dir === null) {
            return null;
        }
        $path = $dir . $key;

        return !is_link($path) && is_file($path) ? $path : null;
    }

    public static function remove(int $id, string $key): void
    {
        $path = self::path($id, $key);
        if ($path !== null) {
            @unlink($path);
        }
    }

    public static function uninstall(): void
    {
        $dir = self::directory();
        if ($dir === null || !is_readable($dir)) {
            return;
        }
        foreach (new \DirectoryIterator($dir) as $file) {
            if (!$file->isLink() && $file->isFile() && preg_match(self::FILE_PATTERN, $file->getFilename())) {
                @unlink($file->getPathname());
            }
        }
    }
}
