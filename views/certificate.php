<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The printable certificate of a completed course. Data comes from Front\CertificatePage.

use mindstellar\lms\Front\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (!is_array($view) || ($view['page'] ?? '') !== 'certificate') {
    return;
}
$bits = array();
if ($view['counts'] !== null) {
    $bits[] = sprintf(_n('%d lesson', '%d lessons', $view['counts']['lessons'], 'lms'), $view['counts']['lessons']);
    if ($view['counts']['quizzes'] > 0) {
        $bits[] = sprintf(_n('%d quiz', '%d quizzes', $view['counts']['quizzes'], 'lms'), $view['counts']['quizzes']);
    }
}
$bits[] = sprintf(__('completed on %s', 'lms'), $view['completed']);
// A long name or title is set smaller, so the sheet stays one page.
$long = static fn (string $text, int $most): string => mb_strlen($text) > $most ? ' is-long' : '';
// The ring holds about 36 letters at their own width; a longer name is drawn narrower.
$ring = sprintf(__('%s · Certified complete ·', 'lms'), $view['school']);
$fit  = mb_strlen($ring) > 36 ? 'spacingAndGlyphs' : 'spacing';
// The check address may break only after "?" and "&".
$at = implode('<wbr>', array_map(
    static fn (string $part): string => '<span class="lms-cert-part">' . osc_esc_html($part) . '</span>',
    preg_split('~(?<=[?&])(?=.)~', $view['checkAt']) ?: array($view['checkAt'])
));
?>
<div class="lms-cert">
    <div class="lms-cert-tools">
        <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($view['mineUrl']); ?>"><span class="lms-arw lms-arw-prev" aria-hidden="true">&larr;</span> <?php echo osc_esc_html(__('My courses', 'lms')); ?></a>
        <?php if ($view['sample']) { ?>
            <p class="lms-cert-sample"><?php echo osc_esc_html(__('Sample. A student sees their own name, date and code.', 'lms')); ?></p>
        <?php } ?>
        <div class="lms-cert-acts">
            <?php if ($view['checkUrl'] !== '') { ?>
                <button type="button" class="lms-btn lms-btn-2" data-lms-copy="<?php echo osc_esc_html($view['checkUrl']); ?>" data-copied="<?php echo osc_esc_html(__('Link copied', 'lms')); ?>" hidden><?php echo osc_esc_html(__('Copy check link', 'lms')); ?></button>
            <?php } ?>
            <button type="button" class="lms-btn" data-lms-print hidden><?php echo osc_esc_html(__('Print or save as PDF', 'lms')); ?></button>
        </div>
    </div>
    <article class="lms-cert-sheet" aria-label="<?php echo osc_esc_html(__('Certificate of completion', 'lms')); ?>"><div class="lms-cert-inner">
        <div class="lms-cert-crest"><?php if ($view['logo'] !== '') { ?><img src="<?php echo osc_esc_html($view['logo']); ?>" alt=""><?php } ?><?php echo osc_esc_html($view['school']); ?></div>
        <div class="lms-cert-mid">
            <h1 class="lms-cert-kick"><?php echo osc_esc_html(__('Certificate of completion', 'lms')); ?></h1>
            <div class="lms-cert-name<?php echo $long($view['student'], 26); ?>"><?php echo osc_esc_html($view['student']); ?></div>
            <div class="lms-cert-rule"></div>
            <div class="lms-cert-for"><?php echo osc_esc_html($view['hasQuiz'] ? __('has completed every lesson and passed every quiz of', 'lms') : __('has completed every lesson of', 'lms')); ?></div>
            <div class="lms-cert-course<?php echo $long($view['course'], 48); ?>"><?php echo osc_esc_html($view['course']); ?></div>
            <div class="lms-cert-detail"><?php echo osc_esc_html(implode(' · ', $bits)); ?></div>
        </div>
        <div class="lms-cert-foot">
            <div class="lms-cert-sig<?php echo $view['signedBy'] === '' ? ' is-empty' : ''; ?>"><?php if ($view['signedBy'] !== '') { ?><span class="lms-cert-hand" aria-hidden="true"><?php echo osc_esc_html($view['signedBy']); ?></span><b><?php echo osc_esc_html($view['signedBy']); ?></b><?php echo osc_esc_html($view['signerRole']); ?><?php } ?></div>
            <svg class="lms-cert-seal" viewBox="0 0 120 120" aria-hidden="true">
                <defs><path id="lms-cert-ring" d="M60 60m-40 0a40 40 0 1 1 80 0a40 40 0 1 1 -80 0"/></defs>
                <circle class="lms-cert-seal-disc" cx="60" cy="60" r="56"/>
                <circle class="lms-cert-seal-line" cx="60" cy="60" r="50"/>
                <circle class="lms-cert-seal-line" cx="60" cy="60" r="34"/>
                <text class="lms-cert-seal-text"><textPath href="#lms-cert-ring" textLength="244" lengthAdjust="<?php echo $fit; ?>"><?php echo osc_esc_html($ring); ?></textPath></text>
                <path class="lms-cert-seal-tick" d="M46 61l10 10 19-21"/>
            </svg>
            <div class="lms-cert-check"><?php echo osc_esc_html(__('Check this certificate at', 'lms')); ?><br><?php echo $at; ?><b><?php echo osc_esc_html($view['code']); ?></b></div>
        </div>
    </div></article>
    <p class="lms-cert-help"><?php echo osc_esc_html(__('Prints on one A4 page, landscape. In the print window choose "Save as PDF" to keep a copy.', 'lms')); ?></p>
</div>
