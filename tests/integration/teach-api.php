<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The ext/lms/teach routes behind core's own API kernel on a real database: only the course's teacher gets an answer,
 * a key needs the teach scope, no answer carries an e-mail, phone, address or order id, and none may be stored.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-api.php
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
use mindstellar\api\schema\Validator;
use mindstellar\apikey\ApiKeys;
use mindstellar\apikey\ApiSettings;
use mindstellar\apikey\KeyOwner;
use mindstellar\apikey\Scopes;
use mindstellar\lms\ApiRoutes;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Api as TeachApi;
use mindstellar\model\ApiCredential;
use mindstellar\utility\SystemClock;

$database = 'osc_lms_teach_api_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

harness_section('fixtures');
$tess  = seed_user($admin, 'tess', 'tess@example.test');
$tara  = seed_user($admin, 'tara', 'tara@example.test');
$tim   = seed_user($admin, 'tim', 'tim@example.test');
$plain = seed_user($admin, 'plain', 'plain@example.test');
foreach (array($tess, $tara, $tim) as $id) {
    lms_teacher_give($id, $boss);
}
$mine   = lms_teacher_draft($tess, $cat, 'Bread at home');
$second = lms_teacher_draft($tess, $cat, 'Pastry basics');
$other  = lms_teacher_draft($tara, $cat, 'Knife skills');
$timC   = lms_teacher_draft($tim, $cat, 'Pasta');
$lessons = Plugin::lessons();
$one     = $lessons->create($mine, Lesson::LESSON, 'Starter');
$two     = $lessons->create($mine, Lesson::LESSON, 'Bake');
$quiz    = $lessons->create($mine, Lesson::QUIZ, 'Crumb quiz');
$quiz->quiz['pass'] = 80;
$lessons->save($quiz);
$course  = Plugin::courses()->find($mine);
$course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($one->id, $two->id, $quiz->id)));
$course->state    = Course::LIVE;
$course->editedAt = '2026-12-01 10:30:00';
Plugin::courses()->save($course);
$admin->query("UPDATE {$p}t_item SET b_enabled = 1, b_active = 1 WHERE pk_i_id = {$mine}");
$theirs = $lessons->create($other, Lesson::LESSON, 'Sharpening');
$tc     = Plugin::courses()->find($other);
$tc->sections = array(array('id' => 1, 'title' => 'Knives', 'items' => array($theirs->id)));
Plugin::courses()->save($tc);
scratchdb_forget_cache();
Plugin::reset();

$seats = new DbEnrolmentStore();
$kids  = array();
$names = array('Ann Ames', 'Bob Bell', 'Cy Cole');
foreach ($names as $i => $name) {
    $uid = seed_user($admin, 'kid' . $i, 'kid' . $i . '@secret.example');
    $admin->query("UPDATE {$p}t_user SET s_name = '" . $admin->real_escape_string($name) . "', s_phone_mobile = '555-010{$i}', s_address = '{$i} Hidden Street' WHERE pk_i_id = {$uid}");
    $seat = $seats->insert($uid, $mine, 770000 + $i, time());
    $admin->query("UPDATE {$p}t_lms_enrolment SET dt_enrolled = '2026-10-0" . ($i + 1) . " 08:00:00' WHERE pk_i_id = {$seat->id}");
    $kids[$name] = array('user' => $uid, 'seat' => $seat->id);
}
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'revoked', dt_completed = '2026-11-20 10:00:00' WHERE pk_i_id = " . $kids['Cy Cole']['seat']);
$foreignKid = seed_user($admin, 'fk', 'fk@secret.example');
$foreign    = $seats->insert($foreignKid, $other, 990001, time())->id;
$timSeat    = $seats->insert($foreignKid, $timC, 990002, time())->id;
Plugin::enrolments()->mark($kids['Ann Ames']['user'], $mine, $one->id, true);
$bobQuiz = (string) json_encode(array((string) $quiz->id => array('attempts' => 2, 'score' => 60, 'passed' => false)));
$admin->query("UPDATE {$p}t_lms_enrolment SET s_progress = '" . $admin->real_escape_string($bobQuiz) . "' WHERE pk_i_id = " . $kids['Bob Bell']['seat']);
scratchdb_forget_cache();
lms_teacher_take($tim, $boss);
Plugin::reset();
$ann = $kids['Ann Ames']['seat'];
$bob = $kids['Bob Bell']['seat'];
$cy  = $kids['Cy Cole']['seat'];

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
/** fn(path, ?token, query): Response, one kernel per call as one request has one. */
$call = static function (string $path, ?string $token = null, array $query = array()) use ($services): Response {
    $_GET = array();
    Params::init();
    WebIdentity::forget();

    return $services()->kernel()->handle(new Request('GET', 'v1/' . $path, $query, $token === null ? array() : array('Authorization' => 'Bearer ' . $token), '192.0.2.81', ''));
};
$key  = static fn (int $user, array $held): string => (new ApiKeys(new ApiCredential(), $scopes, new SystemClock()))->create('key', 'test key', $held, KeyOwner::user($user))->token();
$code = static fn (Response $r): string => $r->status() . ' ' . (string) ($r->body()['code'] ?? '');
$raw  = static fn (Response $r): string => $r->prepare('GET')['body'];
$clean = static function (string $body): bool {
    foreach (array('secret.example', 'example.test', '@', '555-010', 'Hidden Street', '770000', '770001', '770002', '990001', '990002') as $secret) {
        if (str_contains($body, $secret)) {
            return false;
        }
    }

    return true;
};

check('a user key may hold the teach scope', in_array(TeachApi::SCOPE, $scopes->allowedFor('key', KeyOwner::user($tess)), true));
$tessKey  = $key($tess, array(TeachApi::SCOPE));
$taraKey  = $key($tara, array(TeachApi::SCOPE));
$timKey   = $key($tim, array(TeachApi::SCOPE));
$plainKey = $key($plain, array(TeachApi::SCOPE));
$learner  = $key($tess, array(ApiRoutes::READ, ApiRoutes::WRITE));
$bossKey  = (new ApiKeys(new ApiCredential(), $scopes, new SystemClock()))->create('key', 'boss', $scopes->allowedFor('key', KeyOwner::admin($boss)), KeyOwner::admin($boss))->token();
$paths = array(
    'courses'  => 'ext/lms/teach/courses',
    'students' => 'ext/lms/teach/courses/' . $mine . '/students',
    'student'  => 'ext/lms/teach/students/' . $ann,
);

harness_section('the OpenAPI document');
$doc = $call('openapi.json')->body();
foreach (array('/ext/lms/teach/courses', '/ext/lms/teach/courses/{id}/students', '/ext/lms/teach/students/{id}') as $shown) {
    check('lists GET ' . $shown . ' with the teach scope', str_contains((string) json_encode($doc['paths'][$shown]['get'] ?? null), TeachApi::SCOPE));
}

harness_section('teacher A');
$validator = new Validator();
$schemas   = TeachApi::schemas();
$fits      = static fn (string $name, mixed $data): array => $validator->check($schemas[$name], json_decode((string) json_encode($data), true));
$list = $call($paths['courses'], $tessKey);
pin('own courses, newest first', array('200 ', array($second, $mine)), array($code($list), array_column($list->body()['data'], 'id')));
$row = $list->body()['data'][1];
pin('the live course', array('Bread at home', 'live', true, 2, '2026-12-01T10:30:00Z'), array($row['title'], $row['state'], $row['published'], $row['students'], $row['edited_at']));
pin('a draft', array('draft', false, 0, null), array($list->body()['data'][0]['state'], $list->body()['data'][0]['published'], $list->body()['data'][0]['students'], $list->body()['data'][0]['edited_at']));
pin('fits its schema', array(), $fits('TeachCourse', $row));

$page = $call($paths['students'], $tessKey);
pin('students, newest first, the revoked seat in', array('200 ', array('Cy Cole', 'Bob Bell', 'Ann Ames'), array('revoked', 'active', 'active')), array($code($page), array_column($page->body()['data'], 'name'), array_column($page->body()['data'], 'status')));
pin('Ann has done one of three', array(1, 3, false), array($page->body()['data'][2]['done'], $page->body()['data'][2]['total'], $page->body()['data'][2]['completed']));
pin('a finished seat has its finish date, an unfinished one null', array('2026-11-20T10:00:00Z', null), array($page->body()['data'][0]['completed_at'] ?? 'missing', array_key_exists('completed_at', $page->body()['data'][2]) ? $page->body()['data'][2]['completed_at'] : 'missing'));
pin('paging meta', array('page' => 1, 'per_page' => 20, 'total' => 3), $page->body()['meta']);
pin('no next page', null, $page->body()['links']['next']);
pin('a row fits its schema', array(), $fits('TeachStudent', $page->body()['data'][0]));
pin('enrolled at', '2026-10-01T08:00:00Z', $page->body()['data'][2]['enrolled_at']);
$found = $call($paths['students'], $tessKey, array('q' => 'bob'));
pin('find by name', array(array('Bob Bell'), 1), array(array_column($found->body()['data'], 'name'), $found->body()['meta']['total']));
pin('find by e-mail matches nothing', 0, $call($paths['students'], $tessKey, array('q' => 'kid1@secret'))->body()['meta']['total']);
foreach (range(1, 21) as $i) {
    $seats->insert(seed_user($admin, 'more' . $i, 'more' . $i . '@secret.example'), $mine, null, time());
}
scratchdb_forget_cache();
$first = $call($paths['students'], $tessKey);
pin('a first page of 24', array(20, array('page' => 1, 'per_page' => 20, 'total' => 24)), array(count($first->body()['data']), $first->body()['meta']));
$next = (string) $first->body()['links']['next'];
check('links to the next page', str_contains($next, 'ext/lms/teach/courses/' . $mine . '/students') && str_contains($next, 'page=2'), $next);
$last = $call($paths['students'], $tessKey, array('page' => '2'));
pin('the second page', array(4, array('page' => 2, 'per_page' => 20, 'total' => 24), null), array(count($last->body()['data']), $last->body()['meta'], $last->body()['links']['next']));
pin('a page past the end answers the last', 2, $call($paths['students'], $tessKey, array('page' => '9'))->body()['meta']['page']);
pin('page 0 is refused', '422 validation_failed', $code($call($paths['students'], $tessKey, array('page' => '0'))));

$student = $call('ext/lms/teach/students/' . $bob, $tessKey);
$data    = $student->body()['data'];
pin('one student', array('200 ', 'Bob Bell', $mine, 'active'), array($code($student), $data['name'], $data['course'], $data['status']));
$items = $data['sections'][0]['items'];
pin('the outline', array(array($one->id, $two->id, $quiz->id), array('todo', 'todo', 'todo')), array(array_column($items, 'id'), array_column($items, 'state')));
pin('the quiz best score and its pass mark', array('passed' => false, 'score' => 60, 'attempts' => 2, 'pass_mark' => 80), $items[2]['quiz']);
pin('a lesson has no quiz', null, $items[0]['quiz']);
pin('fits its schema', array(), $fits('TeachStudentDetail', $data));
$annOne = $call($paths['student'], $tessKey)->body()['data'];
pin('a done lesson is marked with its time', array('done', true), array($annOne['sections'][0]['items'][0]['state'], is_string($annOne['sections'][0]['items'][0]['done_at'])));
check('and the last lesson time is set', is_string($annOne['last_at']));
$cyData = $call('ext/lms/teach/students/' . $cy, $tessKey)->body()['data'];
pin('a revoked seat is shown with its status and finish date', array('revoked', '2026-11-20T10:00:00Z'), array($cyData['status'], $cyData['completed_at'] ?? 'missing'));

harness_section('nothing private, nothing stored');
foreach (array('courses' => $list, 'students' => $page, 'page 2' => $last, 'student' => $student) as $label => $r) {
    check($label . ': no e-mail, phone, address or order id in the raw body', $clean($raw($r)), $raw($r));
    pin($label . ': never stored', 'private, no-store', $r->header('Cache-Control'));
}

harness_section('who is refused');
$strip = static function (Response $r): string {
    $body = (array) $r->body();
    unset($body['instance']);

    return (string) json_encode($body);
};
$refusals = array(
    'teacher B with A\'s course'      => array('ext/lms/teach/courses/' . $mine . '/students', $taraKey),
    'teacher B with A\'s student'     => array('ext/lms/teach/students/' . $ann, $taraKey),
    'A with B\'s course'              => array('ext/lms/teach/courses/' . $other . '/students', $tessKey),
    'A with B\'s student'             => array('ext/lms/teach/students/' . $foreign, $tessKey),
    'a plain user: courses'           => array($paths['courses'], $plainKey),
    'a plain user: students'          => array($paths['students'], $plainKey),
    'a plain user: student'           => array($paths['student'], $plainKey),
    'role taken away: courses'        => array($paths['courses'], $timKey),
    'role taken away: own students'   => array('ext/lms/teach/courses/' . $timC . '/students', $timKey),
    'role taken away: own student'    => array('ext/lms/teach/students/' . $timSeat, $timKey),
    'a course that does not exist'    => array('ext/lms/teach/courses/999999/students', $tessKey),
    'a student that does not exist'   => array('ext/lms/teach/students/999999', $tessKey),
);
foreach ($refusals as $label => [$path, $token]) {
    $r = $call($path, $token);
    pin($label, '404 not_found', $code($r));
    check($label . ': nothing private in the body', $clean($raw($r)), $raw($r));
    pin($label . ': never stored', 'private, no-store', $r->prepare('GET')['headers']['Cache-Control'] ?? '');
}
pin('a foreign course reads as one that does not exist', $strip($call('ext/lms/teach/courses/999999/students', $taraKey)), $strip($call($paths['students'], $taraKey)));
pin('a foreign student reads as one that does not exist', $strip($call('ext/lms/teach/students/999999', $taraKey)), $strip($call($paths['student'], $taraKey)));
foreach ($paths as $label => $path) {
    pin($label . ' with a learner key', '403 insufficient_scope', $code($call($path, $learner)));
    pin($label . ' with an admin key', '403 wrong_credential', $code($call($path, $bossKey)));
    pin($label . ' with no credential', '401 unauthorized', $code($call($path)));
}

exit(harness_result());
