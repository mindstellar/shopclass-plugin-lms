<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The ext/lms routes' pure handlers against the web pages' own rules, on memory stores. */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\ApiRefusal;
use mindstellar\lms\ApiRoutes;
use mindstellar\lms\Course;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

const DAY = 86400;

/** What a handler did: array('ok', answer), or array(problem code, array(sentence, extra members)). */
function api_try(Closure $fn): array
{
    try {
        return array('ok', $fn());
    } catch (ApiRefusal $e) {
        return array($e->problem, array($e->getMessage(), $e->extra));
    }
}

/** The same request on the web: ok (the lesson or course is drawn), locked, or none. */
function web_outcome(string $route, int $id, int $userId, int $now): string
{
    $page = PageData::resolve($route, $id, $userId, false, $now);
    if ($page['kind'] !== 'show') {
        return 'none';
    }

    return ($page['view']['state'] ?? '') === 'locked' ? 'locked' : 'ok';
}

/** Every key named $key at any depth. */
function api_has_key(mixed $data, string $key): bool
{
    if (!is_array($data)) {
        return false;
    }
    foreach ($data as $name => $value) {
        if ($name === $key || api_has_key($value, $key)) {
            return true;
        }
    }

    return false;
}

/**
 * Course 10 (live, certificate on) and course 20, with students: 5 active since a minute ago,
 * 7 revoked, 8 only in course 20, 9 active for 30 days, 6 nobody. $live20 unpublishes course 20.
 */
function api_world(int $now, bool $live20 = true): MemoryEnrolments
{
    $enrol = lms_world();
    lms_files();
    $lessons = Plugin::lessons();
    $other   = $lessons->create(20, Lesson::LESSON, 'Hola');
    Plugin::courses()->save(new Course(20, false, array(array('id' => 1, 'title' => 'Uno', 'items' => array($other->id)))));
    $lessons->create(10, Lesson::LESSON, 'Left out');
    Products::$finder = static function (array $ids) use ($live20): array {
        $all = array(
            10 => array('title' => 'Spreadsheets <i>101</i>', 'price' => 3900, 'currency' => 'EUR', 'live' => true, 'url' => 'https://example.test/p/10', 'image' => ''),
            20 => array('title' => 'Spanish', 'price' => 0, 'currency' => 'EUR', 'live' => $live20, 'url' => 'https://example.test/p/20', 'image' => ''),
        );

        return array_intersect_key($all, array_flip($ids));
    };
    $enrol->insert(9, 10, null, $now - 30 * DAY);
    $enrol->insert(7, 10, null, $now - 20 * DAY);
    $enrol->setStatus(2, 'revoked', null);
    $enrol->insert(8, 20, null, $now - 10 * DAY);
    $enrol->insert(5, 20, null, $now - 5 * DAY);
    $enrol->insert(5, 10, null, $now - 60);

    return $enrol;
}

$now     = time();
$enrol   = api_world($now);
$welcome = lms_lesson_id('Welcome <b>all</b>');
$typing  = lms_lesson_id('Typing data');
$formula = lms_lesson_id('Formulas');
$quiz    = lms_real_quiz();
$hola    = Plugin::courses()->find(20)->lessonIds()[0];
$leftOut = 0;
for ($id = 1; $id < 50 && $leftOut === 0; $id++) {
    $leftOut = Plugin::lessons()->find($id)?->title === 'Left out' ? $id : 0;
}
check('the fixture has a lesson outside the outline', $leftOut > 0 && !in_array($leftOut, Plugin::courses()->find(10)->lessonIds(), true));

harness_section('lesson and complete: the table');
// label, user, lesson, GET outcome, POST outcome
$matrix = array(
    array('active student, open lesson', 5, $formula, 'ok', 'ok'),
    array('active student, preview lesson that is open for them', 5, $welcome, 'ok', 'ok'),
    array('active student, drip-locked lesson', 5, $typing, 'ext_lms_locked', 'ext_lms_locked'),
    array('active student, quiz', 5, $quiz, 'ok', 'not_found'),
    array('stranger, open lesson', 6, $formula, 'not_found', 'not_found'),
    array('stranger, preview lesson', 6, $welcome, 'ok', 'not_found'),
    array('stranger, quiz', 6, $quiz, 'not_found', 'not_found'),
    array('revoked student', 7, $formula, 'not_found', 'not_found'),
    array('revoked student, preview lesson', 7, $welcome, 'ok', 'not_found'),
    array('student of another course', 8, $formula, 'not_found', 'not_found'),
    array('missing id', 5, 99999, 'not_found', 'not_found'),
    array('id 0', 5, 0, 'not_found', 'not_found'),
    array('lesson out of the outline', 5, $leftOut, 'not_found', 'not_found'),
    // The routes need a user's credential, so this never comes from core; the web page shows a visitor the preview.
    array('no caller', 0, $welcome, 'not_found', 'not_found'),
);
$web = array('ok' => 'ok', 'ext_lms_locked' => 'locked', 'not_found' => 'none');
foreach ($matrix as [$label, $user, $lesson, $get, $post]) {
    $before = $enrol->rows;
    $read   = api_try(static fn (): array => ApiRoutes::lesson($user, $lesson, $now));
    pin($label . ': GET', $get, $read[0]);
    if ($user > 0) {
        pin($label . ': GET agrees with the web page', web_outcome(Routes::LESSON, $lesson, $user, $now), $web[$read[0]]);
    }
    check($label . ': GET writes nothing', $before === $enrol->rows);
    $done = api_try(static fn (): array => ApiRoutes::complete($user, $lesson, true, $now));
    pin($label . ': POST', $post, $done[0]);
    if ($post !== 'ok') {
        check($label . ': POST writes nothing', $before === $enrol->rows);
    }
    $enrol->rows = $before;
}

harness_section('unpublished product');
$enrol = api_world($now, false);
pin('lesson', 'not_found', api_try(static fn (): array => ApiRoutes::lesson(8, $hola, $now))[0]);
pin('the web page agrees', 'none', web_outcome(Routes::LESSON, $hola, 8, $now));
$before = $enrol->rows;
pin('complete', 'not_found', api_try(static fn (): array => ApiRoutes::complete(8, $hola, true, $now))[0]);
check('complete writes nothing', $before === $enrol->rows);
pin('course', 'not_found', api_try(static fn (): array => ApiRoutes::course(8, 20, $now))[0]);
pin('courses leaves it out', array(), ApiRoutes::courses(8));
$enrol->rows[3]['completedAt'] = $now - 60;
pin('a completed one without certificates stays out', array(), ApiRoutes::courses(8));
$spanish = Plugin::courses()->find(20);
Plugin::courses()->save(new Course(20, true, $spanish->sections));
$kept = ApiRoutes::courses(8);
pin('a completed one with certificates is listed with the certificate as its address', array(array(20), 'active', 'https://example.test/lms-learn-certificate/20', 'https://example.test/lms-learn-certificate/20'), array(array_column($kept, 'id'), $kept[0]['status'] ?? null, $kept[0]['url'] ?? null, $kept[0]['certificate_url'] ?? null));
pin('its outline is still 404', 'not_found', api_try(static fn (): array => ApiRoutes::course(8, 20, $now))[0]);
$enrol = api_world($now);
lms_real_quiz();

harness_section('one answer for no seat and no lesson');
$noSeat   = api_try(static fn (): array => ApiRoutes::lesson(6, $formula, $now));
$noLesson = api_try(static fn (): array => ApiRoutes::lesson(6, 99999, $now));
pin('lesson: the same body, byte for byte', json_encode($noLesson), json_encode($noSeat));
pin('complete: the same body', json_encode(api_try(static fn (): array => ApiRoutes::complete(6, 99999, true, $now))), json_encode(api_try(static fn (): array => ApiRoutes::complete(6, $formula, true, $now))));
pin('course: the same body', json_encode(api_try(static fn (): array => ApiRoutes::course(6, 99999, $now))), json_encode(api_try(static fn (): array => ApiRoutes::course(6, 10, $now))));
check('nothing of the lesson in a 404', !str_contains((string) json_encode($noSeat), 'Formulas'));

harness_section('an open lesson');
$open = ApiRoutes::lesson(5, $welcome, $now);
$page = PageData::resolve(Routes::LESSON, $welcome, 5, false, $now)['view'];
pin('id, course, type', array($welcome, 10, 'lesson'), array($open['id'], $open['course'], $open['type']));
pin('title and body are the page\'s', array($page['lesson']['title'], $page['lesson']['body']), array($open['title'], $open['body']));
pin('video without the embed address', array('provider' => 'youtube', 'id' => 'SECRETVIDEO1'), $open['video']);
pin('files with ids and links', array(
    array('id' => 7, 'name' => 'notes.pdf', 'size' => 2048, 'url' => 'https://example.test/digital-goods-download/TOKENSEVEN'),
    array('id' => 8, 'name' => 'sheet.xlsx', 'size' => 4096, 'url' => 'https://example.test/digital-goods-download/TOKENEIGHT'),
), $open['files']);
pin('the links are the page\'s', array_column($page['lesson']['files'], 'url'), array_column($open['files'], 'url'));
pin('not done, first of the course', array(false, null), array($open['done'], $open['previous']));
pin('next is the row after it', array('id' => $typing, 'title' => 'Typing data'), $open['next']);
$last = ApiRoutes::lesson(5, $formula, $now);
pin('the last lesson: previous is the quiz, no next, no files ticked', array(array('id' => $quiz, 'title' => 'Quiz one'), null, array()), array($last['previous'], $last['next'], $last['files']));

harness_section('a preview lesson without a seat');
$preview = ApiRoutes::lesson(6, $welcome, $now);
check('no files key', !array_key_exists('files', $preview));
check('no download token anywhere', !str_contains((string) json_encode($preview), 'TOKEN'));
pin('the body, and never done', array('SECRET BODY', false), array($preview['body'], $preview['done']));
$enrol->rows[2]['progress'] = array($welcome => array('done' => $now - 5));
pin('a revoked student\'s old mark does not show', false, ApiRoutes::lesson(7, $welcome, $now)['done']);

harness_section('a locked lesson');
[$code, [$detail, $locked]] = api_try(static fn (): array => ApiRoutes::lesson(5, $typing, $now));
$page = PageData::resolve(Routes::LESSON, $typing, 5, false, $now)['view'];
pin('the code', 'ext_lms_locked', $code);
pin('the open date is the page\'s', gmdate('Y-m-d\TH:i:s\Z', $page['locked']['opensAt']), $locked['opens_at']);
pin('the title', array('id' => $typing, 'title' => 'Typing data'), $locked['lesson']);
check('no body, video or file', !str_contains((string) json_encode($locked), 'TOKEN') && !isset($locked['body']));
pin('complete answers the same', json_encode(array($code, array($detail, $locked))), json_encode(api_try(static fn (): array => ApiRoutes::complete(5, $typing, true, $now))));

harness_section('a quiz gives state only');
$answers = array();
$state   = static function (int $user) use ($quiz, $now, &$answers): array {
    $answer    = ApiRoutes::lesson($user, $quiz, $now);
    $answers[] = $answer;

    return array($answer['passed'], $answer['score'], $answer['attempts'], $answer['attempts_left']);
};
$try = static fn (int $user, int $right): array => Plugin::enrolments()->attempt($user, 10, $quiz, lms_answers($right), Quiz::rev(Plugin::lessons()->find($quiz)->quiz));
$fresh = ApiRoutes::lesson(9, $quiz, $now);
pin('no try yet', array($quiz, 10, 'quiz', 'Quiz one', 3, 'https://example.test/lms-learn-lesson/' . $quiz), array($fresh['id'], $fresh['course'], $fresh['type'], $fresh['title'], $fresh['questions'], $fresh['url']));
pin('no try yet: state', array(false, 0, 0, null), $state(9));
check('no lesson keys on a quiz', array_intersect(array('body', 'video', 'files', 'done'), array_keys($fresh)) === array());
$try(9, 1);
pin('a failed try', array(false, 33, 1, null), $state(9));
$try(9, 3);
pin('passed', array(true, 100, 2, null), $state(9));
lms_real_quiz(array('attempts' => 2));
pin('with a limit, passed', array(true, 100, 2, 0), $state(9));
$try(5, 0);
$try(5, 0);
pin('no tries left', array(false, 0, 2, 0), $state(5));
$q = Plugin::lessons()->find($quiz);
$q->preview = true;
Plugin::lessons()->save($q);
pin('a preview quiz for a stranger: an empty state', array(false, 0, 0, 2), $state(6));
pin('a preview quiz for a revoked student: an empty state', array(false, 0, 0, 2), $state(7));
$answers[] = ApiRoutes::course(9, 10, $now);
$answers[] = ApiRoutes::course(5, 10, $now);
$answers[] = ApiRoutes::courses(9);
$json      = (string) json_encode($answers);
check('no question text', !str_contains($json, 'QTEXT'));
check('no option text', !str_contains($json, 'OPT-') && !str_contains($json, '"True"') && !str_contains($json, '"False"'));
check('no key named right at any depth', !api_has_key($answers, 'right') && !api_has_key($answers, 'wrong') && !api_has_key($answers, 'options'));
$before = $enrol->rows;
pin('complete on a quiz', 'not_found', api_try(static fn (): array => ApiRoutes::complete(9, $quiz, true, $now))[0]);
check('and nothing is written', $before === $enrol->rows);

harness_section('complete');
$enrol = api_world($now);
$quiz  = lms_real_quiz();
pin('mark', array('done' => 1, 'total' => 4, 'completed' => false, 'lesson_done' => true), ApiRoutes::complete(5, $formula, true, $now));
$once = $enrol->rows;
pin('again: the same answer', array('done' => 1, 'total' => 4, 'completed' => false, 'lesson_done' => true), ApiRoutes::complete(5, $formula, true, $now));
check('again: the same row, with the first mark\'s time', $once === $enrol->rows);
pin('the lesson now reads done', true, ApiRoutes::lesson(5, $formula, $now)['done']);
pin('un-mark', array('done' => 0, 'total' => 4, 'completed' => false, 'lesson_done' => false), ApiRoutes::complete(5, $formula, false, $now));
pin('un-mark again', array('done' => 0, 'total' => 4, 'completed' => false, 'lesson_done' => false), ApiRoutes::complete(5, $formula, false, $now));
pin('the lesson now reads not done', false, ApiRoutes::lesson(5, $formula, $now)['done']);
check('another student\'s row is untouched', $enrol->rows[1]['progress'] === array() && $enrol->rows[2]['progress'] === array());

Plugin::enrolments()->attempt(9, 10, $quiz, lms_answers(3), Quiz::rev(Plugin::lessons()->find($quiz)->quiz));
ApiRoutes::complete(9, $welcome, true, $now);
$almost = ApiRoutes::complete(9, $typing, true, $now);
check('one lesson short: not completed, no certificate', $almost['completed'] === false && !isset($almost['certificate_url']) && $almost['done'] === 3);
$final = ApiRoutes::complete(9, $formula, true, $now);
pin('the mark that completes the course', array('done' => 4, 'total' => 4, 'completed' => true, 'lesson_done' => true, 'certificate_url' => 'https://example.test/lms-learn-certificate/10'), $final);
check('the row has its date and code', $enrol->rows[1]['completedAt'] !== null && preg_match('/^[0-9a-f]{16}$/', (string) $enrol->rows[1]['certCode']) === 1);
$undone = ApiRoutes::complete(9, $formula, false, $now);
check('un-marking keeps the completion and the certificate', $undone['completed'] === true && $undone['done'] === 3 && isset($undone['certificate_url']));
$course = Plugin::courses()->find(10);
$course->certificate = false;
Plugin::courses()->save($course);
check('certificate switch off: no address', !isset(ApiRoutes::complete(9, $formula, true, $now)['certificate_url']));
check('and none in the list', !isset(ApiRoutes::courses(9)[0]['certificate_url']));
$course->certificate = true;
Plugin::courses()->save($course);

harness_section('courses');
$mine = ApiRoutes::courses(5);
pin('own seats, newest first', array(10, 20), array_column($mine, 'id'));
pin('an active seat', array(
    'id'           => 10,
    'title'        => 'Spreadsheets <i>101</i>',
    'status'       => 'active',
    'url'          => 'https://example.test/lms-learn-course/10',
    'enrolled_at'  => gmdate('Y-m-d\TH:i:s\Z', $now - 60),
    'done'         => 0,
    'total'        => 4,
    'completed'    => false,
    'completed_at' => null,
), $mine[0]);
$nine = ApiRoutes::courses(9);
pin('a completed seat', array(true, gmdate('Y-m-d\TH:i:s\Z', $enrol->rows[1]['completedAt']), 'https://example.test/lms-learn-certificate/10'), array($nine[0]['completed'], $nine[0]['completed_at'], $nine[0]['certificate_url'] ?? null));
$ended = ApiRoutes::courses(7);
pin('a revoked seat is listed as ended, with the product address', array(array(10), 'ended', 'https://example.test/p/10'), array(array_column($ended, 'id'), $ended[0]['status'], $ended[0]['url']));
$enrol->rows[2]['completedAt'] = $now - DAY;
$enrol->rows[2]['certCode']    = 'aaaaaaaaaaaaaaaa';
check('an ended seat never has a certificate address', !isset(ApiRoutes::courses(7)[0]['certificate_url']));
pin('nobody: an empty list', array(array(), array()), array(ApiRoutes::courses(6), ApiRoutes::courses(0)));
check('no lesson titles or content in the list', !str_contains((string) json_encode($mine), 'Welcome') && !str_contains((string) json_encode($mine), 'SECRET'));

harness_section('course outline');
$outline = ApiRoutes::course(5, 10, $now);
$page    = PageData::resolve(Routes::COURSE, 10, 5, false, $now)['view'];
pin('head', array(10, 'Spreadsheets <i>101</i>', 0, 4, false, $welcome), array($outline['id'], $outline['title'], $outline['done'], $outline['total'], $outline['completed'], $outline['resume_lesson']));
pin('sections are the page\'s', array_column($page['sections'], 'title'), array_column($outline['sections'], 'title'));
pin('rows are the page\'s, in order', array_map(static fn (array $s): array => array_column($s['rows'], 'id'), $page['sections']), array_map(static fn (array $s): array => array_column($s['items'], 'id'), $outline['sections']));
pin('states are the page\'s', array_map(static fn (array $s): array => array_column($s['rows'], 'state'), $page['sections']), array_map(static fn (array $s): array => array_column($s['items'], 'state'), $outline['sections']));
$rows = array_merge(...array_column($outline['sections'], 'items'));
pin('a row', array('id' => $welcome, 'type' => 'lesson', 'title' => 'Welcome <b>all</b>', 'state' => 'open', 'opens_at' => null, 'done' => false, 'seconds' => 180, 'questions' => 0), $rows[0]);
pin('a locked row has its date', array('locked', gmdate('Y-m-d\TH:i:s\Z', $page['sections'][0]['rows'][1]['opensAt'])), array($rows[1]['state'], $rows[1]['opens_at']));
pin('a quiz row', array('quiz', 3), array($rows[2]['type'], $rows[2]['questions']));
check('no body, video or file in the outline', !str_contains((string) json_encode($outline), 'SECRET') && !str_contains((string) json_encode($outline), 'TOKEN'));
ApiRoutes::complete(5, $welcome, true, $now);
$outline = ApiRoutes::course(5, 10, $now);
pin('after a mark: counts and where to carry on', array(1, $quiz), array($outline['done'], $outline['resume_lesson']));
pin('the page carries on at the same row', 'https://example.test/lms-learn-lesson/' . $outline['resume_lesson'], PageData::resolve(Routes::COURSE, 10, 5, false, $now)['view']['start']);
$done = ApiRoutes::course(9, 10, $now);
pin('a completed course', array(true, 4, null), array($done['completed'], $done['done'], $done['resume_lesson']));
foreach (array('revoked seat' => array(7, 10), 'another user\'s course' => array(8, 10), 'stranger' => array(6, 10), 'missing course' => array(5, 99999), 'a product that is not a course' => array(5, 11), 'no caller' => array(0, 10)) as $label => [$user, $item]) {
    pin($label . ': 404', 'not_found', api_try(static fn (): array => ApiRoutes::course($user, $item, $now))[0]);
    pin($label . ': the web page agrees', 'none', web_outcome(Routes::COURSE, $item, $user, $now));
}
pin('own course: the web page agrees', 'ok', web_outcome(Routes::COURSE, 10, 5, $now));

harness_section('titles with code in them');
$now = strtotime('2026-11-20 12:00:00 UTC');
api_world($now);
$coded = Plugin::courses()->find(10);
$names = array();
foreach ($coded->lessonIds() as $n => $id) {
    $entry = Plugin::lessons()->find($id);
    if ($entry !== null) {
        $names[$id]   = 'Tag ' . $n . ': <h1> & &lt;p&gt;';
        $entry->title = Text::store($names[$id], 200);
        Plugin::lessons()->save($entry);
    }
}
$coded->sections[0]['title'] = Text::store('All <tags>', 200);
Plugin::courses()->save($coded);
$outline = ApiRoutes::course(9, 10, $now);
pin('the outline gives them as typed', array('All <tags>', array_values($names)), array($outline['sections'][0]['title'], array_column(array_merge(...array_column($outline['sections'], 'items')), 'title')));
$ids = array_keys($names);
$one = ApiRoutes::lesson(9, $ids[1], $now);
pin('so does a lesson, with the ones around it', array($names[$ids[1]], $names[$ids[0]], $names[$ids[2]]), array($one['title'], $one['previous']['title'], $one['next']['title']));
pin('and the answer for a locked one', $names[$ids[1]], api_try(static fn (): array => ApiRoutes::lesson(5, $ids[1], $now))[1][1]['lesson']['title'] ?? null);

harness_section('scopes and the problem code');
pin('scopes', array(
    'ext:lms:read'  => array('description' => 'Read own courses, lessons and progress.', 'audience' => 'user'),
    'ext:lms:write' => array('description' => 'Mark own lessons done.', 'audience' => 'user'),
    'ext:lms:teach' => array('description' => 'Read own teacher courses, their students\' names and progress, and own earnings and payouts.', 'audience' => 'user'),
), ApiRoutes::scopes(array()));
pin('scopes: not an array', 'x', ApiRoutes::scopes('x'));
pin('problem code', array('ext_lms_locked' => array(403, 'This lesson is not open yet.')), ApiRoutes::problemCodes(array()));

harness_section('schemas');
$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (is_file($core . '/oc-includes/vendor/autoload.php')) {
    require_once $core . '/oc-includes/vendor/autoload.php';
    $validator = new \mindstellar\api\schema\Validator();
    $schemas   = ApiRoutes::schemas();
    foreach ($schemas as $name => $schema) {
        pin('core accepts ' . $name, array(), $validator->schemaProblems($schema));
    }
    $fits = static fn (string $name, array $data): array => $validator->check($schemas[$name], json_decode((string) json_encode($data), true));
    foreach (ApiRoutes::courses(9) + array(9 => ApiRoutes::courses(7)[0], 10 => ApiRoutes::courses(5)[0]) as $row) {
        pin('a course fits Course', array(), $fits('Course', $row));
    }
    pin('an outline fits Outline', array(), $fits('Outline', ApiRoutes::course(5, 10, $now)));
    pin('an open lesson fits Lesson', array(), $fits('Lesson', ApiRoutes::lesson(5, $welcome, $now)));
    pin('a preview lesson fits Lesson', array(), $fits('Lesson', ApiRoutes::lesson(6, $welcome, $now)));
    pin('a quiz fits Lesson', array(), $fits('Lesson', ApiRoutes::lesson(9, $quiz, $now)));
    pin('a mark fits Marked', array(), $fits('Marked', ApiRoutes::complete(9, $formula, true, $now)));
    pin('the body: done false', array(), $fits('Mark', array('done' => false)));
    check('the body: an unknown field is refused', $fits('Mark', array('lesson' => 3)) !== array());
    check('the body: done must be true or false', $fits('Mark', array('done' => 'no')) !== array());
} else {
    echo "SKIP  schemas: core not found\n";
    check('core found for the schema check', getenv('REQUIRE_CORE') !== '1');
}

exit(harness_result());
