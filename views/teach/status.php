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

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
?>
<div class="lms-t-chips">
    <?php if ($review['published'] && $review['state'] !== Course::LIVE) { ?>
        <span class="lms-t-status lms-t-live"><?php echo osc_esc_html(__('Live', 'lms')); ?></span>
    <?php } ?>
    <span class="lms-t-status lms-t-<?php echo osc_esc_html($review['state']); ?>"><?php echo osc_esc_html($review['label']); ?></span>
</div>
