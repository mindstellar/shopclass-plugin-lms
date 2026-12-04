<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Previous and next links under a lesson. $view comes from views/lesson.php.

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

if ($view['prev'] === null && $view['next'] === null) {
    return;
}
?>
<nav class="lms-nav" aria-label="<?php echo osc_esc_html(__('Lessons', 'lms')); ?>">
    <?php if ($view['prev'] !== null) { ?>
        <a href="<?php echo osc_esc_html($view['prev']['url']); ?>"><small><?php echo osc_esc_html(__('Previous', 'lms')); ?></small><b><span class="lms-arw lms-arw-prev" aria-hidden="true">&larr;</span> <?php echo osc_esc_html($view['prev']['title']); ?></b></a>
    <?php } ?>
    <?php if ($view['next'] !== null) { ?>
        <a class="lms-next" href="<?php echo osc_esc_html($view['next']['url']); ?>"><small><?php echo osc_esc_html(__('Next', 'lms')); ?></small><b><?php echo osc_esc_html($view['next']['title']); ?> <span class="lms-arw lms-arw-next" aria-hidden="true">&rarr;</span></b></a>
    <?php } ?>
</nav>
