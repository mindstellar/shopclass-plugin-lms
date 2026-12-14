<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The course box on the product page. */

require __DIR__ . '/lib/front.php';
require __DIR__ . '/lib/byline-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\Front\CourseBox;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Byline;

/** The box for course 10 as user $user, as markup. */
function box(int $user): string
{
    $view = CourseBox::view(10, $user, 'https://example.test/p/10');

    return $view === null ? '' : CourseBox::html($view);
}

/** A lesson of course 10 by title. */
function lms_lesson_id_box(string $title): int
{
    foreach (Plugin::lessons()->many(Plugin::courses()->find(10)->lessonIds()) as $lesson) {
        if ($lesson->title === $title) {
            return $lesson->id;
        }
    }

    return 0;
}

harness_section('actions');
$enrol = lms_world(0);
$out = box(0);
check('free, signed out: sign in link', str_contains($out, 'Sign in to enrol') && str_contains($out, 'login?return='));
check('free, signed out: no enrol form', !str_contains($out, '<form'));
$GLOBALS['lmsUser'] = 5;
$out = box(5);
check('free, signed in: enrol form', str_contains($out, 'Enrol for free') && str_contains($out, '<form method="post" action="https://example.test/lms-enrol"'));
check('form carries the course id', str_contains($out, 'name="course" value="10"'));
$enrol->insert(5, 10, null, 1000);
$out = box(5);
check('enrolled: go to course', str_contains($out, 'Go to course') && str_contains($out, 'lms-learn-course/10') && !str_contains($out, '<form'));
check('enrolled: nothing done yet', (bool) preg_match('~Go to course</a>\s*<span class="lms-progress-label">0 of 4 done</span>~', $out));
Plugin::enrolments()->mark(5, 10, lms_lesson_id_box('Formulas'), true);
check('enrolled: the count follows a mark', str_contains(box(5), '<span class="lms-progress-label">1 of 4 done</span>'));
pin('enrolled: the view carries the counts', array('done' => 1, 'total' => 4), CourseBox::view(10, 5, 'x')['progress']);
check('another student sees no count', !str_contains(box(6), 'lms-progress-label') && CourseBox::view(10, 6, 'x')['progress'] === null);
check('a visitor sees no count', !str_contains(box(0), 'lms-progress-label') && !str_contains(box(0), ' done<'));
$enrol->setStatus(1, 'revoked', null);
check('revoked seat does not say go to course', !str_contains(box(5), 'Go to course'));
check('revoked seat shows no count', !str_contains(box(5), 'lms-progress-label'));

lms_world();
$out = box(5);
check('paid: no action', !str_contains($out, 'Enrol for free') && !str_contains($out, 'Sign in to enrol') && !str_contains($out, 'Go to course') && !str_contains($out, '<form'));
check('paid: still shows what is included', str_contains($out, 'This course includes'));

lms_world(500);
check('any price above 0: no action', !str_contains(box(5), 'Enrol for free'));
lms_world(null);
check('no price at all: no action', !str_contains(box(5), 'Enrol for free') && !str_contains(box(0), 'Sign in to enrol'));

harness_section('content');
lms_world(0);
$out = box(0);
check('lesson title is escaped', str_contains($out, 'Welcome &lt;b&gt;all&lt;/b&gt;') && !str_contains($out, '<b>all</b>'));
check('preview row links to its lesson', (bool) preg_match('~<a [^>]*href="https://example.test/lms-learn-lesson/\d+"[^>]*>Welcome~', $out));
check('other rows have no link', !str_contains($out, '>Typing data</a>') && !str_contains($out, '>Formulas</a>') && !str_contains($out, '>Quiz one</a>'));
check('includes lessons and sections', str_contains($out, '3 lessons in 2 sections'));
check('includes video time', str_contains($out, '1 h 12 min of video'));
check('includes files', str_contains($out, '2 files to download'));
check('certificate row with the switch on', str_contains($out, '<li><span class="lms-ico lms-ico-award" aria-hidden="true"></span>Certificate when you finish</li>'), $out);
pin('the view says so', true, CourseBox::view(10, 0, 'x')['certificate']);
$with = Plugin::courses()->find(10);
Plugin::courses()->save(new Course(10, false, $with->sections));
check('no certificate row with the switch off', !str_contains(box(0), 'Certificate') && !str_contains(box(0), 'lms-ico-award') && str_contains(box(0), 'This course includes'));
pin('and the view says so', false, CourseBox::view(10, 0, 'x')['certificate']);
Plugin::courses()->save($with);
check('drip line', str_contains($out, 'open over time'));
check('a video row has the video mark and its length', (bool) preg_match('~<span class="lms-ty lms-ty-video" aria-hidden="true"></span>\s*<span class="lms-t"><a [^>]+>Welcome.*?<span class="lms-d">3 min</span>~s', $out), $out);
check('a reading row has the reading mark and says read', (bool) preg_match('~<span class="lms-ty lms-ty-read" aria-hidden="true"></span>\s*<span class="lms-t">Typing data</span>.*?<span class="lms-d">9 min read</span>~s', $out), $out);
check('a quiz with no question yet says Quiz', (bool) preg_match('~<span class="lms-ty lms-ty-quiz" aria-hidden="true"></span>\s*<span class="lms-t">Quiz one</span>\s*<span class="lms-d">Quiz</span>~', $out), $out);
$quizRow       = Plugin::lessons()->find(lms_lesson_id_box('Quiz one'));
$quizRow->quiz = array('questions' => array(array('id' => 1, 'type' => 'single', 'text' => 'SECRET', 'options' => array(array('id' => 1, 'text' => 'SECRET', 'right' => true)))));
Plugin::lessons()->save($quizRow);
check('and its question count once it has one', str_contains(box(0), '<span class="lms-d">1 question</span>') && !str_contains(box(0), 'SECRET'));
check('the totals line sits by the expand link', (bool) preg_match('~<span class="lms-syllabus-totals">2 sections · 3 lessons · 1 quiz · 1 h 12 min</span>\s*<button type="button" class="lms-link" data-lms-expand~', $out), $out);
check('nothing private', !str_contains($out, 'SECRET'));
check('every class starts with lms-', !preg_match('~class="(?!lms-)~', $out));

harness_section('teacher and students');
$enrol = lms_world(0);
check('no teacher and no student: neither line', !str_contains(box(0), 'lms-teacher') && !str_contains(box(0), 'lms-students'));
pin('and the view says so', array('', 0), array(CourseBox::view(10, 0, 'x')['teacher'], CourseBox::view(10, 0, 'x')['students']));
$named          = Plugin::courses()->find(10);
$named->teacher = 'Priya Raman';
Plugin::courses()->save($named);
foreach (array(5, 6, 7) as $student) {
    $enrol->insert($student, 10, null, 1000);
}
$enrol->setStatus(3, 'revoked', null);
$out = box(0);
check('the teacher line', str_contains($out, '<p class="lms-teacher">Taught by Priya Raman</p>'), $out);
check('the student count, active seats only', str_contains($out, '<p class="lms-students">2 students</p>'), $out);
$enrol->setStatus(2, 'revoked', null);
check('one student reads in the singular', str_contains(box(0), '<p class="lms-students">1 student</p>'));
osc_set_preference('show_students', '0', 'lms');
check('the setting hides the count and keeps the teacher', !str_contains(box(0), 'lms-students') && str_contains(box(0), 'lms-teacher'));
osc_delete_preference('show_students', 'lms');
check('no point: no What you will learn', !str_contains($out, 'lms-points'));
$named->teacher = 'Tom &amp; Ann';
$named->learn   = array('Cut &amp; paste', 'Read &lt;b&gt; tags');
Plugin::courses()->save($named);
$out = box(0);
check('a stored entity prints once', str_contains($out, 'Taught by Tom &amp; Ann</p>'), $out);
check('the points print as a list, as text', (bool) preg_match('~<div class="lms-points">\s*<h3>What you will learn</h3>\s*<ul>\s*<li>Cut &amp; paste</li>\s*<li>Read &lt;b&gt; tags</li>\s*</ul>~', $out), $out);
$view            = CourseBox::view(10, 0, 'x');
$view['teacher'] = 'Priya <b>"Raman"';
check('a name with markup prints as text', str_contains(CourseBox::html($view), 'Taught by Priya &lt;b&gt;&quot;Raman&quot;</p>'), CourseBox::html($view));
check('every class still starts with lms-', !preg_match('~class="(?!lms-)~', $out));

harness_section('the outline for themes');
lms_world(0);
$outline = CourseBox::outline(10);
pin('the product title and each section with its rows', array('Spreadsheets <i>101</i>', array('Start', ''), array('Welcome <b>all</b>', 'Typing data', 'Quiz one')), array($outline['title'], array_column($outline['sections'], 'title'), array_column($outline['sections'][0]['rows'], 'title')));
check('and nothing private', !str_contains((string) json_encode($outline), 'SECRET'));
pin('a product that is not a course has none', null, CourseBox::outline(11));
mindstellar\lms\Products::$finder = static fn (array $ids): array => array(10 => array('title' => 'Hidden', 'price' => 0, 'currency' => 'EUR', 'live' => false));
pin('nor has a course that is off the shop', null, CourseBox::outline(10));

harness_section('not a course');
lms_world(0);
pin('no box for a product that is not a course', null, CourseBox::view(11, 5, 'x'));

harness_section('prepare and render');
CourseBox::$assets = false;
CourseBox::prepare(array('pk_i_id' => 11));
ob_start();
CourseBox::render(array('pk_i_id' => 11));
pin('other product prints nothing', '', ob_get_clean());
CourseBox::prepare(array('pk_i_id' => 10));
harness_section('teacher link');
lms_world(0);
$free = Plugin::courses()->find(10);
$free->teacher = 'Free Name';
Plugin::courses()->save($free);
$out = box(0);
check('admin course: the free text, not a link', str_contains($out, 'Taught by Free Name') && !str_contains($out, '<a href="https://example.test/lms-teacher-page'));
byline_world(array(10 => 7), array(7 => array('name' => 'Ana <López>', 'username' => 'ana', 'live' => true)), array(7));
$out = box(0);
check('teacher course: the account name links to the page, escaped', str_contains($out, 'Taught by <a href="https://example.test/lms-teacher-page/ana">Ana &lt;López&gt;</a>'), $out);
pin('the view carries both', array('Ana <López>', 'https://example.test/lms-teacher-page/ana'), array(CourseBox::view(10, 0, 'x')['teacher'], CourseBox::view(10, 0, 'x')['teacherUrl']));
byline_world(array(10 => 7), array(7 => array('name' => 'Ana', 'username' => 'ana', 'live' => false)), array(7));
$out = box(0);
check('a teacher whose page would 404: the course text, no link', str_contains($out, 'Taught by Free Name') && !str_contains($out, '<a href="https://example.test/lms-teacher-page'));
Byline::use(null);

ob_start();
CourseBox::render(array('pk_i_id' => 10));
check('course prints the box', str_contains(ob_get_clean(), 'lms-box'));
ob_start();
CourseBox::render(array('pk_i_id' => 10));
pin('prints once', '', ob_get_clean());

exit(harness_result());
