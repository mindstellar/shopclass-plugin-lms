<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The ext/lms routes behind core's own API kernel on a real database: core accepts all four,
 * a call needs a user's credential holding the scope, a real call marks a lesson, and no answer may be stored.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/api.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
$lmsLog = tempnam(sys_get_temp_dir(), 'lms-api-log');
register_shutdown_function(static function () use ($lmsPlugins, $lmsLog): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
    @unlink($lmsLog);
});
define('PLUGINS_PATH', $lmsPlugins);
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\api\ApiServices;
use mindstellar\api\auth\UserRows;
use mindstellar\api\identity\WebIdentity;
use mindstellar\api\InternalClient;
use mindstellar\api\read\SiteFacts;
use mindstellar\api\Request;
use mindstellar\api\Response;
use mindstellar\api\schema\Validator;
use mindstellar\apikey\ApiKeys;
use mindstellar\apikey\ApiSettings;
use mindstellar\apikey\KeyOwner;
use mindstellar\apikey\Scopes;
use mindstellar\lms\Api;
use mindstellar\lms\ApiRoutes;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\model\ApiCredential;
use mindstellar\utility\SystemClock;

$database = 'osc_lms_api_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
ini_set('error_log', $lmsLog);
$t = DB_TABLE_PREFIX . 't_lms_enrolment';
require_once ABS_PATH . 'oc-includes/osclass/helpers/hSecurity.php';

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat    = seed_category($admin, 'Courses', null, $locale);
$seller = seed_user($admin, 'school', 'school@example.test');
$tom    = seed_user($admin, 'tom', 'tom@example.test');
$ann    = seed_user($admin, 'ann', 'ann@example.test');
$boss   = api_admin_seed_admin($admin, 'boss');
$item   = seed_item($admin, $cat, $seller, 'Spreadsheets for Everyday Work', 39.0);
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_user SET s_password = '" . $admin->real_escape_string(osc_hash_password('tom-secret-1')) . "' WHERE pk_i_id = {$tom}");
scratchdb_forget_cache();
Plugin::reset();

$kv      = new KvStore();
$courses = new Courses($kv);
$lessons = new Lessons($kv);
$a       = $lessons->create($item, Lesson::LESSON, 'First steps');
$a->body = '<p>BODY-A</p>';
$lessons->save($a);
$b       = $lessons->create($item, Lesson::LESSON, 'Later');
$b->drip = 7;
$lessons->save($b);
$q       = $lessons->create($item, Lesson::QUIZ, 'Check');
$q->quiz = array('intro' => '', 'pass' => 50, 'attempts' => 0, 'shuffle' => false, 'reveal' => true, 'questions' => array(
    array('id' => 101, 'type' => 'bool', 'text' => 'QTEXT-ONE', 'options' => array(array('id' => 111, 'text' => 'OPT-YES', 'right' => true), array('id' => 112, 'text' => 'OPT-NO', 'right' => false))),
));
$lessons->save($q);
$course  = $courses->create($item);
$course->certificate = true;
$course->sections    = array(array('id' => 1, 'title' => 'One', 'items' => array($a->id, $b->id, $q->id)));
$courses->save($course);
Plugin::reset();
$seat = (new DbEnrolmentStore())->insert($tom, $item, null, time() - 60);
$row  = static fn (): array => (array) $admin->query("SELECT i_done, s_progress FROM {$t} WHERE pk_i_id = {$seat->id}")->fetch_assoc();

harness_section('core accepts the routes');
Api::register();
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
/** fn(method, path, ?body, ?token): Response, one kernel per call as one request has one. */
$call = static function (string $method, string $path, ?array $body = null, ?string $token = null) use ($services): Response {
    $headers = $token === null ? array() : array('Authorization' => 'Bearer ' . $token);
    if ($body !== null) {
        $headers['Content-Type'] = 'application/json';
    }
    $_GET = array();
    Params::init();
    WebIdentity::forget();

    return $services()->kernel()->handle(new Request($method, 'v1/' . $path, array(), $headers, '192.0.2.71', $body === null ? '' : (string) json_encode($body)));
};
$key   = static fn (KeyOwner $owner, array $held): string => (new ApiKeys(new ApiCredential(), $scopes, new SystemClock()))->create('key', 'test key', $held, $owner)->token();
$code  = static fn (Response $r): string => $r->status() . ' ' . (string) ($r->body()['code'] ?? '');
$cache = static fn (Response $r, string $method = 'GET'): string => (string) ($r->prepare($method)['headers']['Cache-Control'] ?? '');

$paths = array(
    array('GET', 'ext/lms/courses', '/ext/lms/courses'),
    array('GET', 'ext/lms/courses/' . $item, '/ext/lms/courses/{id}'),
    array('GET', 'ext/lms/lessons/' . $a->id, '/ext/lms/lessons/{id}'),
    array('POST', 'ext/lms/lessons/' . $a->id . '/complete', '/ext/lms/lessons/{id}/complete'),
);
$bare = array();
foreach ($paths as [$method, $path]) {
    $bare[$method . ' ' . $path] = $call($method, $path);
}
pin('nothing was refused or logged', '', trim((string) file_get_contents($lmsLog)));
$doc = $call('GET', 'openapi.json')->body();
foreach ($paths as [$method, , $shown]) {
    check('the OpenAPI document lists ' . $method . ' ' . $shown, isset($doc['paths'][$shown][strtolower($method)]));
}
pin('with the LMS tag and the read scope', array(array('LMS'), true), array($doc['paths']['/ext/lms/courses']['get']['tags'] ?? null, str_contains((string) json_encode($doc['paths']['/ext/lms/courses']['get']), ApiRoutes::READ)));
check('the schemas are components named ExtLms…', isset($doc['components']['schemas']['ExtLmsCourse'], $doc['components']['schemas']['ExtLmsOutline'], $doc['components']['schemas']['ExtLmsLesson'], $doc['components']['schemas']['ExtLmsMark'], $doc['components']['schemas']['ExtLmsMarked']));

harness_section('who may call');
foreach ($bare as $label => $r) {
    pin($label . ' without a credential', '401 unauthorized', $code($r));
    pin($label . ' without a credential: never stored', 'private, no-store', $cache($r, explode(' ', $label)[0]));
}
$userMay = $scopes->allowedFor('key', KeyOwner::user($tom));
check('a user key may hold both scopes', in_array(ApiRoutes::READ, $userMay, true) && in_array(ApiRoutes::WRITE, $userMay, true));
check('a user token may hold both scopes', array_intersect(array(ApiRoutes::READ, ApiRoutes::WRITE), $scopes->allowedFor('user', KeyOwner::user($tom))) === array(ApiRoutes::READ, ApiRoutes::WRITE));
check('a web session holds both scopes', array_intersect(array(ApiRoutes::READ, ApiRoutes::WRITE), $scopes->allowedFor('session', KeyOwner::user($tom))) === array(ApiRoutes::READ, ApiRoutes::WRITE));
check('a public key cannot hold them', array_intersect(array(ApiRoutes::READ, ApiRoutes::WRITE), $scopes->allowedFor('public', KeyOwner::user($tom))) === array());
$tomKey   = $key(KeyOwner::user($tom), array(ApiRoutes::READ, ApiRoutes::WRITE));
$readOnly = $key(KeyOwner::user($tom), array(ApiRoutes::READ));
$other    = $key(KeyOwner::user($tom), array('listings:read'));
$annKey   = $key(KeyOwner::user($ann), array(ApiRoutes::READ, ApiRoutes::WRITE));
$bossKey  = $key(KeyOwner::admin($boss), $scopes->allowedFor('key', KeyOwner::admin($boss)));
foreach ($paths as [$method, $path]) {
    $r = $call($method, $path, null, $other);
    pin($method . ' ' . $path . ' with a key of other scopes', '403 insufficient_scope', $code($r));
    pin($method . ' ' . $path . ' with a key of other scopes: never stored', 'private, no-store', $cache($r, $method));
    pin($method . ' ' . $path . ' with an admin key', '403 wrong_credential', $code($call($method, $path, null, $bossKey)));
}
pin('a read-only key cannot mark', '403 insufficient_scope', $code($call('POST', 'ext/lms/lessons/' . $a->id . '/complete', null, $readOnly)));
pin('and nothing was written', array('0', null), array((string) $row()['i_done'], $row()['s_progress']));

harness_section('real calls with a user key');
$validator = new Validator();
$schemas   = ApiRoutes::schemas();
$fits      = static fn (string $name, mixed $data): array => $validator->check($schemas[$name], json_decode((string) json_encode($data), true));
$list = $call('GET', 'ext/lms/courses', null, $tomKey);
pin('courses', array('200 ', array($item), 'active', 0, 3), array($code($list), array_column($list->body()['data'], 'id'), $list->body()['data'][0]['status'], $list->body()['data'][0]['done'], $list->body()['data'][0]['total']));
pin('courses fits its schema', array(), $fits('Course', $list->body()['data'][0]));
$outline = $call('GET', 'ext/lms/courses/' . $item, null, $tomKey);
pin('course outline', array('200 ', array($a->id, $b->id, $q->id), array('open', 'locked', 'open'), $a->id), array($code($outline), array_column($outline->body()['data']['sections'][0]['items'], 'id'), array_column($outline->body()['data']['sections'][0]['items'], 'state'), $outline->body()['data']['resume_lesson']));
pin('the outline fits its schema', array(), $fits('Outline', $outline->body()['data']));
$lesson = $call('GET', 'ext/lms/lessons/' . $a->id, null, $tomKey);
pin('lesson', array('200 ', 'First steps', '<p>BODY-A</p>', false), array($code($lesson), $lesson->body()['data']['title'], $lesson->body()['data']['body'], $lesson->body()['data']['done']));
pin('the lesson fits its schema', array(), $fits('Lesson', $lesson->body()['data']));
$quiz = $call('GET', 'ext/lms/lessons/' . $q->id, null, $tomKey);
pin('a quiz', array('200 ', 'quiz', 1), array($code($quiz), $quiz->body()['data']['type'], $quiz->body()['data']['questions']));
check('a quiz has no question, option or answer', !str_contains((string) json_encode($quiz->body()), 'QTEXT') && !str_contains((string) json_encode($quiz->body()), 'OPT-') && !str_contains((string) json_encode($quiz->body()), '"right"'));
$locked = $call('GET', 'ext/lms/lessons/' . $b->id, null, $tomKey);
pin('a locked lesson', array('403 ext_lms_locked', 'This lesson is not open yet.', array('id' => $b->id, 'title' => 'Later')), array($code($locked), $locked->body()['title'], $locked->body()['lesson']));
check('with the date it opens', strtotime((string) $locked->body()['opens_at']) > time() + 5 * 86400);
pin('a locked lesson cannot be marked', '403 ext_lms_locked', $code($call('POST', 'ext/lms/lessons/' . $b->id . '/complete', null, $tomKey)));
$strip   = static function (Response $r): array {
    $body = (array) $r->body();
    unset($body['instance']);

    return $body;
};
$noSeat  = $call('GET', 'ext/lms/lessons/' . $a->id, null, $annKey);
$missing = $call('GET', 'ext/lms/lessons/999999', null, $annKey);
pin('no seat', '404 not_found', $code($noSeat));
pin('no seat and no lesson answer the same body', json_encode($strip($missing)), json_encode($strip($noSeat)));
pin('another user\'s course', '404 not_found', $code($call('GET', 'ext/lms/courses/' . $item, null, $annKey)));
pin('another user\'s list is empty', array(), $call('GET', 'ext/lms/courses', null, $annKey)->body()['data']);
pin('another user cannot mark', '404 not_found', $code($call('POST', 'ext/lms/lessons/' . $a->id . '/complete', null, $annKey)));
pin('and nothing was written', array('0', null), array((string) $row()['i_done'], $row()['s_progress']));
foreach (array('courses' => $list, 'outline' => $outline, 'lesson' => $lesson, 'quiz' => $quiz, 'locked' => $locked, 'no seat' => $noSeat) as $label => $r) {
    pin($label . ': never stored', 'private, no-store', $cache($r));
}

harness_section('a real call marks a lesson');
$marked = $call('POST', 'ext/lms/lessons/' . $a->id . '/complete', null, $tomKey);
pin('mark, with no body', array('200 ', array('done' => 1, 'total' => 3, 'completed' => false, 'lesson_done' => true)), array($code($marked), $marked->body()['data']));
pin('the answer fits its schema', array(), $fits('Marked', $marked->body()['data']));
pin('never stored', 'private, no-store', $cache($marked, 'POST'));
pin('the row changed', array('1', array($a->id)), array((string) $row()['i_done'], array_keys((array) json_decode((string) $row()['s_progress'], true))));
$first = $row();
pin('again', array('done' => 1, 'total' => 3, 'completed' => false, 'lesson_done' => true), $call('POST', 'ext/lms/lessons/' . $a->id . '/complete', array('done' => true), $tomKey)->body()['data']);
check('again: the row is the same', $first === $row());
pin('the lesson reads done', true, $call('GET', 'ext/lms/lessons/' . $a->id, null, $tomKey)->body()['data']['done']);
pin('un-mark', array('done' => 0, 'total' => 3, 'completed' => false, 'lesson_done' => false), $call('POST', 'ext/lms/lessons/' . $a->id . '/complete', array('done' => false), $tomKey)->body()['data']);
pin('the row changed back', array('0', null), array((string) $row()['i_done'], $row()['s_progress']));
pin('a body with an unknown field', '422 validation_failed', $code($call('POST', 'ext/lms/lessons/' . $a->id . '/complete', array('lesson' => $b->id), $tomKey)));
pin('a quiz cannot be marked', '404 not_found', $code($call('POST', 'ext/lms/lessons/' . $q->id . '/complete', null, $tomKey)));
(new DbEnrolmentStore())->setStatus($seat->id, 'revoked', null);
Plugin::reset();
pin('revoked: lesson', '404 not_found', $code($call('GET', 'ext/lms/lessons/' . $a->id, null, $tomKey)));
pin('revoked: mark', '404 not_found', $code($call('POST', 'ext/lms/lessons/' . $a->id . '/complete', null, $tomKey)));
pin('revoked: outline', '404 not_found', $code($call('GET', 'ext/lms/courses/' . $item, null, $tomKey)));
pin('revoked: listed as ended', array('ended'), array_column($call('GET', 'ext/lms/courses', null, $tomKey)->body()['data'], 'status'));
pin('revoked: nothing was written', array('0', null), array((string) $row()['i_done'], $row()['s_progress']));
(new DbEnrolmentStore())->setStatus($seat->id, 'active', null);
Plugin::reset();

harness_section('the student count on a listing');
$store = new DbEnrolmentStore();
pin('one active seat', array($item => 1), $store->countActive(array($item)));
$annSeat = $store->insert($ann, $item, null, time());
pin('two active seats', array($item => 2), $store->countActive(array($item, $item)));
$store->setStatus($annSeat->id, 'revoked', null);
pin('a revoked seat is not counted, and a course with no seat is left out', array($item => 1), $store->countActive(array($item, $item + 999)));
pin('no course, no read', array(), $store->countActive(array()));
$plan = (array) $admin->query("EXPLAIN SELECT fk_i_item_id AS item, COUNT(*) AS n FROM {$t} WHERE fk_i_item_id IN ({$item}, " . ($item + 999) . ") AND s_status = 'active' GROUP BY fk_i_item_id")->fetch_assoc();
pin('the count reads the item and status key', 'idx_lms_enrolment_item_status', $plan['key'] ?? null);
$store->setStatus($annSeat->id, 'active', null);
$course          = $courses->find($item);
$course->teacher = 'Priya Raman';
$course->learn   = array('Build a budget');
$courses->save($course);
Plugin::reset();
Api::reset();
/** A listings read through the kernel that asks only for the id and the plugin fields. */
$listing = static function (string $path) use ($services, $other): array {
    $_GET = array();
    Params::init();
    WebIdentity::forget();

    return (array) $services()->kernel()->handle(new Request('GET', 'v1/' . $path, array('fields' => 'id,ext'), array('Authorization' => 'Bearer ' . $other), '192.0.2.71', ''))->body();
};
$single = $listing('listings/' . $item)['data']['ext']['lms']['course'] ?? null;
pin('a single listing read carries the count, teacher and points', array(2, 'Priya Raman', array('Build a budget')), array($single['students'] ?? null, $single['teacher'] ?? null, $single['learn'] ?? null));
check('and no free lesson link without a preview lesson', is_array($single) && !array_key_exists('preview_url', $single));
Api::reset();
$rows = $listing('listings')['data'] ?? array();
$row1 = array_values(array_filter($rows, static fn (array $one): bool => $one['id'] === $item))[0]['ext']['lms']['course'] ?? null;
pin('a list read carries the same teacher and count', array('Priya Raman', 2), array($row1['teacher'] ?? null, $row1['students'] ?? null));
$after = $listing('listings/' . $item)['data']['ext']['lms']['course'] ?? null;
pin('and a single read after it still has the count', 2, $after['students'] ?? null);
osc_set_preference('show_students', '0', 'lms', 'BOOLEAN');
scratchdb_forget_cache();
Api::reset();
$off = $listing('listings/' . $item)['data']['ext']['lms']['course'] ?? null;
check('with the setting off a single read has no count', is_array($off) && !array_key_exists('students', $off), (string) json_encode($off));
Api::reset();
$offRow = array_values(array_filter($listing('listings')['data'] ?? array(), static fn (array $one): bool => $one['id'] === $item))[0]['ext']['lms']['course'] ?? null;
check('and a list read has none either', is_array($offRow) && !array_key_exists('students', $offRow), (string) json_encode($offRow));
osc_delete_preference('show_students', 'lms');
scratchdb_forget_cache();
$store->setStatus($annSeat->id, 'revoked', null);
Plugin::reset();
Api::reset();

harness_section('a user token');
osc_set_preference('enabled_users', '1', 'osclass', 'BOOLEAN');
scratchdb_forget_cache();
$signIn = $call('POST', 'auth/token', array('grant_type' => 'password', 'username' => 'tom@example.test', 'password' => 'tom-secret-1'));
$token  = (string) ($signIn->body()['access_token'] ?? '');
$held   = explode(' ', (string) ($signIn->body()['scope'] ?? ''));
check('a sign-in that asks for no scope gets both', $token !== '' && in_array(ApiRoutes::READ, $held, true) && in_array(ApiRoutes::WRITE, $held, true), $code($signIn));
pin('the token reads', '200 ', $code($call('GET', 'ext/lms/courses', null, $token)));
pin('the token marks', array('200 ', '1'), array($code($call('POST', 'ext/lms/lessons/' . $a->id . '/complete', null, $token)), (string) $row()['i_done']));

harness_section('the web session, in process');
$client = new InternalClient($services()->kernel(), static fn () => InternalClient::callerFor($scopes, $tom, null), '192.0.2.72');
$mine   = $client->call('GET', 'ext/lms/courses');
pin('a signed-in page reads through InternalClient', array(200, array($item), 1), array($mine['status'], array_column($mine['body']['data'], 'id'), $mine['body']['data'][0]['done']));
pin('still marked not to be stored', 'private, no-store', $mine['headers']['Cache-Control'] ?? '');
$write = $client->call('POST', 'ext/lms/lessons/' . $a->id . '/complete', array(), array('done' => false));
pin('core refuses an in-process write for a session', array(403, 'wrong_credential'), array($write['status'], $write['body']['code'] ?? ''));
pin('and the mark stays', '1', (string) $row()['i_done']);
$guest = (new InternalClient($services()->kernel(), static fn () => InternalClient::callerFor($scopes, 0, null)))->call('GET', 'ext/lms/courses');
check('a visitor is refused', in_array($guest['status'], array(401, 403), true), (string) $guest['status']);

pin('nothing was logged on the way', '', trim((string) file_get_contents($lmsLog)));
exit(harness_result());
