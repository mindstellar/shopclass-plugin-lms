<?php

/**
 * Draws one admin screen file in its own process as a signed-in admin and prints its HTML.
 * Arguments: database, admin id, file under admin/, query as JSON, and a refused post as JSON to draw again.
 */

require_once __DIR__ . '/boot.php';

[, $database, $adminId, $file, $query] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();
require_once ABS_PATH . 'oc-includes/osclass/helpers/hAdminUi.php';
require_once ABS_PATH . 'oc-admin/themes/modern/parts/ui.php';
ini_set('display_errors', 'stderr');
// Core's asset and echo helpers cannot load beside the scratch site's own; the screen only needs them to answer.
if (!function_exists('osc_asset_url_versioned')) {
    function osc_asset_url_versioned($url)
    {
        return (string) $url;
    }
}
if (!function_exists('osc_register_script')) {
    function osc_register_script($id, $url, $dependencies = null)
    {
    }
    function osc_enqueue_script($id)
    {
    }
}
if (!function_exists('_e')) {
    function _e($text, $domain = 'core')
    {
        echo __($text, $domain);
    }
}

$user = Admin::getInstance()->findByPrimaryKey((int) $adminId);
Session::getInstance()->_set('adminId', (int) $adminId);
Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($user));

$_GET                      = (array) json_decode($query, true) + array('page' => 'plugins', 'action' => 'renderplugin');
$_SERVER['REQUEST_METHOD'] = 'GET';
Params::init();
if (isset($argv[5])) {
    \mindstellar\lms\Admin\Screens::$retry = array('post' => (array) json_decode($argv[5], true), 'errors' => array('Refused.'));
}

if (in_array($file, ['course.php', 'review.php'], true)) {
    require_once __DIR__ . '/teacher-kit.php';
    lms_load_plugin();
    lms_teacher_roles();
}

echo "LMS_SCREEN\n";
require dirname(__DIR__, 3) . '/admin/' . basename($file);
