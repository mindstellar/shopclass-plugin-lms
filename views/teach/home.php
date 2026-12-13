<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The Teaching home: live courses, students and the drafts that need the teacher. Data comes from Teacher\Home.

use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (($view['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (($view['page'] ?? '') !== 'home') {
    return;
}
?>
<div class="lms-t">
    <div class="lms-t-head">
        <h1><?php echo osc_esc_html(__('Teaching', 'lms')); ?></h1>
        <a class="lms-btn" href="<?php echo osc_esc_html($view['newUrl']); ?>"><svg class="lms-t-ico" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><?php echo osc_esc_html(__('New course', 'lms')); ?></a>
    </div>
    <?php if ($view['first']) { ?>
        <div class="lms-t-bar ok"><svg class="lms-t-ico" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><b><?php echo osc_esc_html(sprintf(__('You can teach on %s.', 'lms'), osc_page_title())); ?></b> <?php echo osc_esc_html(__('Make your first course: add the details, then the lessons and quizzes.', 'lms')); ?></p></div>
    <?php } ?>
    <dl class="lms-t-stats">
        <div class="lms-t-stat"><dt><?php echo osc_esc_html(__('Live courses', 'lms')); ?></dt><dd><?php echo (int) $view['live']; ?></dd></div>
        <div class="lms-t-stat"><dt><?php echo osc_esc_html(__('Students', 'lms')); ?></dt><dd><?php echo (int) $view['students']; ?></dd></div>
    </dl>
    <section class="lms-t-sec">
        <h2><?php echo osc_esc_html(__('Needs you', 'lms')); ?><?php echo $view['needs'] !== array() ? ' <small>' . count($view['needs']) . '</small>' : ''; ?></h2>
        <?php if ($view['needs'] === array()) { ?>
            <p class="lms-t-quiet"><?php echo osc_esc_html(__('Nothing needs you.', 'lms')); ?></p>
        <?php } else { ?>
            <ul class="lms-t-rows">
                <?php foreach ($view['needs'] as $row) { ?>
                    <li>
                        <b><?php echo osc_esc_html($row['title']); ?></b>
                        <p class="lms-t-sub"><?php echo osc_esc_html(__('Draft', 'lms')); ?><?php echo $row['edited'] !== '' ? ' · ' . osc_esc_html(sprintf(__('Edited %s', 'lms'), $row['edited'])) : ''; ?></p>
                        <div class="lms-t-act"><a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($row['editUrl']); ?>"><?php echo osc_esc_html(__('Edit', 'lms')); ?></a></div>
                    </li>
                <?php } ?>
            </ul>
            <p class="lms-t-quiet"><?php echo osc_esc_html(__('The site owner puts a draft live. Until then, only you can see it.', 'lms')); ?></p>
        <?php } ?>
    </section>
    <p><a class="lms-t-link" href="<?php echo osc_esc_html($view['listUrl']); ?>"><?php echo osc_esc_html(__('Courses I teach', 'lms')); ?></a></p>
</div>
