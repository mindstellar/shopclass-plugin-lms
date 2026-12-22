<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Starts the plugin on core's scratch MySQL (SHOPCLASS_CORE names the core checkout) with the links the admin would give.
 * Every post runs in its own process (post-child.php), because core ends a request with exit on a redirect.
 */

$lmsCore = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 4) . '/shopclass', '/');
require_once $lmsCore . '/tests/lib/scratchdb.php';
require_once $lmsCore . '/tests/lib/harness.php';
require_once $lmsCore . '/tests/lib/api-admin-kit.php';

/** The stand-ins and the plugin's classes. Idempotent. */
function lms_env(): void
{
    if (!defined('OC_ADMIN')) {
        define('OC_ADMIN', true);
    }
    api_admin_env();
    require_once ABS_PATH . 'oc-includes/osclass/helpers/hMessages.php';
    if (!function_exists('osc_home_url')) {
        function osc_home_url()
        {
            return osc_base_url();
        }
    }
    if (!function_exists('osc_language_field')) {
        function osc_language_field()
        {
            return '<input type="hidden" name="lang" value="es">';
        }
    }
    if (!function_exists('osc_current_user_locale')) {
        function osc_current_user_locale()
        {
            return 'en_US';
        }
    }
    if (!function_exists('osc_is_moderator')) {
        // The same test core makes; its own file cannot load beside the scratch site's helpers.
        function osc_is_moderator()
        {
            $admin = Admin::getInstance()->findByPrimaryKey(osc_logged_admin_id());

            return isset($admin['b_moderator']) && $admin['b_moderator'] != 0;
        }
    }
    if (!function_exists('osc_admin_base_url')) {
        function osc_admin_base_url($index = false)
        {
            return 'https://example.test/oc-admin/' . ($index ? 'index.php' : '');
        }
    }
    if (!function_exists('osc_admin_base_path')) {
        function osc_admin_base_path()
        {
            return ABS_PATH . 'oc-admin/';
        }
    }
    if (!function_exists('osc_admin_billing_order_url')) {
        function osc_admin_billing_order_url(int $orderId): string
        {
            return osc_admin_base_url(true) . '?page=billing&action=order&id=' . $orderId;
        }
    }
    if (!function_exists('osc_item_url_ns')) {
        function osc_item_url_ns($id, $locale = '')
        {
            return 'https://example.test/item/' . (int) $id;
        }
    }
    if (!function_exists('osc_route_admin_url')) {
        function osc_route_admin_url($id, $args = array())
        {
            return 'https://example.test/oc-admin/index.php?page=plugins&action=renderplugin&route=' . $id . ($args === array() ? '' : '&' . http_build_query($args));
        }
    }
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\lms\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        require __DIR__ . '/../../../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

/** A fresh scratch site in shop mode, with the plugin ready. Returns core's admin connection. */
function lms_boot(string $scratch): mysqli
{
    $admin = scratchdb_session($scratch);
    scratchdb_pin_site_mode($admin, 'shop');
    lms_env();

    return $admin;
}

/**
 * One post to a course screen, signed in as this admin, in a process of its own.
 *
 * @param array<string,mixed> $fields posted fields; the token is added unless $token is false
 * @param array<string,mixed> $query  query string fields beyond the route
 *
 * @return array{reached:bool,to:string,flash:array<int,array{0:string,1:string}>} reached is false when the request ended
 *                                                                                  before the handler returned; to and flash are what the redirect carried
 */
function lms_post(string $database, int $adminId, string $route, array $fields, array $query = array(), bool $token = true): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/post-child.php')
        . ' ' . escapeshellarg($database) . ' ' . $adminId . ' ' . escapeshellarg($route)
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg((string) json_encode($query)) . ' ' . ($token ? '1' : '0') . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('reached' => false, 'to' => '', 'flash' => array(), 'raw' => $out);
}

/** Loads the plugin's index.php as core does on a request, so its own hooks and routes are the ones under test. */
function lms_load_plugin(): void
{
    require_once ABS_PATH . 'oc-includes/osclass/helpers/hSettings.php';
    require_once dirname(__DIR__, 3) . '/index.php';
}

/**
 * Draws one file of admin/ in a child process as a signed-in admin and returns its HTML, with
 * any PHP notice in it.
 *
 * @param array<string,mixed> $query
 */
function lms_screen(string $database, int $adminId, string $file, array $query = array()): string
{
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/screen-child.php') . ' ' . escapeshellarg($database)
        . ' ' . $adminId . ' ' . escapeshellarg($file) . ' ' . escapeshellarg((string) json_encode($query)) . ' 2>&1');
    $at = strpos($out, "LMS_SCREEN\n");

    return $at === false ? '' : substr($out, $at + 11);
}
