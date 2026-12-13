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
<form method="post" action="<?php echo osc_esc_html($reviewUrl); ?>">
    <input type="hidden" name="course" value="<?php echo $course->itemId; ?>">
    <input type="hidden" name="submitted_at" value="<?php echo osc_esc_html($course->submittedAt); ?>">
    <button class="btn btn-sm btn-submit" name="lms_do" value="approve"><?php _e('Approve', 'lms'); ?></button>
</form>
