<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The one line a user sees on every teacher page after the teacher role was taken away. Each teacher view includes it.

use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$lmsClosed = Pages::$view;
?>
<div class="lms-t">
    <div class="lms-t-head"><h1><?php echo osc_esc_html(__('Teaching', 'lms')); ?></h1></div>
    <p class="lms-t-quiet"><?php echo osc_esc_html(__('You no longer have the teacher role on this site, so this page is closed. Your courses stay live for their students.', 'lms')); ?>
        <?php echo sprintf(osc_esc_html(__('If you think this is a mistake, %s.', 'lms')), '<a href="' . osc_esc_html((string) ($lmsClosed['contact'] ?? '')) . '">' . osc_esc_html(__('contact us', 'lms')) . '</a>'); ?></p>
</div>
