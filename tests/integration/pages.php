<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The enrol action and the lesson route against core's real CSRF check, session and shop, each
 * request in a process of its own because core ends a redirect with exit: no token or no sign-in
 * makes no seat, and a stranger on the lesson route gets no lesson text and a no-store reply. The
 * Mark done post marks only with a token and an active seat, and so does the quiz post. A lesson page
 * and a course page cost the same number of statements for 5 lessons as for 30.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/pages.php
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
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';

use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;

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
if (!function_exists('osc_item_url_ns')) {
    function osc_item_url_ns($id, $locale = '')
    {
        return 'https://example.test/item/' . (int) $id;
    }
}

/** One request in this process: the end result goes out as an LMS_RESULT line, however it ends. */
if (($argv[1] ?? '') === 'child') {
    [, , $database, $mode, $user, $token, $target] = $argv;
    $database = scratchdb_name($database);
    $admin = scratchdb_bootstrap($database);
    $admin->select_db($database);
    lms_env();
    scratchdb_register_services();
    foreach (array('hMessages', 'hSecurity') as $helper) {
        require_once ABS_PATH . 'oc-includes/osclass/helpers/' . $helper . '.php';
    }
    $p = DB_TABLE_PREFIX;
    ob_start();
    register_shutdown_function(static function () use ($admin, $p): void {
        $out  = (string) ob_get_clean();
        $rows = (int) ($admin->query("SELECT COUNT(*) FROM {$p}t_lms_enrolment")->fetch_row()[0] ?? -1);
        $flash = array();
        $messages = Session::getInstance()->_getMessage('pubMessages');
        foreach (is_array($messages) ? $messages : array() as $message) {
            $flash[] = (string) $message['msg'];
        }
        $marks = array();
        $tries = array();
        foreach ($admin->query("SELECT fk_i_user_id, i_done, s_progress FROM {$p}t_lms_enrolment")->fetch_all(MYSQLI_ASSOC) as $row) {
            $progress = (array) json_decode((string) $row['s_progress'], true);
            $marks[(int) $row['fk_i_user_id']] = array((int) $row['i_done'], array_keys($progress));
            $tries[(int) $row['fk_i_user_id']] = array_sum(array_map(static fn ($entry): int => (int) ($entry['attempts'] ?? 0), $progress));
        }
        echo 'LMS_RESULT ' . json_encode(array('rows' => $rows, 'marks' => $marks, 'tries' => $tries, 'statements' => $GLOBALS['lmsStatements'] ?? -1, 'sent' => Pages::takeSent(), 'body' => $out, 'flash' => $flash, 'error' => error_get_last())) . "\n";
    });
    if ((int) $user > 0) {
        Session::getInstance()->_set('userId', (int) $user);
    }
    $_SERVER['REQUEST_METHOD'] = str_starts_with($mode, 'lesson') || $mode === 'course' ? 'GET' : 'POST';
    $csrf   = new \mindstellar\security\Csrf();
    $signed = $token === '1' ? array('CSRFName' => $csrf->getCsrfTokenName(), 'CSRFToken' => $csrf->getCsrfTokenValue()) : array();
    if ($mode === 'enrol') {
        $_POST = array('course' => $target) + $signed;
        $_GET  = array('route' => Routes::ENROL);
        Params::init();
        lms_run_route();
    } elseif ($mode === 'mark' || $mode === 'mark-json') {
        if ($mode === 'mark-json') {
            $_SERVER['HTTP_ACCEPT'] = 'application/json';
        }
        $_POST = array('lesson' => $target, 'done' => '1') + $signed;
        $_GET  = array('route' => Routes::COMPLETE);
        Params::init();
        lms_run_route();
    } elseif ($mode === 'quiz') {
        // The answers a student who knows them all would post.
        $quiz    = Plugin::lessons()->find((int) $target)->quiz;
        $answers = array();
        foreach ($quiz['questions'] as $question) {
            foreach ($question['options'] as $option) {
                if ($option['right']) {
                    $answers[$question['id']][] = (string) $option['id'];
                }
            }
        }
        // The tries the student had when the form was drawn, as the page prints them.
        $seat  = \mindstellar\lms\Plugin::enrolments()->seatOf((int) $user, Plugin::lessons()->find((int) $target)->course);
        $used  = (int) ($seat?->progress[(int) $target]['attempts'] ?? 0);
        $_POST = array('lesson' => $target, 'rev' => \mindstellar\lms\Quiz::rev($quiz), 'used' => (string) $used, 'a' => $answers, 'return' => 'https://evil.test/') + $signed;
        $_GET  = array('route' => Routes::QUIZ);
        Params::init();
        lms_run_route();
    } elseif ($mode === 'course') {
        $_GET = array('route' => Routes::COURSE, 'id' => $target);
        Params::init();
        lms_asset_stubs();
        $before = lms_questions();
        Pages::prepare();
        if (Pages::$view !== null) {
            require dirname(__DIR__, 2) . '/views/course.php';
        }
        $GLOBALS['lmsStatements'] = lms_questions() - $before - 1;
    } else {
        $_GET = array('route' => Routes::LESSON, 'id' => $target) + (array('lesson-finished' => array('finished' => '1'), 'lesson-take' => array('take' => '1'), 'lesson-take-yes' => array('take' => 'yes'))[$mode] ?? array());
        Params::init();
        lms_asset_stubs();
        $before = lms_questions();
        Pages::prepare();
        if (Pages::$view !== null) {
            require dirname(__DIR__, 2) . '/views/lesson.php';
        }
        $GLOBALS['lmsStatements'] = lms_questions() - $before - 1;
    }
    exit(0);
}

/** How many statements this session has sent so far; the asking one is counted too. */
function lms_questions(): int
{
    return (int) (\mindstellar\database\Db::selectOne("SHOW SESSION STATUS LIKE 'Questions'")['Value'] ?? 0);
}

/** Runs the request's route as core does: the plugin's own registration decides whether anything happens. */
function lms_run_route(): void
{
    lms_load_plugin();
    $route = Routes::current();
    if (CWebRoute::isHookRoute(Rewrite::getInstance()->getRoutes(), $route)) {
        osc_run_hook($route);
    }
}

/** The page's style and script calls; this child loads no theme helpers. */
function lms_asset_stubs(): void
{
    if (!function_exists('osc_register_style')) {
        function osc_register_style(...$args): void
        {
        }
        function osc_enqueue_style(...$args): void
        {
        }
        function osc_register_script(...$args): void
        {
        }
        function osc_enqueue_script(...$args): void
        {
        }
    }
    if (!function_exists('osc_asset_url_versioned')) {
        function osc_asset_url_versioned($url)
        {
            return $url;
        }
    }
}

/** @return array{rows:int,marks:array<int,array{0:int,1:list<int>}>,tries:array<int,int>,statements:int,sent:list<string>,body:string} */
function lms_request(string $database, string $mode, int $user, bool $token, int $target): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . escapeshellarg($database) . ' ' . $mode . ' ' . $user . ' ' . ($token ? '1' : '0') . ' ' . $target . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    if (preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1) {
        $r = json_decode($m[1], true);
        if (is_array($r)) {
            return $r;
        }
    }

    return array('rows' => -1, 'marks' => array(), 'tries' => array(), 'sent' => array(), 'body' => $out);
}

$database = 'osc_lms_pages_' . getmypid();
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
$spain  = seed_item($admin, $cat, $seller, 'Spanish for Travellers', 0.0);
scratchdb_forget_cache();
Plugin::reset();
$courses = Plugin::courses();
$free    = $courses->create($spain);
$lesson     = Plugin::lessons()->create($spain, 'lesson', 'Greetings');
$lesson->body = '<p>SECRET LESSON TEXT</p>';
Plugin::lessons()->save($lesson);
$free->sections = array(array('id' => 1, 'title' => 'Start', 'items' => array($lesson->id)));
$courses->save($free);
$rows = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_lms_enrolment")->fetch_row()[0];
pin('no seats yet', 0, $rows());

harness_section('enrol');
$r = lms_request($database, 'enrol', $ann, false, $spain);
pin('no token: no seat', 0, $rows());
$r = lms_request($database, 'enrol', 0, true, $spain);
pin('signed out with a token: no seat', 0, $rows());
$r = lms_request($database, 'enrol', $ann, true, $spain);
pin('signed in with a token: one seat', 1, $rows());
check('and the reply is not cached', in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode($r['sent']));
$admin->query("DELETE FROM {$p}t_lms_enrolment");

harness_section('the lesson route');
$r = lms_request($database, 'lesson', 0, false, $lesson->id);
check('a signed-out visitor gets no lesson text', !str_contains($r['body'], 'SECRET LESSON TEXT') && !str_contains($r['body'], 'Greetings'), $r['body']);
check('and a no-store reply', in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode($r['sent']));
$r = lms_request($database, 'lesson', $ann, false, $lesson->id);
check('a signed-in stranger gets no lesson text', !str_contains($r['body'], 'SECRET LESSON TEXT') && !str_contains($r['body'], 'Greetings'), $r['body']);
check('and a no-store reply too', in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode($r['sent']));
(new \mindstellar\lms\DbEnrolmentStore())->insert($ann, $spain, null, time());
$r = lms_request($database, 'lesson', $ann, false, $lesson->id);
check('a student reads it, still no-store', str_contains($r['body'], 'SECRET LESSON TEXT') && in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode($r['sent']) . substr($r['body'], 0, 200));

harness_section('Mark done');
$second = Plugin::lessons()->create($spain, 'lesson', 'Numbers');
$free->sections = array(array('id' => 1, 'title' => 'Start', 'items' => array($lesson->id, $second->id)));
$courses->save($free);
$bob  = seed_user($admin, 'bob', 'bob@example.test');
$none = array($ann => array(0, array()));
$r = lms_request($database, 'mark', $ann, false, $lesson->id);
pin('no token: no mark', $none, $r['marks']);
$r = lms_request($database, 'mark', 0, true, $lesson->id);
pin('signed out with a token: no mark', $none, $r['marks']);
$r = lms_request($database, 'mark', $bob, true, $lesson->id);
pin('a stranger with a token: no mark', $none, $r['marks']);
$r = lms_request($database, 'mark', $ann, true, $lesson->id);
pin('a student with a token: marked once', array($ann => array(1, array($lesson->id))), $r['marks']);
check('and the reply is not cached', in_array('Cache-Control: private, no-store', $r['sent'], true), json_encode($r['sent']));
$r = lms_request($database, 'mark', $ann, true, $lesson->id);
pin('the same post again still counts once', array($ann => array(1, array($lesson->id))), $r['marks']);
$r = lms_request($database, 'mark-json', $ann, true, $second->id);
pin('a script gets the counts as JSON', array('ok' => true, 'done' => true, 'count' => 2, 'total' => 2, 'percent' => 100, 'completed' => true, 'finished' => true, 'section' => array('no' => 1, 'count' => 2, 'total' => 2)), json_decode($r['body'], true));
check('with no lesson text, also not cached', !str_contains($r['body'], 'SECRET') && !str_contains($r['body'], 'Numbers') && in_array('Cache-Control: private, no-store', $r['sent'], true), $r['body']);
$note = '~<p class="lms-completed"[^>]*data-lms-completed>~';
$r = lms_request($database, 'lesson-finished', $ann, false, $second->id);
check('the page after the finishing mark shows the Completed note', preg_match($note, $r['body']) === 1, substr($r['body'], 0, 300));
$r = lms_request($database, 'lesson', $ann, false, $second->id);
check('a later visit to the lesson does not', preg_match($note, $r['body']) === 0 && str_contains($r['body'], 'data-lms-completed hidden'));
$admin->query("UPDATE {$p}t_lms_enrolment SET dt_completed = NULL");
$r = lms_request($database, 'lesson-finished', $ann, false, $second->id);
check('finished=1 on a course that is not completed shows nothing', preg_match($note, $r['body']) === 0);
$admin->query("UPDATE {$p}t_lms_enrolment SET s_progress = NULL, i_done = 0, dt_completed = NULL, s_status = 'revoked'");
$r = lms_request($database, 'mark', $ann, true, $lesson->id);
pin('a revoked student\'s post changes nothing', $none, $r['marks']);
$r = lms_request($database, 'mark-json', $ann, true, $lesson->id);
check('and a script gets no JSON for it', $r['marks'] === $none && !str_contains($r['body'], '"ok"'), $r['body']);

harness_section('the quiz post');
$admin->query("UPDATE {$p}t_lms_enrolment SET s_status = 'active'");
$quiz       = Plugin::lessons()->create($spain, 'quiz', 'Check');
$quiz->quiz = array('intro' => '', 'pass' => 100, 'attempts' => 0, 'shuffle' => true, 'reveal' => true, 'questions' => array(
    array('id' => 901, 'type' => 'single', 'text' => 'QTEXT-A', 'options' => array(array('id' => 911, 'text' => 'OPT-911', 'right' => false), array('id' => 912, 'text' => 'OPT-912', 'right' => true))),
    array('id' => 902, 'type' => 'multi', 'text' => 'QTEXT-B', 'options' => array(array('id' => 921, 'text' => 'OPT-921', 'right' => true), array('id' => 922, 'text' => 'OPT-922', 'right' => true), array('id' => 923, 'text' => 'OPT-923', 'right' => false))),
));
Plugin::lessons()->save($quiz);
$free->sections = array(array('id' => 1, 'title' => 'Start', 'items' => array($lesson->id, $second->id, $quiz->id)));
$courses->save($free);
$r = lms_request($database, 'lesson', $ann, false, $quiz->id);
check('a student gets the questions with a token and no hint of the right ones', str_contains($r['body'], 'lms-quiz-form') && preg_match_all('~name=.CSRFToken.~', $r['body']) === 1 && str_contains($r['body'], 'OPT-912') && str_contains($r['body'], 'OPT-923') && stripos($r['body'], 'right') === false && stripos($r['body'], '<script') === false, $r['body']);
$r = lms_request($database, 'lesson', $bob, false, $quiz->id);
check('a stranger gets no question', !str_contains($r['body'], 'QTEXT') && !str_contains($r['body'], 'OPT-'), $r['body']);
$r = lms_request($database, 'quiz', $ann, false, $quiz->id);
pin('no token: no try', array($ann => 0), $r['tries']);
$r = lms_request($database, 'quiz', 0, true, $quiz->id);
pin('signed out with a token: no try', array($ann => 0), $r['tries']);
$r = lms_request($database, 'quiz', $bob, true, $quiz->id);
pin('a stranger with a token: no try', array($ann => 0), $r['tries']);
$r = lms_request($database, 'quiz', $ann, true, $lesson->id);
pin('a lesson id: no try', array($ann => 0), $r['tries']);
$r = lms_request($database, 'quiz', $ann, true, $quiz->id);
pin('a student with a token: one try, counted as done', array(array($ann => 1), array($ann => array(1, array($quiz->id)))), array($r['tries'], $r['marks']));
check('the reply is private and has no body: no JSON, no score, no answer', in_array('Cache-Control: private, no-store', $r['sent'], true) && trim($r['body']) === '', json_encode(array($r['sent'], $r['body'])));
$r = lms_request($database, 'quiz', $ann, true, $quiz->id);
pin('a second post after the pass counts nothing', array($ann => 1), $r['tries']);
$r = lms_request($database, 'lesson', $ann, false, $quiz->id);
check('the quiz page now shows the pass, with no option on it', str_contains($r['body'], 'lms-result is-pass') && str_contains($r['body'], 'QTEXT-A') && !str_contains($r['body'], 'OPT-') && !str_contains($r['body'], '<form'), $r['body']);
$failed = array($quiz->id => array('attempts' => 1, 'score' => 0, 'right' => 0, 'total' => 2, 'last' => array('at' => time(), 'right' => 0, 'total' => 2, 'score' => 0, 'wrong' => array(901, 902))));
$admin->query("UPDATE {$p}t_lms_enrolment SET i_done = 0, dt_completed = NULL, s_progress = '" . $admin->real_escape_string((string) json_encode($failed)) . "'");
$shows = static fn (string $mode): string => (static fn (string $body): string => str_contains($body, 'lms-quiz-form') ? 'questions' : (str_contains($body, 'lms-result is-fail') ? 'result' : 'other'))(lms_request($database, $mode, $ann, false, $quiz->id)['body']);
pin('after a failed try the page is the result, take=1 brings the questions back, and only take=1 does', array('result', 'questions', 'result'), array($shows('lesson'), $shows('lesson-take'), $shows('lesson-take-yes')));
$admin->query("UPDATE {$p}t_lms_enrolment SET s_progress = NULL, i_done = 0, dt_completed = NULL, s_status = 'revoked'");
$r = lms_request($database, 'quiz', $ann, true, $quiz->id);
pin('a revoked student\'s post changes nothing', array(array($ann => 0), array($ann => array(0, array()))), array($r['tries'], $r['marks']));

harness_section('a long course costs what a short one costs');
$cara  = seed_user($admin, 'cara', 'cara@example.test');
$build = static function (int $count, string $title) use ($admin, $cat, $seller, $courses, $cara): array {
    $item = seed_item($admin, $cat, $seller, $title, 0.0);
    scratchdb_forget_cache();
    $course = $courses->create($item);
    $ids    = array();
    for ($i = 1; $i <= $count; $i++) {
        $entry          = Plugin::lessons()->create($item, $i % 5 === 0 ? 'quiz' : 'lesson', $title . ' ' . $i);
        $entry->seconds = 60 * $i;
        $entry->drip    = $i > $count - 2 ? 7 : 0;
        Plugin::lessons()->save($entry);
        $ids[] = $entry->id;
    }
    $half             = intdiv($count, 2);
    $course->sections = array(
        array('id' => 1, 'title' => 'One', 'items' => array_slice($ids, 0, $half)),
        array('id' => 2, 'title' => 'Two', 'items' => array_slice($ids, $half)),
    );
    $courses->save($course);
    (new \mindstellar\lms\DbEnrolmentStore())->insert($cara, $item, null, time());

    return array($item, $ids);
};
[$shortItem, $shortIds] = $build(5, 'Short');
[$longItem, $longIds]   = $build(30, 'Long');
$short = lms_request($database, 'lesson', $cara, false, $shortIds[0]);
$long  = lms_request($database, 'lesson', $cara, false, $longIds[0]);
pin('both lesson pages list every row', array(5, 30), array(substr_count($short['body'], 'class="lms-ty '), substr_count($long['body'], 'class="lms-ty ')));
check('the lesson page was counted', $short['statements'] > 0, json_encode($short['statements']));
pin('a lesson page of 30 lessons runs as many statements as one of 5', $short['statements'], $long['statements']);
$short = lms_request($database, 'lesson', $cara, false, $shortIds[4]);
$long  = lms_request($database, 'lesson', $cara, false, $longIds[29]);
check('the locked quiz at the end of each is the locked page', str_contains($short['body'], 'lms-locked') && str_contains($long['body'], 'lms-locked'), $long['body']);
pin('and costs the same too', $short['statements'], $long['statements']);
$short = lms_request($database, 'course', $cara, false, $shortItem);
$long  = lms_request($database, 'course', $cara, false, $longItem);
pin('both course pages list every row', array(5, 30), array(substr_count($short['body'], 'class="lms-ty '), substr_count($long['body'], 'class="lms-ty ')));
check('the course page was counted', $short['statements'] > 0, json_encode($short['statements']));
pin('a course page of 30 lessons runs as many statements as one of 5', $short['statements'], $long['statements']);

Plugin::uninstall();
exit(harness_result());
