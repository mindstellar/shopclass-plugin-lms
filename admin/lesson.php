<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Admin\ContentActions;
use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Files;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Lesson;
use mindstellar\lms\Video;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage courses.', 'lms')));

    return;
}

$found = ContentActions::find(Lesson::LESSON);
if ($found === null) {
    osc_admin_empty(array(
        'title'  => ContentActions::notFound(),
        'action' => array('label' => __('Back to courses', 'lms'), 'url' => osc_route_admin_url(Screens::COURSES), 'variant' => 'dim'),
    ));

    return;
}
[$lesson, $course] = $found;
$outline = osc_route_admin_url(Screens::COURSE, array('course' => $course->itemId));
$retry   = Screens::$retry['post'] ?? null;
$value   = $retry !== null ? LessonForm::shown($retry) : array(
    'title'   => $lesson->title,
    'body'    => $lesson->body,
    'video'   => $lesson->video === null ? '' : ($lesson->video['provider'] === 'vimeo'
        ? 'https://vimeo.com/' . $lesson->video['id']
        : 'https://www.youtube.com/watch?v=' . $lesson->video['id']),
    'length'  => LessonForm::showSeconds($lesson->seconds),
    'drip'    => (string) $lesson->drip,
    'preview' => $lesson->preview ? '1' : '',
    'files'   => $lesson->files,
);
$v     = static fn (string $key): string => (string) ($value[$key] ?? '');
$where = ContentActions::whereIn($course, $lesson);

ContentActions::assets('admin-lesson');
osc_enqueue_script('tiny_mce');
osc_enqueue_script('admin-editor');
osc_admin_page_head(__('Edit lesson', 'lms'), array(
    array(
        'label' => __('Preview as student', 'lms'), 'url' => Routes::url(Routes::LESSON, array('id' => $lesson->id)), 'variant' => 'dim', 'icon' => 'bi-eye',
        'attrs' => array('target' => '_blank', 'rel' => 'noopener'),
    ),
    array('label' => __('Back to outline', 'lms'), 'url' => $outline, 'variant' => 'dim'),
));
osc_admin_editor_open(array(
    'url'    => osc_route_admin_url(Screens::LESSON),
    'fields' => array(Screens::DO => 'save-lesson', 'lesson' => $lesson->id),
    'errors' => Screens::$retry['errors'] ?? array(),
));

osc_admin_panel_open(__('Lesson', 'lms'), array('hint' => __('What students read and watch', 'lms'), 'class' => 'osc-editor-section'));
osc_admin_field(array(
    'type' => 'text', 'name' => 'title', 'label' => __('Title', 'lms'), 'value' => $v('title'), 'required' => true, 'layout' => 'stacked',
    'attrs' => array('maxlength' => 200),
));
osc_admin_field(array(
    'type' => 'richtext', 'name' => 'body', 'label' => __('Lesson text', 'lms'), 'value' => LessonForm::editorBody($v('body')), 'layout' => 'stacked',
    'help' => __('Scripts and embedded frames are removed when you save. Add video with the field below.', 'lms'),
));
osc_admin_panel_close();

$video = Video::parse($v('video'));
osc_admin_panel_open(__('Video', 'lms'), array('hint' => __('Optional · YouTube or Vimeo', 'lms'), 'class' => 'osc-editor-section'));
echo '<div class="lms-video"><div>';
osc_admin_field(array(
    'type' => 'url', 'name' => 'video', 'label' => __('Video link', 'lms'), 'value' => $v('video'), 'layout' => 'stacked',
    'attrs' => array('data-video-input' => true, 'autocomplete' => 'off', 'spellcheck' => 'false', 'aria-describedby' => 'video-error'),
    'help' => __('Paste the address from your browser. The video stays on YouTube or Vimeo; set it to Unlisted there so only students find it.', 'lms'),
));
echo '<p class="field-error" id="video-error" data-video-error hidden>'
    . osc_esc_html(__('Use a link to a YouTube or Vimeo video, like https://youtu.be/… or https://vimeo.com/…', 'lms')) . '</p>';
osc_admin_field(array(
    'type' => 'text', 'name' => 'length', 'label' => __('Video length', 'lms'), 'value' => $v('length'), 'layout' => 'stacked', 'width' => 'num',
    'attrs' => array('inputmode' => 'numeric', 'placeholder' => '14:05', 'autocomplete' => 'off'),
    'help' => __('Minutes and seconds. Adds up to the course\'s total video time.', 'lms'),
));
echo '</div>';
echo '<div class="lms-video-card' . ($video === null ? ' is-empty' : '') . '" data-video-card'
    . ' data-text-empty="' . osc_esc_html(__('No video yet', 'lms')) . '"'
    . ' data-text-from="' . osc_esc_html(__('Video %s · played from %s', 'lms')) . '">';
echo '<div class="lms-video-frame">' . ($video === null ? osc_esc_html(__('No video yet', 'lms')) : '<i class="bi bi-play-fill" aria-hidden="true"></i>') . '</div>';
echo '<div class="lms-video-meta"><strong data-video-provider>'
    . osc_esc_html($video === null ? '' : ($video['provider'] === 'vimeo' ? 'Vimeo' : 'YouTube')) . '</strong>'
    . '<span data-video-id>' . osc_esc_html($video === null ? '' : sprintf(
        __('Video %s · played from %s', 'lms'),
        $video['id'],
        $video['provider'] === 'vimeo' ? 'player.vimeo.com' : 'youtube-nocookie.com'
    )) . '</span></div></div></div>';
osc_admin_panel_close();

osc_admin_panel_open(__('Files', 'lms'), array('hint' => __('From the course product\'s Digital Goods files', 'lms'), 'class' => 'osc-editor-section'));
$courseFiles = Files::available() ? Files::ofCourse($course->itemId) : null;
if ($courseFiles === null) {
    echo '<p class="help-box">' . osc_esc_html(__('Files for a lesson need the Digital Goods plugin, version 2.5.0 or later.', 'lms')) . '</p>';
} elseif ($courseFiles === array()) {
    echo '<p class="help-box">' . osc_esc_html(__('The course product has no files yet. Upload them on the product with the Digital Goods field, then tick them here.', 'lms')) . '</p>';
} else {
    $ticked = array_map('intval', is_array($value['files'] ?? null) ? $value['files'] : array());
    foreach ($courseFiles as $file) {
        osc_admin_checkbox(array(
            'name'    => 'files[]',
            'id'      => 'lms-file-' . $file['id'],
            'value'   => (string) $file['id'],
            'label'   => $file['name'] . ' · ' . Files::size($file['size']),
            'checked' => in_array($file['id'], $ticked, true),
        ));
    }
    echo '<p class="help-box">' . osc_esc_html(__('Students get a ticked file once this lesson opens for them. A file ticked on no lesson is open to every student.', 'lms'))
        . ' <a href="' . osc_esc_html(osc_item_admin_edit_url($course->itemId)) . '">' . osc_esc_html(__('Upload files on the product', 'lms')) . '</a></p>';
}
osc_admin_panel_close();

osc_admin_editor_rail();
osc_admin_publish_panel(array(
    'title' => __('Lesson', 'lms'),
    'rows'  => array_values(array_filter(array(
        array('label' => __('Course', 'lms'), 'value' => '<a href="' . osc_esc_html($outline) . '">' . osc_esc_html(ContentActions::courseTitle($course)) . '</a>', 'html' => true),
        $where['place'] === 0 ? null : array(
            'label' => __('Section', 'lms'),
            'value' => trim($where['section'] . ' · ' . sprintf(__('lesson %1$d of %2$d', 'lms'), $where['place'], $where['total']), ' ·'),
        ),
    ))),
    'danger' => array(array(
        'label' => __('Delete lesson', 'lms'), 'type' => 'submit',
        'attrs' => array('name' => Screens::DO, 'value' => 'delete', 'formnovalidate' => true, 'data-confirm' => __('Delete this lesson? This cannot be undone.', 'lms')),
    )),
));
osc_admin_panel_open(__('Who can open it', 'lms'));
osc_admin_field(array(
    'type' => 'number', 'name' => 'drip', 'label' => __('Opens after', 'lms'), 'value' => $v('drip'), 'layout' => 'stacked', 'suffix' => __('days', 'lms'), 'width' => 'num',
    'attrs' => array('min' => 0, 'max' => LessonForm::MAX_DRIP),
    'help' => __('Counted from the day the student enrolled. 0 opens it at once.', 'lms'),
));
osc_admin_field(array(
    'type' => 'checkbox', 'name' => 'preview', 'label' => __('Free preview', 'lms'), 'value' => '1', 'checked' => $v('preview') === '1',
    'help' => __('Anyone can watch it from the course page, without buying. Progress is not saved.', 'lms'),
));
osc_admin_panel_close();
osc_admin_editor_close(array(
    array('label' => __('Save lesson', 'lms'), 'type' => 'submit', 'variant' => 'primary'),
    array('label' => __('Back to outline', 'lms'), 'url' => $outline, 'variant' => 'dim'),
));
