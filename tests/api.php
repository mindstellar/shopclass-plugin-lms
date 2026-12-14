<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The ext.lms listing field. */

require __DIR__ . '/lib/front.php';
require __DIR__ . '/lib/byline-kit.php';

use mindstellar\lms\Api;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Teacher\Byline;

/** A lesson of course 10 by title. */
function api_lesson(string $title): int
{
    foreach (Plugin::lessons()->many(Plugin::courses()->find(10)->lessonIds()) as $lesson) {
        if ($lesson->title === $title) {
            return $lesson->id;
        }
    }

    return 0;
}

harness_section('plain product');
$enrol = lms_world(0);
Api::reset();
pin('not a course', array('is_course' => false), Api::value(11, 0));
pin('not a course, signed in', array('is_course' => false), Api::value(11, 5));

harness_section('public caller');
$v = Api::value(10, 0);
check('is course', $v['is_course'] === true);
pin('counts', array(3, 1, 4320), array($v['lessons'], $v['quizzes'], $v['seconds']));
check('free', $v['free'] === true);
check('certificate follows the switch: on', $v['certificate'] === true && !isset($v['certificate_url']));
check('no enrolled, url or enrol_url', !isset($v['enrolled']) && !isset($v['url']) && !isset($v['enrol_url']));
pin('the files of its lessons, each counted once', 2, $v['files'] ?? null);
check('no progress keys', array_intersect(array('done', 'total', 'completed'), array_keys($v)) === array());

harness_section('signed in');
Api::reset();
$v = Api::value(10, 5);
check('not enrolled', $v['enrolled'] === false && !isset($v['url']));
check('enrol_url when free and not enrolled', isset($v['enrol_url']) && str_contains($v['enrol_url'], 'lms-enrol'));
$enrol->insert(5, 10, null, time());
Api::reset();
$v = Api::value(10, 5);
$first = api_lesson('Welcome <b>all</b>');
$last  = api_lesson('Formulas');
check('enrolled, and url resumes at the first open lesson', $v['enrolled'] === true && $v['url'] === 'https://example.test/lms-learn-lesson/' . $first);
pin('enrolled: progress keys', array(0, 4, false), array($v['done'], $v['total'], $v['completed']));
check('no enrol_url once enrolled', !isset($v['enrol_url']));
Api::reset();
$other = Api::value(10, 6);
check('another user is not enrolled and has no progress keys', $other['enrolled'] === false && array_intersect(array('done', 'total', 'completed'), array_keys($other)) === array());
check('signed in, not enrolled: still nothing for a public caller', array_intersect(array('done', 'total', 'completed', 'url'), array_keys(Api::value(10, 0))) === array());

harness_section('progress');
Plugin::enrolments()->mark(5, 10, $first, true);
Api::reset();
$v = Api::value(10, 5);
pin('one done', array(1, 4, false), array($v['done'], $v['total'], $v['completed']));
// "Typing data" opens on day 7 and the quiz has no page, so the next stop is the last lesson.
pin('url skips the done, locked and quiz entries', 'https://example.test/lms-learn-lesson/' . $last, $v['url']);
Plugin::enrolments()->mark(5, 10, $last, true);
Api::reset();
pin('nothing open is left: the course page', 'https://example.test/lms-learn-course/10', Api::value(10, 5)['url']);
$enrol->rows[1]['completedAt'] = 5000;
Api::reset();
$v = Api::value(10, 5);
pin('completed', array(true, 'https://example.test/lms-learn-course/10'), array($v['completed'], $v['url']));
check('types', is_int($v['done']) && is_int($v['total']) && is_bool($v['completed']));
$enrol->setStatus(1, 'revoked', null);
Api::reset();
$v = Api::value(10, 5);
check('revoked: not enrolled, no progress keys, no url', $v['enrolled'] === false && array_intersect(array('done', 'total', 'completed', 'url'), array_keys($v)) === array());
$enrol->setStatus(1, 'active', null);

harness_section('certificate');
$sheet = 'https://example.test/lms-learn-certificate/10';
$cert  = static function (int $userId): array {
    Api::reset();

    return Api::value(10, $userId);
};
pin('completed, active, switch on: the sheet address', $sheet, $cert(5)['certificate_url'] ?? null);
check('a public caller gets the switch and no address', $cert(0)['certificate'] === true && !isset($cert(0)['certificate_url']));
check('another user gets no address', !isset($cert(6)['certificate_url']));
$enrol->rows[1]['completedAt'] = null;
check('not completed: no address', !isset($cert(5)['certificate_url']));
$enrol->rows[1]['completedAt'] = 5000;
$enrol->setStatus(1, 'revoked', null);
check('revoked: no address', !isset($cert(5)['certificate_url']));
$enrol->setStatus(1, 'active', null);
$course = Plugin::courses()->find(10);
$course->certificate = false;
Plugin::courses()->save($course);
$off = $cert(5);
check('switch off: false for everyone and no address', $off['certificate'] === false && !isset($off['certificate_url']) && $cert(0)['certificate'] === false);
check('switch off: the rest of the progress stays', $off['completed'] === true && $off['enrolled'] === true);

harness_section('course facts');
$enrol = lms_world(0);
$fact  = static function (int $userId = 0, bool $list = false): array {
    Api::reset();
    if ($list) {
        Api::prefetch(array(10, 11));
    }

    return Api::value(10, $userId);
};
$bare = $fact();
check('nothing set: no teacher, learn or students', array_intersect(array('teacher', 'learn', 'students'), array_keys($bare)) === array(), (string) json_encode($bare));
pin('the free lesson link is the first preview lesson', 'https://example.test/lms-learn-lesson/' . api_lesson('Welcome <b>all</b>'), $bare['preview_url'] ?? null);
$course          = Plugin::courses()->find(10);
$course->teacher = 'Priya Raman';
$course->learn   = array('Build a budget', 'Read a chart');
Plugin::courses()->save($course);
pin('teacher and learn are public', array('Priya Raman', array('Build a budget', 'Read a chart')), array($fact()['teacher'] ?? null, $fact()['learn'] ?? null));
check('and are in a list read too', ($fact(0, true)['teacher'] ?? null) === 'Priya Raman' && isset($fact(0, true)['learn'], $fact(0, true)['preview_url']));
$course->teacher = 'Tom &amp; Ann O&#039;Hara';
$course->learn   = array('Read &lt;b&gt; tags');
Plugin::courses()->save($course);
pin('stored entities come out as plain text', array('Tom & Ann O\'Hara', array('Read <b> tags')), array($fact()['teacher'], $fact()['learn']));

check('no seat: no students', !isset($fact()['students']));
$enrol->insert(5, 10, null, 1000);
$enrol->insert(6, 10, null, 1000);
$enrol->insert(7, 11, null, 1000);
pin('students counts the seats of this course', 2, $fact()['students'] ?? null);
pin('a signed-in caller reads the same count', 2, $fact(6)['students'] ?? null);
pin('a list read answers the same count, whichever read came first', array(2, 2, 2), array($fact(0, true)['students'] ?? null, $fact(5, true)['students'] ?? null, Api::value(10, 0)['students'] ?? null));
$enrol->setStatus(2, 'revoked', null);
pin('a revoked seat is not counted', 1, $fact()['students'] ?? null);
osc_set_preference('show_students', '0', 'lms');
check('with the setting off there is no count', !isset($fact()['students']) && !isset($fact(5)['students']));
osc_set_preference('show_students', '1', 'lms');
pin('and with it on again there is', 1, $fact()['students'] ?? null);
osc_delete_preference('show_students', 'lms');
$enrol->setStatus(1, 'revoked', null);
check('at 0 there is no count', !array_key_exists('students', $fact()));

$first          = Plugin::lessons()->find(api_lesson('Welcome <b>all</b>'));
$first->preview = false;
Plugin::lessons()->save($first);
check('no preview lesson: no link', !array_key_exists('preview_url', $fact()));
// A quiz that carries the flag from an older stored value is never the free lesson.
foreach (array('Quiz one', 'Formulas', 'Typing data') as $title) {
    $lesson          = Plugin::lessons()->find(api_lesson($title));
    $lesson->preview = true;
    Plugin::lessons()->save($lesson);
}
pin('two preview lessons: the first in outline order', 'https://example.test/lms-learn-lesson/' . api_lesson('Typing data'), $fact()['preview_url'] ?? null);
foreach (Plugin::lessons()->many(Plugin::courses()->find(10)->lessonIds()) as $lesson) {
    $lesson->files = array();
    Plugin::lessons()->save($lesson);
}
check('no file: no count', !array_key_exists('files', $fact()));
$public = $fact();
check('a signed-out caller gets no private field', array_intersect(array('enrolled', 'url', 'done', 'total', 'completed', 'enrol_url', 'certificate_url'), array_keys($public)) === array(), (string) json_encode($public));
check('and no lesson title or content', !preg_match('/Welcome|Typing|Formulas|Quiz one|SECRET/', (string) json_encode($public)));
Products::$finder = static fn (array $ids): array => array(10 => array('title' => 'Hidden', 'price' => 0, 'currency' => 'EUR', 'live' => false, 'url' => '', 'image' => ''));
check('a product off the shop has no free lesson link', !array_key_exists('preview_url', $fact()));

harness_section('paid');
lms_world();
Api::reset();
$v = Api::value(10, 5);
check('paid: not free, no enrol_url', $v['free'] === false && !isset($v['enrol_url']));

harness_section('no titles or content');
$json = json_encode(Api::value(10, 5));
check('no titles', !str_contains($json, 'Welcome') && !str_contains($json, 'Typing') && !str_contains($json, 'SECRET'));

harness_section('schema matches the value');
$enrol = lms_world(0);
$enrol->insert(5, 10, null, 1000);
$course          = Plugin::courses()->find(10);
$course->teacher = 'Priya Raman';
$course->learn   = array('Build a budget');
Plugin::courses()->save($course);
Api::reset();
$schema   = Api::schema();
$all      = array_keys($schema['properties']);
$enrolled = Api::value(10, 5);
check('the enrolled value is the one with progress', isset($enrolled['done'], $enrolled['total'], $enrolled['completed'], $enrolled['url']));
check('and holds the four course facts', isset($enrolled['teacher'], $enrolled['learn'], $enrolled['students'], $enrolled['preview_url']));
$types = array('boolean' => 'is_bool', 'integer' => 'is_int', 'string' => 'is_string', 'array' => 'array_is_list');
foreach (array($enrolled, Api::value(10, 6), Api::value(10, 0), Api::value(11, 0)) as $value) {
    $keys = array_keys($value);
    check('keys known: ' . implode(',', $keys), array_diff($keys, $all) === array());
    foreach ($value as $key => $one) {
        check('type of ' . $key, isset($schema['properties'][$key]) && $types[$schema['properties'][$key]['type']]($one));
    }
}
check('schema stays closed', $schema['additionalProperties'] === false);
pin('required', array('is_course'), $schema['required']);
$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (is_file($core . '/oc-includes/vendor/autoload.php')) {
    require_once $core . '/oc-includes/vendor/autoload.php';
    pin('core accepts the schema', array(), (new \mindstellar\api\schema\Validator())->schemaProblems($schema));
} else {
    check('core found for the schema check', getenv('REQUIRE_CORE') !== '1');
}

harness_section('teacher link');
lms_world(0);
$owners   = array(21 => 7, 22 => 8, 23 => 9, 24 => 7);
$accounts = array(
    7 => array('name' => 'Ana López', 'username' => 'ana', 'live' => true),
    8 => array('name' => 'Gone', 'username' => 'gone', 'live' => false),
    9 => array('name' => 'Role &amp; none', 'username' => 'ex', 'live' => true),
);
$world = byline_world($owners, $accounts, array(7), array(7 => str_repeat('é', 400)), array(7 => 'Spanish &amp; more'));
// Course 24 is the same teacher's, not on the shop; 23's owner lost the role.
Plugin::courses()->save(new Course(25, false, array(), 'Free Name', array(), ''));
Products::$finder = static function (array $ids): array {
    $out = array();
    foreach ($ids as $id) {
        $out[$id] = array('title' => 'C' . $id, 'price' => 0, 'currency' => 'EUR', 'live' => $id !== 24, 'url' => 'u', 'image' => '');
    }

    return $out;
};
Api::reset();
$t = Api::value(21, 0);
pin('teacher course: name, page, headline', array('Ana López', 'https://example.test/lms-teacher-page/ana', 'Spanish & more'), array($t['teacher'] ?? null, $t['teacher_url'] ?? null, $t['teacher_headline'] ?? null));
pin('about is plain and cut at 300 characters', 300, mb_strlen($t['teacher_about'] ?? '', 'UTF-8'));
$free = Plugin::courses()->find(25);
$free->teacher = 'Free Name';
Plugin::courses()->save($free);
$owners += array(25 => 0);
Api::reset();
$a = Api::value(25, 0);
pin('admin course: free text, no page keys', array('Free Name', array()), array($a['teacher'] ?? null, array_values(array_intersect(array('teacher_url', 'teacher_headline', 'teacher_about'), array_keys($a)))));
Api::reset();
$gone = Api::value(22, 0);
check('owner whose page would 404 (account off): no url, no name from the account', !isset($gone['teacher_url']) && !isset($gone['teacher']), json_encode($gone));
$noRole = Api::value(23, 0);
check('no role but the course is live: still a page', ($noRole['teacher_url'] ?? '') === 'https://example.test/lms-teacher-page/ex' && $noRole['teacher'] === 'Role & none');
Api::reset();
$off = Api::value(24, 0);
check('a teacher with the role keeps a page for a course off the shop', ($off['teacher_url'] ?? '') === 'https://example.test/lms-teacher-page/ana');

harness_section('teacher link costs');
$count = static function (array $ids) use (&$world): array {
    Api::reset();
    $world->reads = array('accounts' => 0, 'infos' => 0);
    $world->items->calls = array('facts' => 0, 'ids' => 0);
    Api::prefetch($ids);

    return array($world->reads, $world->items->calls);
};
$many = array();
$accs = array();
for ($i = 0; $i < 24; $i++) {
    $many[100 + $i] = 100 + ($i % 6);
}
for ($u = 100; $u < 106; $u++) {
    $accs[$u] = array('name' => 'T' . $u, 'username' => 't' . $u, 'live' => true);
}
$world = byline_world($many, $accs, range(100, 105));
$six   = $count(array_keys($many));
$one   = array();
foreach (array_keys($many) as $id) {
    $one[$id] = 100;
}
$world = byline_world($one, $accs, range(100, 105));
pin('24 listings: the same reads for 1 teacher and for 6', $count(array_keys($one)), $six);
pin('and each is one read', array(array('accounts' => 1, 'infos' => 1), array('facts' => 1, 'ids' => 0)), $six);
Byline::use(null);

harness_section('listing filter');
Api::reset();
$GLOBALS['lmsUser'] = 0;
$out = Api::listing(array('id' => 10), null);
check('ext.lms.course set', isset($out['ext']['lms']['course']) && $out['ext']['lms']['course']['is_course'] === true);
pin('no id: untouched', array('x' => 1), Api::listing(array('x' => 1), null));

exit(harness_result());
