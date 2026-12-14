<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Every teacher web route and every ext/lms/teach API route, asked by teacher A, teacher B, a member, a visitor and a
 * teacher whose role was taken away, about teacher A's course, lesson, quiz and students. Only A gets A's data, posts by
 * anyone else change nothing, and no raw answer holds a student's e-mail, phone, address or order id.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-idor.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\api\ApiServices;
use mindstellar\api\auth\UserRows;
use mindstellar\api\identity\WebIdentity;
use mindstellar\api\read\SiteFacts;
use mindstellar\api\Request;
use mindstellar\api\Response;
use mindstellar\apikey\ApiKeys;
use mindstellar\apikey\ApiSettings;
use mindstellar\apikey\KeyOwner;
use mindstellar\apikey\Scopes;
use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Api as TeachApi;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\ReviewActions;
use mindstellar\lms\Teacher\Routes;
use mindstellar\model\ApiCredential;
use mindstellar\utility\SystemClock;

$database = 'osc_lms_teach_idor_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One web request in a child process, as $user (0 = nobody).
 *
 * @param array<string,mixed> $fields
 * @param array<string,mixed> $query
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed}
 */
function idor_web(int $user, string $route, string $id = '', string $method = 'GET', bool $token = true, array $fields = array(), array $query = array()): array
{
    global $database, $lmsPlugins;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg($id) . ' ' . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg((string) json_encode($query === array() ? new stdClass() : $query)) . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/^LMS_RESULT (.*)$/m', $out, $m) === 1 && is_array($r = json_decode($m[1], true))) {
        return $r;
    }

    return array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null);
}

harness_section('fixtures');
$tess  = seed_user($admin, 'tess', 'tess@teacher.example');
$tara  = seed_user($admin, 'tara', 'tara@teacher.example');
$tim   = seed_user($admin, 'tim', 'tim@teacher.example');
$plain = seed_user($admin, 'plain', 'plain@member.example');
foreach (array($tess, $tara, $tim) as $id) {
    lms_teacher_give($id, $boss);
}
$mine  = lms_teacher_draft($tess, $cat, 'Bread IDORA');
$other = lms_teacher_draft($tara, $cat, 'Knives IDORB');
$timC  = lms_teacher_draft($tim, $cat, 'Pasta IDORT');
$lessons = Plugin::lessons();
$lesson  = $lessons->create($mine, Lesson::LESSON, 'Starter IDORA');
$quiz    = $lessons->create($mine, Lesson::QUIZ, 'Crumb quiz IDORA');
$course  = Plugin::courses()->find($mine);
$course->sections = array(array('id' => 1, 'title' => 'Section IDORA', 'items' => array($lesson->id, $quiz->id)));
$course->state    = Course::LIVE;
Plugin::courses()->save($course);
(new ListingService())->enable($mine);
$theirs = $lessons->create($other, Lesson::LESSON, 'Sharpen IDORB');
$tc     = Plugin::courses()->find($other);
$tc->sections = array(array('id' => 1, 'title' => 'Knives', 'items' => array($theirs->id)));
Plugin::courses()->save($tc);
Profile::real()->saveHeadline($tess, 'Baker IDORA');
scratchdb_forget_cache();
Plugin::reset();

// Students with contact data and order ids a teacher must never read.
$seats   = new DbEnrolmentStore();
$secrets = array('secret.example', '555-0199', 'Hidden Street', '9Z9 ZIP');
$seatIds = array();
$kids    = array();
foreach (array('Ann Ames', 'Bob Bell') as $i => $name) {
    $uid = seed_user($admin, 'kid' . $i, 'kid' . $i . '@secret.example');
    $admin->query("UPDATE {$p}t_user SET s_name = '{$name}', s_phone_mobile = '555-0199{$i}', s_phone_land = '555-0199{$i}', s_address = '{$i} Hidden Street', s_zip = '9Z9 ZIP' WHERE pk_i_id = {$uid}");
    $kids[]    = $uid;
    $order     = 864209751 + $i;
    $secrets[] = (string) $order;
    $seatIds[] = $seats->insert($uid, $mine, $order, time())->id;
}
$foreignKid = seed_user($admin, 'fk', 'fk@secret.example');
$secrets[]  = '864209799';
$foreign    = $seats->insert($foreignKid, $other, 864209799, time())->id;
$timSeat    = $seats->insert($foreignKid, $timC, null, time())->id;
Plugin::enrolments()->mark($kids[0], $mine, $lesson->id, true);
scratchdb_forget_cache();
lms_teacher_take($tim, $boss);
Plugin::reset();
$seat = $seatIds[0];

/** The first secret a body holds, or ''. */
$leak = static function (string $body) use ($secrets): string {
    foreach ($secrets as $secret) {
        if (str_contains($body, $secret)) {
            return $secret;
        }
    }

    return '';
};
/** Teacher A's own words, which nobody else may read on a teacher route. */
$aData = static fn (string $body): bool => str_contains($body, 'IDORA') || str_contains($body, 'Ann Ames') || str_contains($body, 'Bob Bell');

/** What a post may not change: A's course, lessons, drafts, headline and product, and the product count. */
$snapshot = static function () use ($admin, $p, $mine, $tess): string {
    $rows = array();
    foreach (array(
        "SELECT s_group, s_key, s_value FROM {$p}t_key_value WHERE s_group LIKE 'lms\\_%' AND NOT (s_group = 'lms_teacher' AND s_key <> '{$tess}') ORDER BY s_group, s_key",
        "SELECT s_title, s_description FROM {$p}t_item_description WHERE fk_i_item_id = {$mine}",
        "SELECT fk_i_user_id, b_enabled, b_active, i_price FROM {$p}t_item WHERE pk_i_id = {$mine}",
        "SELECT COUNT(*) FROM {$p}t_item",
    ) as $sql) {
        $rows[] = $admin->query($sql)->fetch_all();
    }

    return (string) json_encode($rows);
};

harness_section('the web pages');
$gets = array(
    'home'                => array(Routes::HOME, '', array()),
    'courses'             => array(Routes::COURSES, '', array()),
    'students'            => array(Routes::STUDENTS, '', array()),
    'students of A\'s course' => array(Routes::STUDENTS, '', array('course' => (string) $mine)),
    'A\'s student'        => array(Routes::STUDENTS, '', array('student' => (string) $seat)),
    'A\'s course details' => array(Routes::COURSE, (string) $mine, array()),
    'A\'s outline'        => array(Routes::OUTLINE, (string) $mine, array()),
    'A\'s lesson'         => array(Routes::LESSON, (string) $lesson->id, array()),
    'A\'s quiz'           => array(Routes::QUIZ, (string) $quiz->id, array()),
);
$lists  = array('home', 'courses', 'students');
$actors = array('teacher A' => $tess, 'teacher B' => $tara, 'a member' => $plain, 'a visitor' => 0, 'role taken away' => $tim);
foreach ($gets as $label => [$route, $id, $query]) {
    foreach ($actors as $who => $user) {
        $r    = idor_web($user, $route, $id, 'GET', true, array(), $query);
        $name = $who . ', ' . $label;
        $leaked = $leak($r['body']);
        check($name . ': no e-mail, phone, address or order id', $leaked === '', $leaked);
        if ($who === 'teacher A') {
            check($name . ': 200 with A\'s data, never stored', $r['status'] === 200 && in_array('Cache-Control: private, no-store', $r['sent'], true)
                && ($label === 'home' || $aData($r['body'])), json_encode(array($r['status'], $r['sent'], $r['error'])));
            continue;
        }
        check($name . ': none of A\'s data', !$aData($r['body']), substr($r['body'], 0, 400));
        if ($who === 'a visitor') {
            pin($name . ': sent to sign in', 302, $r['status']);
        } elseif ($who === 'role taken away') {
            check($name . ': the closed line', $r['status'] === 200 && str_contains($r['body'], 'no longer have the teacher role'), (string) $r['status']);
        } elseif ($who === 'teacher B' && in_array($label, $lists, true)) {
            pin($name . ': B\'s own page', 200, $r['status']);
        } else {
            pin($name . ': 404', 404, $r['status']);
        }
    }
}

harness_section('the posts');
$posts = array(
    'course save'  => array(Routes::COURSE_SAVE, array('id' => (string) $mine, 'title' => 'Taken over', 'description' => 'Taken', 'category' => (string) $cat, 'price' => '1', 'learn' => 'Taken')),
    'outline save' => array(Routes::OUTLINE_SAVE, array('course' => (string) $mine, 'do' => 'add-section')),
    'lesson save'  => array(Routes::CONTENT_SAVE, array('id' => (string) $lesson->id, 'type' => 'lesson', 'title' => 'Taken over', 'body' => '<p>Taken</p>')),
    'quiz save'    => array(Routes::CONTENT_SAVE, array('id' => (string) $quiz->id, 'type' => 'quiz', 'title' => 'Taken over', 'questions' => '[]')),
    'lesson remove' => array(Routes::OUTLINE_SAVE, array('course' => (string) $mine, 'do' => 'remove-' . $lesson->id, 'confirmed' => '1')),
    'discard'      => array(ReviewActions::ROUTE, array('id' => (string) $mine, 'do' => 'discard')),
    'headline'     => array(Routes::PROFILE_SAVE, array('headline' => 'Taken over', 'user' => (string) $tess)),
);
foreach ($posts as $label => [$route, $fields]) {
    foreach (array('teacher B' => $tara, 'a member' => $plain, 'a visitor' => 0, 'role taken away' => $tim) as $who => $user) {
        $base   = $snapshot();
        $r      = idor_web($user, $route, '', 'POST', true, $fields);
        $name   = $who . ', ' . $label;
        $leaked = $leak($r['body']);
        check($name . ': nothing of A\'s changed', $snapshot() === $base);
        check($name . ': no private data and none of A\'s', $leaked === '' && !$aData($r['body']), $leaked);
        if ($who === 'a visitor') {
            pin($name . ': sent to sign in', 302, $r['status']);
        } elseif ($who === 'teacher B' && $label === 'headline') {
            pin($name . ': saves B\'s own row only', array(302, 'Taken over'), array($r['status'], Profile::real()->headline($tara)));
        } else {
            pin($name . ': 404', 404, $r['status']);
        }
    }
    $base = $snapshot();
    $r    = idor_web($tess, $route, '', 'POST', false, $fields);
    check('teacher A without a token, ' . $label . ': refused, nothing changed', $snapshot() === $base && in_array('Probable invalid request.', $r['flash'], true), json_encode(array($r['status'], $r['flash'])));
}

$base = $snapshot();
idor_web($tess, Routes::PROFILE_SAVE, '', 'POST', true, array('headline' => 'Baker again IDORA'));
check('teacher A\'s own post does change the snapshot', $snapshot() !== $base);

harness_section('the API');
$scopes   = Scopes::fromHooks();
$services = static fn (): ApiServices => new ApiServices(
    new ApiSettings(true, userKeys: true, passwordGrant: true),
    $scopes,
    new ApiCredential(),
    new UserRows(),
    new SystemClock(),
    api_test_limiter(),
    new SiteFacts('en_US', array('en_US' => array('name' => 'English', 'direction' => 'ltr')))
);
$call = static function (string $path, ?string $token) use ($services): Response {
    $_GET = array();
    Params::init();
    WebIdentity::forget();

    return $services()->kernel()->handle(new Request('GET', 'v1/' . $path, array(), $token === null ? array() : array('Authorization' => 'Bearer ' . $token), '192.0.2.81', ''));
};
$key  = static fn (int $user): string => (new ApiKeys(new ApiCredential(), $scopes, new SystemClock()))->create('key', 'test key', array(TeachApi::SCOPE), KeyOwner::user($user))->token();
$keys = array('teacher A' => $key($tess), 'teacher B' => $key($tara), 'a member' => $key($plain), 'a visitor' => null, 'role taken away' => $key($tim));
$apiRoutes = array(
    'courses'           => 'ext/lms/teach/courses',
    'A\'s students'     => 'ext/lms/teach/courses/' . $mine . '/students',
    'A\'s student'      => 'ext/lms/teach/students/' . $seat,
);
foreach ($apiRoutes as $label => $path) {
    foreach ($keys as $who => $token) {
        $r      = $call($path, $token);
        $raw    = $r->prepare('GET')['body'];
        $name   = $who . ', ' . $label;
        $code   = $r->status() . ' ' . (string) ($r->body()['code'] ?? '');
        $leaked = $leak($raw);
        check($name . ': no e-mail, phone, address or order id', $leaked === '', $leaked);
        if ($who === 'teacher A') {
            check($name . ': 200 with A\'s data', $r->status() === 200 && $aData($raw), $code);
            pin($name . ': never stored', 'private, no-store', $r->header('Cache-Control'));
            continue;
        }
        check($name . ': none of A\'s data', !$aData($raw), $raw);
        if ($who === 'a visitor') {
            pin($name, '401 unauthorized', $code);
        } elseif ($who === 'teacher B' && $label === 'courses') {
            check($name . ': B\'s own list', $r->status() === 200 && str_contains($raw, 'IDORB'), $code);
        } else {
            pin($name, '404 not_found', $code);
        }
    }
}
pin('teacher A with B\'s student', 404, $call('ext/lms/teach/students/' . $foreign, $keys['teacher A'])->status());
pin('role taken away with their own student', 404, $call('ext/lms/teach/students/' . $timSeat, $keys['role taken away'])->status());

exit(harness_result());
