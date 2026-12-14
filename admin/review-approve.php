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

if (!defined('ABS_PATH') || !isset($reviewUrl, $course)) {
    exit('Direct access is not allowed.');
}
?>
<form class="lms-review-approve" method="post" action="<?php echo osc_esc_html($reviewUrl); ?>">
    <input type="hidden" name="course" value="<?php echo $course->itemId; ?>">
    <input type="hidden" name="submitted_at" value="<?php echo osc_esc_html($course->submittedAt); ?>">
    <label class="lms-approval-price">
        <?php echo osc_esc_html(sprintf(__('Price (%s)', 'lms'), $review->details['currency'])); ?>
        <input type="text" class="form-control form-control-sm" inputmode="decimal" name="approval_price" size="9"
               placeholder="<?php echo osc_esc_html($review->details['price']); ?>">
    </label>
    <button class="btn btn-sm btn-submit" name="lms_do" value="approve"><?php _e('Approve', 'lms'); ?></button>
</form>
