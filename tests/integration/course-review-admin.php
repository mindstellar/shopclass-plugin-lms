<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as 'lms'.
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
require_once __DIR__ . '/lib/builder-kit.php';

use mindstellar\admin\review\ReviewQueue;
use mindstellar\lms\Admin\CourseNotices;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Course;
use mindstellar\lms\DraftStore;
use mindstellar\lms\Quiz;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;

$database = 'osc_lms_review_admin_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
Plugin::upgrade();
require_once $lmsCore . '/oc-includes/osclass/helpers/hAdminMenu.php';
require_once $lmsCore . '/oc-includes/osclass/helpers/hAdminNotices.php';
$cat = lms_teacher_site($admin);
$user = seed_user($admin, 'Margaret', 'teacher@example.test');
$id   = seed_item($admin, $cat, $user, 'Reading charts', 25.0);
$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_item SET b_enabled = 0 WHERE pk_i_id = $id");
$boss = api_admin_seed_admin($admin, 'boss');
lms_teacher_give($user, $boss);
$mod  = api_admin_seed_admin($admin, 'mod', true);
scratchdb_forget_cache();
require_once __DIR__ . '/lib/review-mail.php';
osc_set_preference('active_plugins', serialize(array('lms/index.php')));
osc_set_preference('currency', 'USD');
osc_set_preference('enableField#f_price@items', '1');
osc_set_preference('language', 'en_US');
osc_set_preference('description_character_length', '5000');
osc_reset_preferences();

$adminRow = Admin::getInstance()->findByPrimaryKey($boss);
Session::getInstance()->_set('adminId', $boss);
Session::getInstance()->_set('adminStamp', \mindstellar\auth\AuthStamp::of($adminRow));

harness_section('the review count');
$queue = ReviewQueue::getInstance();
$kind  = $queue->kind('lms.course');
check('only full admins see pending courses', $kind?->adminsOnly === true);
check('the bell opens the waiting tab', str_contains($kind->link, 'route=lms-courses&tab=waiting'));
pin('nothing waits yet', 0, $kind->count());
$at = '2026-11-15 12:34:00.123456';
Plugin::store()->set('lms_review', (string) $id, array('teacher' => $user, 'at' => $at, 'what' => 'new'));
CourseNotices::submitted($id, $user);
pin('one submission makes one bell entry', 1, $queue->counts()['lms.course']);

$menu = AdminMenu::getInstance();
$menu->init();
ob_start();
$menu->renderAdminMenu();
$sidebar = (string) ob_get_clean();
$count = lms_browser_value($sidebar, '//a[@id="lms-courses"]/span[contains(@class, "osc-count")]');
pin('the Courses sidebar shows the waiting count', '1', $count);
Session::getInstance()->_drop('adminId');
Session::getInstance()->_drop('adminStamp');

harness_section('mail');
check('the admin receives the submission', str_contains(TestMailer::$sent[0]['body'] ?? '', 'Reading charts'));
test_record_mail();
CourseNotices::decided($id, $boss + $user, false, 'Wrong user');
pin('no note goes to another teacher', array(), TestMailer::$sent);
CourseNotices::decided($id, $user, false, 'Fix <b>this</b>');
pin('the owner gets the decision', 'teacher@example.test', TestMailer::$sent[0]['to'] ?? null);
$body = TestMailer::$sent[0]['body'] ?? '';
check('the note stays plain text', str_contains($body, 'Fix &lt;b&gt;this&lt;/b&gt;'));
CourseNotices::decided($id, $user, true, '');
check('acceptance includes the course name', str_contains(TestMailer::$sent[1]['body'] ?? '', 'Reading charts'));
Plugin::store()->delete('lms_review', (string) $id);
CourseNotices::changed();
CourseNotices::edited($id, $user);
pin('a live edit has no badge', 0, $queue->counts()['lms.course']);
check('a live edit mails the admin', str_contains(TestMailer::$sent[2]['body'] ?? '', 'Course edited'));

osc_set_preference('timezone', 'Asia/Kolkata');
osc_set_preference('dateFormat', 'd/m/Y');
osc_set_preference('timeFormat', 'H:i');
$local = '15/11/2026 18:04';
harness_section('preview and decisions');
$lesson = Plugin::lessons()->create($id, Lesson::LESSON, 'Reading the legend');
$lesson->body = '<p>Lesson under review</p>';
Plugin::lessons()->save($lesson);
$sections = array(array('id' => 1, 'title' => 'First steps', 'items' => array($lesson->id)));
$course = new Course($id, sections: $sections, state: Course::WAITING, submittedAt: $at);
Plugin::courses()->save($course);
Plugin::store()->set('lms_review', (string) $id, array('teacher' => $user, 'at' => $at, 'what' => 'new'));
$unlisted = seed_item($admin, $cat, $user, 'Outside the queue', 20.0);
Plugin::courses()->save(new Course($unlisted, state: Course::WAITING, submittedAt: $at));
$html = lms_admin_screen($database, $boss, 'courses.php', array('tab' => 'waiting', 'q' => 'Margaret'));
check('a waiting state without a submission stays out', !str_contains($html, 'Outside the queue'));
check('the waiting tab uses the site date and zone', str_contains($html, $local));
check('find by teacher', str_contains($html, 'Reading charts') && str_contains($html, 'Margaret'));
check('review and preview links', str_contains($html, 'lms-review') && str_contains($html, 'lms-preview'));
$query = array('course' => $id);
$html = lms_admin_screen($database, $boss, 'review.php', $query);
check('the review shows the same local time', str_contains($html, 'Sent ' . $local));
check('the reviewer may change the price', str_contains($html, 'name="approval_price"'));
check('the review has an outline and the submission date', str_contains($html, $at) && str_contains($html, $lesson->title));
$html = lms_admin_screen($database, $boss, 'preview.php', $query);
check('the preview uses local time', str_contains($html, 'on ' . $local));
check('the preview includes private content', str_contains($html, 'Lesson under review'));
$html = lms_admin_screen($database, $mod, 'preview.php', $query);
check('a moderator cannot read it', str_contains($html, 'This preview is unavailable.') && !str_contains($html, 'Lesson under review'));
$fields = $query + array('lms_do' => 'approve', 'submitted_at' => $at);
foreach (array(array($boss, false), array($mod, true)) as [$actor, $token]) {
    $response = lms_post($database, $actor, Screens::REVIEW, $fields, $query, $token);
    $error = $token ? 'Only an administrator can manage courses and students.' : 'Probable invalid request.';
    pin('the access check stopped the action', $error, $response['flash'][0][1] ?? '');
    pin('the request still waits', Course::WAITING, Plugin::courses()->find($id)->state);
    pin('only a full admin with a valid token can approve', 'error', $response['flash'][0][0] ?? '');
}

$response = lms_post($database, $boss, Screens::REVIEW, $fields + ['approval_price' => '31.50'], $query, true);
pin('approval via the review form', 'ok', $response['flash'][0][0] ?? '');
pin('the admin price reaches the product', 31500000, (int) $admin->query('SELECT i_price FROM ' . DB_TABLE_PREFIX . 't_item WHERE pk_i_id = ' . $id)->fetch_row()[0]);
Plugin::store()->set('lms_review', (string) $id, ['teacher' => $user, 'at' => $at, 'what' => 'edit']);

harness_section('changes to a live course');
$removed = Plugin::lessons()->create($id, Lesson::LESSON, 'Old material');
$course->sections[0]['items'][] = $removed->id;
$course->state = Course::WAITING_EDIT;
Plugin::courses()->save($course);
$drafts = new DraftStore(Plugin::store());
$draft = clone $course;
$draft->sections[0]['items'] = array($lesson->id, 302);
$drafts->save($draft, ['price' => '41']);
$lesson->body = '<p>New legend</p>';
$drafts->saveLesson($lesson);
$quiz = Quiz::blank();
$quiz['questions'][] = array('id' => 1, 'type' => Quiz::SINGLE, 'text' => 'Which chart?', 'options' => array(
    array('id' => 2, 'text' => 'Column', 'right' => true),
    array('id' => 3, 'text' => 'Scatter', 'right' => false),
));
$drafts->saveLesson(new Lesson(302, $id, Lesson::QUIZ, 'Check your chart', quiz: $quiz));
$html = lms_admin_screen($database, $boss, 'review.php', $query + array('refuse' => 1));
check('the review shows both prices', str_contains($html, '31.50') && str_contains($html, '41.00'));
check('the refusal form includes the note and exact date', str_contains($html, 'name="note"') && str_contains($html, $at));
check('the changes identify additions, edits and removals', str_contains($html, 'Added') && str_contains($html, 'Edited') && str_contains($html, 'Removed') && str_contains($html, 'Old material'));
$html = lms_admin_screen($database, $boss, 'preview.php', $query);
check('preview shows the replacement text', str_contains($html, 'New legend') && !str_contains($html, 'Lesson under review'));
$html = lms_admin_screen($database, $boss, 'preview.php', $query + array('lesson' => 302));
check('the admin sees the answer key', str_contains($html, 'Column') && substr_count($html, 'Correct answer') === 1);
$html = lms_admin_screen($database, $mod, 'preview.php', $query + array('lesson' => 302));
check('a moderator cannot see the answer key', str_contains($html, 'This preview is unavailable.') && !str_contains($html, 'Column'));
$html = lms_admin_screen($database, $boss, 'preview.php', $query + array('lesson' => $removed->id));
check('a lesson outside the submission stays out', str_contains($html, 'This preview is unavailable.'));
lms_teacher_take($user, $boss);
$html = lms_admin_screen($database, $boss, 'review.php', $query);
check('role removal offers return without approval', str_contains($html, 'value="cancel"') && !str_contains($html, 'value="approve"'));
$response = lms_post($database, $boss, Screens::REVIEW, $query + ['lms_do' => 'cancel', 'submitted_at' => $at], $query);
pin('close the orphaned review', 'ok', $response['flash'][0][0] ?? '');
$html = lms_admin_screen($database, $boss, 'course.php', $query);
check('the builder offers to discard an abandoned draft', str_contains($html, 'value="discard"'));
$clear = $query + ['lms_do' => 'discard', 'confirm' => '1'];
$response = lms_post($database, $boss, Screens::REVIEW, $clear, $query);
pin('an admin can discard abandoned edits', 'ok', $response['flash'][0][0] ?? '');
pin('only the live lessons remain', [], Plugin::store()->page('lms_draft', 100));
$course->state = Course::LIVE;
$course->editedAt = $at;
Plugin::courses()->save($course);
$html = lms_admin_screen($database, $boss, 'preview.php', $query);
check('the preview closes when the review ends', str_contains($html, 'This preview is unavailable.'));
$html = lms_admin_screen($database, $boss, 'courses.php', ['tab' => 'waiting']);
check('the empty queue still shows its filters', str_contains($html, 'No courses waiting for review') && str_contains($html, 'Published') && !str_contains($html, 'Reading charts'));
$html = lms_admin_screen($database, $boss, 'courses.php', array());
check('a live edit has a date and an unpublish action', str_contains($html, 'Edited ' . $local) && str_contains($html, 'value="unpublish"'));

exit(harness_result());
