<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The lesson page: top bar, course rail and one of lesson, quiz, quiz result or locked. Data comes from Front\PageData.

use mindstellar\lms\Decision;
use mindstellar\lms\Files;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\ProgressBar;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (!is_array($view) || ($view['page'] ?? '') !== 'lesson') {
    return;
}
$lesson = $view['lesson'];
$state  = $view['state'];
$locked = $state === Decision::LOCKED;
$quiz   = !$locked && ($lesson['type'] ?? '') === Lesson::QUIZ;
$progress = $view['progress'];
$doneForm = static function () use ($view): void {
    ?>
    <form class="lms-done-form nocsrf" method="post" action="<?php echo osc_esc_html($view['markUrl']); ?>" data-done="<?php echo osc_esc_html(__('Done', 'lms')); ?>" data-todo="<?php echo osc_esc_html(__('Mark done', 'lms')); ?>" data-tick-todo="<?php echo osc_esc_html(__('Not done', 'lms')); ?>">
        <?php echo Plugin::languageField(); ?>
        <?php echo osc_csrf_token_form(); ?>
        <input type="hidden" name="lesson" value="<?php echo (int) $view['current']; ?>">
        <input type="hidden" name="done" value="<?php echo $view['done'] ? '0' : '1'; ?>">
        <button class="lms-btn lms-btn-2 lms-done-btn" type="submit" aria-pressed="<?php echo $view['done'] ? 'true' : 'false'; ?>"><span class="lms-done-ico" aria-hidden="true"></span><span class="lms-done-label"><?php echo osc_esc_html($view['done'] ? __('Done', 'lms') : __('Mark done', 'lms')); ?></span></button>
    </form>
    <?php
};
?>
<div class="lms-learn" data-lms-learn>
    <header class="lms-top">
        <?php osc_run_hook('lms_lesson_top'); ?>
        <button class="lms-btn lms-btn-ghost lms-rail-toggle" type="button" aria-controls="lms-rail" aria-expanded="false" hidden><?php echo osc_esc_html(__('Lessons', 'lms')); ?></button>
        <a class="lms-course-name" href="<?php echo osc_esc_html($view['courseUrl']); ?>"><?php echo osc_esc_html($view['courseName']); ?></a>
        <?php if ($progress !== null) { ?>
            <div class="lms-top-progress"><?php echo ProgressBar::bar($progress['percent'], true); ?><span class="lms-progress-label"><?php echo ProgressBar::label($progress['done'], $progress['total'], 'b data-lms-count'); ?></span><span class="lms-progress-label lms-progress-short" aria-hidden="true"><?php echo ProgressBar::short($progress['done'], $progress['total'], 'b data-lms-count'); ?></span></div>
        <?php } ?>
        <a class="lms-close" href="<?php echo osc_esc_html($view['mineUrl']); ?>" aria-label="<?php echo osc_esc_html(__('My courses', 'lms')); ?>"><span class="lms-x" aria-hidden="true">&times;</span></a>
    </header>
    <?php if ($state === Decision::PREVIEW && empty($view['student'])) { ?>
        <p class="lms-preview-bar"><?php echo osc_esc_html(__('This is a free preview. Enrol to read the rest of the course.', 'lms')); ?> <a href="<?php echo osc_esc_html($view['productUrl']); ?>"><?php echo osc_esc_html(__('See the course', 'lms')); ?></a></p>
    <?php } elseif ($state === Decision::ADMIN) { ?>
        <p class="lms-preview-bar"><?php echo osc_esc_html(__('Admin preview. Students see this lesson when it opens for them.', 'lms')); ?></p>
    <?php } ?>
    <div class="lms-body">
        <aside class="lms-rail<?php echo $progress !== null ? ' lms-rail-ticks' : ''; ?>" id="lms-rail" aria-label="<?php echo osc_esc_html(__('Course content', 'lms')); ?>">
            <div class="lms-rail-head">
                <h2><?php echo osc_esc_html(__('Course content', 'lms')); ?></h2>
                <button class="lms-rail-close" type="button" aria-label="<?php echo osc_esc_html(__('Close lesson list', 'lms')); ?>"><span class="lms-x" aria-hidden="true">&times;</span></button>
            </div>
            <?php if ($view['sections'] === array()) { ?>
                <p class="lms-empty"><?php echo osc_esc_html(__('This course has no lessons yet.', 'lms')); ?></p>
            <?php } ?>
            <?php foreach ($view['sections'] as $section) {
                $holdsCurrent = false;
                foreach ($section['rows'] as $row) {
                    $holdsCurrent = $holdsCurrent || $row['id'] === $view['current'];
                }
                ?>
                <details class="lms-section"<?php echo $holdsCurrent ? ' open' : ''; ?>>
                    <summary><b><?php echo osc_esc_html($section['title'] !== '' ? $section['no'] . '. ' . $section['title'] : sprintf(__('Section %d', 'lms'), $section['no'])); ?></b><?php
                        if ($progress !== null) {
                            echo '<small data-lms-section="' . (int) $section['no'] . '">' . ProgressBar::label($section['count'], $section['total'], 'span data-lms-n') . '</small>';
                        }
                    ?></summary>
                    <?php if ($section['rows'] === array()) { ?>
                        <p class="lms-empty"><?php echo osc_esc_html(__('No lessons in this section yet.', 'lms')); ?></p>
                    <?php } else { ?>
                    <ol>
                        <?php foreach ($section['rows'] as $row) {
                            $here = $row['id'] === $view['current'];
                            $open = $row['state'] !== Decision::NOT_ENROLLED;
                            ?>
                            <li<?php
                                $classes = trim(($here ? 'lms-current ' : '') . ($row['state'] === Decision::LOCKED ? 'lms-is-locked' : ''));
                                echo $classes !== '' ? ' class="' . $classes . '"' : '';
                            ?>>
                                <?php if ($open) { ?>
                                    <a href="<?php echo osc_esc_html($row['url']); ?>"<?php echo $here ? ' aria-current="page"' : ''; ?>>
                                <?php } else { ?>
                                    <span class="lms-row">
                                <?php } ?>
                                    <?php echo $progress !== null ? ProgressBar::tick($row['state'] === Decision::LOCKED, $row['done']) : ''; ?>
                                    <span class="lms-t"><?php echo (int) $row['no']; ?>. <?php echo osc_esc_html($row['title']); ?></span>
                                    <small><span class="lms-ty lms-ty-<?php echo osc_esc_html($row['kind']); ?>" aria-hidden="true"></span><?php echo osc_esc_html(PageData::rowMeta($row)); ?></small>
                                <?php echo $open ? '</a>' : '</span>'; ?>
                            </li>
                        <?php } ?>
                    </ol>
                    <?php } ?>
                </details>
            <?php } ?>
        </aside>
        <div class="lms-rail-backdrop" hidden></div>
        <article class="lms-lesson">
            <?php if ($locked) {
                require __DIR__ . '/locked.php';
            } elseif ($quiz) {
                require __DIR__ . ($view['quiz']['mode'] === 'result' ? '/quiz-result.php' : '/quiz.php');
            } else {
                $video = $lesson['video'];
                ?>
                <?php if ($video !== null && $video['embed'] !== '') { ?>
                    <div class="lms-player" data-lms-player data-embed="<?php echo osc_esc_html($video['embed']); ?>" data-title="<?php echo osc_esc_html($lesson['title']); ?>">
                        <div class="lms-player-frame">
                            <?php if ($view['poster'] !== '') { ?><img src="<?php echo osc_esc_html($view['poster']); ?>" alt="" width="1200" height="675"><?php } ?>
                            <button class="lms-play" type="button" aria-label="<?php echo osc_esc_html(sprintf(__('Play video: %s', 'lms'), $lesson['title'])); ?>"><span class="lms-play-ico" aria-hidden="true"></span><span><?php echo osc_esc_html(__('Play', 'lms')); ?></span></button>
                            <span class="lms-src"><?php echo osc_esc_html($video['provider'] === 'vimeo' ? __('Video on Vimeo · loads when you press play', 'lms') : __('Video on YouTube · loads when you press play', 'lms')); ?></span>
                        </div>
                    </div>
                <?php } ?>
                <div class="lms-lesson-content">
                    <div class="lms-titlebar">
                        <div><span class="lms-kick"><?php echo osc_esc_html(sprintf(__('Section %1$d · Lesson %2$d of %3$d', 'lms'), $view['section'], $view['no'], $view['total'])); ?></span><h1><?php echo osc_esc_html($lesson['title']); ?></h1></div>
                        <?php if ($view['markable'] || $view['next'] !== null) { ?>
                            <div class="lms-actions">
                                <?php if ($view['markable']) {
                                    $doneForm();
                                } ?>
                                <?php if ($view['next'] !== null) { ?><a class="lms-btn" href="<?php echo osc_esc_html($view['next']['url']); ?>"><?php echo osc_esc_html(__('Next lesson', 'lms')); ?> <span class="lms-arw lms-arw-next" aria-hidden="true">&rarr;</span></a><?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                    <?php if ($view['markable']) { ?>
                        <p class="lms-completed" role="status" data-lms-completed<?php echo $view['finished'] ? '' : ' hidden'; ?>><?php echo osc_esc_html(__('You have completed this course.', 'lms')); ?> <?php if ($view['certificateUrl'] !== '') { ?><a href="<?php echo osc_esc_html($view['certificateUrl']); ?>"><?php echo osc_esc_html(__('See your certificate', 'lms')); ?></a><?php } else { ?><a href="<?php echo osc_esc_html($view['mineUrl']); ?>"><?php echo osc_esc_html(__('My courses', 'lms')); ?></a><?php } ?></p>
                    <?php } ?>
                    <?php if (trim((string) $lesson['body']) !== '') { ?>
                        <div class="lms-prose"><?php echo $lesson['body']; // Cleaned when the lesson was saved. ?></div>
                    <?php } ?>
                    <?php if ($lesson['files'] !== array()) { ?>
                        <section class="lms-files" aria-labelledby="lms-files-h">
                            <h2 id="lms-files-h"><?php echo osc_esc_html(__('Files for this lesson', 'lms')); ?></h2>
                            <ul>
                                <?php foreach ($lesson['files'] as $file) { ?>
                                    <li>
                                        <span class="lms-ico lms-ico-file" aria-hidden="true"></span>
                                        <div><b><?php echo osc_esc_html($file['name']); ?></b><small><?php echo osc_esc_html(Files::kind((string) $file['name'], (int) $file['size'])); ?></small></div>
                                        <?php if ($file['url'] !== '') { ?>
                                            <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($file['url']); ?>"><?php echo osc_esc_html(__('Download', 'lms')); ?></a>
                                        <?php } elseif ($state === Decision::PREVIEW) { ?>
                                            <span class="lms-meta"><?php echo osc_esc_html(__('Enrol to download', 'lms')); ?></span>
                                        <?php } ?>
                                    </li>
                                <?php } ?>
                            </ul>
                        </section>
                    <?php } ?>
                    <?php require __DIR__ . '/lesson-nav.php'; ?>
                </div>
            <?php } ?>
            <?php if (!$quiz) { ?>
            <div class="lms-phone-bar">
                <?php if ($view['prev'] !== null) { ?><a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($view['prev']['url']); ?>" aria-label="<?php echo osc_esc_html(__('Previous lesson', 'lms')); ?>"><span class="lms-arw lms-arw-prev" aria-hidden="true">&larr;</span></a><?php } ?>
                <?php
                $nextIcon = static function () use ($view): void {
                    if ($view['next'] !== null) { ?><a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($view['next']['url']); ?>" aria-label="<?php echo osc_esc_html(__('Next lesson', 'lms')); ?>"><span class="lms-arw lms-arw-next" aria-hidden="true">&rarr;</span></a><?php }
                };
                if ($locked) { ?>
                    <button class="lms-btn" type="button" disabled><span class="lms-ico lms-ico-lock" aria-hidden="true"></span><?php echo osc_esc_html(sprintf(__('Opens %s', 'lms'), $view['locked']['short'])); ?></button>
                    <?php if ($view['locked']['go'] !== '') { ?><a class="lms-btn lms-btn-2 lms-next-open" href="<?php echo osc_esc_html($view['locked']['go']); ?>" aria-label="<?php echo osc_esc_html(__('Go to the next open lesson', 'lms')); ?>"><span class="lms-arw lms-arw-next" aria-hidden="true">&rarr;</span></a><?php } else {
                        $nextIcon();
                    }
                } elseif ($view['markable']) {
                    $doneForm();
                    $nextIcon();
                } elseif ($view['next'] !== null) { ?>
                    <a class="lms-btn" href="<?php echo osc_esc_html($view['next']['url']); ?>"><?php echo osc_esc_html(__('Next lesson', 'lms')); ?></a>
                <?php } else { ?>
                    <a class="lms-btn" href="<?php echo osc_esc_html($view['courseUrl']); ?>"><?php echo osc_esc_html(__('Course outline', 'lms')); ?></a>
                <?php } ?>
            </div>
            <?php } ?>
        </article>
    </div>
</div>
