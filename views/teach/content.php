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

use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;
use mindstellar\lms\Teacher\Pages;
use mindstellar\lms\Teacher\Routes;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$f = Pages::$view;
if (($f['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (!in_array($f['page'] ?? '', array(Lesson::LESSON, Lesson::QUIZ), true)) {
    return;
}
$quiz   = $f['page'] === Lesson::QUIZ;
$kind   = $quiz ? __('Quiz', 'lms') : __('Lesson', 'lms');
$delete = $quiz ? __('Delete quiz', 'lms') : __('Delete lesson', 'lms');
$where  = $f['where'];
$v      = $f['value'];
$say    = static fn (string $text): string => osc_esc_html($text);
?>
<div class="lms-t lms-t-details lms-t-content"<?php echo $quiz ? '' : ' data-teach-course'; ?>>
    <nav class="lms-t-crumb" aria-label="<?php echo $say(__('Breadcrumb', 'lms')); ?>">
        <a href="<?php echo $say(Routes::url(Routes::COURSES)); ?>"><?php echo $say(__('Courses I teach', 'lms')); ?></a>
        <span aria-hidden="true">›</span> <a href="<?php echo $say($f['outline']); ?>"><?php echo $say($f['title']); ?></a>
        <span aria-hidden="true">›</span> <span><?php echo $say($kind); ?></span>
    </nav>
    <div class="lms-t-head"><h1><?php echo $say($v['title'] ?: $kind); ?></h1></div>
    <?php if ($f['errors']) { ?>
        <div class="lms-t-errs" role="alert"><?php if ($f['head'] !== '') { ?><b><?php echo $say($f['head']); ?></b><?php } ?><ul>
            <?php foreach ($f['errors'] as $error) { ?><li><?php echo $say($error); ?></li><?php } ?>
        </ul></div>
    <?php } ?>
    <form class="lms-t-form nocsrf" method="post" action="<?php echo $say(Routes::url(Routes::CONTENT_SAVE)); ?>"<?php echo $f['upload'] ? ' enctype="multipart/form-data"' : ''; ?>>
        <?php echo Plugin::languageField(); ?>
        <?php echo osc_csrf_token_form(); ?>
        <?php if ($f['upload']) { ?><button class="lms-t-hide" type="submit" tabindex="-1" aria-hidden="true"><?php echo $say(__('Save lesson', 'lms')); ?></button><?php } ?>
        <input type="hidden" name="private_copy" value="<?php echo $f['immediate'] ? 0 : 1; ?>">
        <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
        <input type="hidden" name="type" value="<?php echo $say($f['page']); ?>">
        <div class="lms-t-main">
            <div class="lms-t-field">
                <label for="lms-t-title"><?php echo $say(__('Title', 'lms')); ?></label>
                <input id="lms-t-title" type="text" name="title" value="<?php echo $say($v['title']); ?>" required maxlength="<?php echo Course::MAX_TITLE; ?>">
            </div>
            <?php if ($quiz) { ?>
                <div class="lms-t-field">
                    <label for="lms-t-intro"><?php echo $say(__('Note before the questions', 'lms')); ?></label>
                    <textarea id="lms-t-intro" name="intro" rows="2" maxlength="<?php echo Quiz::MAX_INTRO; ?>"><?php echo $say($v['intro']); ?></textarea>
                </div>
                <section data-quiz-builder data-config="<?php echo htmlspecialchars((string) json_encode($f['config'], JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>">
                    <h2><?php echo $say(__('Questions', 'lms')); ?></h2>
                    <noscript><?php echo $say(__('Turn on JavaScript to edit questions.', 'lms')); ?></noscript>
                    <input type="hidden" name="questions" data-quiz-field>
                    <div data-q-list></div>
                    <button class="lms-t-add" type="button" data-q-add><?php echo $say(__('Add a question', 'lms')); ?></button>
                    <span class="lms-t-hide" role="status" data-q-live></span>
                </section>
            <?php } else { ?>
                <div class="lms-t-field">
                    <label for="lms-t-body"><?php echo $say(__('Lesson text', 'lms')); ?></label>
                    <textarea id="lms-t-body" name="body" rows="9" data-rte><?php echo htmlspecialchars($v['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
                </div>
                <div class="lms-t-video">
                    <div class="lms-t-field">
                        <label for="lms-t-video"><?php echo $say(__('Video link (optional)', 'lms')); ?></label>
                        <input id="lms-t-video" type="text" inputmode="url" name="video" value="<?php echo $say($v['video']); ?>" maxlength="300" data-video-input aria-describedby="lms-t-video-error">
                        <span class="lms-t-hint"><?php echo $say(__('Paste a YouTube or Vimeo link.', 'lms')); ?></span>
                        <span class="lms-t-err" id="lms-t-video-error" data-video-error hidden><?php echo $say(__('Check the video link.', 'lms')); ?></span>
                        <label for="lms-t-length"><?php echo $say(__('Video length (minutes:seconds)', 'lms')); ?></label>
                        <input id="lms-t-length" type="text" name="length" value="<?php echo $say($v['length']); ?>" placeholder="14:05">
                    </div>
                    <div data-video-card class="is-empty" data-text-from="%s" data-video-play="<?php echo $say(__('Play video', 'lms')); ?>">
                        <div class="lms-video-frame"></div>
                        <small><span data-video-provider></span> · <span data-video-id></span></small>
                    </div>
                </div>
                <?php if ($f['upload']) { ?>
                    <div class="lms-t-card lms-t-files-card">
                        <h2 id="lms-t-files"><?php echo $say(__('Files', 'lms')); ?></h2>
                        <?php if ($f['files']) { ?>
                            <ul class="lms-t-files" aria-labelledby="lms-t-files">
                                <?php foreach ($f['files'] as $file) { ?>
                                    <li>
                                        <span class="lms-t-ext" aria-hidden="true"><?php echo $say(strtoupper((string) pathinfo($file['name'], PATHINFO_EXTENSION)) ?: '·'); ?></span>
                                        <span><?php echo $say($file['name']); ?><small><?php echo $say($file['kind']); ?></small></span>
                                        <button class="lms-t-icon-btn" type="submit" name="remove_file" value="<?php echo (int) $file['id']; ?>" formnovalidate aria-label="<?php echo $say(sprintf(__('Remove %s', 'lms'), $file['name'])); ?>">×</button>
                                    </li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                        <label class="lms-t-drop" data-drop>
                            <input type="file" name="lesson_files[]" multiple data-drop-input>
                            <span><?php echo $say(__('Drop files here or', 'lms')); ?> <b><?php echo $say(__('choose files', 'lms')); ?></b></span>
                            <small><?php echo $say($f['limits']); ?></small>
                        </label>
                        <ul class="lms-t-picked" data-drop-list hidden></ul>
                        <span class="lms-t-hint"><?php echo $say(__('Students download them once the lesson opens.', 'lms')); ?></span>
                    </div>
                <?php } ?>
            <?php } ?>
        </div>
        <aside class="lms-t-side">
            <?php if ($quiz) { ?>
                <div class="lms-t-card">
                    <h2><?php echo $say(__('Marking', 'lms')); ?></h2>
                    <div class="lms-t-field">
                        <label for="lms-t-pass"><?php echo $say(__('Pass mark', 'lms')); ?></label>
                        <div><input id="lms-t-pass" type="number" name="pass" min="1" max="100" value="<?php echo $say($v['pass']); ?>"> %</div>
                        <span class="lms-t-hint"><?php echo $say(__('A pass counts the quiz as done.', 'lms')); ?></span>
                    </div>
                    <div class="lms-t-field">
                        <label for="lms-t-attempts"><?php echo $say(__('Attempts', 'lms')); ?></label>
                        <input id="lms-t-attempts" type="number" name="attempts" min="0" max="<?php echo Quiz::MAX_ATTEMPTS; ?>" value="<?php echo $say($v['attempts']); ?>">
                        <span class="lms-t-hint"><?php echo $say(__('0 for no limit. The best score is kept.', 'lms')); ?></span>
                    </div>
                    <label class="lms-t-switch"><input type="checkbox" name="shuffle" value="1"<?php echo $v['shuffle'] ? ' checked' : ''; ?>><span><?php echo $say(__('Shuffle the answers', 'lms')); ?></span></label>
                    <label class="lms-t-switch"><input type="checkbox" name="reveal" value="1"<?php echo $v['reveal'] ? ' checked' : ''; ?>><span><?php echo $say(__('Show which answers were wrong', 'lms')); ?><small><?php echo $say(__('The right answers are never shown.', 'lms')); ?></small></span></label>
                </div>
            <?php } else { ?>
                <div class="lms-t-card">
                    <h2><?php echo $say(__('Who can open it', 'lms')); ?></h2>
                    <div class="lms-t-field">
                        <label for="lms-t-drip"><?php echo $say(__('Opens after', 'lms')); ?></label>
                        <div><input id="lms-t-drip" type="number" name="drip" min="0" max="<?php echo LessonForm::MAX_DRIP; ?>" value="<?php echo $say($v['drip']); ?>"> <?php echo $say(__('days', 'lms')); ?></div>
                        <span class="lms-t-hint"><?php echo $say(__('Counted from enrolment. 0 opens it at once.', 'lms')); ?></span>
                    </div>
                    <label class="lms-t-switch"><input type="checkbox" name="preview" value="1"<?php echo $v['preview'] ? ' checked' : ''; ?>><span><?php echo $say(__('Free preview', 'lms')); ?><small><?php echo $say(__('Anyone can open it from the course page.', 'lms')); ?></small></span></label>
                </div>
            <?php } ?>
            <div class="lms-t-card">
                <h2><?php echo $say($kind); ?></h2>
                <span class="lms-t-hint"><?php echo $say($f['title']); ?><br><?php echo $say(sprintf(__('%1$s · %2$d of %3$d', 'lms'), $where['section'], $where['place'], $where['total'])); ?></span>
                <details class="lms-t-remove">
                    <summary><?php echo $say($delete); ?></summary>
                    <p><?php echo $say($f['finished']
                        ? sprintf(_n('%d student finished this. Delete it for everyone?', '%d students finished this. Delete it for everyone?', $f['finished'], 'lms'), $f['finished'])
                        : __('Delete it from the course? This cannot be undone.', 'lms')); ?></p>
                    <button type="submit" form="lms-t-remove" class="lms-btn"><?php echo $say($delete); ?></button>
                </details>
            </div>
        </aside>
        <div class="lms-t-foot">
            <?php if ($f['immediate']) { ?><p><?php echo $say(__('Students see changes as soon as you save.', 'lms')); ?></p><?php } ?>
            <a href="<?php echo $say($f['outline']); ?>"><?php echo $say(__('Back to lessons', 'lms')); ?></a>
            <button class="lms-btn" type="submit"><?php echo $say($quiz ? __('Save quiz', 'lms') : __('Save lesson', 'lms')); ?></button>
        </div>
    </form>
    <form id="lms-t-remove" class="nocsrf" method="post" action="<?php echo $say(Routes::url(Routes::OUTLINE_SAVE)); ?>">
        <?php echo Plugin::languageField(); ?>
        <?php echo osc_csrf_token_form(); ?>
        <input type="hidden" name="private_copy" value="<?php echo $f['immediate'] ? 0 : 1; ?>">
        <input type="hidden" name="course" value="<?php echo (int) $f['course']; ?>">
        <input type="hidden" name="do" value="remove-<?php echo (int) $f['id']; ?>">
        <input type="hidden" name="confirmed" value="<?php echo (int) $f['finished']; ?>">
    </form>
</div>
