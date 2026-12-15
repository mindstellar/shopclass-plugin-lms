<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One GET or POST to a teacher route as a signed-in web user (or nobody), in a process of its own, with core's real
 * token check, role lookup and redirects. Prints a line starting "LMS_RESULT" with the status, where it went, the flash
 * lines, the headers sent, the statements it cost and the HTML, however the request ended.
 *
 * Usage: php teach-child.php <database> <plugins path> <user id> <GET|POST|MENU> <route> <id or ''> <token 1|0> <fields JSON> <query JSON>
 */

[, $database, $plugins, $user, $method, $route, $id, $withToken, $fields, $query] = $argv;
define('PLUGINS_PATH', $plugins);
if (is_string($uploads = getenv('LMS_UPLOADS')) && $uploads !== '' && !defined('UPLOADS_PATH')) {
    define('UPLOADS_PATH', $uploads);
    define('CONTENT_PATH', dirname($uploads) . '/');
}
define('OSC_LOCK_WAIT', 0);
// A web user's request: core's admin-only paths, such as the admin's rich text, stay off.
define('OC_ADMIN', false);

require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/teacher-kit.php';
require_once __DIR__ . '/route-url.php';

use mindstellar\lms\Front\Pages as FrontPages;
use mindstellar\lms\Teacher\Pages;

$database = scratchdb_name($database);
$admin    = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();
scratchdb_register_services();
foreach (array('hMessages', 'hSecurity') as $helper) {
    require_once ABS_PATH . 'oc-includes/osclass/helpers/' . $helper . '.php';
}
foreach (array('osc_register_style', 'osc_enqueue_style', 'osc_register_script', 'osc_enqueue_script') as $stub) {
    if (!function_exists($stub)) {
        eval('function ' . $stub . '(...$args): void {}');
    }
}
if (!function_exists('osc_asset_url_versioned')) {
    function osc_asset_url_versioned($url)
    {
        return $url;
    }
}
if (!function_exists('osc_user_login_url')) {
    function osc_user_login_url($return = '')
    {
        return 'https://example.test/login?return=' . rawurlencode((string) $return);
    }
}
if (!function_exists('osc_contact_url')) {
    function osc_contact_url()
    {
        return 'https://example.test/contact';
    }
}
if (!function_exists('osc_plugin_url')) {
    function osc_plugin_url($file)
    {
        return 'https://example.test/oc-content/plugins/lms/';
    }
}

/** How many statements this session has sent so far; the asking one is counted too. */
function teach_questions(): int
{
    return (int) (\mindstellar\database\Db::selectOne("SHOW SESSION STATUS LIKE 'Questions'")['Value'] ?? 0);
}

$statements = -1;
$captured   = '';
// A redirect flushes the buffer before it sends its Location header, so the buffer keeps the body and lets nothing out.
ob_start(static function (string $chunk) use (&$captured): string {
    $captured .= $chunk;

    return '';
});
register_shutdown_function(static function () use (&$statements, &$captured): void {
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $body = $captured;
    $flash    = array();
    $messages = Session::getInstance()->_getMessage('pubMessages');
    foreach (is_array($messages) ? $messages : array() as $message) {
        $flash[] = (string) $message['msg'];
    }
    echo 'LMS_RESULT ' . json_encode(array(
        'status'     => http_response_code() ?: 200,
        'location'   => Rewrite::getInstance()->get_location(),
        'flash'      => $flash,
        'sent'       => FrontPages::takeSent(),
        'statements' => $statements,
        'body'       => $body,
        'error'      => error_get_last(),
    )) . "\n";
});

if ((int) $user > 0) {
    Session::getInstance()->_set('userId', (int) $user);
}
$_SERVER['REQUEST_METHOD'] = $method;
$csrf                      = new \mindstellar\security\Csrf();
$_GET                      = (array) json_decode($query, true) + array('route' => $route) + ($id !== '' ? array('id' => $id) : array());
$_POST                     = $method === 'POST' ? (array) json_decode($fields, true) : array();
if ($method === 'POST' && $withToken === '1') {
    $_POST += array('CSRFName' => $csrf->getCsrfTokenName(), 'CSRFToken' => $csrf->getCsrfTokenValue());
}
Params::init();
lms_load_plugin();
lms_teacher_roles();
if (is_string($setup = getenv('LMS_CHILD_SETUP')) && $setup !== '') {
    require $setup;
}

$before = teach_questions();
if ($method === 'MENU') {
    // The account menu entries the filter ends with, as json.
    echo json_encode(array_column((array) osc_apply_filter('user_menu_filter', array()), 'class'));
} elseif ($method === 'POST') {
    if (CWebRoute::isHookRoute(Rewrite::getInstance()->getRoutes(), $route)) {
        osc_run_hook($route);
    }
} else {
    Pages::prepare();
    $file = array('lms-teach' => 'home', 'lms-teach-courses' => 'courses', 'lms-teach-course' => 'course', 'lms-teach-outline' => 'outline', 'lms-teach-lesson' => 'content', 'lms-teach-quiz' => 'content', 'lms-teach-students' => 'students', 'lms-teach-earnings' => 'earnings')[$route] ?? '';
    // A page whose view is not written yet still draws the closed line, which every teacher view includes.
    $file = is_file(dirname(__DIR__, 3) . '/views/teach/' . $file . '.php') ? $file : ((Pages::$view['page'] ?? '') === 'closed' ? 'closed' : '');
    if (Pages::$view !== null && $file !== '') {
        require dirname(__DIR__, 3) . '/views/teach/' . $file . '.php';
    }
}
$statements = teach_questions() - $before - 1;
exit(0);
