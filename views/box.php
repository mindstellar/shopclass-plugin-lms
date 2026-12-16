<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The course box on the product page. $view comes from Front\CourseBox::view().

use mindstellar\lms\Front\CourseBox;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\ProgressBar;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonView;
use mindstellar\lms\Plugin;
use mindstellar\lms\Syllabus;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$totals = $view['syllabus']['totals'];
$rows   = array();
if ($totals['lessons'] > 0) {
    $rows[] = array('lms-ico-list', sprintf(
        /* translators: 1: "3 lessons", 2: "2 sections" */
        __('%1$s in %2$s', 'lms'),
        sprintf(_n('%d lesson', '%d lessons', $totals['lessons'], 'lms'), $totals['lessons']),
        sprintf(_n('%d section', '%d sections', $totals['sections'], 'lms'), $totals['sections'])
    ));
}
if ($totals['seconds'] > 0) {
    $rows[] = array('lms-ico-clock', sprintf(__('%s of video and reading', 'lms'), Syllabus::duration($totals['seconds'])));
}
if ($totals['files'] > 0) {
    $rows[] = array('lms-ico-file', sprintf(_n('%d file to download', '%d files to download', $totals['files'], 'lms'), $totals['files']));
}
if ($totals['quizzes'] > 0) {
    $rows[] = array('lms-ico-quiz', sprintf(_n('%d short quiz', '%d short quizzes', $totals['quizzes'], 'lms'), $totals['quizzes']));
}
if ($totals['drip']) {
    $rows[] = array('lms-ico-cal', __('New lessons open over time after you enrol', 'lms'));
}
if ($view['certificate']) {
    $rows[] = array('lms-ico-award', __('Certificate when you finish', 'lms'));
}
$sum = array(sprintf(_n('%d section', '%d sections', $totals['sections'], 'lms'), $totals['sections']));
if ($totals['lessons'] > 0) {
    $sum[] = sprintf(_n('%d lesson', '%d lessons', $totals['lessons'], 'lms'), $totals['lessons']);
}
if ($totals['quizzes'] > 0) {
    $sum[] = sprintf(_n('%d quiz', '%d quizzes', $totals['quizzes'], 'lms'), $totals['quizzes']);
}
if ($totals['seconds'] > 0) {
    $sum[] = Syllabus::duration($totals['seconds']);
}
?>
<section class="lms-box" aria-label="<?php echo osc_esc_html(__('Course', 'lms')); ?>">
    <?php if ($view['teacher'] !== '') { ?>
        <p class="lms-teacher"><?php
            $name = osc_esc_html($view['teacher']);
            if ($view['teacherUrl'] !== '') {
                $name = '<a href="' . osc_esc_html($view['teacherUrl']) . '">' . $name . '</a>';
            }
            /* translators: %s: the teacher's name, a link when the teacher has a page */
            echo sprintf(osc_esc_html(__('Taught by %s', 'lms')), $name);
        ?></p>
    <?php } ?>
    <?php if ($view['students'] > 0) { ?>
        <p class="lms-students"><?php echo osc_esc_html(sprintf(_n('%d student', '%d students', $view['students'], 'lms'), $view['students'])); ?></p>
    <?php } ?>
    <?php if ($view['action'] === CourseBox::ENROL) { ?>
        <form method="post" action="<?php echo osc_esc_html($view['enrol']); ?>" class="lms-action">
            <?php echo Plugin::languageField(); ?>
            <input type="hidden" name="course" value="<?php echo (int) $view['item']; ?>">
            <button type="submit" class="lms-btn"><?php echo osc_esc_html(__('Enrol for free', 'lms')); ?></button>
        </form>
    <?php } elseif ($view['action'] === CourseBox::SIGN_IN) { ?>
        <div class="lms-action"><a class="lms-btn" href="<?php echo osc_esc_html($view['signIn']); ?>"><?php echo osc_esc_html(__('Sign in to enrol', 'lms')); ?></a></div>
    <?php } elseif ($view['action'] === CourseBox::GO) { ?>
        <div class="lms-action"><a class="lms-btn" href="<?php echo osc_esc_html($view['go']); ?>"><?php echo osc_esc_html(__('Go to course', 'lms')); ?></a>
            <?php if ($view['progress']['total'] > 0) { ?>
                <span class="lms-progress-label"><?php echo ProgressBar::label($view['progress']['done'], $view['progress']['total']); ?></span>
            <?php } ?>
        </div>
    <?php } ?>
    <?php if ($rows !== array()) { ?>
        <div class="lms-includes">
            <h3><?php echo osc_esc_html(__('This course includes', 'lms')); ?></h3>
            <ul>
                <?php foreach ($rows as $row) { ?>
                    <li><span class="lms-ico <?php echo osc_esc_html($row[0]); ?>" aria-hidden="true"></span><?php echo osc_esc_html($row[1]); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>
    <?php if ($view['learn'] !== array()) { ?>
        <div class="lms-points">
            <h3><?php echo osc_esc_html(__('What you will learn', 'lms')); ?></h3>
            <ul>
                <?php foreach ($view['learn'] as $point) { ?>
                    <li><?php echo osc_esc_html($point); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>
    <?php if ($view['syllabus']['sections'] !== array()) { ?>
        <div class="lms-syllabus">
            <h3><?php echo osc_esc_html(__('Course content', 'lms')); ?></h3>
            <div class="lms-syllabus-head">
                <span class="lms-syllabus-totals"><?php echo osc_esc_html(implode(' · ', $sum)); ?></span>
                <button type="button" class="lms-link" data-lms-expand hidden data-open="<?php echo osc_esc_html(__('Collapse all', 'lms')); ?>" data-closed="<?php echo osc_esc_html(__('Expand all', 'lms')); ?>"><?php echo osc_esc_html(__('Expand all', 'lms')); ?></button>
            </div>
            <?php foreach ($view['syllabus']['sections'] as $n => $section) { ?>
                <details class="lms-section"<?php echo $n === 0 ? ' open' : ''; ?>>
                    <summary>
                        <b><?php echo osc_esc_html($section['title'] !== '' ? $section['title'] : sprintf(__('Section %d', 'lms'), $n + 1)); ?></b>
                        <span><?php
                            $bits = array();
                            if ($section['lessons'] > 0) {
                                $bits[] = sprintf(_n('%d lesson', '%d lessons', $section['lessons'], 'lms'), $section['lessons']);
                            }
                            if ($section['quizzes'] > 0) {
                                $bits[] = sprintf(_n('%d quiz', '%d quizzes', $section['quizzes'], 'lms'), $section['quizzes']);
                            }
                            echo osc_esc_html(implode(' · ', $bits));
                        ?></span>
                    </summary>
                    <ol>
                        <?php foreach ($section['rows'] as $row) {
                            $length = Syllabus::duration($row['seconds']);
                            ?>
                            <li>
                                <span class="lms-ty lms-ty-<?php echo osc_esc_html($row['kind']); ?>" aria-hidden="true"></span>
                                <span class="lms-t"><?php
                                    if ($row['preview']) {
                                        echo '<a href="' . osc_esc_html(Routes::url(Routes::LESSON, array('id' => $row['id']))) . '">' . osc_esc_html($row['title']) . '</a>';
                                    } else {
                                        echo osc_esc_html($row['title']);
                                    }
                                ?></span>
                                <?php if ($row['preview']) { ?><span class="lms-tag"><?php echo osc_esc_html(__('Preview', 'lms')); ?></span><?php } ?>
                                <?php if ($row['drip'] > 0) { ?><span class="lms-tag"><?php echo osc_esc_html(sprintf(__('Day %d', 'lms'), $row['drip'])); ?></span><?php } ?>
                                <span class="lms-d"><?php echo osc_esc_html(match (true) {
                                    $row['kind'] === Lesson::QUIZ                   => PageData::questionCount($row['questions']),
                                    $row['kind'] === LessonView::READ && $length !== '' => sprintf(__('%s read', 'lms'), $length),
                                    default                                         => $length,
                                }); ?></span>
                            </li>
                        <?php } ?>
                    </ol>
                </details>
            <?php } ?>
        </div>
    <?php } ?>
</section>
