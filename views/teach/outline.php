<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Lessons and quizzes of one course: sections, rows and the order the form posts. Data comes from Teacher\Pages and Teacher\OutlineView.

use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\OutlineView;
use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (($view['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (($view['page'] ?? '') !== 'outline') {
    return;
}
$view = OutlineView::build((int) $view['id'], \Params::getParamInt('remove'));
if ($view === null) {
    return;
}
$review = $view['review'];
$locked = $review['waiting'];
if (!$locked) {
    $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
    osc_register_script('lms-teach-outline', osc_asset_url_versioned($base . 'outline.js'));
    osc_enqueue_script('lms-teach-outline');
}
$lmsTitle = osc_esc_html($view['title']);
?>
<div class="lms-t">
    <p class="lms-t-crumb"><a href="<?php echo osc_esc_html($view['listUrl']); ?>"><?php echo osc_esc_html(__('Courses I teach', 'lms')); ?></a> <span aria-hidden="true">›</span> <span><?php echo $lmsTitle; ?></span></p>
    <div class="lms-t-head"><h1><?php echo $lmsTitle; ?></h1><?php require __DIR__ . '/status.php'; ?></div>
    <nav class="lms-t-tabs" aria-label="<?php echo osc_esc_html(__('Course', 'lms')); ?>">
        <a href="<?php echo osc_esc_html($view['detailsUrl']); ?>"><?php echo osc_esc_html(__('Details', 'lms')); ?></a>
        <a href="#" aria-current="page"><?php echo osc_esc_html(__('Lessons and quizzes', 'lms')); ?></a>
    </nav>
    <?php require __DIR__ . '/review-bar.php'; ?>
    <?php if (!$locked) { ?>
    <form class="nocsrf" method="post" action="<?php echo osc_esc_html($view['saveUrl']); ?>">
        <?php echo Plugin::languageField(); ?>
        <?php echo osc_csrf_token_form(); ?>
        <input type="hidden" name="private_copy" value="<?php echo $review['immediate'] ? 0 : 1; ?>">
        <input type="hidden" name="course" value="<?php echo (int) $view['id']; ?>">
        <input type="hidden" name="outline" value="<?php echo osc_esc_html($view['field']); ?>" data-outline-field>
        <button type="submit" name="do" value="save-outline" class="lms-t-hidden" tabindex="-1" aria-hidden="true"></button>
        <?php if ($view['sections'] === array()) { ?>
            <p class="lms-t-quiet lms-t-lead"><?php echo osc_esc_html(__('No sections yet. A section holds lessons and quizzes, like "Week 1" or "The past tenses".', 'lms')); ?></p>
        <?php } else { ?>
            <p class="lms-t-quiet lms-t-lead"><?php echo osc_esc_html(__('Use the arrows to change the order, then save it. Students see lessons in this order.', 'lms')); ?></p>
        <?php } ?>
    <?php } ?>
        <div class="lms-t-outline<?php echo $locked ? ' lms-t-read' : ''; ?>">
            <div class="lms-t-sections" data-sort-root
                 data-msg-moved="<?php echo osc_esc_html(__('%1$s moved to position %2$d of %3$d.', 'lms')); ?>"
                 data-msg-section="<?php echo osc_esc_html(__('%1$s moved to %2$s, position %3$d of %4$d.', 'lms')); ?>"
                 data-msg-counts="<?php echo osc_esc_html($view['counts']); ?>">
                <?php foreach ($view['sections'] as $section) {
                    $sid = (int) $section['id']; ?>
                    <section class="lms-t-secbox" data-sort-section data-section="<?php echo $sid; ?>">
                        <div class="lms-t-sechead">
                            <?php if ($locked) { ?>
                                <b><?php echo osc_esc_html($section['title']); ?></b>
                                <small><?php echo osc_esc_html($section['count']); ?></small>
                            <?php } else { ?>
                            <label class="lms-t-hidden" for="lms-sec-<?php echo $sid; ?>"><?php echo osc_esc_html(__('Section name', 'lms')); ?></label>
                            <input id="lms-sec-<?php echo $sid; ?>" type="text" value="<?php echo osc_esc_html($section['title']); ?>" maxlength="200" placeholder="<?php echo osc_esc_html(__('Section name', 'lms')); ?>" data-section-name>
                            <span class="lms-t-tools">
                                <small data-section-count><?php echo osc_esc_html($section['count']); ?></small>
                                <button type="button" class="lms-t-grip" aria-label="<?php echo osc_esc_html(sprintf(__('Move section %s', 'lms'), $section['title'])); ?>" data-sort-section-handle>⠿</button>
                                <button type="button" class="lms-t-icon" aria-label="<?php echo osc_esc_html(__('Move section up', 'lms')); ?>" data-move-section="up">↑</button>
                                <button type="button" class="lms-t-icon" aria-label="<?php echo osc_esc_html(__('Move section down', 'lms')); ?>" data-move-section="down">↓</button>
                                <button type="button" class="lms-t-icon lms-t-del" aria-label="<?php echo osc_esc_html(sprintf(__('Remove section %s', 'lms'), $section['title'])); ?>" title="<?php echo osc_esc_html(__('Only an empty section can be removed', 'lms')); ?>" data-section-remove<?php echo $section['rows'] === array() ? '' : ' disabled'; ?>>✕</button>
                            </span>
                            <?php } ?>
                        </div>
                        <ol class="lms-t-items" data-sort-list>
                            <?php foreach ($section['rows'] as $row) { ?>
                                <li class="lms-t-item" data-sort-item data-id="<?php echo (int) $row['id']; ?>"<?php echo $row['quiz'] ? ' data-quiz="1"' : ''; ?>>
                                    <?php if (!$locked) { ?>
                                    <button type="button" class="lms-t-grip" aria-label="<?php echo osc_esc_html(sprintf(__('Move %s', 'lms'), $row['title'])); ?>" data-sort-handle>⠿</button>
                                    <?php } ?>
                                    <span class="lms-t-type<?php echo $row['quiz'] ? ' is-quiz' : ''; ?>"><?php echo osc_esc_html($row['quiz'] ? __('Quiz', 'lms') : __('Lesson', 'lms')); ?></span>
                                    <span class="lms-t-name"><?php if ($locked) { ?>
                                        <?php echo osc_esc_html($row['title']); ?>
                                    <?php } else { ?>
                                        <a data-title href="<?php echo osc_esc_html($row['edit']); ?>"><?php echo osc_esc_html($row['title']); ?></a>
                                    <?php } ?>
                                    <?php if ($row['new']) { ?><small class="lms-t-status lms-t-draft"><?php echo osc_esc_html(__('New', 'lms')); ?></small><?php } ?> <span class="lms-t-meta"><?php echo osc_esc_html($row['meta']); ?></span></span>
                                    <?php if (!$locked) { ?>
                                    <span class="lms-t-tools">
                                        <a class="lms-t-link" href="<?php echo osc_esc_html($row['edit']); ?>" aria-label="<?php echo osc_esc_html(sprintf(__('Edit %s', 'lms'), $row['title'])); ?>"><?php echo osc_esc_html(__('Edit', 'lms')); ?></a>
                                        <button type="button" class="lms-t-icon" aria-label="<?php echo osc_esc_html(sprintf(__('Move %s up', 'lms'), $row['title'])); ?>" data-move="up">↑</button>
                                        <button type="button" class="lms-t-icon" aria-label="<?php echo osc_esc_html(sprintf(__('Move %s down', 'lms'), $row['title'])); ?>" data-move="down">↓</button>
                                        <?php if ($row['ask'] !== '') { ?>
                                            <a class="lms-t-icon lms-t-del" href="<?php echo osc_esc_html($row['ask']); ?>" aria-label="<?php echo osc_esc_html(sprintf(__('Remove %s', 'lms'), $row['title'])); ?>">✕</a>
                                        <?php } else { ?>
                                        <button type="submit" class="lms-t-icon lms-t-del" name="do" value="remove-<?php echo (int) $row['id']; ?>" aria-label="<?php echo osc_esc_html(sprintf(__('Remove %s', 'lms'), $row['title'])); ?>" data-confirm="<?php echo osc_esc_html(sprintf(__('Remove "%s"? It is deleted for good. Order changes that are not saved are lost.', 'lms'), $row['title'])); ?>">✕</button>
                                        <?php } ?>
                                    </span>
                                    <?php if ($row['count'] !== null) { ?>
                                        <div class="lms-t-confirm" id="remove-<?php echo (int) $row['id']; ?>" tabindex="-1">
                                            <p><b><?php echo osc_esc_html(sprintf(__('Remove "%s"?', 'lms'), $row['title'])); ?></b>
                                            <?php if ($row['count'] > 0) {
                                                echo osc_esc_html(sprintf(_n('%d student finished it. It will disappear from their progress.', '%d students finished it. It will disappear from their progress.', $row['count'], 'lms'), $row['count']));
                                            } else {
                                                echo osc_esc_html(__('No students have finished it yet.', 'lms'));
                                            } ?></p>
                                            <input type="hidden" name="confirmed" value="<?php echo (int) $row['count']; ?>">
                                            <button type="submit" name="do" value="remove-<?php echo (int) $row['id']; ?>" class="lms-btn lms-t-danger"><?php echo osc_esc_html($row['quiz'] ? __('Remove quiz', 'lms') : __('Remove lesson', 'lms')); ?></button>
                                            <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($view['cancel']); ?>"><?php echo osc_esc_html(__('Keep it', 'lms')); ?></a>
                                        </div>
                                    <?php } ?>
                                    <?php } ?>
                                </li>
                            <?php } ?>
                        </ol>
                        <?php if (!$locked) { ?>
                        <div class="lms-t-secfoot">
                            <label class="lms-t-hidden" for="lms-new-<?php echo $sid; ?>"><?php echo osc_esc_html(__('Title of a new lesson or quiz', 'lms')); ?></label>
                            <input id="lms-new-<?php echo $sid; ?>" type="text" name="new_title_<?php echo $sid; ?>" maxlength="200" placeholder="<?php echo osc_esc_html(__('Title of a new lesson or quiz', 'lms')); ?>" data-new-title>
                            <button type="submit" class="lms-t-add" name="do" value="add-lesson-<?php echo $sid; ?>" data-add-entry>+ <?php echo osc_esc_html(__('Lesson', 'lms')); ?></button>
                            <button type="submit" class="lms-t-add" name="do" value="add-quiz-<?php echo $sid; ?>">+ <?php echo osc_esc_html(__('Quiz', 'lms')); ?></button>
                        </div>
                        <?php } ?>
                    </section>
                <?php } ?>
            </div>
            <?php if (!$locked) { ?>
            <button type="submit" class="lms-t-add" name="do" value="add-section">+ <?php echo osc_esc_html(__('Add a section', 'lms')); ?></button>
            <?php } ?>
        </div>
    <?php if (!$locked) { ?>
        <p class="lms-t-hidden" aria-live="polite" data-sort-status></p>
        <div class="lms-t-foot">
            <p><?php echo osc_esc_html($review['label']); ?></p>
            <a class="lms-t-link" href="<?php echo osc_esc_html($view['detailsUrl']); ?>"><?php echo osc_esc_html(__('Back to details', 'lms')); ?></a>
            <button type="submit" class="lms-btn" name="do" value="save-outline"><?php echo osc_esc_html(__('Save order', 'lms')); ?></button>
        </div>
    </form>
    <?php } ?>
</div>
