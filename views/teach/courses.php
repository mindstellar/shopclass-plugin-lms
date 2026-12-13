<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Courses I teach: one card for each course of the signed-in teacher. Data comes from Teacher\Pages.

use mindstellar\lms\Course;
use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (($view['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (($view['page'] ?? '') !== 'courses') {
    return;
}
?>
<div class="lms-t">
    <div class="lms-t-head">
        <h1><?php echo osc_esc_html(__('Courses I teach', 'lms')); ?></h1>
        <a class="lms-btn" href="<?php echo osc_esc_html($view['newUrl']); ?>"><svg class="lms-t-ico" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><?php echo osc_esc_html(__('New course', 'lms')); ?></a>
    </div>
    <?php if ($view['rows'] === array()) { ?>
        <p class="lms-t-quiet"><?php echo osc_esc_html(__('You have no courses yet.', 'lms')); ?> <a href="<?php echo osc_esc_html($view['newUrl']); ?>"><?php echo osc_esc_html(__('Make your first course', 'lms')); ?></a></p>
    <?php } else { ?>
        <div class="lms-t-courses">
            <?php foreach ($view['rows'] as $row) { ?>
                <article class="lms-t-course">
                    <?php if ($row['image'] !== '') { ?>
                        <img src="<?php echo osc_esc_html($row['image']); ?>" alt="" loading="lazy">
                    <?php } else { ?>
                        <span class="lms-t-none" aria-hidden="true"></span>
                    <?php } ?>
                    <div>
                        <?php $review = $row;
                        require __DIR__ . '/status.php'; ?>
                        <?php $lmsLink = $row['editUrl'] !== '' ? $row['editUrl'] : $row['viewUrl']; ?>
                        <h3><?php echo $lmsLink !== '' ? '<a href="' . osc_esc_html($lmsLink) . '">' . osc_esc_html($row['title']) . '</a>' : osc_esc_html($row['title']); ?></h3>
                        <p class="lms-t-facts">
                            <span><?php echo osc_esc_html(sprintf(_n('%d student', '%d students', (int) $row['students'], 'lms'), (int) $row['students'])); ?></span>
                            <span><b><?php echo osc_esc_html($row['price']); ?></b></span>
                            <?php if ($row['edited'] !== '') { ?><span><?php echo osc_esc_html(sprintf(__('Edited %s', 'lms'), $row['edited'])); ?></span><?php } ?>
                        </p>
                        <?php if ($row['note'] !== '') { ?>
                            <p class="lms-t-sub lms-t-note"><?php echo osc_esc_html(sprintf(__('Note from the site: %s', 'lms'), $row['note'])); ?></p>
                        <?php } elseif ($row['state'] === Course::CHANGES) { ?>
                            <p class="lms-t-sub"><?php echo osc_esc_html(__('Students see the approved version. Send your changes when they are ready.', 'lms')); ?></p>
                        <?php } elseif ($row['waiting']) { ?>
                            <p class="lms-t-sub"><?php echo osc_esc_html($row['published'] ? __('Students still see the approved version.', 'lms') : __('You can edit again after the review.', 'lms')); ?></p>
                        <?php } ?>
                    </div>
                    <div class="lms-t-acts">
                        <?php if ($row['editUrl'] !== '') { ?><a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($row['editUrl']); ?>"><?php echo osc_esc_html($row['waiting'] ? __('Details', 'lms') : __('Edit', 'lms')); ?></a><?php } ?>
                        <?php if ($row['viewUrl'] !== '') { ?><a class="lms-t-link" href="<?php echo osc_esc_html($row['viewUrl']); ?>"><?php echo osc_esc_html(__('View', 'lms')); ?></a><?php } ?>
                    </div>
                </article>
            <?php } ?>
        </div>
        <?php if ($view['last'] > 1) { ?>
            <nav class="lms-t-pager" aria-label="<?php echo osc_esc_html(__('Pages', 'lms')); ?>">
                <?php if ($view['prev'] !== '') { ?><a href="<?php echo osc_esc_html($view['prev']); ?>"><?php echo osc_esc_html(__('Previous', 'lms')); ?></a><?php } ?>
                <span><?php echo osc_esc_html(sprintf(__('Page %1$d of %2$d', 'lms'), $view['number'], $view['last'])); ?></span>
                <?php if ($view['next'] !== '') { ?><a href="<?php echo osc_esc_html($view['next']); ?>"><?php echo osc_esc_html(__('Next', 'lms')); ?></a><?php } ?>
            </nav>
        <?php } ?>
    <?php } ?>
</div>
