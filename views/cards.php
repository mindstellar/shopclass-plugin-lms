<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Course cards for the Continue strip and My courses. $cards and $strip come from Front\ContinueLearning::html().

use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\ProgressBar;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
?>
<div class="<?php echo $strip ? 'lms-continue' : 'lms-cards'; ?>">
    <?php foreach ($cards as $card) {
        $state = $card['state'];
        ?>
        <article class="lms-card is-<?php echo osc_esc_html($state); ?>">
            <?php if ($card['image'] !== '') { ?>
                <a class="lms-card-img" href="<?php echo osc_esc_html($card['url']); ?>" tabindex="-1" aria-hidden="true"><img src="<?php echo osc_esc_html($card['image']); ?>" alt="" loading="lazy" width="168" height="105"></a>
            <?php } ?>
            <div class="lms-card-body">
                <h3><a href="<?php echo osc_esc_html($card['url']); ?>"><?php echo osc_esc_html($card['title']); ?></a></h3>
                <?php if ($card['teacher'] !== '') { ?>
                    <p class="lms-meta lms-by"><?php
                        echo ($card['teacherUrl'] ?? '') !== ''
                            ? '<a href="' . osc_esc_html($card['teacherUrl']) . '">' . osc_esc_html($card['teacher']) . '</a>'
                            : osc_esc_html($card['teacher']);
                    ?></p>
                <?php } ?>
                <?php if ($state === ContinueLearning::DONE) { ?>
                    <span class="lms-done-badge"><i aria-hidden="true"></i><?php echo osc_esc_html(sprintf(__('Completed on %s', 'lms'), $card['completed'])); ?></span>
                <?php } elseif ($state === ContinueLearning::ENDED) { ?>
                    <span class="lms-ended-badge"><i aria-hidden="true"></i><?php echo osc_esc_html(__('Access ended', 'lms')); ?></span>
                    <p class="lms-meta"><?php echo osc_esc_html(__('Your access to this course has ended. Your progress is kept.', 'lms')); ?></p>
                <?php } else { ?>
                    <?php if ($strip && $card['next'] !== '') { ?>
                        <span class="lms-next"><?php echo osc_esc_html(sprintf(/* translators: %s: a lesson title */ __('Next: %s', 'lms'), $card['next'])); ?></span>
                    <?php } ?>
                    <?php echo ProgressBar::bar($card['percent']); ?>
                    <span class="lms-progress-label"><?php
                        $label = ProgressBar::label($card['done'], $card['total'], 'b');
                        /* translators: 1: "8 of 24 done", 2: the same as a percentage */
                        echo $strip ? $label : sprintf(osc_esc_html(__('%1$s · %2$d%%', 'lms')), $label, $card['percent']);
                    ?></span>
                    <?php if (!$strip) { ?>
                        <span class="lms-meta"><?php echo osc_esc_html($card['note']); ?></span>
                    <?php } ?>
                <?php } ?>
            </div>
            <div class="lms-card-acts"><?php if ($card['certificateUrl'] !== '') { ?><a class="lms-btn lms-btn-2 lms-cert-link" href="<?php echo osc_esc_html($card['certificateUrl']); ?>"><span class="lms-ico lms-ico-award" aria-hidden="true"></span><?php echo osc_esc_html(__('Certificate', 'lms')); ?></a>
                <?php } ?><?php if ($card['action'] !== '') { ?><a class="lms-btn<?php echo $state === ContinueLearning::PROGRESS ? '' : ' lms-btn-2'; ?>" href="<?php echo osc_esc_html($card['actionUrl']); ?>"><?php echo osc_esc_html($card['action']); ?></a><?php } ?></div>
        </article>
    <?php } ?>
</div>
