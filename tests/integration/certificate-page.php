<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The certificate and check routes as the plugin registers them, each request in a process of its
 * own with core's session, preferences and address throttle: status, headers, who sees the sheet,
 * and the limit on wrong codes.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/certificate-page.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
if (!defined('PLUGINS_PATH')) {
    define('PLUGINS_PATH', $lmsPlugins);
}

require_once __DIR__ . '/lib/boot.php';

use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;

/** One request in this process: the result goes out as an LMS_RESULT line, however it ends. */
if (($argv[1] ?? '') === 'child') {
    [, , $database, $route, $user, $target, $address] = $argv;
    $database = scratchdb_name($database);
    $admin = scratchdb_bootstrap($database);
    $admin->select_db($database);
    lms_env();
    scratchdb_register_services();
    foreach (array('hMessages', 'hSecurity') as $helper) {
        require_once ABS_PATH . 'oc-includes/osclass/helpers/' . $helper . '.php';
    }
    // This child loads no theme: these answer for the frame, the 404 page and the address helpers.
    if (!function_exists('osc_route_url')) {
        function osc_route_url($id, $args = array())
        {
            return 'https://example.test/' . $id . ($args === array() ? '' : '/' . implode('/', $args));
        }
    }
    if (!function_exists('osc_user_login_url')) {
        function osc_user_login_url($return = '')
        {
            return 'https://example.test/login?return=' . rawurlencode((string) $return);
        }
    }
    if (!function_exists('osc_locate_template')) {
        function osc_locate_template($candidates, string $context = ''): string
        {
            return '404.php';
        }
    }
    if (!function_exists('osc_current_web_theme_path')) {
        function osc_current_web_theme_path($file = '')
        {
            echo 'THEME-404-PAGE';
        }
    }
    foreach (array('osc_register_style', 'osc_enqueue_style', 'osc_register_script', 'osc_enqueue_script') as $name) {
        if (!function_exists($name)) {
            eval('function ' . $name . '(...$args): void {}');
        }
    }
    if (!function_exists('osc_asset_url_versioned')) {
        function osc_asset_url_versioned($url)
        {
            return $url;
        }
    }
    ob_start();
    register_shutdown_function(static function (): void {
        $out = (string) ob_get_clean();
        echo 'LMS_RESULT ' . json_encode(array('status' => http_response_code(), 'sent' => Pages::takeSent(), 'body' => $out, 'error' => error_get_last())) . "\n";
    });
    if ((int) $user > 0) {
        Session::getInstance()->_set('userId', (int) $user);
    }
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR']    = $address;
    $_GET                      = array('route' => $route) + ($route === Routes::CHECK ? array('code' => $target) : array('id' => $target));
    Params::init();
    http_response_code(200);
    lms_load_plugin();
    // The route as the plugin registered it names the view file; the init hook decides whether it is drawn.
    $file = Rewrite::getInstance()->getRoutes()[Routes::current()]['file'] ?? '';
    Pages::prepare();
    if (Pages::$view !== null && $file !== '') {
        require PLUGINS_PATH . $file;
    }
    exit(0);
}

/** @return array{status:int|bool,sent:list<string>,body:string} */
function lms_open(string $database, string $route, int $user, string $target, string $address = '203.0.113.7'): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . escapeshellarg($database) . ' ' . escapeshellarg($route)
        . ' ' . $user . ' ' . escapeshellarg($target) . ' ' . escapeshellarg($address) . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('status' => 0, 'sent' => array(), 'body' => $out, 'error' => null);
}

$database = 'osc_lms_certpage_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;
Plugin::upgrade();

harness_section('fixtures');
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$ann    = seed_user($admin, 'ann', 'ann@example.test');
$bob    = seed_user($admin, 'bob', 'bob@example.test');
$admin->query("UPDATE {$p}t_user SET s_name = 'Ann <b>Archer</b>' WHERE pk_i_id = " . $ann);
$item   = seed_item($admin, $cat, $seller, 'Spanish for Travellers', 0.0);
scratchdb_forget_cache();
Plugin::reset();
$course = Plugin::courses()->create($item);
$course->certificate = true;
$lesson = Plugin::lessons()->create($item, 'lesson', 'Greetings');
$course->sections = array(array('id' => 1, 'title' => 'Start', 'items' => array($lesson->id)));
Plugin::courses()->save($course);
osc_set_preference('school_name', 'Fernhill Academy', Plugin::PAGE);
osc_set_preference('check_limit', '2', Plugin::PAGE);
$store = new DbEnrolmentStore();
$seat  = $store->insert($ann, $item, null, time() - 86400);
$admin->query("UPDATE {$p}t_lms_enrolment SET dt_completed = '2026-11-12 12:00:00', i_done = 1 WHERE pk_i_id = " . $seat->id);
$codeOf   = static fn (): ?string => $admin->query("SELECT s_cert_code FROM {$p}t_lms_enrolment WHERE pk_i_id = " . $seat->id)->fetch_row()[0];
$counted  = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_rate_counter")->fetch_row()[0];
$private  = 'Cache-Control: private, no-store';
$headers  = array($private, 'X-Robots-Tag: noindex, nofollow', 'Referrer-Policy: no-referrer');
pin('the completed seat has no code yet', null, $codeOf());

harness_section('the sheet route');
$r = lms_open($database, Routes::CERTIFICATE, $bob, (string) $item);
pin('a stranger: 404 from the theme, private', array(404, true, true), array($r['status'], str_contains($r['body'], 'THEME-404-PAGE'), in_array($private, $r['sent'], true)));
check('with no name, no sheet and no code issued', !str_contains($r['body'], 'Archer') && !str_contains($r['body'], 'lms-cert') && $codeOf() === null, $r['body']);
$r = lms_open($database, Routes::CERTIFICATE, 0, (string) $item);
check('signed out: a redirect, private, nothing drawn', $r['status'] === 302 && in_array($private, $r['sent'], true) && !str_contains($r['body'], 'lms-cert') && $codeOf() === null, json_encode($r));
$r    = lms_open($database, Routes::CERTIFICATE, $ann, (string) $item);
$code = (string) $codeOf();
pin('the owner: 200, private', array(200, array($private)), array($r['status'], $r['sent']));
check('the page load stored a code', preg_match('/^[0-9a-f]{16}\z/', $code) === 1, $code);
check('the sheet shows the account name escaped, the course, the school and that code', str_contains($r['body'], '<div class="lms-cert-name">Ann &lt;b&gt;Archer&lt;/b&gt;</div>') && str_contains($r['body'], '<div class="lms-cert-course">Spanish for Travellers</div>') && str_contains($r['body'], 'Fernhill Academy') && str_contains($r['body'], '<b>' . $code . '</b>') && !str_contains($r['body'], '<!--'), $r['body']);
check('no notice or warning on the page', $r['error'] === null && stripos($r['body'], 'Warning:') === false && stripos($r['body'], 'Notice:') === false && stripos($r['body'], 'Deprecated:') === false, json_encode($r['error']) . $r['body']);
lms_open($database, Routes::CERTIFICATE, $ann, (string) $item);
pin('a second open keeps the code', $code, $codeOf());

harness_section('the check route');
$r = lms_open($database, Routes::CHECK, 0, $code);
pin('a real code, signed out: 200 with private, noindex and no-referrer', array(200, $headers), array($r['status'], $r['sent']));
check('the valid view with the five facts', str_contains($r['body'], '<h1>Valid certificate</h1>') && str_contains($r['body'], '<dd>Ann &lt;b&gt;Archer&lt;/b&gt;</dd>') && str_contains($r['body'], '<dd>Spanish for Travellers</dd>') && str_contains($r['body'], '<dd>Fernhill Academy</dd>') && str_contains($r['body'], '<dd>12 November 2026</dd>') && str_contains($r['body'], '<code>' . $code . '</code>'), $r['body']);
check('no notice or warning on it', $r['error'] === null && stripos($r['body'], 'Warning:') === false && stripos($r['body'], 'Notice:') === false, json_encode($r['error']) . $r['body']);
pin('a real code counts nothing', 0, $counted());
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'revoked' WHERE pk_i_id = " . $seat->id);
$r = lms_open($database, Routes::CHECK, 0, strtoupper($code));
check('a revoked seat: 200, "No longer valid", the same headers', $r['status'] === 200 && $r['sent'] === $headers && str_contains($r['body'], '<h1>No longer valid</h1>') && !str_contains($r['body'], 'Valid certificate'), json_encode($r));
$r = lms_open($database, Routes::CERTIFICATE, $ann, (string) $item);
pin('and the revoked owner has no sheet', array(404, false), array($r['status'], str_contains($r['body'], 'lms-cert')));
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'active' WHERE pk_i_id = " . $seat->id);

harness_section('the limit on wrong codes');
$r = lms_open($database, Routes::CHECK, 0, 'ffffffffffffffff');
pin('an unknown code: 404 from the theme, the same headers', array(404, true, $headers), array($r['status'], str_contains($r['body'], 'THEME-404-PAGE'), $r['sent']));
check('and it is counted', $counted() > 0);
$r = lms_open($database, Routes::CHECK, 0, 'not-a-code');
pin('a wrong-shaped code: 404, the second miss', 404, $r['status']);
$r = lms_open($database, Routes::CHECK, 0, $code);
pin('past the limit a real code answers 429 with Retry-After', array(429, array_merge($headers, array('Retry-After: 3600'))), array($r['status'], $r['sent']));
check('and the page says to wait, with no name, course or code', str_contains($r['body'], 'Too many checks from your connection. Try again in an hour.') && !str_contains($r['body'], 'Archer') && !str_contains($r['body'], 'Spanish') && !str_contains($r['body'], $code), $r['body']);
$r = lms_open($database, Routes::CHECK, 0, 'ffffffffffffffff');
pin('a wrong code answers 429 too', 429, $r['status']);
$r = lms_open($database, Routes::CHECK, 0, $code, '198.51.100.20');
pin('another address still gets its answer', array(200, true), array($r['status'], str_contains($r['body'], '<h1>Valid certificate</h1>')));
$r = lms_open($database, Routes::CERTIFICATE, $ann, (string) $item);
pin('the limit does not touch the owner\'s sheet', 200, $r['status']);

Plugin::uninstall();
exit(harness_result());
