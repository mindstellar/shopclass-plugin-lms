<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Runs the plugin's real settings page in its own process as a signed-in admin: "save" posts fields through
 * core's save and prints what it answered, "draw" prints the form's HTML.
 *
 * Usage: php settings-child.php <database> <admin id> <save|draw> <fields JSON>
 */

if (!defined('PLUGINS_PATH')) {
    $plugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
    @mkdir($plugins, 0700, true);
    @symlink(dirname(__DIR__, 3), $plugins . 'lms');
    register_shutdown_function(static function () use ($plugins): void {
        @unlink($plugins . 'lms');
        @rmdir($plugins);
    });
    define('PLUGINS_PATH', $plugins);
}

require_once __DIR__ . '/boot.php';

[, $database, $adminId, $mode, $fields] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();
scratchdb_register_services();
require_once ABS_PATH . 'oc-includes/osclass/helpers/hAdminUi.php';
require_once ABS_PATH . 'oc-admin/themes/modern/parts/ui.php';
ini_set('display_errors', 'stderr');

$user = Admin::getInstance()->findByPrimaryKey((int) $adminId);
Session::getInstance()->_set('adminId', (int) $adminId);
Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($user));

lms_load_plugin();

$_GET                      = array('page' => 'settings', 'action' => 'custom_post', 'id' => 'lms');
$_POST                     = $_REQUEST = (array) json_decode($fields, true);
$_SERVER['REQUEST_METHOD'] = 'POST';
Params::init();

echo "LMS_SETTINGS\n";
if ($mode === 'save') {
    $result = osc_settings_save('lms');
    echo json_encode(array('errors' => $result['errors'], 'updated' => $result['updated'])) . "\n";

    return;
}
ob_start();
\mindstellar\admin\ui\SettingsForm::render(osc_settings_page('lms'), osc_settings_values('lms'));
echo (string) ob_get_clean();
