<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The lesson and quiz editors' posts against core's real CSRF check, request reader and
 * key-value store on a scratch database: a post with no token saves nothing, a missing lesson
 * and a lesson of a removed course answer the same, a save keeps the stored course, and a
 * delete takes the key and the outline entry away.
 *
 * Skips (exit 0) when core or its scratch database is not there. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/content.php
 */

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 3) . '/shopclass', '/');
if (!is_file($core . '/tests/lib/api-admin-kit.php') || !is_file($core . '/oc-includes/vendor/autoload.php')) {
    echo "SKIP  core test kit not found (SHOPCLASS_CORE)\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
define('ABS_PATH', $core . '/');
require_once $core . '/tests/lib/harness.php';
require_once $core . '/tests/lib/api-admin-kit.php';

use mindstellar\lms\Admin\ContentActions;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\lms\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        require __DIR__ . '/../../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

final class Redirected extends RuntimeException
{
}

/** Stand-ins for the admin pieces a post reaches; each is guarded so core's own wins. */
function lms_stand_ins(): void
{
    foreach (array('hValidate', 'hSanitize', 'hSecurity', 'hLocale', 'hCache', 'hUsers') as $helper) {
        require_once ABS_PATH . 'oc-includes/osclass/helpers/' . $helper . '.php';
    }
    require_once ABS_PATH . 'tests/lib/stubs.php';
    require_once ABS_PATH . 'oc-includes/osclass/helpers/hKv.php';
    $GLOBALS['flashes'] = array();
    foreach (array('error', 'ok') as $kind) {
        if (!function_exists('osc_add_flash_' . $kind . '_message')) {
            eval('function osc_add_flash_' . $kind . '_message($msg, $section = "pubMessages") {'
                 . '$GLOBALS["flashes"][] = "' . $kind . ':" . $msg; }');
        }
    }
    if (!function_exists('osc_redirect_to')) {
        function osc_redirect_to($url, $code = null)
        {
            throw new Redirected((string) $url);
        }
    }
    if (!function_exists('osc_route_admin_url')) {
        function osc_route_admin_url($id, $args = array())
        {
            return 'admin:' . $id . ($args ? '?' . http_build_query($args) : '');
        }
    }
    if (!function_exists('osc_is_moderator')) {
        function osc_is_moderator()
        {
            return false;
        }
    }
    if (!function_exists('osc_apply_filter')) {
        function osc_apply_filter($hook, $content = '', ...$args)
        {
            return $content;
        }
    }
}

/** How many statements this session has sent so far; the asking one is counted too. */
function lms_questions(): int
{
    return (int) (\mindstellar\database\Db::selectOne("SHOW SESSION STATUS LIKE 'Questions'")['Value'] ?? 0);
}

/** Sign in a real administrator row, as the admin session does. */
function lms_sign_in(mysqli $admin): void
{
    $p = DB_TABLE_PREFIX;
    $admin->query("INSERT INTO {$p}t_admin (s_name, s_username, s_password, s_email, b_moderator) VALUES ('Test', 'lmsadmin', '" . str_repeat('x', 60) . "', 'lms@example.test', 0)");
    $row = Admin::getInstance()->findByPrimaryKey((int) $admin->insert_id);
    Session::getInstance()->_set('adminId', (int) $admin->insert_id);
    Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($row));
}

/** Post $fields to the editor route as handlePost() sees it; the redirect it ends with comes back. */
function lms_post(string $route, array $fields, bool $token = true): array
{
    $csrf  = new \mindstellar\security\Csrf();
    $_GET  = array('route' => $route);
    $_POST = $fields + ($token ? array('CSRFName' => $csrf->getCsrfTokenName(), 'CSRFToken' => $csrf->getCsrfTokenValue()) : array());
    $_SERVER['REQUEST_METHOD'] = 'POST';
    Params::init();
    $GLOBALS['flashes'] = array();
    Screens::$retry     = null;
    $to = null;
    try {
        Screens::handlePost();
    } catch (Redirected $r) {
        $to = $r->getMessage();
    }

    return array('to' => $to, 'flashes' => implode(' | ', $GLOBALS['flashes']), 'retry' => Screens::$retry);
}

$child = ($argv[1] ?? '') === 'child';
if ($child) {
    // A post with no token: the request ends in a redirect and never reaches the save.
    require_once $core . '/tests/lib/scratchdb.php';
    $argv[2] = scratchdb_name($argv[2]);
    $admin = scratchdb_bootstrap($argv[2]);
    $admin->select_db($argv[2]);
    api_admin_env();
    lms_stand_ins();
    scratchdb_register_services();
    echo "ready\n";
    lms_post(Screens::LESSON, array(Screens::DO => 'save-lesson', 'lesson' => $argv[3], 'title' => 'Hacked'), false);
    echo "went on\n";
    exit(0);
}

$db = 'lms_content_test';
try {
    $admin = api_admin_boot($db);
} catch (Throwable $e) {
    echo 'SKIP  no scratch database: ' . $e->getMessage() . "\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
lms_stand_ins();
lms_sign_in($admin);
Plugin::reset();
ContentActions::$redirect = static function (string $url): void {
    throw new Redirected($url);
};

$courses = Plugin::courses();
$lessons = Plugin::lessons();
$course  = $courses->create(900);
$other   = $courses->create(901);
$lesson  = $lessons->create(900, 'lesson', 'First');
$quiz    = $lessons->create(900, 'quiz', 'Quiz one');
$foreign = $lessons->create(901, 'lesson', 'Other course');
$course->sections = array(array('id' => 1, 'title' => 'Start', 'items' => array($lesson->id, $quiz->id)));
$courses->save($course);
$other->sections = array(array('id' => 2, 'title' => 'Start', 'items' => array($foreign->id)));
$courses->save($other);

harness_section('no CSRF token');
$out = array();
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . escapeshellarg($db) . ' ' . $lesson->id . ' 2>&1', $out, $code);
check('the request ends before the save', strpos(implode("\n", $out), 'ready') !== false && strpos(implode("\n", $out), 'went on') === false, implode(' / ', $out));
pin('the lesson is as it was', 'First', $lessons->find($lesson->id)->title);

harness_section('save');
$r = lms_post(Screens::LESSON, array(
    Screens::DO => 'save-lesson', 'lesson' => (string) $lesson->id, 'course' => '901', 'title' => 'Renamed',
    'body' => '<p>Hi</p><script>x()</script>', 'video' => 'https://youtu.be/abcDEF12345', 'length' => '2:30', 'drip' => '5', 'preview' => '1',
));
check('it redirects back to the editor', $r['to'] === 'admin:lms-lesson?lesson=' . $lesson->id, (string) $r['to']);
$saved = $lessons->find($lesson->id);
pin('the fields are saved', array('Renamed', 150, 5, true, 'youtube'), array($saved->title, $saved->seconds, $saved->drip, $saved->preview, $saved->video['provider']));
check('the script is gone', strpos($saved->body, 'script') === false && strpos($saved->body, 'Hi') !== false, $saved->body);
pin('the course comes from the stored lesson, not the post', 900, $saved->course);
pin('the other course is untouched', array($foreign->id), $courses->find(901)->sections[0]['items']);

$r = lms_post(Screens::LESSON, array(Screens::DO => 'save-lesson', 'lesson' => (string) $lesson->id, 'title' => 'Bad link', 'video' => 'https://evil.test/x'));
pin('a bad link is not saved and draws the form again', array(null, 'Renamed'), array($r['to'], $lessons->find($lesson->id)->title));
check('the refusal is kept for the form', is_array($r['retry']) && $r['retry']['post']['title'] === 'Bad link' && $r['retry']['errors'] !== array());
pin('the old video stays', 'abcDEF12345', $lessons->find($lesson->id)->video['id']);

$r = lms_post(Screens::QUIZ, array(
    Screens::DO => 'save-quiz', 'lesson' => (string) $quiz->id, 'title' => 'Quiz two', 'pass' => '80', 'attempts' => '3', 'reveal' => '1',
    'questions' => json_encode(array(array('type' => 'bool', 'text' => 'Sky is blue?', 'options' => array(array('text' => 'True', 'right' => true), array('text' => 'False', 'right' => false))))),
));
check('a quiz saves and redirects to its editor', $r['to'] === 'admin:lms-quiz?lesson=' . $quiz->id, (string) $r['to'] . ' ' . $r['flashes']);
$q = $lessons->find($quiz->id);
pin('marking and questions', array(80, 3, 1, 'bool'), array($q->quiz['pass'], $q->quiz['attempts'], count($q->quiz['questions']), $q->quiz['questions'][0]['type']));
$ids = array($q->quiz['questions'][0]['id'], $q->quiz['questions'][0]['options'][0]['id']);
$again = json_encode($q->quiz['questions']);
lms_post(Screens::QUIZ, array(Screens::DO => 'save-quiz', 'lesson' => (string) $quiz->id, 'title' => 'Quiz two', 'pass' => '80', 'attempts' => '3', 'questions' => $again));
$q2 = $lessons->find($quiz->id);
pin('ids are kept on a second save', $ids, array($q2->quiz['questions'][0]['id'], $q2->quiz['questions'][0]['options'][0]['id']));
$r = lms_post(Screens::QUIZ, array(Screens::DO => 'save-quiz', 'lesson' => (string) $quiz->id, 'title' => 'Quiz two', 'pass' => '80', 'questions' => json_encode(array(array('type' => 'single', 'text' => 'No right answer', 'options' => array(array('text' => 'a'), array('text' => 'b')))))));
pin('a quiz with no right answer is refused', array(null, 1), array($r['to'], count($lessons->find($quiz->id)->quiz['questions'])));

harness_section('file ticks');
\mindstellar\lms\Files::$on     = true;
\mindstellar\lms\Files::$finder = static fn (int $itemId): array => $itemId === 900 ? array(
    array('pk_i_id' => 501, 'fk_i_item_id' => 900, 's_name' => 'notes.pdf', 'i_size' => 10, 's_token' => str_repeat('a', 32)),
    array('pk_i_id' => 502, 'fk_i_item_id' => 900, 's_name' => 'slides.zip', 'i_size' => 10, 's_token' => str_repeat('b', 32)),
) : array(array('pk_i_id' => 777, 'fk_i_item_id' => $itemId, 's_name' => 'other.pdf', 'i_size' => 10, 's_token' => str_repeat('c', 32)));
$base = array(Screens::DO => 'save-lesson', 'lesson' => (string) $lesson->id, 'title' => 'Renamed', 'video' => 'https://youtu.be/abcDEF12345');
lms_post(Screens::LESSON, $base + array('files' => array('502', '777', '501')));
pin('only the course product\'s files are ticked, in the posted order', array(502, 501), $lessons->find($lesson->id)->files);
lms_post(Screens::LESSON, $base + array('files' => array('501')));
pin('a later save replaces the ticks', array(501), $lessons->find($lesson->id)->files);
lms_post(Screens::LESSON, $base + array('files' => '501'));
pin('a single value instead of a list ticks nothing', array(), $lessons->find($lesson->id)->files);
lms_post(Screens::LESSON, $base + array('files' => array('502')));
\mindstellar\lms\Files::$on = false;
lms_post(Screens::LESSON, $base);
pin('without Digital Goods a save keeps the ticks', array(502), $lessons->find($lesson->id)->files);
\mindstellar\lms\Files::$on     = null;
\mindstellar\lms\Files::$finder = null;

harness_section('one read for many keys');
$kv   = new \mindstellar\lms\KvStore();
$keys = array();
for ($i = 1; $i <= 30; $i++) {
    $kv->set('lms_many_test', 'k' . $i, array('n' => $i, 'title' => 'é <b>' . $i . '</b>'));
    $keys[] = 'k' . $i;
}
(new \mindstellar\model\KeyValue())->set('lms_many_test', 'old', (string) json_encode('gone'), time() - 60);
(new \mindstellar\model\KeyValue())->set('lms_many_test', 'fresh', (string) json_encode('kept'), time() + 600);
$kv->set('lms_other_group', 'k1', 'another group');
$asked  = array_merge(array_reverse($keys), array('old', 'fresh', 'never', 'K1'));
$single = array();
foreach ($asked as $key) {
    $value = $kv->get('lms_many_test', $key);
    if ($value !== null) {
        $single[$key] = $value;
    }
}
$before = lms_questions();
$many   = $kv->getMany('lms_many_test', $asked);
$cost   = lms_questions() - $before - 1;
ksort($single);
ksort($many);
pin('getMany gives what 30 single reads give', $single, $many);
pin('that is the 30 values and the one still alive', 31, count($many));
check('an expired row, a key never written and a key in other letters are left out', !array_key_exists('old', $many) && !array_key_exists('never', $many) && !array_key_exists('K1', $many));
pin('in one statement', 1, $cost);
$before = lms_questions();
$wide   = $kv->getMany('lms_many_test', array_merge($keys, array_map(static fn (int $n): string => 'x' . $n, range(1, 471))));
pin('501 keys are two statements, with the same values', array(2, 30), array(lms_questions() - $before - 1, count($wide)));
$before = lms_questions();
pin('no key asks nothing', array(array(), 0), array($kv->getMany('lms_many_test', array()), lms_questions() - $before - 1));
$threw = false;
try {
    $kv->getMany('Bad Group', array('k1'));
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('a malformed group is refused, as a single read refuses it', $threw);
$before = lms_questions();
$both   = $lessons->many(array($quiz->id, 987654, $lesson->id));
pin('a course\'s lessons are one statement, in the order asked', array(1, array($quiz->id, $lesson->id)), array(lms_questions() - $before - 1, array_keys($both)));
$kv->deleteGroup('lms_many_test');
$kv->deleteGroup('lms_other_group');

harness_section('not found');
$missing = lms_post(Screens::LESSON, array(Screens::DO => 'save-lesson', 'lesson' => '987654', 'title' => 'x'));
$courses->remove(901);
$removed = lms_post(Screens::LESSON, array(Screens::DO => 'save-lesson', 'lesson' => (string) $foreign->id, 'title' => 'x'));
check('a lesson that never existed is "not found"', $missing['to'] === 'admin:lms-courses' && strpos($missing['flashes'], ContentActions::notFound()) !== false, $missing['flashes']);
pin('a lesson of a removed course answers the same', array($missing['to'], $missing['flashes']), array($removed['to'], $removed['flashes']));
$wrong = lms_post(Screens::QUIZ, array(Screens::DO => 'save-quiz', 'lesson' => (string) $lesson->id, 'title' => 'x'));
pin('a lesson posted to the quiz save is "not found" too', $missing['flashes'], $wrong['flashes']);

harness_section('delete');
$r = lms_post(Screens::LESSON, array(Screens::DO => 'delete', 'lesson' => (string) $lesson->id));
check('it goes back to the outline', $r['to'] === 'admin:lms-course?course=900', (string) $r['to']);
pin('the key is gone', null, $lessons->find($lesson->id));
pin('the outline entry is gone', array($quiz->id), $courses->find(900)->sections[0]['items']);
pin('the quiz is still there', 'Quiz two', $lessons->find($quiz->id)->title);

exit(harness_result());
