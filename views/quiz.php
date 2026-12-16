<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// A quiz before it is marked: its rules, then the questions or the reason there are none. $view comes from views/lesson.php.

use mindstellar\lms\Front\PageData;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$quiz  = $view['quiz'];
$mode  = $quiz['mode'];
$rules = $quiz['rules'];
$take  = $mode === 'take';
$paper = $quiz['paper'] ?? array();
$total = count($paper);
if ($take) {
    $tries = $rules['limit'] > 0
        ? sprintf(__('Attempt %1$d of %2$d', 'lms'), $rules['try'], $rules['limit'])
        : sprintf(__('Attempt %d, no limit', 'lms'), $rules['try']);
} else {
    $tries = $rules['limit'] > 0
        ? sprintf(_n('%d attempt allowed', '%d attempts allowed', $rules['limit'], 'lms'), $rules['limit'])
        : __('No attempt limit', 'lms');
}
$hints = array(
    Quiz::SINGLE => __('Choose one answer.', 'lms'),
    Quiz::MULTI  => __('Choose all that apply.', 'lms'),
    Quiz::BOOL   => __('True or false?', 'lms'),
);
?>
<div class="lms-quiz"<?php echo $take ? ' data-lms-quiz' : ''; ?>>
    <div class="lms-quiz-head">
        <span class="lms-kick"><?php echo osc_esc_html(sprintf(__('Section %d · Quiz', 'lms'), $view['section'])); ?></span>
        <h1><?php echo osc_esc_html($view['lesson']['title']); ?></h1>
        <?php if ($mode !== 'draft') { ?>
            <ul class="lms-quiz-rules">
                <li class="lms-rule-count"><?php echo osc_esc_html(PageData::questionCount($rules['count'])); ?></li>
                <li class="lms-rule-pass"><?php echo osc_esc_html(sprintf(__('Pass mark %d%%', 'lms'), $rules['pass'])); ?></li>
                <li class="lms-rule-tries"><?php echo osc_esc_html($tries); ?></li>
            </ul>
        <?php } ?>
        <?php if ($quiz['intro'] !== '') { ?>
            <p class="lms-quiz-intro"><?php echo osc_esc_html($quiz['intro']); ?></p>
        <?php } ?>
    </div>
    <?php if ($mode === 'draft') { ?>
        <p class="lms-quiz-msg"><?php echo osc_esc_html(__('This quiz is not ready yet.', 'lms')); ?></p>
    <?php } elseif ($mode === 'enrol') { ?>
        <p class="lms-quiz-msg"><?php echo osc_esc_html(__('Enrol in this course to take the quiz.', 'lms')); ?> <a href="<?php echo osc_esc_html($view['productUrl']); ?>"><?php echo osc_esc_html(__('See the course', 'lms')); ?></a></p>
    <?php } elseif ($mode === 'wait') { ?>
        <p class="lms-quiz-msg"><?php echo osc_esc_html(sprintf(__('You can take this quiz from %s.', 'lms'), $quiz['opens'])); ?></p>
    <?php } else { ?>
        <?php if ($take) { ?>
            <form class="lms-quiz-form nocsrf" method="post" action="<?php echo osc_esc_html($quiz['submitUrl']); ?>" data-left="<?php echo osc_esc_html(__('%d still to answer', 'lms')); ?>" data-all="<?php echo osc_esc_html(__('All answered', 'lms')); ?>">
                <?php echo Plugin::languageField(); ?>
                <?php echo osc_csrf_token_form(); ?>
                <input type="hidden" name="lesson" value="<?php echo (int) $view['current']; ?>">
                <input type="hidden" name="rev" value="<?php echo osc_esc_html($quiz['rev']); ?>">
                <input type="hidden" name="used" value="<?php echo (int) $quiz['used']; ?>">
                <div class="lms-qsteps" aria-hidden="true" hidden></div>
        <?php } else { ?>
            <p class="lms-quiz-msg"><?php echo osc_esc_html(__('Admin preview. Answers are not marked.', 'lms')); ?></p>
            <div class="lms-quiz-form">
        <?php } ?>
        <?php foreach ($paper as $n => $question) {
            $input = $question['type'] === Quiz::MULTI ? 'checkbox' : 'radio';
            ?>
            <fieldset class="lms-question" data-lms-q="<?php echo (int) $question['id']; ?>" data-type="<?php echo osc_esc_html($question['type']); ?>"<?php echo $take ? '' : ' disabled'; ?>>
                <legend><span class="lms-q-no"><?php echo osc_esc_html(sprintf(__('Question %1$d of %2$d', 'lms'), $n + 1, $total)); ?></span><span class="lms-q-text"><?php echo osc_esc_html($question['text']); ?></span></legend>
                <p class="lms-hint"><?php echo osc_esc_html($hints[$question['type']]); ?></p>
                <div class="lms-choices">
                    <?php foreach ($question['options'] as $i => $option) { ?>
                        <div class="lms-choice"><input type="<?php echo $input; ?>" name="a[<?php echo (int) $question['id']; ?>][]" id="lms-o<?php echo (int) $option['id']; ?>" value="<?php echo (int) $option['id']; ?>"<?php echo $input === 'radio' && $take ? ' required' : ''; ?>>
                            <label for="lms-o<?php echo (int) $option['id']; ?>"><span class="lms-key"><?php echo chr(65 + $i); ?></span><span class="lms-choice-text"><?php echo osc_esc_html($option['text']); ?></span><span class="lms-tick" aria-hidden="true"></span></label></div>
                    <?php } ?>
                </div>
            </fieldset>
        <?php } ?>
        <?php if ($take) { ?>
                <div class="lms-quiz-foot">
                    <button type="button" class="lms-btn lms-btn-2" data-lms-q-back hidden><?php echo osc_esc_html(__('Back', 'lms')); ?></button>
                    <span class="lms-quiz-left" aria-live="polite"></span>
                    <button type="button" class="lms-btn" data-lms-q-next hidden><?php echo osc_esc_html(__('Next question', 'lms')); ?></button>
                    <button type="submit" class="lms-btn lms-quiz-submit"><?php echo osc_esc_html(__('Submit answers', 'lms')); ?></button>
                </div>
            </form>
        <?php } else { ?>
            </div>
        <?php } ?>
    <?php } ?>
</div>
