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

/** Loaded after the front end boots in the teacher request child. */
if (getenv('LMS_CHILD_SETUP') === __FILE__) {
    $adminId = (int) getenv('LMS_ADMIN');
    if ($adminId > 0) {
        $row = Admin::getInstance()->findByPrimaryKey($adminId);
        Session::getInstance()->_set('adminId', $adminId);
        Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($row));
    }
    if (CWebRoute::isHookRoute(Rewrite::getInstance()->getRoutes(), $route)) {
        ob_start(static fn (string $bytes): string => hash('sha256', $bytes));
        osc_run_hook($route);
    }
    exit;
}

/** Request the image by course id, reporting only the digest of its bytes. */
function lms_cover_request(int $course, int $user, int $adminId = 0): array
{
    global $database, $lmsPlugins;
    $cmd = 'LMS_CHILD_SETUP=' . escapeshellarg(__FILE__) . ' LMS_UPLOADS=' . escapeshellarg(UPLOADS_PATH)
        . ' LMS_ADMIN=' . $adminId . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/teach-child.php')
        . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' GET lms-teach-cover ' . $course . " 0 '{}' '{}' 2>&1";
    $out = (string) shell_exec($cmd);

    return preg_match('/^LMS_RESULT (.*)$/m', $out, $m) ? json_decode($m[1], true) : ['status' => -1, 'body' => $out, 'sent' => []];
}
