<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Earnings: what the teacher is owed, the month's sales by course, and the payouts. Data comes from Teacher\EarningsPage.

use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (($view['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (($view['page'] ?? '') !== 'earnings') {
    return;
}
$say   = static fn (string $text): string => osc_esc_html($text);
$join  = static fn (array $amounts): string => implode(' · ', array_map(static fn (array $a): string => $a['formatted'], $amounts));
$count = static fn (int $sales, int $refunds): string => implode(' · ', array_filter(array(
    $sales > 0 || $refunds === 0 ? (string) $sales : '',
    $refunds > 0 ? sprintf(_n('%d refund', '%d refunds', $refunds, 'lms'), $refunds) : '',
)));
?>
<div class="lms-t lms-t-earn">
    <div class="lms-t-head">
        <h1><?php echo $say(__('Earnings', 'lms')); ?></h1>
        <form class="lms-t-toolbar" method="get" action="<?php echo osc_esc_html($view['action']); ?>">
            <?php echo Plugin::languageField(); ?>
            <label class="lms-t-hide" for="lms-earn-month"><?php echo $say(__('Month', 'lms')); ?></label>
            <select id="lms-earn-month" name="month">
                <?php foreach ($view['months'] as $m) { ?>
                    <option value="<?php echo osc_esc_html($m['value']); ?>"<?php echo $m['selected'] ? ' selected' : ''; ?>><?php echo $say($m['label']); ?></option>
                <?php } ?>
            </select>
            <button class="lms-btn lms-btn-2" type="submit"><?php echo $say(__('Show', 'lms')); ?></button>
        </form>
    </div>
    <dl class="lms-t-stats">
        <?php foreach ($view['balances'] as $b) { ?>
            <div class="lms-t-stat<?php echo $b['negative'] ? ' neg' : ''; ?>">
                <dt><?php echo $say($view['currencies'] > 1 ? sprintf(__('Balance in %s', 'lms'), $b['currency']) : __('Balance', 'lms')); ?></dt>
                <dd><?php echo $say($b['amount']); ?><small><?php echo $say($b['negative'] ? __('This will come off your next payout', 'lms') : ($b['zero'] ? __('Nothing is owed to you', 'lms') : __('Owed to you', 'lms'))); ?></small></dd>
            </div>
        <?php } ?>
    </dl>
    <p class="lms-t-rate-line"><b><?php echo $say(sprintf(__('Your share: %d %%', 'lms'), $view['rate']['percent'])); ?></b> <span class="lms-t-dim"><?php echo $say($view['rate']['custom'] ? __('Your own rate.', 'lms') : __('The site rate for teachers.', 'lms')); ?> <?php echo $say(__('The site pays you by hand.', 'lms')); ?></span></p>
    <section class="lms-t-sec">
        <h2><?php echo $say(__('By course', 'lms')); ?></h2>
        <?php if ($view['courses'] === array()) { ?>
            <p class="lms-t-quiet"><?php echo $say(__('No sales this month.', 'lms')); ?></p>
        <?php } else { ?>
            <table class="lms-t-table">
                <thead><tr>
                    <th><?php echo $say(__('Course', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Sales', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Paid by students', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Your share', 'lms')); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($view['courses'] as $c) { ?>
                    <tr>
                        <td class="lead"><b><?php echo $say($c['title']); ?></b></td>
                        <td class="num" data-label="<?php echo $say(__('Sales', 'lms')); ?>"><?php echo $say($count($c['sales'], $c['refunds'])); ?></td>
                        <td class="num" data-label="<?php echo $say(__('Paid by students', 'lms')); ?>"><?php echo $say($join($c['gross'])); ?></td>
                        <td class="num" data-label="<?php echo $say(__('Your share', 'lms')); ?>"><?php echo $say($join($c['share'])); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
                <tfoot><tr>
                    <td class="lead"><?php echo $say(__('Total', 'lms')); ?></td>
                    <td class="num" data-label="<?php echo $say(__('Sales', 'lms')); ?>"><?php echo (int) $view['totals']['sales']; ?></td>
                    <td class="num" data-label="<?php echo $say(__('Paid by students', 'lms')); ?>"><?php echo $say($join($view['totals']['gross'])); ?></td>
                    <td class="num" data-label="<?php echo $say(__('Your share', 'lms')); ?>"><?php echo $say($join($view['totals']['share'])); ?></td>
                </tr></tfoot>
            </table>
        <?php } ?>
    </section>
    <section class="lms-t-sec">
        <h2><?php echo $say(__('Sales', 'lms')); ?> <small><?php echo $say(__('buyers are not shown', 'lms')); ?></small></h2>
        <?php if ($view['sales'] === array()) { ?>
            <p class="lms-t-quiet"><?php echo $say(__('No sales this month.', 'lms')); ?></p>
        <?php } else { ?>
            <table class="lms-t-table">
                <thead><tr>
                    <th><?php echo $say(__('Date', 'lms')); ?></th>
                    <th><?php echo $say(__('Course', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Amount', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Your share', 'lms')); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($view['sales'] as $s) { ?>
                    <tr<?php echo $s['refund'] ? ' class="is-minus"' : ''; ?>>
                        <td class="lead"><?php echo $say($s['date']); ?></td>
                        <td data-label="<?php echo $say(__('Course', 'lms')); ?>"><?php echo $say($s['course']); ?><?php echo $s['refund'] ? ' <span class="lms-t-dim">' . $say(__('Refund', 'lms')) . '</span>' : ''; ?></td>
                        <td class="num" data-label="<?php echo $say(__('Amount', 'lms')); ?>"><?php echo $say($s['gross']); ?></td>
                        <td class="num" data-label="<?php echo $say(__('Your share', 'lms')); ?>"><?php echo $say($s['share']); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
            <?php if ($view['last'] > 1) { ?>
                <p class="lms-t-pages">
                    <?php if ($view['prev'] !== '') { ?><a href="<?php echo osc_esc_html($view['prev']); ?>"><?php echo $say(__('Previous', 'lms')); ?></a><?php } ?>
                    <span><?php echo $say(sprintf(__('Page %1$d of %2$d', 'lms'), $view['number'], $view['last'])); ?></span>
                    <?php if ($view['next'] !== '') { ?><a href="<?php echo osc_esc_html($view['next']); ?>"><?php echo $say(__('Next', 'lms')); ?></a><?php } ?>
                </p>
            <?php } ?>
            <p class="lms-t-dim lms-t-small"><?php echo $say(__('A price paid with a coupon shows the amount after the discount. Tax is not part of your share.', 'lms')); ?></p>
        <?php } ?>
    </section>
    <section class="lms-t-sec">
        <h2><?php echo $say(__('Payouts received', 'lms')); ?></h2>
        <?php if ($view['payouts'] === array()) { ?>
            <p class="lms-t-quiet"><?php echo $say(__('No payouts yet.', 'lms')); ?></p>
        <?php } else { ?>
            <table class="lms-t-table">
                <thead><tr>
                    <th><?php echo $say(__('Date', 'lms')); ?></th>
                    <th class="num"><?php echo $say(__('Amount', 'lms')); ?></th>
                    <th><?php echo $say(__('Reference', 'lms')); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($view['payouts'] as $p) { ?>
                    <tr>
                        <td class="lead"><?php echo $say($p['date']); ?></td>
                        <td class="num" data-label="<?php echo $say(__('Amount', 'lms')); ?>"><?php echo $say($p['amount']); ?></td>
                        <td data-label="<?php echo $say(__('Reference', 'lms')); ?>"><?php echo $say($p['reference']); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </section>
</div>
