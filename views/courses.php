<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// My courses: tabs by state and a card for every seat. Signed-out visitors are sent to sign in by Front\Pages.

use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\CourseBox;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

CourseBox::assets(true);
$lmsMine = ContinueLearning::mine(osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0, Params::getParamString('show'));
?>
<div class="lms-mine">
    <?php if ($lmsMine['tabs'][0]['count'] === 0) { ?>
        <p class="lms-empty"><?php echo osc_esc_html($lmsMine['empty']); ?> <a href="<?php echo osc_esc_html(osc_search_url()); ?>"><?php echo osc_esc_html(__('Browse the courses', 'lms')); ?></a></p>
    <?php } else { ?>
        <nav class="lms-tabs" aria-label="<?php echo osc_esc_html(__('Show courses', 'lms')); ?>">
            <?php foreach ($lmsMine['tabs'] as $lmsTab) { ?>
                <a href="<?php echo osc_esc_html($lmsTab['url']); ?>"<?php echo $lmsTab['current'] ? ' aria-current="page"' : ''; ?>><?php echo osc_esc_html($lmsTab['label']); ?><small><?php echo (int) $lmsTab['count']; ?></small></a>
            <?php } ?>
        </nav>
        <?php if ($lmsMine['cards'] === array()) { ?>
            <p class="lms-empty"><?php echo osc_esc_html($lmsMine['empty']); ?></p>
        <?php } else { echo ContinueLearning::html($lmsMine['cards']); } ?>
    <?php } ?>
</div>
