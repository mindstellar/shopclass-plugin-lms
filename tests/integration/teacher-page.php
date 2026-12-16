<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The public teacher page and the headline post against real core: who gets a page, which courses it lists (live
 * ones only, read through core's listings API), the student count setting, the headline post and the privacy round trip.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teacher-page.php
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
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Front\TeacherPage;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\Routes;

if (!function_exists('osc_item_url_from_item')) {
    function osc_item_url_from_item($item, $locale = '')
    {
        return 'https://example.test/item/' . (int) ($item['pk_i_id'] ?? 0);
    }
}

if (!function_exists('osc_user_login_url')) {
    function osc_user_login_url($return = '')
    {
        return 'https://example.test/login';
    }
}

if (!function_exists('osc_format_price')) {
    function osc_format_price($micros, $symbol = '', $code = null)
    {
        return $symbol . number_format(((int) $micros) / 1000000, 2);
    }
}

$database = 'osc_lms_teacher_page_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One request in a child process.
 *
 * @param array<string,mixed> $fields
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed}
 */
function teach(int $user, string $route, string $method = 'GET', bool $token = true, array $fields = array()): array
{
    global $database, $lmsPlugins;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . " '' " . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . " '{}' 2>/dev/null";
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null);
}

/** The page of a username as it prints, or null for 404. */
function page_html(string $username): ?string
{
    $view = TeacherPage::real()->resolve($username);
    if ($view === null) {
        return null;
    }
    TeacherPage::$view = $view;
    ob_start();
    require dirname(__DIR__, 2) . '/views/teacher.php';

    return (string) ob_get_clean();
}

harness_section('fixtures');
$tess = seed_user($admin, 'tess', 'tess-secret@example.test');
$tara = seed_user($admin, 'tara', 'tara-secret@example.test');
$mo   = seed_user($admin, 'mo', 'mo-secret@example.test');
$dis  = seed_user($admin, 'dis', 'dis-secret@example.test');
$gone = seed_user($admin, 'gone', 'gone-secret@example.test');
$stu  = array();
foreach (array('s1', 's2') as $name) {
    $stu[] = seed_user($admin, $name, $name . '-secret@example.test');
}
$admin->query("UPDATE {$p}t_user SET s_name = 'Tess <i>Baker</i>' WHERE pk_i_id = {$tess}");
$admin->query("UPDATE {$p}t_user SET s_name = 'Tess Bake' WHERE pk_i_id = {$tess}");
foreach (array($tess, $tara, $dis, $gone) as $id) {
    lms_teacher_give($id, $boss);
}
$admin->query("INSERT INTO {$p}t_user_description (fk_i_user_id, fk_c_locale_code, s_info) VALUES ({$tess}, 'en_US', '<p>I bake <b>bread</b> &amp; more.</p><p>Second part.</p>')");

$live     = lms_teacher_draft($tess, $cat, 'Sourdough LIVE');
$draft    = lms_teacher_draft($tess, $cat, 'Draft DRAFT');
$waiting  = lms_teacher_draft($tess, $cat, 'Waiting WAITING');
$disabled = lms_teacher_draft($tess, $cat, 'Disabled DISABLED');
$taraC    = lms_teacher_draft($tara, $cat, 'Knife TARA');
$goneC    = lms_teacher_draft($gone, $cat, 'Gone course LIVEGONE');
$disC     = lms_teacher_draft($dis, $cat, 'Dis course');
$service  = new ListingService();
foreach (array($live, $disabled, $taraC, $goneC, $disC) as $id) {
    $c        = Plugin::courses()->find($id);
    $c->state = Course::LIVE;
    Plugin::courses()->save($c);
    $service->enable($id);
}
$c        = Plugin::courses()->find($waiting);
$c->state = Course::WAITING;
Plugin::courses()->save($c);
$admin->query("UPDATE {$p}t_item SET b_enabled = 0 WHERE pk_i_id = {$disabled}");
$admin->query("UPDATE {$p}t_user SET b_enabled = 0 WHERE pk_i_id = {$dis}");
$seats = new DbEnrolmentStore();
foreach ($stu as $user) {
    $seats->insert($user, $live, null, time());
}
scratchdb_forget_cache();
Plugin::reset();
lms_teacher_take($gone, $boss);

harness_section('who gets a page');
pin('an unknown username is 404', null, page_html('nobody'));
pin('a disabled account is 404', null, page_html('dis'));
pin('a plain member with no course is 404', null, page_html('mo'));
pin('a student is 404', null, page_html('s1'));
check('a teacher with a live course has a page', page_html('tess') !== null);
check('a teacher with only a live course of another is not mixed up', page_html('tara') !== null && !str_contains((string) page_html('tara'), 'Sourdough'));

harness_section('the page of tess');
$html = (string) page_html('tess');
check('only the live course is listed', str_contains($html, 'Sourdough LIVE'), $html);
check('a draft, a waiting and a disabled course of the same teacher are absent', !str_contains($html, 'DRAFT') && !str_contains($html, 'WAITING') && !str_contains($html, 'DISABLED'), $html);
check('another teacher\'s course is absent', !str_contains($html, 'TARA'));
check('the About text is plain, with its paragraphs', str_contains($html, 'I bake bread &amp; more.') && str_contains($html, 'Second part.') && !str_contains($html, '<b>'), $html);
check('the name is escaped', str_contains($html, '<h1>Tess Bake</h1>'), $html);
check('no e-mail anywhere', !str_contains($html, '@example.test') && !str_contains($html, 'secret'), $html);
check('the two enrolments show in the counts', preg_match('~<dt>Enrolments</dt><dd>2</dd>~', $html) === 1, $html);
check('initials stand in for the missing photo', str_contains($html, 'lms-tp-initials'));
osc_set_preference('show_students', '0', 'lms');
scratchdb_forget_cache();
osc_reset_preferences();
Plugin::reset();
check('the enrolment count is hidden when the setting is off', !str_contains((string) page_html('tess'), '<dt>Enrolments</dt>'));
osc_set_preference('show_students', '1', 'lms');
scratchdb_forget_cache();
osc_reset_preferences();

harness_section('the byline from the real user table');
$box   = mindstellar\lms\Front\CourseBox::view($live, 0, 'https://example.test/item/' . $live);
$boxed = mindstellar\lms\Front\CourseBox::html((array) $box);
pin('the course box names the teacher and links the page', array('Tess Bake', true), array($box['teacher'] ?? '', str_contains($box['teacherUrl'] ?? '', 'tess')));
check('the box HTML has the name and no e-mail', str_contains($boxed, 'Tess Bake') && !str_contains($boxed, 'secret'), $boxed);
mindstellar\lms\Api::reset();
$api = mindstellar\lms\Api::value($live, 0);
pin('the course API names the teacher and the page', array('Tess Bake', true), array($api['teacher'] ?? '', str_contains($api['teacher_url'] ?? '', 'tess')));
check('the course API has no e-mail', !str_contains((string) json_encode($api), 'secret'), json_encode($api));
$cards = mindstellar\lms\Front\ContinueLearning::html(mindstellar\lms\Front\ContinueLearning::mine($stu[0])['cards']);
check('a student\'s card names the teacher, with no e-mail', str_contains($cards, 'Tess Bake') && !str_contains($cards, 'secret'), $cards);

harness_section('role taken away');
$html = (string) page_html('gone');
check('still shown while a live teacher course remains', str_contains($html, 'LIVEGONE'), $html);
$admin->query("UPDATE {$p}t_item SET b_enabled = 0 WHERE pk_i_id = {$goneC}");
scratchdb_forget_cache();
pin('and 404 once that course is off the shop', null, page_html('gone'));

harness_section('the headline post');
$url = fn (int $user) => Profile::real()->headline($user);
$r   = teach($tess, Routes::PROFILE_SAVE, 'POST', true, array('headline' => ' Baker <b>and</b> teacher ', 'user' => $tara));
pin('a teacher saves and goes to the Teaching home', array(302, true), array($r['status'], str_contains($r['location'], 'lms-teach') || $r['status'] === 302));
pin('the headline is stored as text', 'Baker &lt;b&gt;and&lt;/b&gt; teacher', $url($tess));
pin('a posted user id is ignored', '', $url($tara));
check('the page prints it escaped', str_contains((string) page_html('tess'), 'Baker &lt;b&gt;and&lt;/b&gt; teacher'));
$r = teach($tess, Routes::PROFILE_SAVE, 'POST', false, array('headline' => 'No token'));
pin('no token, no change', 'Baker &lt;b&gt;and&lt;/b&gt; teacher', $url($tess));
$r = teach($tess, Routes::PROFILE_SAVE, 'GET', true, array('headline' => 'By GET'));
pin('GET changes nothing', 'Baker &lt;b&gt;and&lt;/b&gt; teacher', $url($tess));
$r = teach($mo, Routes::PROFILE_SAVE, 'POST', true, array('headline' => 'Member'));
pin('a member gets 404 and keeps nothing', array(404, ''), array($r['status'], $url($mo)));
$r = teach($gone, Routes::PROFILE_SAVE, 'POST', true, array('headline' => 'Former'));
pin('a user whose role was taken away gets 404', array(404, ''), array($r['status'], $url($gone)));
$r = teach(0, Routes::PROFILE_SAVE, 'POST', true, array('headline' => 'Visitor'));
check('a visitor is sent to sign in', $r['status'] === 302 && $url(0) === '');
$home = teach($tess, Routes::HOME);
check('the home shows the card with the saved headline and a link to the page', str_contains($home['body'], 'Your teacher page') && str_contains($home['body'], 'Baker &lt;b&gt;and&lt;/b&gt; teacher') && str_contains($home['body'], 'username=tess'), $home['body']);

harness_section('privacy');
$export = Privacy::export(array(), $tess)['data'][Privacy::TEACHER_SECTION]['rows'][0] ?? array();
pin('the export holds the headline and the own courses', array('Baker <b>and</b> teacher', array($live, $draft, $waiting, $disabled)), array($export['headline'] ?? null, array_values(array_intersect(array($live, $draft, $waiting, $disabled), array_column($export['courses'] ?? array(), 'course_id')))));
check('and nothing of another teacher', !str_contains((string) json_encode($export), 'Knife') && !str_contains((string) json_encode($export), 'secret'));
Privacy::erase($tess);
pin('erase removes the headline', '', Profile::real()->headline($tess));
pin('and leaves another teacher\'s alone', 0, count(Plugin::store()->getMany(Profile::GROUP, array((string) $tess))));

exit(harness_result());
