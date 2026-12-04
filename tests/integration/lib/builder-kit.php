<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Draws the course builder in the screen child. The child loads this file first, for the addresses
 * the builder links to and the admin screen harness does not load.
 */

require_once __DIR__ . '/route-url.php';

if (!function_exists('osc_item_admin_edit_url')) {
    function osc_item_admin_edit_url($id)
    {
        return 'https://example.test/oc-admin/index.php?page=items&action=item_edit&id=' . (int) $id;
    }
}
if (!function_exists('osc_settings_page_url')) {
    function osc_settings_page_url($id)
    {
        return 'https://example.test/oc-admin/index.php?page=settings&action=page&id=' . $id;
    }
}

/** The builder's HTML for one course, as a signed-in admin, with any PHP notice in it. */
function lms_builder_screen(string $database, int $adminId, int $course): string
{
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d auto_prepend_file=' . escapeshellarg(__FILE__) . ' ' . escapeshellarg(__DIR__ . '/screen-child.php')
        . ' ' . escapeshellarg($database) . ' ' . $adminId . ' course.php ' . escapeshellarg((string) json_encode(array('course' => $course))) . ' 2>&1');
    $at = strpos($out, "LMS_SCREEN\n");

    return $at === false ? $out : substr($out, $at + 11);
}
