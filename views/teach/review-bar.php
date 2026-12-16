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

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if ($review['waiting']) { ?>
    <div class="lms-t-bar warn">
        <svg class="lms-t-ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        <p>
            <b><?php echo osc_esc_html($review['since'] === '' ? __('Waiting for review', 'lms') : sprintf(__('Waiting for review since %s.', 'lms'), $review['since'])); ?></b>
            <?php echo osc_esc_html($review['published'] ? __('Students still see the approved version.', 'lms') : __('You can edit again after the review.', 'lms')); ?>
        </p>
        <form class="nocsrf" method="post" action="<?php echo osc_esc_html($review['url']); ?>">
            <?php echo Plugin::languageField(); ?>
            <?php echo osc_csrf_token_form(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $review['id']; ?>">
            <button type="submit" class="lms-btn lms-btn-2" name="do" value="withdraw"><?php echo osc_esc_html(__('Take it back to edit', 'lms')); ?></button>
        </form>
    </div>
<?php } elseif ($review['state'] === Course::REFUSED) { ?>
    <div class="lms-t-bar bad">
        <svg class="lms-t-ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 2v2"/></svg>
        <p><b><?php echo osc_esc_html(__('Note from the site', 'lms')); ?></b> <span class="lms-t-note"><?php echo osc_esc_html($review['note']); ?></span></p>
    </div>
<?php } elseif ($review['published']) { ?>
    <div class="lms-t-bar <?php echo $review['immediate'] ? 'plain' : 'info'; ?>">
        <svg class="lms-t-ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12q10-16 20 0-10 16-20 0Z"/><circle cx="12" cy="12" r="3"/></svg>
        <p><?php echo osc_esc_html($review['immediate'] ? __('Students see changes as soon as you save.', 'lms') : __('Students see the approved version until your changes are approved.', 'lms')); ?></p>
    </div>
<?php } ?>
