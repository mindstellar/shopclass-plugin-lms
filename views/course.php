<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// A student's course page: title and outline. Data comes from Front\PageData.

use mindstellar\lms\Decision;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\ProgressBar;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (!is_array($view) || ($view['page'] ?? '') !== 'course') {
    return;
}
$progress = $view['progress'];
$button   = array('start' => __('Start the course', 'lms'), 'continue' => __('Continue', 'lms'), 'review' => __('Review lessons', 'lms'))[$view['startKind']];
?>
<div class="lms-course">
    <?php if ($view['admin']) { ?>
        <p class="lms-preview-bar"><?php echo osc_esc_html(__('Admin preview. Students see lessons as they open for them.', 'lms')); ?></p>
    <?php } ?>
    <header class="lms-course-head">
        <div>
            <h1><?php echo osc_esc_html($view['title']); ?></h1>
            <p class="lms-meta"><?php
                $bits = array(sprintf(_n('%d lesson', '%d lessons', $view['lessons'], 'lms'), $view['lessons']));
                if ($view['quizzes'] > 0) {
                    $bits[] = sprintf(_n('%d quiz', '%d quizzes', $view['quizzes'], 'lms'), $view['quizzes']);
                }
                echo osc_esc_html(implode(' · ', $bits));
            ?></p>
        </div>
        <?php if ($view['start'] !== '') { ?>
            <a class="lms-btn" href="<?php echo osc_esc_html($view['start']); ?>"><?php echo osc_esc_html($button); ?></a>
        <?php } ?>
    </header>
    <?php if ($progress !== null) { ?>
        <div class="lms-course-progress"><?php echo ProgressBar::bar($progress['percent']); ?><span class="lms-progress-label"><?php echo ProgressBar::label($progress['done'], $progress['total']); ?></span></div>
        <?php if ($view['completed'] !== '') { ?>
            <p class="lms-completed"><?php echo osc_esc_html(sprintf(__('Completed on %s', 'lms'), $view['completed'])); ?></p>
            <?php if ($view['certificateUrl'] !== '') { ?>
                <a class="lms-btn lms-btn-2 lms-cert-link" href="<?php echo osc_esc_html($view['certificateUrl']); ?>"><span class="lms-ico lms-ico-award" aria-hidden="true"></span><?php echo osc_esc_html(__('Certificate', 'lms')); ?></a>
            <?php } ?>
        <?php } ?>
    <?php } ?>
    <?php if ($view['sections'] === array()) { ?>
        <p class="lms-empty"><?php echo osc_esc_html(__('This course has no lessons yet.', 'lms')); ?></p>
    <?php } ?>
    <?php foreach ($view['sections'] as $section) { ?>
        <section class="lms-course-section">
            <h2><?php echo osc_esc_html($section['title'] !== '' ? $section['title'] : sprintf(__('Section %d', 'lms'), $section['no'])); ?></h2>
            <?php if ($section['rows'] === array()) { ?>
                <p class="lms-empty"><?php echo osc_esc_html(__('No lessons in this section yet.', 'lms')); ?></p>
            <?php } else { ?>
            <ol>
                <?php foreach ($section['rows'] as $row) { ?>
                    <li<?php echo $row['state'] === Decision::LOCKED ? ' class="lms-is-locked"' : ''; ?>>
                        <?php echo $progress !== null ? ProgressBar::tick($row['state'] === Decision::LOCKED, $row['done']) : ''; ?>
                        <?php if ($row['state'] === Decision::LOCKED) { ?>
                            <span class="lms-t"><?php echo osc_esc_html($row['title']); ?></span>
                        <?php } else { ?>
                            <a class="lms-t" href="<?php echo osc_esc_html($row['url']); ?>"><?php echo osc_esc_html($row['title']); ?></a>
                        <?php } ?>
                        <span class="lms-d"><span class="lms-ty lms-ty-<?php echo osc_esc_html($row['kind']); ?>" aria-hidden="true"></span><?php echo osc_esc_html(PageData::rowMeta($row)); ?></span>
                    </li>
                <?php } ?>
            </ol>
            <?php } ?>
        </section>
    <?php } ?>
    <p><a href="<?php echo osc_esc_html($view['mineUrl']); ?>"><?php echo osc_esc_html(__('My courses', 'lms')); ?></a></p>
</div>
