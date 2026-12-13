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
    private const DIRECTORY = '.lms-covers/';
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
        if (!Screens::allowed() || Plugin::courses()->find($id)?->state !== Course::WAITING) {
            return false;
        }
        $submission = Plugin::store()->get(CourseReview::GROUP, (string) $id);

        return $policy->owns((int) ($submission['teacher'] ?? 0), $id);
    }

    /** The listing service writes image variants beside its input file and consumes that input. */
    public static function workingCopy(string $source): ?string
    {
        $key = self::copy($source, 0);

        return $key === null ? null : UPLOADS_PATH . $key;
    }

    public static function store(int $id, string $source): ?string
    {
        $key = self::copy($source, $id);
        if ($key !== null && Db::inTransaction()) {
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

    private static function copy(string $source, int $id): ?string
    {
        if (!defined('UPLOADS_PATH') || UPLOADS_PATH === '') {
            return null;
        }
        $dir = UPLOADS_PATH . self::DIRECTORY;
        if (is_link(rtrim($dir, '/')) || (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))) {
            return null;
        }
        $rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        $access = $dir . '.htaccess';
        if (is_link($access) || (!is_file($access) && @file_put_contents($access, $rules, LOCK_EX) !== strlen($rules))) {
            return null;
        }
        $key = self::DIRECTORY . $id . '-' . bin2hex(random_bytes(16)) . '.image';
        if (!@copy($source, UPLOADS_PATH . $key)) {
            self::remove($id, $key);

            return null;
        }

        return $key;
    }

    /** A stored path can only select a file under this course's prefix. */
    public static function path(int $id, string $key): ?string
    {
        if (!defined('UPLOADS_PATH') || UPLOADS_PATH === '' || !str_starts_with($key, self::DIRECTORY)
            || !preg_match('/^' . $id . '-[0-9a-f]{32}\.image$/D', substr($key, strlen(self::DIRECTORY)))) {
            return null;
        }
        $path = UPLOADS_PATH . $key;

        return !is_link(dirname($path)) && !is_link($path) && is_file($path) ? $path : null;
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
        if (!defined('UPLOADS_PATH') || UPLOADS_PATH === '') {
            return;
        }
        $dir = rtrim(UPLOADS_PATH . self::DIRECTORY, '/');
        if (is_link($dir) || !is_dir($dir) || !is_readable($dir)) {
            return;
        }
        foreach (new \DirectoryIterator($dir) as $file) {
            if (!$file->isLink() && $file->isFile() && preg_match('/^[0-9]+-[0-9a-f]{32}\.image$/D', $file->getFilename())) {
                @unlink($file->getPathname());
            }
        }
        if (scandir($dir) === ['.', '..', '.htaccess'] && !is_link($dir . '/.htaccess')) {
            @unlink($dir . '/.htaccess');
            @rmdir($dir);
        }
    }
}
