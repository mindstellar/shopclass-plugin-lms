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
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/teacher-kit.php';
use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Editor;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\TeacherSettings;

$admin = lms_boot('osc_lms_review_' . getmypid());
require_once $lmsCore . '/oc-includes/osclass/helpers/hAdminNotices.php';
Plugin::upgrade();
$cat = lms_teacher_site($admin);
require_once __DIR__ . '/lib/review-mail.php';
$boss = api_admin_seed_admin($admin, 'boss');
$teacher = seed_user($admin, 'tess', 'tess@example.test');
$other = seed_user($admin, 'tom', 'tom@example.test');
lms_teacher_give($teacher, $boss);
lms_teacher_give($other, $boss);
$by = Editor::teacher($teacher);
$foreign = Editor::teacher($other);
$mode = static function (string $mode): void {
    osc_set_preference('teacher_live_edits', $mode, Plugin::PAGE);
    osc_reset_preferences();
};
$review = CourseReview::real();
$courses = CourseEditor::real();
$details = CourseDetails::real();
$lessons = LessonEditor::real();
$fields = static fn (string $title, string $price = '25'): array => [
    'title' => $title, 'description' => 'Learn to bake sourdough.', 'price' => $price,
    'learn' => 'Knead', 'certificate' => true, 'category' => $cat,
];
$body = static fn (string $title): array => [
    'title' => $title, 'body' => '<p>Proof for two hours.</p>', 'video' => '', 'length' => '1:30', 'drip' => '0', 'preview' => '',
];
$p = DB_TABLE_PREFIX;
$enabled = static fn (int $id): bool => (bool) $admin->query("SELECT b_enabled FROM {$p}t_item WHERE pk_i_id = $id")->fetch_row()[0];
$count = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_key_value WHERE s_group = 'lms_review'")->fetch_row()[0];
pin('edits wait by default', false, (new TeacherSettings())->immediate());
foreach (['wait', 'live'] as $setting) {
    $mode($setting);
    $id = $details->create($by, $fields('Bread ' . $setting))->courseId;
    check('draft created', $id > 0 && !$enabled($id));
    check('empty courses cannot be submitted', !$review->submit($by, $id)->ok);
    $courses->addSection($by, $id, []);
    $section = Plugin::courses()->find($id)->sections[0]['id'];
    $lesson = $courses->addEntry($by, $id, $section, Lesson::LESSON, [], 'Proof')->lessonId;
    check('an empty lesson cannot go to review', !$review->submit($by, $id)->ok);
    check('save a lesson', $lessons->save($by, $lesson, Lesson::LESSON, $body('Proof'))->ok);
    check('another teacher cannot submit', !$review->submit($foreign, $id)->ok);
    test_record_mail();
    check('submit', $review->submit($by, $id)->ok);
    check('submission sends the course to the admin', str_contains(TestMailer::$sent[0]['body'] ?? '', 'Bread ' . $setting));
    check('no double submission', !$review->submit($by, $id)->ok && $count() === 1);
    $at = $review->course($id)->submittedAt;
    check('a waiting course is locked', !$lessons->save($by, $lesson, Lesson::LESSON, $body('Changed'))->ok);
    check('the product stays disabled', !$enabled($id));
    check('cannot approve a different revision', !$review->approve($id, $boss, 'stale')->ok);
    check('withdraw', $review->withdraw($by, $id)->ok && $count() === 0);
    $review->submit($by, $id);
    check('an old approval cannot apply to a resubmission', !$review->approve($id, $boss, $at)->ok);
    test_record_mail();
    check('a bad price cannot publish', !$review->approve($id, $boss, $review->course($id)->submittedAt, 'oops')->ok);
    check('approve new', $review->approve($id, $boss, $review->course($id)->submittedAt, '28.25')->ok);
    pin('the approved price is used', '28.25', $details->live($id)['price']);
    pin('the teacher gets the decision', 'tess@example.test', TestMailer::$sent[0]['to'] ?? null);
    check('live after approval', $enabled($id) && $count() === 0 && $review->course($id)->published);
    if ($setting === 'live') {
        test_record_mail();
        check('immediate edits save', $details->save($by, $id, $fields('Today', '32'))->ok);
        check('the admin gets the edit mail', str_contains(TestMailer::$sent[0]['body'] ?? '', 'Course edited'));
        pin('students see immediate edits', 'Today', $details->live($id)['title']);
        check('edited flag, no bell', $review->course($id)->editedAt !== '' && $count() === 0 && $enabled($id));
        check('no submit on a published course with no draft', !$review->submit($by, $id)->ok);
        $seat = Plugin::enrolmentStore()->insert($other, $id, null, time());
        $progress = json_encode([$lesson => ['done' => time()]]);
        $admin->query("UPDATE {$p}t_lms_enrolment SET s_progress = '$progress' WHERE pk_i_id = " . $seat->id);
        check('finished lessons require confirmation', !$lessons->delete($by, $lesson, $id)->ok);
        check('the correct count confirms deletion', $lessons->delete($by, $lesson, $id, 1)->ok);
        check('unpublish immediately hides the product', $review->unpublish($id, $boss)->ok && !$enabled($id));
        check('teacher cannot undo an admin hold', !$details->save($by, $id, $fields('Mine'))->ok);
        continue;
    }
    check('the teacher can privately edit a live lesson', $lessons->save($by, $lesson, Lesson::LESSON, $body('Rest'))->ok);
    check('an admin cannot erase an active teacher’s draft', !$review->discard(Editor::admin(), $id)->ok);
    check('admin cannot change the outline under a pending draft', !$courses->addSection(Editor::admin(), $id, [])->ok);
    check('store new details', $details->save($by, $id, $fields('Later', '37'))->ok);
    pin('the live title stays put', 'Bread wait', $details->live($id)['title']);
    pin('teacher sees the pending title', 'Later', $review->details($id)['title']);
    pin('live lesson is unchanged', 'Proof', Plugin::lessons()->find($lesson)->title);
    $added = $courses->addEntry($by, $id, $section, Lesson::LESSON, [], 'New')->lessonId;
    check('new lesson only in draft', $review->lesson($added) !== null && Plugin::lessons()->find($added) === null);
    $lessons->save($by, $added, Lesson::LESSON, $body('New'));
    $mode('live');
    check('open draft remains private on a setting change', $review->targetFor($review->course($id)) === 'draft');
    check('submit edited', $review->submit($by, $id)->ok && $count() === 1);
    $at = $review->course($id)->submittedAt;
    check('refusal requires a reason', !$review->refuse($id, $boss, ' ', $at)->ok);
    check('refuse with note', $review->refuse($id, $boss, 'Fix the timing', $at)->ok);
    pin('teacher receives the note', 'Fix the timing', $review->course($id)->note);
    check('the refused draft did not go live', Plugin::lessons()->find($added) === null && $count() === 0);
    check('explicit publish after switch', $review->publish($by, $id)->ok && Plugin::lessons()->find($added) !== null);
    pin('published lesson', 'Rest', Plugin::lessons()->find($lesson)->title);
    pin('published price', '37', $details->live($id)['price']);
    $mode('wait');
    $lessons->delete($by, $lesson, $id);
    check('removed in draft only', !$review->lesson($lesson) && Plugin::lessons()->find($lesson));
    check('discard restores the outline', $review->discard($by, $id)->ok && $review->lesson($lesson));
    $lessons->delete($by, $lesson, $id);
    $original = osc_get_locales();
    $comma = $original;
    $comma[0]['s_thousands_sep'] = '.';
    $comma[0]['s_dec_point'] = ',';
    View::getInstance()->_exportVariableToView('locales', $comma);
    check('save a decimal comma', $details->save($by, $id, $fields('Approved edit', '12,50'))->ok);
    View::getInstance()->_exportVariableToView('locales', $original);
    pin('review in a different locale', '12.5', $review->details($id)['price']);
    $review->submit($by, $id);
    check('approve removal', $review->approve($id, $boss, $review->course($id)->submittedAt)->ok && Plugin::lessons()->find($lesson) === null);
    pin('approval applies the title and price', ['Approved edit', '12.5'], [$details->live($id)['title'], $details->live($id)['price']]);
    pin('no stale draft data', [], Plugin::store()->page('lms_draft', 100));
    $lessons->save($by, $added, Lesson::LESSON, $body('Changed'));
    $review->submit($by, $id);
    pin('a pending edit is counted', 1, $count());
    $at = $review->course($id)->submittedAt;
    lms_teacher_take($teacher, $boss);
    check('cannot publish after role removal', !$review->approve($id, $boss, $at)->ok);
    check('the admin can close the obsolete review', $review->cancel($id, $boss, $at)->ok && !$count());
    lms_teacher_give($teacher, $boss);
    check('resubmit after the role returns', $review->submit($by, $id)->ok && $count() === 1);
    Plugin::onItemDeleted($id);
    pin('deletion clears the review queue', 0, $count());
    pin('deletion clears private edits', [], Plugin::store()->page('lms_draft', 100));
}
exit(harness_result());
