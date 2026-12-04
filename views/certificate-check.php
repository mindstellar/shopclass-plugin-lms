<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// What a certificate code says to anyone who has it. Data comes from Front\CertificatePage.

use mindstellar\lms\Certificates;
use mindstellar\lms\Front\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (!is_array($view) || ($view['page'] ?? '') !== 'check') {
    return;
}
if ($view['status'] === 'busy') { ?>
<div class="lms-check"><div class="lms-check-card"><p class="lms-check-note is-busy"><?php echo osc_esc_html(__('Too many checks from your connection. Try again in an hour.', 'lms')); ?></p></div></div>
    <?php
    return;
}
$valid = $view['status'] === Certificates::VALID;
$facts = array(
    __('Student', 'lms')   => $view['student'],
    __('Course', 'lms')    => $view['course'],
    __('School', 'lms')    => $view['school'],
    __('Completed', 'lms') => $view['completed'],
);
?>
<div class="lms-check">
    <div class="lms-check-card">
        <div class="lms-check-status <?php echo $valid ? 'is-valid' : 'is-revoked'; ?>"><span class="lms-check-ico" aria-hidden="true"></span><div>
            <h1><?php echo osc_esc_html($valid ? __('Valid certificate', 'lms') : __('No longer valid', 'lms')); ?></h1>
            <p><?php echo osc_esc_html(sprintf($valid ? __('Issued by %s and still in force.', 'lms') : __('%s has withdrawn this certificate.', 'lms'), $view['school'])); ?></p>
        </div></div>
        <dl>
            <?php foreach ($facts as $label => $value) { ?>
                <dt><?php echo osc_esc_html($label); ?></dt><dd><?php echo osc_esc_html($value); ?></dd>
            <?php } ?>
            <dt><?php echo osc_esc_html(__('Certificate', 'lms')); ?></dt><dd><code><?php echo osc_esc_html($view['code']); ?></code></dd>
        </dl>
        <p class="lms-check-note"><?php echo osc_esc_html($valid
            ? __('This page is the proof. Anyone with this link sees the same details.', 'lms')
            : __('The details above are what the certificate said. If you think this is a mistake, contact the academy.', 'lms')); ?></p>
    </div>
</div>
