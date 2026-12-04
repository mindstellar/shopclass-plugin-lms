<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// A marked quiz: passed, not passed or no attempts left. $view comes from views/lesson.php.

use mindstellar\lms\Front\ProgressBar;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$result  = $view['quiz']['result'];
$verdict = $result['verdict'];
$numbers = array($result['right'], $result['total'], $result['score'], $result['pass']);
[$chip, $title, $text] = match ($verdict) {
    'pass' => array(
        __('Passed', 'lms'),
        __('Well done, that quiz counts as done.', 'lms'),
        vsprintf(__('You got %1$d of %2$d right (%3$d%%). The pass mark is %4$d%%.', 'lms'), $numbers),
    ),
    'fail' => array(
        __('Not passed', 'lms'),
        __('Not this time. You can try again.', 'lms'),
        vsprintf(__('You got %1$d of %2$d right (%3$d%%). The pass mark is %4$d%%.', 'lms'), $numbers),
    ),
    default => array(
        __('No attempts left', 'lms'),
        sprintf(_n('You have used your only attempt.', 'You have used all %d attempts.', $result['used'], 'lms'), $result['used']),
        vsprintf(__('Your best score is %1$d of %2$d (%3$d%%), and the pass mark is %4$d%%. To finish the course you need a pass, so ask the academy for another try.', 'lms'), $numbers),
    ),
};
$score = $verdict === 'none'
    ? sprintf(__('Best %1$d of %2$d · %3$d%%', 'lms'), $result['right'], $result['total'], $result['score'])
    : sprintf(__('%1$d of %2$d · %3$d%%', 'lms'), $result['right'], $result['total'], $result['score']);
if ($result['allowed'] < 1) {
    $tries = sprintf(__('%d used', 'lms'), $result['used']);
} elseif ($verdict === 'fail') {
    $tries = sprintf(__('%1$d of %2$d used · %3$d left', 'lms'), $result['used'], $result['allowed'], (int) $result['left']);
} else {
    $tries = sprintf(__('%1$d of %2$d used', 'lms'), $result['used'], $result['allowed']);
}
$progress = $view['progress'];
?>
<div class="lms-result is-<?php echo osc_esc_html($verdict); ?>">
    <div class="lms-result-card">
        <div class="lms-result-top">
            <span class="lms-verdict"><span class="lms-verdict-ico" aria-hidden="true"></span><?php echo osc_esc_html($chip); ?></span>
            <h1><?php echo osc_esc_html($title); ?></h1>
            <p><?php echo osc_esc_html($text); ?></p>
            <div class="lms-scorebar" aria-hidden="true">
                <div class="lms-score-track"><div class="lms-score-fill" style="width:<?php echo (int) $result['score']; ?>%"></div></div>
                <div class="lms-passline" style="inset-inline-start:<?php echo (int) $result['pass']; ?>%"><span><?php echo osc_esc_html(sprintf(__('Pass %d%%', 'lms'), $result['pass'])); ?></span></div>
                <div class="lms-score-ends"><span>0%</span><span>100%</span></div>
            </div>
        </div>
        <dl class="lms-result-facts">
            <div><dt><?php echo osc_esc_html(__('Score', 'lms')); ?></dt><dd><?php echo osc_esc_html($score); ?></dd></div>
            <div><dt><?php echo osc_esc_html(__('Attempts', 'lms')); ?></dt><dd><?php echo osc_esc_html($tries); ?></dd></div>
            <?php if ($progress !== null) { ?>
                <div><dt><?php echo osc_esc_html(__('Course', 'lms')); ?></dt><dd><?php echo ProgressBar::label($progress['done'], $progress['total']); ?></dd></div>
            <?php } ?>
        </dl>
    </div>
    <?php if ($verdict === 'pass' && $view['finished']) { ?>
        <p class="lms-completed" role="status"><?php echo osc_esc_html(__('You have completed this course.', 'lms')); ?> <?php if ($view['certificateUrl'] !== '') { ?><a href="<?php echo osc_esc_html($view['certificateUrl']); ?>"><?php echo osc_esc_html(__('See your certificate', 'lms')); ?></a><?php } else { ?><a href="<?php echo osc_esc_html($view['mineUrl']); ?>"><?php echo osc_esc_html(__('My courses', 'lms')); ?></a><?php } ?></p>
    <?php } ?>
    <div class="lms-result-acts">
        <?php if ($verdict === 'pass' && $result['nextUrl'] !== '') { ?>
            <a class="lms-btn" href="<?php echo osc_esc_html($result['nextUrl']); ?>"><?php echo osc_esc_html(__('Next lesson', 'lms')); ?> <span class="lms-arw lms-arw-next" aria-hidden="true">&rarr;</span></a>
        <?php } elseif ($verdict === 'pass') { ?>
            <a class="lms-btn" href="<?php echo osc_esc_html($result['courseUrl']); ?>"><?php echo osc_esc_html(__('Course outline', 'lms')); ?></a>
        <?php } else { ?>
            <?php if ($verdict === 'fail') { ?>
                <a class="lms-btn" href="<?php echo osc_esc_html($result['retryUrl']); ?>"><?php echo osc_esc_html(__('Try again', 'lms')); ?></a>
            <?php } else { ?>
                <a class="lms-btn" href="<?php echo osc_esc_html($result['contactUrl']); ?>"><?php echo osc_esc_html(__('Contact the academy', 'lms')); ?></a>
            <?php } ?>
            <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($result['courseUrl']); ?>"><?php echo osc_esc_html(__('Back to the lessons', 'lms')); ?></a>
        <?php } ?>
    </div>
    <?php if ($result['answers'] !== array()) { ?>
        <section class="lms-answers" aria-labelledby="lms-answers-h">
            <h2 id="lms-answers-h"><?php echo osc_esc_html(__('Your answers', 'lms')); ?></h2>
            <p><?php echo osc_esc_html(__('Right answers are not shown, so the quiz still means something next time.', 'lms')); ?></p>
            <ol>
                <?php foreach ($result['answers'] as $answer) { ?>
                    <li class="<?php echo $answer['right'] ? 'is-right' : 'is-wrong'; ?>"><span class="lms-st <?php echo $answer['right'] ? 'is-done' : 'is-wrong'; ?>" aria-hidden="true"></span><span><?php echo osc_esc_html($answer['text']); ?></span><small><?php echo osc_esc_html($answer['right'] ? __('Right', 'lms') : __('Not right', 'lms')); ?></small></li>
                <?php } ?>
            </ol>
        </section>
    <?php } ?>
</div>
