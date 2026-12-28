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
require_once $lmsCore . '/oc-includes/osclass/helpers/hTranslations.php';
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/teacher-kit.php';
use mindstellar\boot\CoreServices;
use mindstellar\category\CategoryService;
use mindstellar\listing\event\ListingEnabling;
use mindstellar\listing\ListingOffReasons;
use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\CourseReview;
use mindstellar\lms\EditResult;
use mindstellar\lms\Editor;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;
use mindstellar\lms\Teacher\TeacherSettings;

$admin = lms_boot('osc_lms_review_' . getmypid());
require_once $lmsCore . '/oc-includes/osclass/helpers/hAdminNotices.php';
Plugin::upgrade();
require_once __DIR__ . '/lib/review-mail.php';
$cat = lms_teacher_site($admin);
seed_locale($admin, 'fr_FR', 'French');
osc_add_hook('translation_load_after', static function (Translation $translation, string $locale): void {
    if ($locale === 'fr_FR') {
        $translation->_get()->loadTranslations(['domain' => 'lms', 'messages' => ['' => [
            'Open course' => ['Ouvrir le cours'],
        ]]]);
    }
});
$mailLocale = '';
osc_add_filter('pre_send_mail', static function ($mail, $params) use (&$mailLocale) {
    $mailLocale = $params['locale'] ?? '';

    return $mail;
});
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
$stale = static function (int $id) use ($teacher, $review, $boss): bool {
    $course = Plugin::courses()->find($id);
    $course->submittedAt = '2026-01-01 00:00:00.000000';
    Plugin::courses()->save($course);
    Plugin::store()->set(CourseReview::GROUP, (string) $id, ['teacher' => $teacher, 'at' => $course->submittedAt, 'what' => 'edit', 'locale' => 'en_US']);
    $approved = $review->approve($id, $boss, $course->submittedAt)->ok;
    $course->submittedAt = '';
    Plugin::courses()->save($course);
    Plugin::store()->delete(CourseReview::GROUP, (string) $id);

    return $approved;
};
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
    pin('one bell entry and one email per submission', [1, 1], [\mindstellar\admin\review\ReviewQueue::getInstance()->counts()['lms.course'], count(TestMailer::$sent)]);
    $at = $review->course($id)->submittedAt;
    check('a waiting course is locked', !$lessons->save($by, $lesson, Lesson::LESSON, $body('Changed'))->ok);
    check('the product stays disabled', !$enabled($id));
    check('cannot approve a different revision', !$review->approve($id, $boss, 'stale')->ok);
    check('withdraw', $review->withdraw($by, $id)->ok && $count() === 0);
    test_record_mail();
    if (class_exists(\mindstellar\language\RequestLocale::class)) {
        \mindstellar\language\RequestLocale::run('fr_FR', static fn () => $review->submit($by, $id));
    } else {
        $_COOKIE['oc_userLocale'] = 'fr_FR';
        $review->submit($by, $id);
        unset($_COOKIE['oc_userLocale']);
    }
    pin('a new submission on the same day gets its own email', 1, count(TestMailer::$sent));
    check('an old approval cannot apply to a resubmission', !$review->approve($id, $boss, $at)->ok);
    test_record_mail();
    check('a bad price cannot publish', !$review->approve($id, $boss, $review->course($id)->submittedAt, 'oops')->ok);
    $hold = static fn (ListingEnabling $event) => $event->veto('A separate hold');
    CoreServices::dispatcher()->listen(ListingEnabling::class, $hold);
    $blocked = $review->approve($id, $boss, $review->course($id)->submittedAt, '35');
    CoreServices::dispatcher()->remove(ListingEnabling::class, $hold);
    pin('another plugin can stop approval', [EditResult::REFUSED, 'A separate hold'], [$blocked->code, $blocked->message]);
    pin('veto sends no decision email', 0, count(TestMailer::$sent));
    pin('veto preserves course, price, product and queue', [Course::WAITING, '25', false, 1],
        [$review->course($id)->state, $details->live($id)['price'], $enabled($id), $count()]);
    check('approve new', $review->approve($id, $boss, $review->course($id)->submittedAt, '28.25')->ok);
    pin('the approved price is used', '28.25', $details->live($id)['price']);
    pin('the teacher gets the decision', 'tess@example.test', TestMailer::$sent[0]['to'] ?? null);
    check('approval links to the public product', str_contains(TestMailer::$sent[0]['body'] ?? '', 'href="' . osc_esc_html(osc_item_url_ns($id, 'fr_FR')) . '"'));
    pin('decision uses the language the teacher submitted in', 'fr_FR', $mailLocale);
    check('the decision body is in French', count(TestMailer::$sent) === 1 && str_contains(TestMailer::$sent[0]['body'], 'Ouvrir le cours'));
    check('live after approval', $enabled($id) && $count() === 0 && $review->course($id)->published());
    if ($setting === 'live') {
        test_record_mail();
        check('immediate edits save', $details->save($by, $id, $fields('Today', '32'))->ok);
        pin('one edit mail and no bell entry', [1, 0], [count(TestMailer::$sent), \mindstellar\admin\review\ReviewQueue::getInstance()->counts()['lms.course'] ?? 0]);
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
    test_record_mail();
    check('refuse with note', $review->refuse($id, $boss, 'Fix the timing', $at)->ok);
    pin('teacher receives the note', 'Fix the timing', $review->course($id)->note);
    check('refusal links back to the teacher editor', str_contains(TestMailer::$sent[0]['body'] ?? '', 'href="' . osc_esc_html(Routes::url(Routes::COURSE, ['id' => $id])) . '"'));
    check('the refused draft did not go live', Plugin::lessons()->find($added) === null && $count() === 0);
    pin('a refused edit with a stale queue row cannot be approved', [false, Course::REFUSED_EDIT, null], [$stale($id), $review->course($id)->state, Plugin::lessons()->find($added)]);
    foreach (['wait', 'live'] as $modeName) {
        $mode($modeName);
        pin('another teacher cannot discard', EditResult::NOT_FOUND, $review->discard($foreign, $id)->code);
        foreach ([$by, $foreign] as $actor) {
            pin('publish is unavailable after refusal in ' . $modeName, EditResult::NOT_FOUND,
                $details->saveForm($actor, $id, $fields('Wrong title'), 'publish')->code);
        }
        pin('both copies stay intact', ['Bread wait', 'Later', 'Proof', 'Rest'], [
            $details->live($id)['title'], $review->details($id)['title'], Plugin::lessons()->find($lesson)->title, $review->lesson($lesson)->title,
        ]);
    }
    check('resubmit the refused edit', $review->submit($by, $id)->ok && $count() === 1);
    (new ListingService())->disable($id);
    check('a hidden product cannot be approved as live', !$review->approve($id, $boss, $review->course($id)->submittedAt)->ok && $count() === 1);
    check('reenabling the old version keeps pending changes private', (new ListingService())->enable($id) && $details->live($id)['title'] === 'Bread wait');
    check('only approval releases the changes', $review->approve($id, $boss, $review->course($id)->submittedAt)->ok && Plugin::lessons()->find($added) !== null);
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
$mode('wait');
$new = $details->create($by, $fields('Rye'))->courseId;
$courses->addSection($by, $new, []);
$rye = $courses->addEntry($by, $new, Plugin::courses()->find($new)->sections[0]['id'], Lesson::LESSON, [], 'Rye')->lessonId;
$lessons->save($by, $rye, Lesson::LESSON, $body('Rye'));
$review->submit($by, $new);
$review->refuse($new, $boss, 'Not yet', $review->course($new)->submittedAt);
pin('a refused new course with a stale queue row cannot be approved', [false, Course::REFUSED, false], [$stale($new), $review->course($new)->state, $enabled($new)]);

$spam = static fn (int $id, int $on) => $admin->query("UPDATE {$p}t_item SET b_spam = $on WHERE pk_i_id = $id");
$flat = $details->create($by, $fields('Flatbread'))->courseId;
$courses->addSection($by, $flat, []);
$roll = $courses->addEntry($by, $flat, Plugin::courses()->find($flat)->sections[0]['id'], Lesson::LESSON, [], 'Roll')->lessonId;
$lessons->save($by, $roll, Lesson::LESSON, $body('Roll'));
$review->submit($by, $flat);
$spam($flat, 1);
$done = $review->approve($flat, $boss, $review->course($flat)->submittedAt);
pin('approving a course marked as spam says that it stays hidden', [true, true], [$done->ok, str_contains($done->message, 'marked as spam')]);
$spam($flat, 0);
$lessons->save($by, $roll, Lesson::LESSON, $body('Roll it thin'));
$review->submit($by, $flat);
pin('without the mark it says live', 'The course is live.', $review->approve($flat, $boss, $review->course($flat)->submittedAt)->message);

if (class_exists(ListingOffReasons::class)) {
    require_once $lmsCore . '/oc-includes/osclass/helpers/hSpam.php';
    $switch = static function (bool $on) use ($admin, $p, $cat): void {
        CategoryService::make()->setEnabled($cat, $on, (array) $admin->query("SELECT * FROM {$p}t_category WHERE pk_i_id = $cat")->fetch_assoc());
    };
    $soda = $details->create($by, $fields('Soda'))->courseId;
    $courses->addSection($by, $soda, []);
    $step = $courses->addEntry($by, $soda, Plugin::courses()->find($soda)->sections[0]['id'], Lesson::LESSON, [], 'Mix')->lessonId;
    $lessons->save($by, $step, Lesson::LESSON, $body('Mix'));
    $review->submit($by, $soda);
    $switch(false);
    $done = $review->approve($soda, $boss, $review->course($soda)->submittedAt);
    pin('a course is approved while its category is off, and waits for it', [true, true, false], [$done->ok, $review->course($soda)->published(), $enabled($soda)]);
    check('the message says so', str_contains($done->message, 'once its category'));
    $switch(true);
    check('it goes live with its category', $enabled($soda));
    $lessons->save($by, $step, Lesson::LESSON, $body('Stir'));
    $sent = $review->submit($by, $soda)->ok;
    $switch(false);
    $done = $review->approve($soda, $boss, $review->course($soda)->submittedAt);
    pin('an edit sent before that is approved while the category is off', [true, true, Course::LIVE, false], [$sent, $done->ok, $review->course($soda)->state, $enabled($soda)]);
    $switch(true);
    $switch(false);
    check('unpublish works while the category is off', $review->unpublish($soda, $boss)->ok);
    $switch(true);
    check('and the course stays off after that', !$enabled($soda));
    pin('unpublish on a course that is already off changes nothing', EditResult::NOT_FOUND, $review->unpublish($soda, $boss)->code);
}
exit(harness_result());
