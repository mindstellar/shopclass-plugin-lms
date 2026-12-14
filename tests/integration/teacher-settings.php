<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Teachers group of Settings -> LMS against core's real settings save and real categories:
 * the share is checked and kept, the ticked categories limit what a teacher may use and drop
 * out when disabled, and the group is drawn with the Roles link.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teacher-settings.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);

require_once __DIR__ . '/lib/boot.php';

use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\TeacherSettings;

$database = 'osc_lms_teacher_settings_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');

$locale = seed_locale($admin);
$langs  = seed_category($admin, 'Languages', null, $locale);
$es     = seed_category($admin, 'Spanish', $langs, $locale);
$design = seed_category($admin, 'Design', null, $locale);
$boss   = api_admin_seed_admin($admin, 'boss');
scratchdb_forget_cache();

$child = static function (string $mode, array $fields = array()) use ($database, $boss): string {
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/settings-child.php') . ' ' . escapeshellarg(scratchdb_name($database))
        . ' ' . $boss . ' ' . $mode . ' ' . escapeshellarg((string) json_encode($fields)) . ' 2>&1');
    $at = strpos($out, "LMS_SETTINGS\n");

    return $at === false ? $out : substr($out, $at + 13);
};
$save = static function (array $fields) use ($child): array {
    $r = json_decode(trim($child('save', $fields)), true);

    return is_array($r) ? $r : array('errors' => array('child failed'), 'updated' => -1);
};
$stored = static function (string $name) use ($admin): string {
    $row = $admin->query('SELECT s_value FROM ' . DB_TABLE_PREFIX . "t_preference WHERE s_section = 'lms' AND s_name = '" . $name . "'")->fetch_row();

    return (string) ($row[0] ?? '');
};

/** A new reader of what the child process saved. */
$reread = static function (): TeacherSettings {
    osc_reset_preferences();
    \mindstellar\cache\CacheGroup::invalidate('category');
    scratchdb_forget_cache();
    (new ReflectionProperty(Category::class, 'instance'))->setValue(null, null);

    return new TeacherSettings();
};

harness_section('defaults');
$teach = new TeacherSettings();
pin('the share is 70 with nothing saved', 70, $teach->share());
pin('every enabled category is offered', array($langs => 'Languages', $es => 'Spanish', $design => 'Design'), $teach->categories());

pin('live edits wait by default', false, $teach->immediate());
$save(['teacher_live_edits' => 'live']);
pin('immediate edits can be selected', true, $reread()->immediate());
$save(['teacher_live_edits' => 'invalid']);
pin('an unknown choice is never stored', false, $stored('teacher_live_edits') === 'invalid');
$save(['teacher_live_edits' => 'wait']);
pin('the admin can return to waiting', false, $reread()->immediate());

harness_section('the share');
$r = $save(array('teacher_share_percent' => '55'));
pin('55 is saved with no error', array(array(), '55'), array($r['errors'], $stored('teacher_share_percent')));
foreach (array('-1', '101', 'abc') as $bad) {
    $r = $save(array('teacher_share_percent' => $bad));
    pin('"' . $bad . '" is refused with the mockup\'s words', array(array('Enter a number from 0 to 100.'), '55'), array($r['errors'], $stored('teacher_share_percent')));
}
$r = $save(array('teacher_share_percent' => '0'));
pin('0 is a share', '0', $stored('teacher_share_percent'));
pin('and reads as 0', 0, $reread()->share());
$save(array('teacher_share_percent' => '55'));

harness_section('the categories');
$r = $save(array('teacher_share_percent' => '55', 'teacher_category_pick' => array((string) $es, (string) $design, '99999', 'x')));
pin('ticked ids are stored, a made-up one is dropped', array(array(), $es . ',' . $design), array($r['errors'], $stored('teacher_category_ids')));
$teach = $reread();
pin('only ticked categories are offered', array($es => 'Spanish', $design => 'Design'), $teach->categories());
check('allows follows the ticks', $teach->allows($es) && $teach->allows($design) && !$teach->allows($langs));

$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_category SET b_enabled = 0 WHERE pk_i_id = {$design}");
$teach = $reread();
pin('a ticked category that was disabled is not offered', array($es => 'Spanish'), $teach->categories());
check('and is not allowed', !$teach->allows($design));
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_category SET b_enabled = 1 WHERE pk_i_id = {$design}");
$admin->query('DELETE FROM ' . DB_TABLE_PREFIX . "t_category WHERE pk_i_id = {$es}");
pin('a ticked category that was deleted is not offered either', array($design => 'Design'), $reread()->categories());

$r = $save(array('teacher_share_percent' => '55'));
pin('saving with nothing ticked stores an empty list', array(array(), ''), array($r['errors'], $stored('teacher_category_ids')));
$teach = $reread();
check('and every category is allowed again', $teach->allows($design) && $teach->allows($langs));

harness_section('the page');
$html = $child('draw');
check('the group is drawn with its heading', str_contains($html, 'Teachers'), $html);
check('with the share box holding the saved share', str_contains($html, 'name="teacher_share_percent"') && str_contains($html, 'value="55"'), $html);
check('a tick for each enabled category', str_contains($html, 'name="teacher_category_pick[]" value="' . $langs . '"') && str_contains($html, 'name="teacher_category_pick[]" value="' . $design . '"'), $html);
check('and the Roles link', str_contains($html, 'page=users&amp;action=settings') && str_contains($html, 'Users → Settings → Roles'), $html);
check('no notice or error in the page', !preg_match('/Warning|Notice|Fatal|Deprecated/', $html), $html);

harness_section('uninstall');
Plugin::uninstall();
pin('both preferences are gone', array('', ''), array($stored('teacher_share_percent'), $stored('teacher_category_ids')));

exit(harness_result());
