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
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Lesson;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage courses.', 'lms')));

    return;
}

$found = ContentActions::find(Lesson::QUIZ);
if ($found === null) {
    osc_admin_empty(array(
        'title'  => ContentActions::notFound(),
        'action' => array('label' => __('Back to courses', 'lms'), 'url' => osc_route_admin_url(Screens::COURSES), 'variant' => 'dim'),
    ));

    return;
}
[$lesson, $course] = $found;
$outline = osc_route_admin_url(Screens::COURSE, array('course' => $course->itemId));
$stored  = $lesson->quiz ?? Quiz::blank();
$retry   = Screens::$retry['post'] ?? null;
$value   = $retry !== null ? LessonForm::shown($retry) : array(
    'title'    => $lesson->title,
    'intro'    => (string) ($stored['intro'] ?? ''),
    'pass'     => (string) ($stored['pass'] ?? Quiz::DEFAULT_PASS),
    'attempts' => (string) ($stored['attempts'] ?? 0),
    'shuffle'  => !empty($stored['shuffle']) ? '1' : '',
    'reveal'   => !empty($stored['reveal']) ? '1' : '',
);
$v = static fn (string $key): string => (string) ($value[$key] ?? '');

// What the question builder starts from: the refused post, or the stored questions as a person types them.
$questions = array();
$posted    = $retry === null ? null : json_decode((string) ($retry['questions'] ?? ''), true);
$typed     = static fn (mixed $text): string => is_array($posted) ? (is_string($text) ? $text : '') : Text::typed((string) $text);
foreach (is_array($posted) ? $posted : ($stored['questions'] ?? array()) as $q) {
    $options = array();
    foreach (is_array($q['options'] ?? null) ? $q['options'] : array() as $o) {
        $options[] = array(
            'id'    => (int) ($o['id'] ?? 0),
            'text'  => $typed($o['text'] ?? ''),
            'right' => !empty($o['right']),
        );
    }
    $questions[] = array(
        'id'      => (int) ($q['id'] ?? 0),
        'type'    => (string) ($q['type'] ?? Quiz::SINGLE),
        'text'    => $typed($q['text'] ?? ''),
        'options' => $options,
    );
}
$labels = array(
    'question'     => __('Question %d', 'lms'),
    'questionText' => __('Question', 'lms'),
    'type'         => __('Answer type', 'lms'),
    'single'       => __('One right answer', 'lms'),
    'multi'        => __('Several right answers', 'lms'),
    'bool'         => __('True or false', 'lms'),
    'hintSingle'   => __('Tick the right answer', 'lms'),
    'hintMulti'    => __('Tick every right answer', 'lms'),
    'right'        => __('Right', 'lms'),
    'answer'       => __('Answer %d', 'lms'),
    'removeAnswer' => __('Remove answer %d', 'lms'),
    'addAnswer'    => __('Add answer', 'lms'),
    'removeQ'      => __('Remove question', 'lms'),
    'confirmQ'     => __('Remove this question?', 'lms'),
    'true'         => __('True', 'lms'),
    'false'        => __('False', 'lms'),
    'count'        => __('%d questions', 'lms'),
    'moved'        => __('Question removed.', 'lms'),
);
$config = array('questions' => $questions, 'labels' => $labels, 'maxQuestions' => Quiz::MAX_QUESTIONS, 'maxOptions' => Quiz::MAX_OPTIONS, 'minOptions' => Quiz::MIN_OPTIONS);

ContentActions::assets('admin-quiz');
osc_admin_page_head(__('Edit quiz', 'lms'), array(
    array(
        'label' => __('Preview as student', 'lms'), 'url' => Routes::url(Routes::LESSON, array('id' => $lesson->id)), 'variant' => 'dim', 'icon' => 'bi-eye',
        'attrs' => array('target' => '_blank', 'rel' => 'noopener'),
    ),
    array('label' => __('Back to outline', 'lms'), 'url' => $outline, 'variant' => 'dim'),
));
osc_admin_editor_open(array(
    'url'    => osc_route_admin_url(Screens::QUIZ),
    'fields' => array(Screens::DO => 'save-quiz', 'lesson' => $lesson->id),
    'errors' => Screens::$retry['errors'] ?? array(),
));

osc_admin_panel_open(__('Quiz', 'lms'), array('hint' => __('Questions are marked by the server; students never see which answers are right.', 'lms'), 'class' => 'osc-editor-section'));
osc_admin_field(array(
    'type' => 'text', 'name' => 'title', 'label' => __('Title', 'lms'), 'value' => $v('title'), 'required' => true, 'layout' => 'stacked',
    'attrs' => array('maxlength' => 200),
));
osc_admin_field(array(
    'type' => 'textarea', 'name' => 'intro', 'label' => __('Note before the questions', 'lms'), 'value' => $v('intro'), 'layout' => 'stacked', 'rows' => 2,
    'attrs' => array('maxlength' => 1000),
));
osc_admin_panel_close();

echo '<div data-quiz-builder data-config="' . htmlspecialchars((string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
echo '<input type="hidden" name="questions" value="" data-quiz-field>';
echo '<div data-q-list></div>';
echo '<div class="lms-add-section"><button type="button" class="lms-add-link" data-q-add>'
    . '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . osc_esc_html(__('Add question', 'lms')) . '</button></div>';
echo '<div class="visually-hidden" role="status" aria-live="polite" data-q-live></div>';
echo '<noscript><p class="help-box">' . osc_esc_html(__('The question editor needs JavaScript.', 'lms')) . '</p></noscript>';
echo '</div>';

osc_admin_editor_rail();
osc_admin_publish_panel(array(
    'title' => __('Quiz', 'lms'),
    'rows'  => array(
        array('label' => __('Course', 'lms'), 'value' => '<a href="' . osc_esc_html($outline) . '">' . osc_esc_html(ContentActions::courseTitle($course)) . '</a>', 'html' => true),
        array('label' => __('Section', 'lms'), 'value' => ContentActions::whereIn($course, $lesson)['section']),
    ),
    'danger' => array(array(
        'label' => __('Delete quiz', 'lms'), 'type' => 'submit',
        'attrs' => array('name' => Screens::DO, 'value' => 'delete', 'formnovalidate' => true, 'data-confirm' => __('Delete this quiz? This cannot be undone.', 'lms')),
    )),
));
osc_admin_panel_open(__('Marking', 'lms'));
osc_admin_field(array(
    'type' => 'number', 'name' => 'pass', 'label' => __('Pass mark', 'lms'), 'value' => $v('pass'), 'layout' => 'stacked', 'suffix' => '%', 'width' => 'num',
    'attrs' => array('min' => 1, 'max' => 100),
    'help' => __('A pass counts the quiz as done.', 'lms'),
));
osc_admin_field(array(
    'type' => 'number', 'name' => 'attempts', 'label' => __('Attempts allowed', 'lms'), 'value' => $v('attempts'), 'layout' => 'stacked', 'width' => 'num',
    'attrs' => array('min' => 0, 'max' => Quiz::MAX_ATTEMPTS),
    'help' => __('0 for no limit. The best score is kept.', 'lms'),
));
osc_admin_field(array('type' => 'checkbox', 'name' => 'shuffle', 'label' => __('Shuffle the answers', 'lms'), 'value' => '1', 'checked' => $v('shuffle') === '1'));
osc_admin_field(array(
    'type' => 'checkbox', 'name' => 'reveal', 'label' => __('After a try, show which answers were wrong', 'lms'), 'value' => '1', 'checked' => $v('reveal') === '1',
    'help' => __('The right answers are never shown. With no attempt limit, a student can still find them by trying again.', 'lms'),
));
osc_admin_panel_close();
osc_admin_editor_close(array(
    array('label' => __('Save quiz', 'lms'), 'type' => 'submit', 'variant' => 'primary'),
    array('label' => __('Back to outline', 'lms'), 'url' => $outline, 'variant' => 'dim'),
));
