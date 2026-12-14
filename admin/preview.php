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
use mindstellar\lms\Lesson;
use mindstellar\lms\Video;
use mindstellar\utility\Sanitize;

if (!defined('ABS_PATH') || !defined('OC_ADMIN') || !OC_ADMIN) {
    exit('Direct access is not allowed.');
}
$id = Params::getParamInt('course');
$review = ReviewView::load($id);
$lessons = $review?->lessons ?? array();
$key = Params::getParamInt('lesson', array_key_first($lessons) ?? 0);
if (!isset($lessons[$key])) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('This preview is unavailable.', 'lms')));

    return;
}
CourseList::assets(false);
$course = $review->course;
$reviewUrl = osc_route_admin_url(Screens::REVIEW, array('course' => $id));
$lesson = $lessons[$key];
$ids = array_keys($lessons);
$position = array_search($key, $ids, true);
?>
<div class="lms-review">
    <div class="lms-review-head lms-preview-bar">
        <div class="lms-review-title">
            <h2><?php echo osc_esc_html($review->details['title']); ?></h2>
            <?php echo osc_esc_html(sprintf(__('Submitted by %1$s on %2$s', 'lms'), $review->teacher['teacher'], ReviewView::date($course->submittedAt))); ?>
            <?php if ($course->published()) { _e('Students still see the approved version.', 'lms'); } ?>
        </div>
        <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html($reviewUrl); ?>"><?php _e('Back to the review', 'lms'); ?></a>
        <?php require __DIR__ . '/review-approve.php'; ?>
    </div>
    <div class="lms-preview">
        <nav aria-label="<?php echo osc_esc_html(__('Course content', 'lms')); ?>">
            <?php foreach ($course->sections as $index => $section) { ?>
                <h3><?php echo ($index + 1) . '. ' . osc_esc_html($section['title']); ?></h3>
                <?php foreach ($section['items'] as $rowId) {
                    if (!isset($lessons[$rowId])) {
                        continue;
                    }
                    $row = $lessons[$rowId];
                    $change = $review->change($row); ?>
                    <a href="<?php echo osc_esc_html($review->url($rowId)); ?>" <?php if ($rowId === $key) { ?>aria-current="page"<?php } ?>>
                        <?php echo osc_esc_html($row->title); ?>
                        <?php if ($change !== '') { ?><span class="lms-flag"><?php echo osc_esc_html($change); ?></span><?php } ?>
                        <small><?php echo osc_esc_html(ReviewView::summary($row)); ?></small>
                    </a>
                <?php } ?>
            <?php } ?>
        </nav>
        <article>
            <?php if ($lesson->video !== null && Video::valid($lesson->video)) { ?>
                <iframe title="<?php echo osc_esc_html($lesson->title); ?>" src="<?php echo osc_esc_html(Video::embedUrl($lesson->video)); ?>" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
            <?php } ?>
            <div class="lms-review-head">
                <div class="lms-review-title">
                    <small><?php echo osc_esc_html(sprintf(__('%1$d of %2$d', 'lms'), $position + 1, count($ids))); ?> · <?php echo osc_esc_html(ReviewView::summary($lesson)); ?></small>
                    <h2><?php echo osc_esc_html($lesson->title); ?></h2>
                </div>
                <?php if (isset($ids[$position + 1])) { ?>
                    <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html($review->url($ids[$position + 1])); ?>"><?php _e('Next', 'lms'); ?></a>
                <?php } ?>
            </div>
            <?php if ($lesson->type === Lesson::QUIZ) { ?>
                <p><?php echo nl2br(osc_esc_html($lesson->quiz['intro'] ?? '')); ?></p>
                <ol>
                    <?php foreach ($lesson->quiz['questions'] ?? array() as $question) { ?>
                        <li>
                            <strong><?php echo nl2br(osc_esc_html($question['text'])); ?></strong>
                            <ul>
                                <?php foreach ($question['options'] as $answer) { ?>
                                    <li><?php echo osc_esc_html($answer['text']); ?>
                                        <?php if ($answer['right']) { ?><span class="lms-flag is-preview"><?php _e('Correct answer', 'lms'); ?></span><?php } ?>
                                    </li>
                                <?php } ?>
                            </ul>
                        </li>
                    <?php } ?>
                </ol>
            <?php } else { echo (new Sanitize())->richHtml($lesson->body); } ?>
        </article>
    </div>
</div>
