<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// A lesson that has not opened yet: its title and day, the next open lesson and what else waits. $view comes from views/lesson.php.

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$locked = $view['locked'];
?>
<section class="lms-locked" aria-labelledby="lms-lock-h">
    <span class="lms-lock-ico" aria-hidden="true"></span>
    <h1 id="lms-lock-h"><?php echo osc_esc_html($view['lesson']['title']); ?></h1>
    <p class="lms-when"><?php echo osc_esc_html(__('Opens on', 'lms')); ?> <span><?php echo osc_esc_html($locked['date']); ?></span></p>
    <p><?php
        echo osc_esc_html($locked['enrolled'] !== ''
            ? sprintf(__('Lessons in this course open a few at a time, counted from the day you enrolled (%s). Nothing to do: it will be here on that morning.', 'lms'), $locked['enrolled'])
            : __('Lessons in this course open a few at a time. Nothing to do: it will be here on that morning.', 'lms'));
    ?></p>
    <div class="lms-row-btns">
        <?php if ($locked['go'] !== '') { ?><a class="lms-btn lms-next-open" href="<?php echo osc_esc_html($locked['go']); ?>"><?php echo osc_esc_html(__('Go to the next open lesson', 'lms')); ?></a><?php } ?>
        <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($view['courseUrl']); ?>"><?php echo osc_esc_html(__('Course outline', 'lms')); ?></a>
    </div>
    <?php if ($locked['waiting'] !== array()) { ?>
        <div class="lms-drip-list">
            <ul>
                <?php foreach ($locked['waiting'] as $w) { ?>
                    <li><span class="lms-ico lms-ico-lock" aria-hidden="true"></span><?php echo osc_esc_html(sprintf(__('Section %1$d · %2$s', 'lms'), $w['section'], sprintf(_n('%d lesson', '%d lessons', $w['count'], 'lms'), $w['count']))); ?><span><?php echo osc_esc_html($w['date']); ?></span></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>
</section>
