<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Students;
use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage courses.', 'lms')));

    return;
}

CourseList::assets(true);

$id      = Params::getParamInt('course');
$course  = Plugin::courses()->find($id);
$listUrl = osc_route_admin_url(Screens::COURSES);
if ($course === null) {
    osc_admin_page_head(__('Course', 'lms'));
    osc_admin_empty(array(
        'icon'   => 'bi-mortarboard',
        'title'  => __('That course does not exist', 'lms'),
        'text'   => __('It may have been removed. Pick a course from the list.', 'lms'),
        'action' => array('label' => __('Back to courses', 'lms'), 'url' => $listUrl, 'variant' => 'dim'),
    ));

    return;
}

$fact    = CourseList::product($id);
$entries = Plugin::lessons()->many($course->lessonIds());
$title   = $fact['title'] ?? sprintf(__('Product %d', 'lms'), $id);
$live    = $fact !== null && $fact['live'];
$price   = $fact['price'] ?? null;
$self    = osc_route_admin_url(Screens::COURSE, array('course' => $id));
$seconds = array_sum(array_map(static fn (Lesson $l): int => $l->seconds, $entries));

$tally = static function (array $ids) use ($entries): string {
    $quizzes = count(array_filter($ids, static fn (int $i): bool => isset($entries[$i]) && $entries[$i]->type === Lesson::QUIZ));

    return CourseList::contentText(count($ids) - $quizzes, $quizzes);
};
$outline = array();
foreach ($course->sections as $s) {
    $outline[] = array('id' => $s['id'], 'title' => Text::typed($s['title']), 'items' => $s['items']);
}

$productUrl = osc_item_admin_edit_url($id);
osc_admin_page_head($title, array(
    array('label' => __('View course', 'lms'), 'url' => osc_item_url_ns($id), 'icon' => 'bi-box-arrow-up-right', 'attrs' => array('target' => '_blank', 'rel' => 'noopener')),
    array('label' => __('Edit product', 'lms'), 'url' => $productUrl, 'variant' => 'dim'),
));

if ($course->pendingChanges()) {
    $reviewUrl = osc_route_admin_url(Screens::REVIEW, ['course' => $id]);
    if ($course->state === Course::WAITING) {
        osc_admin_empty([
            'title' => __('This course is waiting for review.', 'lms'),
            'action' => ['url' => $reviewUrl, 'label' => __('Review', 'lms')],
        ]);
    } elseif (CourseReview::real()->abandoned($course)) {
        osc_admin_callout('warning', __('The owner no longer has the Teacher role. Restore the role or discard the unpublished changes to edit this course.', 'lms'));
        ?>
        <form method="post" action="<?php echo osc_esc_html($reviewUrl); ?>">
            <input type="hidden" name="course" value="<?php echo $id; ?>">
            <label><input type="checkbox" name="confirm" value="1" required> <?php _e('Permanently discard unpublished changes', 'lms'); ?></label>
            <button class="btn btn-sm btn-danger" name="lms_do" value="discard"><?php _e('Discard changes', 'lms'); ?></button>
        </form>
        <?php
    } else {
        osc_admin_callout('info', __('The teacher has unpublished changes. The builder will reopen after approval or discard.', 'lms'));
    }

    return;
}

osc_admin_editor_open(array(
    'url'  => $self,
    'id'   => 'lms-builder',
    'main_id' => 'left-side',
));
?>
<button type="submit" name="<?php echo osc_esc_html(Screens::DO); ?>" value="save-outline" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
<input type="hidden" name="outline" value="<?php echo osc_esc_html((string) json_encode($outline, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP)); ?>" data-outline-field>
<?php
osc_admin_panel_open(__('Outline', 'lms'), array(
    'id'   => 'sec-outline',
    'hint' => __('Students see lessons in this order. Drag the handles, or focus one and use the arrow keys.', 'lms'),
));
$blank = count(array_filter($entries, static fn (Lesson $l): bool => $l->isEmpty()));
if ($blank > 0) { ?>
    <p class="lms-quiet"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?php echo osc_esc_html(sprintf(_n('%d lesson or quiz is empty. Students who open it see nothing.', '%d lessons or quizzes are empty. Students who open them see nothing.', $blank, 'lms'), $blank)); ?></p>
<?php }
if ($course->sections === array()) { ?>
    <p class="lms-muted lms-quiet"><?php _e('No sections yet. Add a section, then add lessons and quizzes to it.', 'lms'); ?></p>
<?php } ?>
<div class="lms-outline" data-sort-root
     data-msg-moved="<?php echo osc_esc_html(__('%1$s moved to position %2$d of %3$d.', 'lms')); ?>"
     data-msg-section="<?php echo osc_esc_html(__('%1$s moved to %2$s, position %3$d of %4$d.', 'lms')); ?>"
     data-msg-counts="<?php echo osc_esc_html(CourseList::countTexts(count($course->lessonIds()))); ?>">
    <?php foreach ($course->sections as $section) {
        $sid  = (int) $section['id'];
        $name = (string) $section['title']; ?>
        <section class="lms-section" data-sort-section data-section="<?php echo $sid; ?>">
            <div class="lms-section-head">
                <button type="button" class="lms-handle" aria-label="<?php echo osc_esc_html(sprintf(__('Move section %s', 'lms'), $name)); ?>" data-sort-section-handle><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>
                <label class="visually-hidden" for="lms-sec-<?php echo $sid; ?>"><?php _e('Section name', 'lms'); ?></label>
                <input class="lms-section-name" id="lms-sec-<?php echo $sid; ?>" value="<?php echo osc_esc_html($name); ?>" maxlength="200" placeholder="<?php echo osc_esc_html(__('Section name', 'lms')); ?>" data-section-name>
                <span class="lms-section-count" data-section-count><?php echo osc_esc_html($tally($section['items'])); ?></span>
                <button type="button" class="lms-icon-btn is-danger" data-section-remove aria-label="<?php echo osc_esc_html(sprintf(__('Delete section %s', 'lms'), $name)); ?>" title="<?php echo osc_esc_html(__('Only an empty section can be deleted', 'lms')); ?>"<?php echo $section['items'] === array() ? '' : ' disabled'; ?>><i class="bi bi-trash3" aria-hidden="true"></i></button>
            </div>
            <ol class="lms-items" data-sort-list>
                <?php foreach ($section['items'] as $lid) {
                    $entry = $entries[$lid] ?? null;
                    $label = $entry === null ? sprintf(__('Missing lesson %d', 'lms'), $lid) : $entry->title;
                    $quiz  = $entry !== null && $entry->type === Lesson::QUIZ;
                    $edit  = $entry === null ? '' : osc_route_admin_url($quiz ? Screens::QUIZ : Screens::LESSON, array('course' => $id, 'lesson' => $lid));
                    $video = $entry !== null && $entry->video !== null;
                    $icon  = $quiz ? 'bi-patch-question' : ($video ? 'bi-play-btn' : 'bi-file-text'); ?>
                    <li class="lms-item" data-sort-item data-id="<?php echo (int) $lid; ?>"<?php echo $quiz ? ' data-quiz="1"' : ''; ?>>
                        <button type="button" class="lms-handle" aria-label="<?php echo osc_esc_html(sprintf(__('Move %s', 'lms'), $label)); ?>" data-sort-handle><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>
                        <i class="bi <?php echo $icon; ?> lms-type" role="img" aria-label="<?php echo osc_esc_html($quiz ? __('Quiz', 'lms') : __('Lesson', 'lms')); ?>"></i>
                        <span class="lms-title" data-title><?php echo $edit === '' ? osc_esc_html($label) : '<a href="' . osc_esc_html($edit) . '">' . osc_esc_html($label) . '</a>'; ?></span>
                        <span class="lms-flags"><?php
                            if ($entry !== null) {
                                if ($entry->isEmpty()) {
                                    echo '<span class="lms-flag is-empty"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>' . osc_esc_html(__('Empty', 'lms')) . '</span>';
                                }
                                if ($entry->preview) {
                                    echo '<span class="lms-flag is-preview"><i class="bi bi-eye" aria-hidden="true"></i>' . osc_esc_html(__('Preview', 'lms')) . '</span>';
                                }
                                if ($entry->drip > 0) {
                                    echo '<span class="lms-flag is-drip"><i class="bi bi-clock" aria-hidden="true"></i>' . osc_esc_html(sprintf(__('Day %d', 'lms'), $entry->drip)) . '</span>';
                                }
                                if ($entry->files !== array()) {
                                    echo '<span class="lms-flag"><i class="bi bi-paperclip" aria-hidden="true"></i>' . osc_esc_html(sprintf(_n('%d file', '%d files', count($entry->files), 'lms'), count($entry->files))) . '</span>';
                                }
                                $questions = Quiz::count($entry->quiz);
                                if ($quiz) {
                                    echo '<span class="lms-meta">' . osc_esc_html(sprintf(_n('%d question', '%d questions', $questions, 'lms'), $questions)) . '</span>';
                                } elseif ($entry->seconds > 0) {
                                    $length = CourseList::durationText($entry->seconds);
                                    echo '<span class="lms-meta">' . osc_esc_html($video ? $length : sprintf(__('%s read', 'lms'), $length)) . '</span>';
                                }
                            } ?></span>
                        <span class="lms-row-actions"><?php if ($edit !== '') { ?>
                            <a class="lms-icon-btn" href="<?php echo osc_esc_html($edit); ?>" aria-label="<?php echo osc_esc_html(sprintf(__('Edit %s', 'lms'), $label)); ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                            <button type="button" class="lms-icon-btn is-danger" data-entry-delete data-osc-dialog-open="#lms-delete-entry" aria-label="<?php echo osc_esc_html(sprintf(__('Delete %s', 'lms'), $label)); ?>"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                        <?php } ?></span>
                        <?php if ($quiz && !Quiz::ready($entry->quiz)) { ?>
                            <span class="lms-item-note"><?php _e('No questions yet. Students cannot take it, and nobody can complete the course until it has questions or is removed.', 'lms'); ?></span>
                        <?php } ?>
                    </li>
                <?php } ?>
            </ol>
            <div class="lms-section-foot">
                <button type="submit" class="lms-add-link" name="<?php echo osc_esc_html(Screens::DO); ?>" value="add-lesson" formaction="<?php echo osc_esc_html(osc_route_admin_url(Screens::COURSE, array('course' => $id, 'section' => $sid))); ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i><?php _e('Add lesson', 'lms'); ?></button>
                <button type="submit" class="lms-add-link" name="<?php echo osc_esc_html(Screens::DO); ?>" value="add-quiz" formaction="<?php echo osc_esc_html(osc_route_admin_url(Screens::COURSE, array('course' => $id, 'section' => $sid))); ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i><?php _e('Add quiz', 'lms'); ?></button>
            </div>
        </section>
    <?php } ?>
</div>
<div class="lms-add-section">
    <button type="submit" class="lms-add-link" name="<?php echo osc_esc_html(Screens::DO); ?>" value="add-section"><i class="bi bi-plus-lg" aria-hidden="true"></i><?php _e('Add section', 'lms'); ?></button>
</div>
<p class="lms-live-note" aria-live="polite" data-sort-status></p>
<?php
osc_admin_panel_close();

osc_admin_panel_open(__('On the course page', 'lms'), array('hint' => __('What visitors read before they enrol', 'lms')));
osc_admin_field(array(
    'type' => 'text', 'name' => 'teacher', 'label' => __('Teacher', 'lms'), 'value' => $course->teacher, 'layout' => 'stacked',
    'attrs' => array('maxlength' => Course::MAX_TEACHER, 'autocomplete' => 'off'),
    'help' => __('The teacher\'s name. The Campus theme adds the photo and text from its Teacher row when the name is the same.', 'lms'),
));
osc_admin_field(array(
    'type' => 'textarea', 'name' => 'learn', 'label' => __('What students will learn', 'lms'), 'layout' => 'stacked',
    'value' => implode("\n", $course->learn),
    'width' => 'full', 'attrs' => array('rows' => 5),
    'help' => sprintf(__('One point per line, up to %1$d lines of %2$d characters each. They show in the course box on the product page.', 'lms'), Course::MAX_LEARN, Course::MAX_LEARN_LINE),
));
osc_admin_panel_close();

osc_admin_editor_rail();

$seats = Students::countsByCourse(array($id))[$id] ?? null;
$rows  = array(
    array('label' => __('Product', 'lms'), 'value' => '<a href="' . osc_esc_html($productUrl) . '">' . osc_esc_html($title) . '</a>', 'html' => true),
    array(
        'label' => __('Price', 'lms'),
        'value' => ($price === null ? '—' : osc_esc_html($price === 0 ? __('Free', 'lms') : osc_admin_money($price, $fact['currency'])))
            . ' · <a href="' . osc_esc_html($productUrl) . '">' . osc_esc_html(__('Change on the product', 'lms')) . '</a>',
        'html'  => true,
    ),
    array('label' => __('Content', 'lms'), 'value' => $tally($course->lessonIds()) . ($seconds > 0 ? ' · ' . sprintf(__('%s of video', 'lms'), CourseList::durationText($seconds)) : '')),
    array(
        'label' => __('Students', 'lms'),
        'value' => '<a href="' . osc_esc_html(Students::url($id)) . '">' . osc_esc_html($seats === null
            ? __('No students yet', 'lms')
            : sprintf(__('%1$d enrolled · %2$d completed', 'lms'), $seats['students'], $seats['completed'])) . '</a>',
        'html'  => true,
    ),
);
osc_admin_publish_panel(array(
    'title'  => __('Course', 'lms'),
    'status' => array(array($live ? 'active' : 'inactive', $live ? __('Published', 'lms') : __('Hidden', 'lms'))),
    'rows'   => $rows,
    'danger' => array(array('label' => __('Remove course', 'lms'), 'attrs' => array('data-osc-dialog-open' => '#lms-remove'))),
));

osc_admin_panel_open(__('Access', 'lms'), array('hint' => __('A product price of 0 makes the course free: signed-in visitors enrol with one click. Unpublishing the product also closes the course for enrolled students.', 'lms')));
?>
<div class="form-check form-switch lms-switch">
    <input class="form-check-input" type="checkbox" role="switch" id="lms-cert" name="certificate" value="1"<?php echo $course->certificate ? ' checked' : ''; ?> aria-describedby="lms-cert-help">
    <label class="form-check-label" for="lms-cert"><?php _e('Certificate', 'lms'); ?></label>
    <span class="form-text" id="lms-cert-help"><?php _e('Students get one when every lesson is done and every quiz is passed.', 'lms'); ?> <a href="<?php echo osc_esc_html(osc_settings_page_url(Plugin::PAGE)); ?>"><?php _e('Certificate settings', 'lms'); ?></a><?php if ($course->certificate) { ?> · <a href="<?php echo osc_esc_html(Certificates::sheetUrl($id)); ?>" target="_blank" rel="noopener"><?php _e('See a sample', 'lms'); ?></a><?php } ?></span>
</div>
<?php
osc_admin_panel_close();

$drip = array();
foreach ($course->sections as $n => $section) {
    $days = array_map(static fn (int $lid): int => isset($entries[$lid]) ? $entries[$lid]->drip : 0, $section['items']);
    if ($days !== array() && min($days) > 0) {
        $drip[] = sprintf(__('section %1$d on day %2$d', 'lms'), $n + 1, min($days));
    }
}
osc_admin_panel_open(__('Drip', 'lms'));
echo '<p class="help-box lms-quiet">' . osc_esc_html($drip === array()
    ? __('Set on each lesson as days after enrolment. Every lesson opens at once until you set one.', 'lms')
    : sprintf(__('Set on each lesson as days after enrolment. This course opens %s.', 'lms'), implode(', ', $drip))) . '</p>';
osc_admin_panel_close();

osc_admin_editor_close(array(
    array('label' => __('Save outline', 'lms'), 'type' => 'submit', 'variant' => 'primary', 'attrs' => array('name' => Screens::DO, 'value' => 'save-outline')),
    array('label' => __('Back to courses', 'lms'), 'url' => $listUrl, 'variant' => 'dim'),
));

// One dialog for every row: the builder's script puts the row's id and title in before it opens.
osc_admin_confirm_dialog(array(
    'id'        => 'lms-delete-entry',
    'url'       => osc_route_admin_url(Screens::LESSON),
    'fields'    => array(Screens::DO => 'delete', 'course' => $id, 'lesson' => ''),
    'title'     => __('Delete this lesson or quiz?', 'lms'),
    'text_slot' => true,
    'confirm'   => __('Delete', 'lms'),
    'attrs'     => array('data-msg' => __('"%s" is deleted for every student and cannot be brought back. Changes to the outline that are not saved are lost.', 'lms')),
));
osc_admin_confirm_dialog(array(
    'id'      => 'lms-remove',
    'url'     => $listUrl,
    'fields'  => array(Screens::DO => 'remove-course', 'course' => $id),
    'title'   => sprintf(__('Remove the course "%s"?', 'lms'), $title),
    'text'    => __('Its sections, lessons and quizzes are deleted. The product stays in the shop. Students keep access, but their progress and certificates are cleared.', 'lms'),
    'confirm' => __('Remove course', 'lms'),
));
