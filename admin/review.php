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

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\ReviewView;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Plugin;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Teacher\TeacherSettings;
use mindstellar\utility\Sanitize;

if (!defined('ABS_PATH') || !defined('OC_ADMIN') || !OC_ADMIN) {
    exit('Direct access is not allowed.');
}
$id = Params::getParamInt('course');
$pending = Screens::allowed() ? Plugin::courses()->find($id) : null;
if ($pending && CourseReview::real()->orphaned($pending)) {
    osc_admin_callout('warning', __('The teacher no longer has access. Return this course to drafts without publishing it.', 'lms'));
    ?>
    <form method="post" action="<?php echo osc_esc_html(osc_route_admin_url(Screens::REVIEW, ['course' => $id])); ?>">
        <input type="hidden" name="course" value="<?php echo $id; ?>">
        <input type="hidden" name="submitted_at" value="<?php echo osc_esc_html($pending->submittedAt); ?>">
        <button class="btn btn-sm btn-dim" name="lms_do" value="cancel"><?php _e('Return to drafts', 'lms'); ?></button>
    </form>
    <?php
    return;
}
$review = ReviewView::load($id);
if ($review === null) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('This submission is unavailable.', 'lms')));

    return;
}

CourseList::assets(false);
$course = $review->course;
$details = $review->details;
$before = $review->previous;
$reviewUrl = osc_route_admin_url(Screens::REVIEW, array('course' => $id));
$categories = (new TeacherSettings())->everyCategory();
$price = ReviewView::price($details);
$changedPrice = $before && ReviewView::price($before) !== $price;
?>
<div class="lms-review">
    <a href="<?php echo osc_esc_html(osc_route_admin_url(Screens::COURSES, array('tab' => 'waiting'))); ?>"><?php _e('Back to waiting courses', 'lms'); ?></a>
    <div class="lms-review-head">
        <?php if ($details['photo'] !== '') { ?>
            <img class="lms-course-thumb" src="<?php echo osc_esc_html($details['photo']); ?>" alt="">
        <?php } ?>
        <div class="lms-review-title">
            <h2><?php echo osc_esc_html($details['title']); ?> <span class="lms-flag"><?php echo osc_esc_html($course->published() ? __('Changes', 'lms') : __('New course', 'lms')); ?></span></h2>
            <a href="<?php echo osc_esc_html(osc_admin_base_url(true) . '?page=users&action=edit&id=' . $review->teacher['owner']); ?>"><?php echo osc_esc_html($review->teacher['teacher']); ?></a>
            · <?php if ($changedPrice) { ?><del><?php echo osc_esc_html(ReviewView::price($before)); ?></del> → <?php } ?>
            <?php echo osc_esc_html($price); ?> · <?php echo osc_esc_html(sprintf(__('Sent %s', 'lms'), ReviewView::date($course->submittedAt))); ?>
        </div>
        <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html($review->url()); ?>"><?php _e('Open preview', 'lms'); ?></a>
        <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html($reviewUrl . '&refuse=1#lms-note'); ?>"><?php _e('Refuse', 'lms'); ?></a>
        <?php require __DIR__ . '/review-approve.php'; ?>
    </div>
    <?php if (Params::getParamInt('refuse')) { ?>
        <form method="post" action="<?php echo osc_esc_html($reviewUrl); ?>" class="lms-review-note">
            <input type="hidden" name="course" value="<?php echo $id; ?>">
            <input type="hidden" name="submitted_at" value="<?php echo osc_esc_html($course->submittedAt); ?>">
            <label for="lms-note"><?php _e('Note to the teacher', 'lms'); ?></label>
            <textarea class="form-control" name="note" id="lms-note" rows="4" maxlength="500" required aria-describedby="lms-note-hint"></textarea>
            <p class="lms-muted" id="lms-note-hint"><?php _e('The teacher keeps the draft and gets this note by email and on their Teaching page.', 'lms'); ?></p>
            <button class="btn btn-sm btn-danger" name="lms_do" value="refuse"><?php _e('Refuse and send note', 'lms'); ?></button>
            <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html($reviewUrl); ?>"><?php _e('Cancel', 'lms'); ?></a>
        </form>
    <?php } ?>
    <?php if ($review->live) { ?>
        <h2><?php _e('What changed', 'lms'); ?></h2>
        <p class="lms-muted"><?php _e('Students see the approved version until you approve these changes.', 'lms'); ?></p>
        <div class="lms-review-list">
            <?php
            $changes = array(
                'title' => __('Title', 'lms'), 'price' => __('Price', 'lms'), 'description' => __('Description', 'lms'),
                'category' => __('Category', 'lms'), 'photo' => __('Photo', 'lms'), 'learn' => __('Learning goals', 'lms'),
                'certificate' => __('Certificate', 'lms'),
            );
            foreach ($changes as $field => $label) {
                if (($before[$field] ?? null) === $details[$field]) {
                    continue;
                } ?>
                <div><strong><?php echo osc_esc_html($label); ?></strong>
                    <?php if ($field === 'price' && $changedPrice) { ?>
                        <del><?php echo osc_esc_html(ReviewView::price($before)); ?></del> → <?php echo osc_esc_html($price); ?>
                    <?php } elseif ($field === 'title') { ?>
                        <del><?php echo osc_esc_html($before['title'] ?? ''); ?></del> → <?php echo osc_esc_html($details['title']); ?>
                    <?php } else { _e('Edited', 'lms'); } ?>
                </div>
            <?php }
            if ($review->live->sections !== $course->sections) { ?>
                <div><strong><?php _e('Outline', 'lms'); ?></strong> <?php _e('Sections or lesson order changed', 'lms'); ?></div>
            <?php }
            foreach ($review->lessons as $lesson) {
                $change = $review->change($lesson);
                if ($change !== '') { ?>
                    <div><strong><?php echo osc_esc_html($change); ?></strong>
                        <a href="<?php echo osc_esc_html($review->url($lesson->id)); ?>"><?php echo osc_esc_html($lesson->title); ?></a>
                        <small><?php echo osc_esc_html(ReviewView::summary($lesson)); ?></small>
                    </div>
                <?php }
            }
            $removedLessons = array_diff_key($review->oldLessons, $review->lessons);
            $finished = DbEnrolmentStore::finishedCounts($id, array_keys($removedLessons));
            foreach ($removedLessons as $removed) {
                $n = $finished[$removed->id]; ?>
                <div><strong class="text-danger"><?php _e('Removed', 'lms'); ?></strong>
                    <?php echo osc_esc_html($removed->title); ?>
                    <small><?php echo osc_esc_html(sprintf(_n('%d student finished this lesson', '%d students finished this lesson', $n, 'lms'), $n)); ?> · <?php _e('No longer counts toward completion', 'lms'); ?></small>
                </div>
            <?php }
            foreach (array('added' => __('Files added', 'lms'), 'removed' => __('Files removed', 'lms')) as $kind => $label) {
                if ($review->files[$kind] !== array()) { ?>
                    <div><strong<?php echo $kind === 'removed' ? ' class="text-danger"' : ''; ?>><?php echo osc_esc_html($label); ?></strong>
                        <?php echo osc_esc_html(implode(', ', $review->files[$kind])); ?>
                    </div>
                <?php }
            } ?>
        </div>
    <?php } ?>
    <h2><?php _e('Details', 'lms'); ?></h2>
    <dl class="lms-review-details">
        <dt><?php _e('Category', 'lms'); ?></dt><dd><?php echo osc_esc_html($categories[$details['category']] ?? '—'); ?></dd>
        <dt><?php _e('Price', 'lms'); ?></dt><dd><?php echo osc_esc_html($price); ?> · <?php echo osc_esc_html(sprintf(__('Teacher share %d%%', 'lms'), $details['share'])); ?></dd>
        <dt><?php _e('Certificate', 'lms'); ?></dt><dd><?php echo osc_esc_html($course->certificate ? __('On', 'lms') : __('Off', 'lms')); ?></dd>
        <dt><?php _e('Description', 'lms'); ?></dt><dd><?php echo (new Sanitize())->richHtml($details['description']); ?></dd>
        <?php if ($course->learn) { ?>
            <dt><?php _e('Learning goals', 'lms'); ?></dt><dd><?php echo nl2br(osc_esc_html($details['learn'])); ?></dd>
        <?php } ?>
    </dl>
    <h2><?php _e('Outline', 'lms'); ?></h2>
    <?php foreach ($course->sections as $index => $section) { ?>
        <div class="lms-review-list">
            <h3><?php echo ($index + 1) . '. ' . osc_esc_html($section['title']); ?></h3>
            <?php foreach ($section['items'] as $key) {
                $lesson = $review->lessons[$key] ?? null;
                if ($lesson === null) {
                    continue;
                } ?>
                <div>
                    <a href="<?php echo osc_esc_html($review->url($key)); ?>"><?php echo osc_esc_html($lesson->title); ?></a>
                    <small><?php echo osc_esc_html(ReviewView::summary($lesson)); ?></small>
                </div>
            <?php } ?>
        </div>
    <?php } ?>
</div>
