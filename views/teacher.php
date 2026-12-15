<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The public page of a teacher. Data comes from Front\TeacherPage; the init hook has answered 404 for anyone without a page.

use mindstellar\lms\Front\TeacherPage;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = TeacherPage::$view;
if (($view['page'] ?? '') !== 'teacher') {
    return;
}
?>
<div class="lms-tp">
    <header class="lms-tp-head">
        <?php if ($view['photo'] !== '') { ?>
            <img class="lms-tp-photo" src="<?php echo osc_esc_html($view['photo']); ?>" alt="" width="140" height="140">
        <?php } else { ?>
            <span class="lms-tp-initials" aria-hidden="true"><?php echo osc_esc_html($view['initials']); ?></span>
        <?php } ?>
        <div class="lms-tp-who">
            <h1><?php echo osc_esc_html($view['name']); ?></h1>
            <?php if ($view['headline'] !== '') { ?><p class="lms-tp-headline"><?php echo osc_esc_html($view['headline']); ?></p><?php } ?>
            <dl class="lms-tp-counts">
                <?php foreach ($view['counts'] as $count) { ?>
                    <div><dt><?php echo osc_esc_html($count['label']); ?></dt><dd><?php echo osc_esc_html($count['value']); ?></dd></div>
                <?php } ?>
            </dl>
        </div>
    </header>
    <?php if ($view['about'] !== '') { ?>
        <section class="lms-tp-about">
            <h2><?php echo osc_esc_html(__('About', 'lms')); ?></h2>
            <?php foreach (preg_split('/\n{2,}/', $view['about']) ?: array() as $lmsPara) { ?>
                <p><?php echo nl2br(osc_esc_html($lmsPara), false); ?></p>
            <?php } ?>
        </section>
    <?php } ?>
    <section class="lms-tp-courses">
        <h2><?php echo osc_esc_html(sprintf(__('Courses by %s', 'lms'), $view['name'])); ?></h2>
        <?php if ($view['courses'] === array()) { ?>
            <p class="lms-tp-quiet"><?php echo osc_esc_html(sprintf(__('%s has no live course yet.', 'lms'), $view['name'])); ?></p>
        <?php } else { ?>
            <div class="lms-tp-grid">
                <?php foreach ($view['courses'] as $lmsCourse) { ?>
                    <a class="lms-tp-card" href="<?php echo osc_esc_html($lmsCourse['url']); ?>">
                        <span class="lms-tp-media"><?php if ($lmsCourse['image'] !== '') { ?><img src="<?php echo osc_esc_html($lmsCourse['image']); ?>" alt="" width="800" height="450" loading="lazy"><?php } ?></span>
                        <h3><?php echo osc_esc_html($lmsCourse['title']); ?></h3>
                        <?php if ($lmsCourse['rating'] !== '') { ?><span class="lms-tp-rating"><b><?php echo osc_esc_html($lmsCourse['rating']); ?></b> <span class="lms-tp-votes">(<?php echo (int) $lmsCourse['votes']; ?>)</span></span><?php } ?>
                        <?php if ($lmsCourse['meta'] !== '') { ?><span class="lms-tp-meta"><?php echo osc_esc_html($lmsCourse['meta']); ?></span><?php } ?>
                        <?php if ($lmsCourse['price'] !== '') { ?><span class="lms-tp-price"><?php echo osc_esc_html($lmsCourse['price']); ?></span><?php } ?>
                    </a>
                <?php } ?>
            </div>
        <?php } ?>
    </section>
</div>
