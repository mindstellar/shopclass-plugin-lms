<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The teacher pages against real core: the menu, the gate on each route, the Teaching home numbers, Courses I teach and
 * who may open which course. Each request runs in a process of its own (lib/teach-child.php) with the real role lookup.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-pages.php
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
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;

$database = 'osc_lms_teach_pages_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
osc_set_preference('dateFormat', 'j M Y');
scratchdb_forget_cache();
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One request in a child process.
 *
 * @param array<string,mixed> $fields
 * @param array<string,mixed> $query
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed}
 */
function teach(int $user, string $route, string $id = '', string $method = 'GET', bool $token = true, array $fields = array(), array $query = array()): array
{
    global $database, $lmsPlugins;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg($id) . ' ' . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg((string) json_encode($query)) . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null);
}

/** The number printed under a label of the home's stat boxes. */
function teach_stat(string $html, string $label): int
{
    return preg_match('~<dt>' . preg_quote($label, '~') . '</dt><dd>(\d+)</dd>~', $html, $m) === 1 ? (int) $m[1] : -1;
}

harness_section('fixtures');
$tess   = seed_user($admin, 'tess', 'tess@example.test');
$tara   = seed_user($admin, 'tara', 'tara@example.test');
$pam    = seed_user($admin, 'pam', 'pam@example.test');
$tim    = seed_user($admin, 'tim', 'tim@example.test');
$mo     = seed_user($admin, 'mo', 'mo@example.test');
$abe    = seed_user($admin, 'abe', 'abe@example.test');
$sam    = array();
foreach (array('s1', 's2', 's3', 's4') as $name) {
    $sam[] = seed_user($admin, $name, $name . '@example.test');
}
foreach (array($tess, $tara, $pam, $tim) as $id) {
    lms_teacher_give($id, $boss);
}
(new \mindstellar\user\role\UserRoleStore())->put($abe, \mindstellar\lms\Teacher\Role::ID, \mindstellar\user\role\UserRoleStore::ASKED, 'Please', '2026-12-01 10:00:00');

$draftA = lms_teacher_draft($tess, $cat, 'Bread at home');
$draftB = lms_teacher_draft($tess, $cat, '<script>alert(1)</script>Dough');
$live   = lms_teacher_draft($tess, $cat, 'Sourdough');
$parked = lms_teacher_draft($tess, $cat, 'Parked course');
$taraC  = lms_teacher_draft($tara, $cat, 'Knife skills');
$timC   = lms_teacher_draft($tim, $cat, 'Pasta');
$given  = seed_item($admin, $cat, $tess, 'Given by the admin', 9.0);
$noOwn  = seed_item($admin, $cat, null, 'School course', 9.0);
$plain  = seed_item($admin, $cat, $tess, 'A plain product', 9.0);
Plugin::courses()->create($given);
Plugin::courses()->create($noOwn);
// Raw markup in a title, as an older row might hold it.
$admin->query("UPDATE {$p}t_item_description SET s_title = '<script>alert(1)</script>Dough' WHERE fk_i_item_id = {$draftB}");
$admin->query("UPDATE {$p}t_item SET i_price = NULL WHERE pk_i_id = {$draftA}");
$service = new ListingService();
foreach (array($live, $parked) as $id) {
    $approved = Plugin::courses()->find($id);
    $approved->state = Course::LIVE;
    Plugin::courses()->save($approved);
    $service->enable($id);
}
$admin->query("UPDATE {$p}t_item SET b_enabled = 0 WHERE pk_i_id = {$parked}");
scratchdb_forget_cache();
lms_teacher_take($tim, $boss);
$seats  = new DbEnrolmentStore();
$issued = array();
foreach ($sam as $user) {
    $issued[] = $seats->insert($user, $live, null, time());
}
$seats->insert($sam[0], $given, null, time());
$seats->setStatus($issued[3]->id, 'revoked', null);
pin('the enabled draft is live and the others are not', array('live', 'draft'), array(Plugin::courses()->find($live)->state, Plugin::courses()->find($draftA)->state));

$pages = array(Routes::HOME, Routes::COURSES, Routes::COURSE, Routes::OUTLINE);
$ids   = array(Routes::HOME => '', Routes::COURSES => '', Routes::COURSE => (string) $draftA, Routes::OUTLINE => (string) $draftA);

harness_section('the account menu');
$classes = static fn (int $user): array => (array) json_decode(teach($user, Routes::HOME, '', 'MENU')['body'], true);
$mine    = array_values(array_intersect($classes($tess), array('opt_lms_teach', 'opt_lms_teach_courses')));
pin('a teacher sees both entries', array('opt_lms_teach', 'opt_lms_teach_courses'), $mine);
pin('a member sees neither', array(), array_values(array_intersect($classes($mo), array('opt_lms_teach', 'opt_lms_teach_courses'))));
pin('a user whose role is only asked sees neither', array(), array_values(array_intersect($classes($abe), array('opt_lms_teach', 'opt_lms_teach_courses'))));
pin('a user whose role was taken away sees neither', array(), array_values(array_intersect($classes($tim), array('opt_lms_teach', 'opt_lms_teach_courses'))));
pin('a signed-out visitor sees neither', array(), array_values(array_intersect($classes(0), array('opt_lms_teach', 'opt_lms_teach_courses'))));

harness_section('every page: sign-in, 404, closed line, no-store');
foreach ($pages as $route) {
    $r = teach(0, $route, $ids[$route]);
    check($route . ': signed out is sent to sign in', $r['status'] === 302 && !str_contains($r['body'], 'Bread at home'), json_encode($r));
    $r = teach($mo, $route, $ids[$route]);
    pin($route . ': a member gets 404', 404, $r['status']);
    $r = teach($abe, $route, $ids[$route]);
    pin($route . ': a user whose role is only asked gets 404', 404, $r['status']);
    $r = teach($tim, $route, (string) $timC);
    check($route . ': the role taken away shows the closed line and not the title', $r['status'] === 200 && str_contains($r['body'], 'no longer have the teacher role') && !str_contains($r['body'], 'Pasta'), json_encode($r));
}
foreach (array(Routes::HOME, Routes::COURSES) as $route) {
    $r = teach($tess, $route);
    check($route . ': a teacher gets 200 with no-store', $r['status'] === 200 && in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode(array($r['status'], $r['sent'])));
}

harness_section('the home');
$r = teach($tess, Routes::HOME);
check('the drafts on the dashboard have no edit date', !str_contains($r['body'], 'Edited '));
pin('three people hold four active enrolments across two courses', array(2, 4), array(teach_stat($r['body'], 'Live courses'), teach_stat($r['body'], 'Enrolments')));
check('the drafts need you, with Edit', str_contains($r['body'], 'Bread at home') && substr_count($r['body'], '>Edit<') === 2 && !str_contains($r['body'], 'Knife skills'), substr($r['body'], 0, 600));
$r = teach($tara, Routes::HOME);
pin('another teacher: no live course, no student', array(0, 0), array(teach_stat($r['body'], 'Live courses'), teach_stat($r['body'], 'Enrolments')));
$newcomer = seed_user($admin, 'nia', 'nia@example.test');
lms_teacher_give($newcomer, $boss);
$r = teach($newcomer, Routes::HOME);
check('a teacher with no course sees the first-course line and nothing to do', str_contains($r['body'], 'Make your first course') && str_contains($r['body'], 'Nothing needs you.'), $r['body']);

harness_section('courses I teach');
$r = teach($tess, Routes::COURSES);
$html = $r['body'];
check('own courses are listed', str_contains($html, 'Bread at home') && str_contains($html, 'Sourdough') && str_contains($html, 'Given by the admin'));
check('another teacher\'s title is never in the page', !str_contains($html, 'Knife skills') && !str_contains($html, 'Pasta') && !str_contains($html, 'School course') && !str_contains($html, 'A plain product'));
check('a title with markup is escaped', !str_contains($html, '<script>alert(1)') && str_contains($html, '&lt;script&gt;alert(1)'), $html);
pin('chips: two drafts, a live course and the admin\'s course, one off the shop', array(2, 2, 1), array(substr_count($html, 'lms-t-draft'), substr_count($html, 'lms-t-live'), substr_count($html, 'lms-t-off')));
check('a draft with no price says so', str_contains($html, 'No price yet'));
check('Edit for the two drafts and the live course', substr_count($html, '>Edit<') === 3, (string) substr_count($html, '>Edit<'));
check('a new approval and a listing update do not mark a course edited', !str_contains($html, 'Edited '));
$edited = Plugin::courses()->find($live);
$edited->editedAt = '2026-12-09 12:00:00';
Plugin::courses()->save($edited);
pin('only the live edit is marked', 1, substr_count(teach($tess, Routes::COURSES)['body'], 'Edited '));
check('students of the live course', str_contains($html, '3 students'), $html);
$r = teach($tara, Routes::COURSES);
check('the other teacher sees only theirs', str_contains($r['body'], 'Knife skills') && !str_contains($r['body'], 'Bread at home'));

$newCourse = Plugin::courses()->find($taraC);
$newCourse->sendForReview('2026-12-09 12:00:00');
Plugin::courses()->save($newCourse);
$html = teach($tara, Routes::COURSES)['body'];
check('a waiting new course has no edit date', str_contains($html, 'Waiting for review') && !str_contains($html, 'Edited '));
$newCourse->returnToTeacher('Add a lesson');
Plugin::courses()->save($newCourse);
foreach ([Routes::HOME, Routes::COURSES] as $route) {
    $html = teach($tara, $route)['body'];
    check($route . ': a refused new course has no edit date', str_contains($html, 'Refused') && !str_contains($html, 'Edited '));
}
$newCourse->returnToTeacher();
Plugin::courses()->save($newCourse);

harness_section('twenty-one courses');
for ($i = 1; $i <= 21; $i++) {
    lms_teacher_draft($pam, $cat, 'Pam course ' . $i);
}
scratchdb_forget_cache();
$first  = teach($pam, Routes::COURSES);
$second = teach($pam, Routes::COURSES, '', 'GET', true, array(), array('iPage' => 2));
pin('page one holds 20 courses', 20, substr_count($first['body'], '<article class="lms-t-course">'));
pin('page two holds the last one', 1, substr_count($second['body'], '<article class="lms-t-course">'));
check('page one links to page two', str_contains($first['body'], 'iPage=2'));
$few = teach($tess, Routes::COURSES);
check('a request was measured', $first['statements'] > 0 && $few['statements'] > 0, json_encode(array($first['statements'], $few['statements'])));
pin('the same number of statements for 4 courses as for 20', $few['statements'], $first['statements']);

harness_section('course and outline routes');
foreach (array(Routes::COURSE, Routes::OUTLINE) as $route) {
    foreach (array('another teacher\'s draft' => $taraC, 'an admin-made course with no owner' => $noOwn, 'a product that is no course' => $plain, 'an id that is not there' => 999999) as $label => $id) {
        $r = teach($tess, $route, (string) $id);
        pin($route . ': ' . $label . ' answers 404', 404, $r['status']);
        check($route . ': ' . $label . ' shows no title', !str_contains($r['body'], 'Knife skills') && !str_contains($r['body'], 'School course'));
    }
    $r = teach($tess, $route, (string) $draftA);
    pin($route . ': an own draft answers 200', 200, $r['status']);
    $r = teach($tess, $route, (string) $live);
    pin($route . ': an own live course opens', 200, $r['status']);
    $r = teach($tess, $route, (string) $given);
    check($route . ': an own admin-made course is read only', $r['status'] === 302 && $r['flash'] !== array(), json_encode($r));
}
$r = teach($tess, Routes::COURSE, '0');
pin('a new course form is allowed', 200, $r['status']);
$r = teach($tess, Routes::OUTLINE, '0');
pin('there is no outline for a course that does not exist yet', 404, $r['status']);

exit(harness_result());
