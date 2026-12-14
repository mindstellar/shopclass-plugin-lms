<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The teacher's outline page and its post against real core: what is drawn, what each action stores, the limits, the
 * token, and that no course that is not the teacher's own draft can be read or changed. Each request runs in a process
 * of its own (lib/teach-child.php).
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-outline.php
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
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Text;
use mindstellar\lms\Teacher\Routes;

$database = 'osc_lms_teach_outline_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');

Plugin::upgrade();
$cat = lms_teacher_site($admin);
scratchdb_forget_cache();
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

/**
 * One request in a child process.
 *
 * @param array<string,mixed> $fields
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

/** A post of the outline page as a teacher. */
function post(int $user, int $course, string $do, array $more = array(), bool $token = true): array
{
    return teach($user, Routes::OUTLINE_SAVE, '', 'POST', $token, array('course' => (string) $course, 'do' => $do) + $more);
}

/** The stored course, read fresh. */
function stored(int $id): ?Course
{
    Plugin::reset();
    scratchdb_forget_cache();

    return Plugin::courses()->find($id);
}

/** The sections of a course as titles and the titles of their lessons. */
function shape(int $id): array
{
    $course = stored($id);
    $out    = array();
    foreach ($course === null ? array() : $course->sections as $section) {
        $out[Text::typed($section['title'])] = array_map(static fn (int $lid): string => Text::typed(Plugin::lessons()->find($lid)?->title ?? '?'), $section['items']);
    }

    return $out;
}

/** Sections with real lessons put into a course row: array(title => list of array(type, title)). */
function fill(int $courseId, array $spec): array
{
    $course = stored($courseId);
    $ids    = array();
    foreach ($spec as $title => $entries) {
        $items = array();
        foreach ($entries as [$type, $name]) {
            $lesson = Plugin::lessons()->create($courseId, $type, $name);
            $items[] = $lesson->id;
            $ids[$name] = $lesson->id;
        }
        $course->sections[] = array('id' => Plugin::store()->nextId(), 'title' => $title, 'items' => $items);
    }
    Plugin::courses()->save($course);

    return $ids;
}

harness_section('fixtures');
$tess = seed_user($admin, 'tess', 'tess@example.test');
$tara = seed_user($admin, 'tara', 'tara@example.test');
$mo   = seed_user($admin, 'mo', 'mo@example.test');
foreach (array($tess, $tara) as $id) {
    lms_teacher_give($id, $boss);
}
$empty  = lms_teacher_draft($tess, $cat, 'Empty course');
$build  = lms_teacher_draft($tess, $cat, 'Built course');
$full   = lms_teacher_draft($tess, $cat, 'Full course');
$taraC  = lms_teacher_draft($tara, $cat, 'Tara course');
$live   = lms_teacher_draft($tess, $cat, 'Live course');
$given  = seed_item($admin, $cat, $tess, 'Given course', 9.0);
$noOwn  = seed_item($admin, $cat, null, 'School course', 9.0);
$plain  = seed_item($admin, $cat, $tess, 'Plain product', 9.0);
Plugin::courses()->create($given);
Plugin::courses()->create($noOwn);
$approved = Plugin::courses()->find($live);
$approved->state = Course::LIVE;
Plugin::courses()->save($approved);
(new ListingService())->enable($live);
scratchdb_forget_cache();
$taraIds = fill($taraC, array('Tara section' => array(array(Lesson::LESSON, 'Tara lesson'))));
$liveIds = fill($live, array('Live section' => array(array(Lesson::LESSON, 'Live lesson'))));
$givenIds = fill($given, array('Given section' => array(array(Lesson::LESSON, 'Given lesson'))));
pin('the live course is live and the draft is a draft', array('live', 'draft'), array(stored($live)->state, stored($empty)->state));

harness_section('the empty outline');
$r = teach($tess, Routes::OUTLINE, (string) $empty);
check('an empty draft shows the quiet line and Add a section', $r['status'] === 200 && str_contains($r['body'], 'No sections yet') && str_contains($r['body'], 'Add a section'), json_encode($r));
check('the page is no-store and posts to the save route with a token', in_array('Cache-Control: private, no-store', $r['sent'], true) && str_contains($r['body'], 'CSRFToken') && str_contains($r['body'], 'name="course" value="' . $empty . '"'));

harness_section('add a section, a lesson and a quiz');
$r = post($tess, $empty, 'add-section');
check('add-section goes back to the outline with a line', $r['status'] === 302 && str_contains($r['location'], '') && $r['flash'] === array('The section is added.'), json_encode($r));
$sections = stored($empty)->sections;
pin('one section is stored, with the default title', array('Section 1'), array_column($sections, 'title'));
$sid  = $sections[0]['id'];
$r    = post($tess, $empty, 'add-lesson-' . $sid, array('new_title_' . $sid => 'Hello & goodbye'));
check('add-lesson reports the lesson added', $r['status'] === 302 && $r['flash'] === array('The lesson is added. Write it.'), json_encode($r));
$r = post($tess, $empty, 'add-quiz-' . $sid, array('new_title_' . $sid => 'Quiz one'));
check('add-quiz reports the quiz added', $r['status'] === 302 && $r['flash'] === array('The quiz is added. Write its questions.'), json_encode($r));
$r = post($tess, $empty, 'add-lesson-' . $sid);
pin('both are stored in order; an empty title gets the default', array('Section 1' => array('Hello & goodbye', 'Quiz one', 'New lesson')), shape($empty));
$types = array_map(static fn (int $lid): string => Plugin::lessons()->find($lid)->type, stored($empty)->sections[0]['items']);
pin('the quiz is a quiz', array(Lesson::LESSON, Lesson::QUIZ, Lesson::LESSON), $types);
$r = teach($tess, Routes::OUTLINE, (string) $empty);
check('the page draws the section and its three rows, escaped', substr_count($r['body'], 'data-sort-item') === 3 && str_contains($r['body'], 'Hello &amp; goodbye') && str_contains($r['body'], 'Quiz one') && !str_contains($r['body'], 'Hello & goodbye'), substr($r['body'], 0, 400));
check('the teacher gets Edit links for all three rows', substr_count($r['body'], '>Edit<') === 3);

harness_section('rename, reorder, remove');
$built = fill($build, array('One' => array(array(Lesson::LESSON, 'A'), array(Lesson::LESSON, 'B')), 'Two' => array(array(Lesson::QUIZ, 'Q'))));
$one   = stored($build)->sections[0]['id'];
$two   = stored($build)->sections[1]['id'];
$posted = json_encode(array(
    array('id' => $two, 'title' => 'Second first', 'items' => array($built['Q'], $built['B'])),
    array('id' => $one, 'title' => 'Renamed', 'items' => array($built['A'])),
));
$r = post($tess, $build, 'save-outline', array('outline' => $posted));
check('a posted outline is saved', $r['status'] === 302 && $r['flash'] === array('The outline is saved.'), json_encode($r));
pin('sections and rows follow the post', array('Second first' => array('Q', 'B'), 'Renamed' => array('A')), shape($build));
pin('the state stays a draft', 'draft', stored($build)->state);
$r = post($tess, $build, 'remove-' . $built['A']);
check('removing a lesson says so', $r['status'] === 302 && $r['flash'] === array('The lesson is deleted.'), json_encode($r));
pin('the lesson is gone from the row and from the outline', array('Second first' => array('Q', 'B'), 'Renamed' => array()), shape($build));
check('the lesson row is deleted', Plugin::lessons()->find($built['A']) === null);
$posted = json_encode(array(array('id' => $two, 'title' => 'Second first', 'items' => array($built['Q'], $built['B']))));
$r      = post($tess, $build, 'save-outline', array('outline' => $posted));
pin('an empty section is removed by posting the outline without it', array('Second first' => array('Q', 'B')), shape($build));

harness_section('limits');
$course = stored($full);
for ($i = 1; $i <= Course::MAX_SECTIONS; $i++) {
    $course->sections[] = array('id' => $i, 'title' => 'S' . $i, 'items' => $i === 1 ? range(900001, 900000 + Course::MAX_ITEMS) : array());
}
Plugin::courses()->save($course);
$r = post($tess, $full, 'add-section');
check('the 101st section is refused with the builder message', $r['status'] === 302 && $r['flash'] === array('The course has the most sections it can hold.'), json_encode($r));
pin('no section was added', Course::MAX_SECTIONS, count(stored($full)->sections));
$r = post($tess, $full, 'add-lesson-2', array('new_title_2' => 'One too many'));
check('the 501st entry is refused with the builder message', $r['status'] === 302 && $r['flash'] === array(sprintf('A course has at most %d lessons and quizzes.', Course::MAX_ITEMS)), json_encode($r));
pin('no entry was added', Course::MAX_ITEMS, count(stored($full)->lessonIds()));

harness_section('the token and the method');
$before = shape($build);
$r      = post($tess, $build, 'add-section', array(), false);
check('a post with no token changes nothing', shape($build) === $before && $r['flash'] === array('Probable invalid request.'), json_encode(array($r, shape($build))));
$r = post($tess, $build, 'drop-everything');
pin('an action it does not know answers 404', 404, $r['status']);

harness_section('who may post');
$r = post($mo, $build, 'add-section');
pin('a member gets 404', 404, $r['status']);
$r = post(0, $build, 'add-section');
check('a signed-out post is sent to sign in', $r['status'] === 302 && count(stored($build)->sections) === 1, json_encode($r));

harness_section('a course that is not theirs');
$taraBefore  = shape($taraC);
$tessBuild   = shape($build);
$liveBefore  = shape($live);
$givenBefore = shape($given);
$taraSid     = stored($taraC)->sections[0]['id'];
$foreign     = json_encode(array(array('id' => $taraSid, 'title' => 'Hijack', 'items' => array($taraIds['Tara lesson']))));
$cases       = array(
    'another teacher\'s draft'           => $taraC,
    'an admin-made course the teacher owns' => $given,
    'an admin-made course with no owner' => $noOwn,
    'a product that is no course'        => $plain,
    'an id that is not there'            => 999999,
);
foreach ($cases as $label => $courseId) {
    foreach (array('add-section', 'save-outline', 'add-lesson-' . $taraSid, 'add-quiz-' . $taraSid) as $do) {
        $r = post($tess, $courseId, $do, array('outline' => $foreign, 'new_title_' . $taraSid => 'Sneaky'));
        pin($label . ': ' . $do . ' answers 404', 404, $r['status']);
    }
}
foreach (array('another teacher\'s lesson' => $taraIds['Tara lesson'], 'a live course\'s lesson' => $liveIds['Live lesson'], 'a given course\'s lesson' => $givenIds['Given lesson']) as $label => $lessonId) {
    $r = post($tess, $build, 'remove-' . $lessonId);
    pin('removing ' . $label . ' through an own course answers 404', 404, $r['status']);
    $r = post($tess, (int) array_search($lessonId, array($taraC => $taraIds['Tara lesson'], $live => $liveIds['Live lesson'], $given => $givenIds['Given lesson']), true), 'remove-' . $lessonId);
    pin('only a live lesson in the teacher’s own draft can be removed: ' . $label, $lessonId === $liveIds['Live lesson'] ? 302 : 404, $r['status']);
}
$ownLesson = stored($empty)->sections[0]['items'][0];
$emptyBefore = shape($empty);
$r = post($tess, $build, 'remove-' . $ownLesson);
pin('removing a lesson of another own draft through this draft answers 404', 404, $r['status']);
pin('and that lesson stays in its draft', $emptyBefore, shape($empty));
pin('another teacher\'s course is unchanged', $taraBefore, shape($taraC));
pin('the live course is unchanged', $liveBefore, shape($live));
pin('the admin-made course is unchanged', $givenBefore, shape($given));
pin('the own draft is unchanged', $tessBuild, shape($build));
check('no foreign lesson row was deleted', Plugin::lessons()->find($taraIds['Tara lesson']) !== null && Plugin::lessons()->find($liveIds['Live lesson']) !== null && Plugin::lessons()->find($givenIds['Given lesson']) !== null);

harness_section('foreign lesson ids inside a posted outline');
$mine   = shape($build);
$planted = json_encode(array(array('id' => stored($build)->sections[0]['id'], 'title' => 'Second first', 'items' => array($taraIds['Tara lesson'], $liveIds['Live lesson'], $built['Q'], $built['B']))));
$r      = post($tess, $build, 'save-outline', array('outline' => $planted));
pin('foreign lessons are not placed in the own course', $mine, shape($build));
pin('and they stay in their own courses', array($taraBefore, $liveBefore), array(shape($taraC), shape($live)));

harness_section('outline pages of other courses');
foreach ($cases as $label => $courseId) {
    $r = teach($tess, Routes::OUTLINE, (string) $courseId);
    check($label . ': the page is a 404 or a redirect and shows no title', in_array($r['status'], array(404, 302), true) && !str_contains($r['body'], 'Tara lesson') && !str_contains($r['body'], 'Tara course'), json_encode($r['status']));
}

harness_section('remove a completed lesson from a live course');
osc_set_preference('teacher_live_edits', 'live', Plugin::PAGE);
$now = lms_teacher_draft($tess, $cat, 'Publish immediately');
$ready = stored($now);
$ready->state = Course::LIVE;
Plugin::courses()->save($ready);
(new ListingService())->enable($now);
$lesson = fill($now, array('Practice' => array(array(Lesson::LESSON, 'Bake it'))))['Bake it'];
$seat = Plugin::enrolmentStore()->insert($mo, $now, null, time());
$progress = json_encode(array($lesson => array('done' => time())));
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_lms_enrolment SET s_progress = '$progress' WHERE pk_i_id = " . $seat->id);
$r = teach($tess, Routes::OUTLINE, (string) $now, 'GET', true, array(), array('remove' => $lesson));
$editor = teach($tess, Routes::LESSON, (string) $lesson);
check('the editor uses a singular confirmation', str_contains($editor['body'], '1 student finished this. Delete it for everyone?'));
check('the prompt counts students and posts that count', str_contains($r['body'], '1 student finished') && str_contains($r['body'], 'name="confirmed" value="1"'));
post($tess, $now, 'remove-' . $lesson);
pin('the lesson remains until confirmed', array($lesson), stored($now)->lessonIds());
post($tess, $now, 'remove-' . $lesson, array('confirmed' => '1'));
pin('the matching confirmation removes the lesson', array(), stored($now)->lessonIds());

exit(harness_result());
