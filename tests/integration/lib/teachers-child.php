<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One request to the Teachers screen as a signed-in admin, with the plugin loaded and e-mail kept instead of sent.
 * Prints a line starting "LMS_RESULT" with the flash, the e-mails and the page the request wrote.
 *
 * Usage: php teachers-child.php <database> <admin id> <GET|POST> <fields JSON> <query JSON> <token 1|0>
 */

// The page is kept here instead of printed, because a redirect flushes the buffer before it ends the request.
$kept = '';
ob_start(static function (string $chunk) use (&$kept): string {
    $kept .= $chunk;

    return '';
}, 1);
require_once __DIR__ . '/boot.php';

[, $database, $adminId, $method, $fields, $query, $withToken] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();
ini_set('display_errors', 'stderr');
ini_set('log_errors', '1');
ini_set('error_log', 'php://stderr');
require_once $lmsCore . '/tests/lib/mail-recorder.php';
// The mail code asks for these two; the child's stand-ins cover only what the screen needs.
if (!function_exists('osc_translations_path')) {
    function osc_translations_path()
    {
        return defined('TRANSLATIONS_PATH') ? TRANSLATIONS_PATH : ABS_PATH . 'oc-content/languages/';
    }
}
if (!function_exists('osc_themes_path')) {
    function osc_themes_path()
    {
        return ABS_PATH . 'oc-content/themes/';
    }
}
if (!function_exists('osc_get_domain')) {
    function osc_get_domain()
    {
        return 'example.test';
    }
}
require_once __DIR__ . '/teacher-kit.php';
require_once __DIR__ . '/route-url.php';
Preference::getInstance()->set('language', 'en_US');
osc_reset_preferences();
lms_load_plugin();
lms_teacher_roles();
test_record_mail();

register_shutdown_function(static function (): void {
    global $kept;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $body = $kept;
    $flash = array();
    $messages = Session::getInstance()->_getMessage('admin');
    foreach (is_array($messages) ? $messages : array() as $message) {
        $flash[] = array((string) $message['type'], (string) $message['msg']);
    }
    echo "\nLMS_RESULT " . json_encode(array(
        'flash'   => $flash,
        'mails'   => TestMailer::$sent,
        'body'    => $body,
    )) . "\n";
});

$user = Admin::getInstance()->findByPrimaryKey((int) $adminId);
Session::getInstance()->_set('adminId', (int) $adminId);
Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($user));

$csrf  = new \mindstellar\security\Csrf();
$_GET  = (array) json_decode($query, true) + array('page' => 'plugins', 'action' => 'renderplugin', 'route' => \mindstellar\lms\Admin\Screens::TEACHERS);
$_POST = $method === 'POST' ? (array) json_decode($fields, true) : array();
if ($method === 'POST' && $withToken === '1') {
    $_POST += array('CSRFName' => $csrf->getCsrfTokenName(), 'CSRFToken' => $csrf->getCsrfTokenValue());
}
if ($method === 'GET') {
    $_GET += (array) json_decode($fields, true);
}
$_SERVER['REQUEST_METHOD'] = $method;
Params::init();

\mindstellar\lms\Admin\Screens::handlePost();
\mindstellar\lms\Admin\Screens::download();
