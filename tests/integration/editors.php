<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The shared course and lesson editors against real core: a teacher builds an own draft, every course that is not
 * theirs to change answers not_found with no row changed, and two saves of one course take turns on its lock.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/editors.php
 */

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as "lms".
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

use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\Courses;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\user\role\UserRoleStore;

if (($argv[1] ?? '') === 'child') {
    // One teacher's add-lesson in a process of its own: php editors.php child <database> <user> <course> <section>
    [, , $database, $user, $course, $section] = $argv;
    $database = scratchdb_name($database);
    $admin    = scratchdb_bootstrap($database);
    $admin->select_db($database);
    scratchdb_register_services();
    lms_env();
    lms_load_plugin();
    lms_teacher_roles();
    $r = CourseEditor::real()->addEntry(Editor::teacher((int) $user), (int) $course, (int) $section, Lesson::LESSON, array(), 'From a child');
    echo "\nLMS_RESULT " . $r->code . "\n";
    exit(0);
}

$database = 'osc_lms_editors_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
require_once ABS_PATH . 'oc-includes/osclass/helpers/hSanitize.php';
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

$tess = seed_user($admin, 'tess', 'tess@example.test');
$tara = seed_user($admin, 'tara', 'tara@example.test');
$tim  = seed_user($admin, 'tim', 'tim@example.test');
$abe  = seed_user($admin, 'abe', 'abe@example.test');
foreach (array($tess, $tara, $tim) as $id) {
    lms_teacher_give($id, $boss);
}

$own      = lms_teacher_draft($tess, $cat, 'Bread at home');
$live     = lms_teacher_draft($tess, $cat, 'Sourdough');
$theirs   = lms_teacher_draft($tara, $cat, 'Knife skills');
$timDraft = lms_teacher_draft($tim, $cat, 'Pasta');
$given    = seed_item($admin, $cat, $tess, 'Given by the admin', 9.0);
$abeDraft = seed_item($admin, $cat, $abe, 'Asked, not given', 9.0);
Plugin::courses()->create($given);
Plugin::courses()->save(new Course($abeDraft, false, array(), '', array(), Course::DRAFT));
(new UserRoleStore())->put($abe, \mindstellar\lms\Teacher\Role::ID, UserRoleStore::ASKED, 'Please', '2026-12-01 10:00:00');
lms_teacher_take($tim, $boss);
scratchdb_forget_cache();

/** What a fresh process would read: new stores over the same table. */
$stored  = static fn (int $id): ?Course => (new Courses(new KvStore()))->find($id);
$lessons = static fn (): Lessons => new Lessons(new KvStore());
$rows    = static fn (): array => $admin->query("SELECT s_group, s_key, s_value FROM {$p}t_key_value WHERE s_group LIKE 'lms\\_%' ORDER BY s_group, s_key")->fetch_all(MYSQLI_ASSOC);
$courses = CourseEditor::real();
$content = LessonEditor::real();
$by      = Editor::teacher($tess);

harness_section('a teacher builds an own draft');
pin('a section', EditResult::ADDED, $courses->addSection($by, $own, array())->code);
$section = $stored($own)->sections[0]['id'];
$lesson  = $courses->addEntry($by, $own, $section, Lesson::LESSON, array(), 'Mixing <b>dough</b>');
$quiz    = $courses->addEntry($by, $own, $section, Lesson::QUIZ, array(), 'Check');
pin('a lesson and a quiz, in order', array($lesson->lessonId, $quiz->lessonId), $stored($own)->sections[0]['items']);
pin('each belongs to the course', array($own, $own), array($lessons()->find($lesson->lessonId)->course, $lessons()->find($quiz->lessonId)->course));
$r = $courses->saveOutline($by, $own, array('outline' => json_encode(array(array('id' => $section, 'title' => 'Week one', 'items' => array($quiz->lessonId, $lesson->lessonId)))), 'learn' => "Knead\nShape", 'teacher' => 'Not mine to set'));
$c = $stored($own);
pin('the outline is saved and read back', array(true, 'Week one', array($quiz->lessonId, $lesson->lessonId), array('Knead', 'Shape')), array($r->ok, $c->sections[0]['title'], $c->lessonIds(), $c->learn));
pin('the course is still a draft with no teacher name', array(Course::DRAFT, ''), array($c->state, $c->teacher));
$r = $content->save($by, $lesson->lessonId, Lesson::LESSON, array('title' => 'Mixing', 'body' => '<p>Flour <strong>first</strong></p><script>alert(1)</script>', 'video' => 'https://youtu.be/abcDEF12345', 'length' => '3:00', 'drip' => '0', 'preview' => '1'));
$saved = $lessons()->find($lesson->lessonId);
pin('a lesson is saved', array(true, 'Mixing', 180, true), array($r->ok, $saved->title, $saved->seconds, $saved->preview));
check('by core\'s cleaner', str_contains($saved->body, '<strong>first</strong>') && !str_contains($saved->body, 'script'), $saved->body);
$r = $content->delete($by, $quiz->lessonId, $own);
pin('a quiz is deleted', array(true, null, array($lesson->lessonId)), array($r->ok, $lessons()->find($quiz->lessonId), $stored($own)->lessonIds()));

harness_section('what is not theirs to change');
$liveLesson = $lessons()->create($live, Lesson::LESSON, 'Starter');
$liveCourse = $stored($live);
$liveCourse->sections = array(array('id' => Plugin::store()->nextId(), 'title' => 'One', 'items' => array($liveLesson->id)));
Plugin::courses()->save($liveCourse);
check('the admin puts one draft live', (new ListingService())->enable($live));
$alien = $lessons()->create($theirs, Lesson::LESSON, 'Of another teacher');
$c     = $stored($theirs);
$c->sections = array(array('id' => Plugin::store()->nextId(), 'title' => 'One', 'items' => array($alien->id)));
Plugin::courses()->save($c);
$cases = array(
    'another teacher\'s draft'        => array($tess, $theirs, $alien->id),
    'an own live course'              => array($tess, $live, $liveLesson->id),
    'an own course given by the admin' => array($tess, $given, 0),
    'an own draft, the role taken'    => array($tim, $timDraft, 0),
    'a draft of a user whose role is asked' => array($abe, $abeDraft, 0),
    'id 999999'                       => array($tess, 999999, 0),
);
foreach ($cases as $label => [$user, $course, $lessonId]) {
    $who    = Editor::teacher($user);
    $before = $rows();
    $sec    = $stored($course)?->sections[0]['id'] ?? 1;
    $codes  = array(
        $courses->saveOutline($who, $course, array('outline' => '[]', 'learn' => 'x'))->code,
        $courses->addSection($who, $course, array())->code,
        $courses->addEntry($who, $course, $sec, Lesson::QUIZ, array(), 'Sneaky')->code,
        $courses->removeCourse($who, $course)->code,
    );
    if ($lessonId > 0) {
        $codes[] = $content->save($who, $lessonId, Lesson::LESSON, array('title' => 'Taken over'))->code;
        $codes[] = $content->delete($who, $lessonId)->code;
        $codes[] = $content->delete($who, $lessonId, $own)->code;
    }
    pin($label . ': not found, and remove refused', array_merge(array_fill(0, 3, EditResult::NOT_FOUND), array(EditResult::REFUSED), $lessonId > 0 ? array_fill(0, 3, EditResult::NOT_FOUND) : array()), $codes);
    pin($label . ': no row changes', $before, $rows());
}

harness_section('a lesson of another course');
$before = $rows();
$courses->saveOutline($by, $own, array('outline' => json_encode(array(array('id' => $section, 'title' => 'Week one', 'items' => array($lesson->lessonId, $alien->id, $liveLesson->id))))));
pin('a posted outline does not take it', array($lesson->lessonId), $stored($own)->lessonIds());
pin('and its course is unchanged', array_values(array_filter($before, static fn (array $r): bool => $r['s_key'] === (string) $theirs)), array_values(array_filter($rows(), static fn (array $r): bool => $r['s_key'] === (string) $theirs)));
pin('a delete naming the own draft is refused', array(EditResult::NOT_FOUND, true), array($content->delete($by, $alien->id, $own)->code, $lessons()->find($alien->id) !== null));

harness_section('a held lock');
$lock  = Courses::lockName($own);
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
pin('the racer holds the course', '1', (string) $racer->query("SELECT GET_LOCK('" . $racer->real_escape_string($lock) . "', 0)")->fetch_row()[0]);
$before = $rows();
pin('a teacher\'s save answers busy', EditResult::BUSY, $courses->addSection($by, $own, array())->code);
pin('and changes nothing', $before, $rows());

harness_section('two saves at once take turns');
$had  = count($stored($own)->lessonIds());
$kids = array();
foreach (array(1, 2) as $unused) {
    $pipes  = array();
    $proc   = proc_open(
        array(PHP_BINARY, __FILE__, 'child', $database, (string) $tess, (string) $own, (string) $section),
        array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes,
        null,
        array('SHOPCLASS_CORE' => $lmsCore) + getenv()
    );
    $kids[] = array($proc, $pipes);
}
$waiting = 0;
for ($until = microtime(true) + 30; microtime(true) < $until; usleep(20000)) {
    $waiting = 0;
    foreach ($admin->query('SHOW FULL PROCESSLIST')->fetch_all(MYSQLI_ASSOC) as $thread) {
        $waiting += $thread['db'] === DB_NAME && str_contains((string) $thread['Info'], 'GET_LOCK(\'' . $lock) ? 1 : 0;
    }
    if ($waiting >= 2 || count(array_filter($kids, static fn (array $k): bool => proc_get_status($k[0])['running'])) < 2) {
        break;
    }
}
pin('both wait for the course', 2, $waiting);
$racer->query("SELECT RELEASE_LOCK('" . $racer->real_escape_string($lock) . "')");
$racer->close();
$said = array();
foreach ($kids as [$proc, $pipes]) {
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    proc_close($proc);
    $said[] = preg_match('/LMS_RESULT (\S+)/', $out, $m) === 1 ? $m[1] : 'crashed: ' . substr($out, -400);
}
pin('both are added', array(EditResult::ADDED, EditResult::ADDED), $said);
pin('and the outline keeps both', $had + 2, count($stored($own)->lessonIds()));

exit(harness_result());
