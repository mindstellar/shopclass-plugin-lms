<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One post to a course screen with core's real token check and redirects. Prints a line starting
 * "LMS_RESULT" with where the request went and what it said, however it ended.
 *
 * Usage: php post-child.php <database> <admin id> <route> <fields JSON> <query JSON> <token 1|0>
 */

require_once __DIR__ . '/boot.php';

[, $database, $adminId, $route, $fields, $query, $withToken] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();

if ($route === \mindstellar\lms\Admin\Screens::REVIEW) {
    require_once __DIR__ . '/teacher-kit.php';
    lms_load_plugin();
    lms_teacher_roles();
}

$reached = false;
register_shutdown_function(static function () use (&$reached): void {
    $to = '';
    foreach (headers_list() as $header) {
        if (stripos($header, 'Location:') === 0) {
            $to = trim(substr($header, 9));
        }
    }
    $flash = array();
    $messages = Session::getInstance()->_getMessage('admin');
    foreach (is_array($messages) ? $messages : array() as $message) {
        $flash[] = array((string) $message['type'], (string) $message['msg']);
    }
    echo "\nLMS_RESULT " . json_encode(array('reached' => $reached, 'to' => $to, 'flash' => $flash)) . "\n";
});

$user = Admin::getInstance()->findByPrimaryKey((int) $adminId);
Session::getInstance()->_set('adminId', (int) $adminId);
Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($user));

$csrf  = new \mindstellar\security\Csrf();
$_GET  = (array) json_decode($query, true) + array('page' => 'plugins', 'action' => 'renderplugin', 'route' => $route);
$_POST = (array) json_decode($fields, true);
if ($withToken === '1') {
    $_POST += array('CSRFName' => $csrf->getCsrfTokenName(), 'CSRFToken' => $csrf->getCsrfTokenValue());
}
$_SERVER['REQUEST_METHOD'] = 'POST';
Params::init();

\mindstellar\lms\Admin\Screens::handlePost();
$reached = true;
