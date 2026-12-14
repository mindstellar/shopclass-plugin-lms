<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Students;
use mindstellar\lms\Admin\TeacherActions;
use mindstellar\lms\Admin\Teachers;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Report;
use mindstellar\lms\Plugin;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage teachers.', 'lms')));

    return;
}

Students::assets();

$report  = Report::real();
$find    = trim(Params::getParamString('q', false, true, false));
$view    = Teachers::view(Params::getParamString('month'), $find, Params::getParamInt('iPage', 1), $report);
$month   = $view['month'];
$here    = array('month' => $month === $report->months()[0] ? '' : $month, 'q' => $find, 'iPage' => $view['page'] > 1 ? $view['page'] : '');
$listUrl = osc_route_admin_url(Screens::TEACHERS);
$openRate = Params::getParamInt('rate');
$openPay  = Params::getParamInt('pay');
$detail   = Params::getParamInt('teacher');
$col      = static fn (string $name): string => 'data-col-name="' . osc_esc_html($name) . '"';
$keep     = static function (array $fields) { ?>
    <input type="hidden" name="page" value="plugins">
    <input type="hidden" name="action" value="renderplugin">
    <input type="hidden" name="route" value="<?php echo osc_esc_html(Screens::TEACHERS); ?>">
    <?php foreach ($fields as $name => $value) { ?>
        <input type="hidden" name="<?php echo osc_esc_html($name); ?>" value="<?php echo osc_esc_html((string) $value); ?>">
    <?php }
};
$post = static function (string $do, int $teacher, array $more = array()) use ($here): string {
    $fields = array(Screens::DO => $do, 'teacher' => $teacher) + $more + $here;
    $out    = '';
    foreach ($fields as $name => $value) {
        if ($value !== '') {
            $out .= '<input type="hidden" name="' . osc_esc_html((string) $name) . '" value="' . osc_esc_html((string) $value) . '">';
        }
    }

    return $out;
};
$sum = static function (array $byCurrency, bool $withCount = false): string {
    if ($byCurrency === array()) {
        return '';
    }
    $parts = array();
    foreach ($byCurrency as $code => $v) {
        $parts[] = $withCount
            ? Report::money($v['gross'], (string) $code) . ' · ' . sprintf(_n('%d sale', '%d sales', $v['count'], 'lms'), $v['count'])
            : Report::money((int) $v, (string) $code);
    }

    return implode(' + ', $parts);
};

$name = $detail > 0 ? Teachers::name($detail) : null;
if ($name !== null) {
    $earned   = $report->month($detail, $month, Params::getParamInt('rp', 1));
    $payouts  = (new EarningStore())->payouts($detail, Report::PAYOUTS_PER_PAGE);
    $owed     = $report->balances(array($detail))[$detail] ?? array();
    $closeUrl = Teachers::url($here);
    osc_admin_panel_open(sprintf(__('Earnings of %s', 'lms'), $name), array(
        'id'      => 'lms-teacher-rows',
        'hint'    => sprintf(__('%1$s. Owed: %2$s', 'lms'), Report::monthLabel($month), $owed === array() ? __('nothing', 'lms') : $sum($owed)),
        'actions' => array(array('label' => __('Close', 'lms'), 'url' => $closeUrl, 'variant' => 'dim')),
    ));
    if ($earned['rows'] === array()) { ?>
        <p class="lms-muted lms-quiet"><?php _e('No sales or refunds in this month.', 'lms'); ?></p>
    <?php } else { ?>
        <div class="table-contains-actions osc-table-stack">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?php _e('Date', 'lms'); ?></th>
                    <th scope="col"><?php _e('Course', 'lms'); ?></th>
                    <th scope="col"><?php _e('Type', 'lms'); ?></th>
                    <th scope="col" class="col-numeric"><?php _e('Paid by students', 'lms'); ?></th>
                    <th scope="col" class="col-numeric"><?php _e('Teacher share', 'lms'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($earned['rows'] as $r) { ?>
                    <tr>
                        <td <?php echo $col(__('Date', 'lms')); ?>><?php echo osc_esc_html(substr((string) $r['date'], 0, 10)); ?></td>
                        <td class="col-title" <?php echo $col(__('Course', 'lms')); ?>><?php echo osc_esc_html($r['title'] !== '' ? $r['title'] : sprintf(__('Product %d', 'lms'), (int) $r['item'])); ?></td>
                        <td <?php echo $col(__('Type', 'lms')); ?>><?php echo osc_esc_html($r['kind'] === 'refund' ? __('Refund', 'lms') : __('Sale', 'lms')); ?></td>
                        <td class="col-numeric" <?php echo $col(__('Paid by students', 'lms')); ?>><?php echo osc_esc_html(Report::money((int) $r['gross'], (string) $r['currency'])); ?></td>
                        <td class="col-numeric" <?php echo $col(__('Teacher share', 'lms')); ?>><?php echo osc_esc_html(Report::money((int) $r['net'], (string) $r['currency'])); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if ($earned['total'] > count($earned['rows'])) { ?>
            <p class="lms-muted small"><?php echo osc_esc_html(sprintf(_n('The newest %d row. Download the CSV for all of them.', 'The newest %d rows. Download the CSV for all of them.', count($earned['rows']), 'lms'), count($earned['rows']))); ?></p>
        <?php }
    }
    if ($payouts === array()) { ?>
        <p class="lms-muted lms-quiet"><?php _e('No payouts yet.', 'lms'); ?></p>
    <?php } else { ?>
        <h3 class="osc-section-title"><?php _e('Payouts', 'lms'); ?></h3>
        <div class="table-contains-actions osc-table-stack">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?php _e('Date', 'lms'); ?></th>
                    <th scope="col"><?php _e('Reference', 'lms'); ?></th>
                    <th scope="col" class="col-numeric"><?php _e('Amount', 'lms'); ?></th>
                    <th scope="col"><span class="visually-hidden"><?php _e('Actions', 'lms'); ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($payouts as $p) { ?>
                    <tr>
                        <td <?php echo $col(__('Date', 'lms')); ?>><?php echo osc_esc_html(substr((string) $p['date'], 0, 10)); ?></td>
                        <td <?php echo $col(__('Reference', 'lms')); ?>><?php echo (string) $p['note'] === '' ? '<span class="lms-muted">—</span>' : osc_esc_html((string) $p['note']); ?></td>
                        <td class="col-numeric" <?php echo $col(__('Amount', 'lms')); ?>><?php echo osc_esc_html(Report::money(-$p['net'], (string) $p['currency'])); ?></td>
                        <td class="osc-row-btns-cell">
                            <form method="post" action="<?php echo osc_esc_html($listUrl); ?>">
                                <?php echo $post('remove-payout', $detail, array('row' => (int) $p['id'])); ?>
                                <button type="submit" class="btn btn-sm btn-dim"><?php _e('Remove', 'lms'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="lms-muted small"><?php _e('Remove a payout only if you typed it wrong. The balance goes back up and the teacher is not told.', 'lms'); ?></p>
    <?php }
    osc_admin_panel_close();
}

if ($view['total'] === 0 && $find === '') { ?>
    <p class="lms-muted lms-quiet"><?php _e('No teachers yet. A user shows here once they hold the Teacher role.', 'lms'); ?>
        <a href="<?php echo osc_esc_html(osc_admin_base_url(true) . '?page=users&action=settings'); ?>"><?php _e('How people become teachers', 'lms'); ?></a></p>
    <?php return;
}

osc_admin_toolbar_open();
?>
<div class="lms-teachers-month">
    <form method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>">
        <?php $keep(array_filter(array('q' => $find), static fn ($v) => $v !== '')); ?>
        <label class="visually-hidden" for="lms-t-month"><?php _e('Month', 'lms'); ?></label>
        <select id="lms-t-month" name="month" class="form-select form-select-sm" data-lms-submit>
            <?php foreach ($view['months'] as $ym) { ?>
                <option value="<?php echo osc_esc_html($ym); ?>"<?php echo $ym === $month ? ' selected' : ''; ?>><?php echo osc_esc_html(Report::monthLabel($ym)); ?></option>
            <?php } ?>
        </select>
        <button type="submit" class="btn btn-sm btn-dim" data-lms-submit-btn><?php _e('Show', 'lms'); ?></button>
    </form>
</div>
<div class="osc-toolbar-group">
    <form class="osc-filter" method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>" role="search">
        <?php $keep(array_filter(array('month' => $here['month']), static fn ($v) => $v !== '')); ?>
        <label class="visually-hidden" for="lms-t-q"><?php _e('Find a teacher', 'lms'); ?></label>
        <input type="text" id="lms-t-q" name="q" class="form-control form-control-sm" value="<?php echo osc_esc_html($find); ?>" placeholder="<?php echo osc_esc_html(__('Find a teacher', 'lms')); ?>">
        <button type="submit" class="btn btn-sm btn-primary" title="<?php echo osc_esc_html(__('Find', 'lms')); ?>" aria-label="<?php echo osc_esc_html(__('Find', 'lms')); ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
    </form>
    <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html(Teachers::url(array('csv' => $month))); ?>"><i class="bi bi-download" aria-hidden="true"></i> <?php _e('Download CSV', 'lms'); ?></a>
</div>
<?php
osc_admin_toolbar_close();
?>
<div class="table-contains-actions osc-table-stack">
    <table class="table">
        <thead><tr>
            <th scope="col"><?php _e('Teacher', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Courses', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Students', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Sales this month', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Balance', 'lms'); ?></th>
            <th scope="col"><?php _e('Rate', 'lms'); ?></th>
        </tr></thead>
        <tbody>
        <?php if ($view['rows'] === array()) {
            osc_admin_table_empty(6, array('title' => __('No teacher matches', 'lms'), 'text' => __('Try another name or e-mail.', 'lms')));
        }
        foreach ($view['rows'] as $t) {
            $id      = $t['id'];
            $negative = array_filter($t['balance'], static fn (int $v): bool => $v < 0);
            $positive = array_filter($t['balance'], static fn (int $v): bool => $v > 0); ?>
            <tr class="status-active">
                <td class="col-title" <?php echo $col(__('Teacher', 'lms')); ?>>
                    <div class="lms-teacher-cell">
                        <div>
                            <strong><?php if ($t['gone']) {
                                echo osc_esc_html($t['name']);
                            } else { ?><a href="<?php echo osc_esc_html(Teachers::userUrl($id)); ?>"><?php echo osc_esc_html($t['name']); ?></a><?php } ?></strong>
                            <small class="text-muted"><?php echo osc_esc_html($t['email']); ?></small>
                            <div class="actions"><ul>
                                <li><a href="<?php echo osc_esc_html(Teachers::url($here + array('rate' => $id)) . '#lms-t-' . $id); ?>"><?php _e('Set rate', 'lms'); ?></a></li>
                                <li><a href="<?php echo osc_esc_html(Teachers::url($here + array('pay' => $id)) . '#lms-t-' . $id); ?>"><?php _e('Record a payout', 'lms'); ?></a></li>
                                <li><a href="<?php echo osc_esc_html(Teachers::url($here + array('teacher' => $id)) . '#lms-teacher-rows'); ?>"><?php _e('Earnings rows', 'lms'); ?></a></li>
                            </ul></div>
                        </div>
                    </div>
                </td>
                <td class="col-numeric" <?php echo $col(__('Courses', 'lms')); ?>><?php echo (int) $t['courses']; ?></td>
                <td class="col-numeric" <?php echo $col(__('Students', 'lms')); ?>><?php echo (int) $t['students']; ?></td>
                <td class="col-numeric" <?php echo $col(__('Sales this month', 'lms')); ?>><?php echo $t['month'] === array() ? '<span class="lms-muted">—</span>' : osc_esc_html($sum($t['month'], true)); ?></td>
                <td class="col-numeric" <?php echo $col(__('Balance', 'lms')); ?>><?php
                if ($t['balance'] === array()) {
                    echo '<span class="lms-muted">—</span>';
                } else {
                    echo $negative !== array() ? '<span class="lms-neg">' . osc_esc_html($sum($t['balance'])) . '</span>' : osc_esc_html($sum($t['balance']));
                    if ($negative !== array()) {
                        echo '<div class="lms-muted small">' . osc_esc_html(__('Comes off the next payout', 'lms')) . '</div>';
                    }
                } ?></td>
                <td class="lms-rate" <?php echo $col(__('Rate', 'lms')); ?>><?php echo (int) $t['rate']; ?> %<small><?php echo osc_esc_html($t['custom'] ? __('custom', 'lms') : __('site', 'lms')); ?></small></td>
            </tr>
            <?php if ($openRate === $id) { ?>
                <tr class="lms-form-row" id="lms-t-<?php echo (int) $id; ?>"><td colspan="6">
                    <form class="lms-inline-form" method="post" action="<?php echo osc_esc_html($listUrl); ?>">
                        <?php echo $post('set-rate', $id); ?>
                        <b><?php echo osc_esc_html(sprintf(__('Rate for %s', 'lms'), $t['name'])); ?></b>
                        <div class="grid">
                            <label><?php _e('Teacher’s share', 'lms'); ?>
                                <span class="input-pct"><input type="number" name="rate_value" class="form-control form-control-sm" min="0" max="100" step="1" placeholder="<?php echo (int) $view['site']; ?>" value="<?php echo $t['custom'] ? (int) $t['rate'] : ''; ?>"> %</span>
                            </label>
                        </div>
                        <p class="help-box"><?php echo osc_esc_html(sprintf(__('Empty uses the site rate, %d %%. A new rate counts for sales from now on; old sales keep the rate they had.', 'lms'), (int) $view['site'])); ?></p>
                        <div class="acts">
                            <button type="submit" class="btn btn-sm btn-submit"><?php _e('Save rate', 'lms'); ?></button>
                            <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html(Teachers::url($here)); ?>"><?php _e('Cancel', 'lms'); ?></a>
                        </div>
                    </form>
                </td></tr>
            <?php } elseif ($openPay === $id) { ?>
                <tr class="lms-form-row" id="lms-t-<?php echo (int) $id; ?>"><td colspan="6">
                    <?php if ($positive === array()) { ?>
                        <div class="lms-inline-form">
                            <b><?php echo osc_esc_html(sprintf(__('Record a payout to %s', 'lms'), $t['name'])); ?></b>
                            <p class="help-box"><?php _e('Nothing is owed to this teacher right now.', 'lms'); ?></p>
                            <div class="acts"><a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html(Teachers::url($here)); ?>"><?php _e('Close', 'lms'); ?></a></div>
                        </div>
                    <?php } else {
                        $first = (string) array_key_first($positive); ?>
                        <form class="lms-inline-form" method="post" action="<?php echo osc_esc_html($listUrl); ?>">
                            <?php echo $post('record-payout', $id); ?>
                            <b><?php echo osc_esc_html(sprintf(__('Record a payout to %s', 'lms'), $t['name'])); ?></b>
                            <div class="grid">
                                <label><?php _e('Amount', 'lms'); ?>
                                    <input type="text" name="amount" class="form-control form-control-sm" inputmode="decimal" required value="<?php echo osc_esc_html(Report::plain($positive[$first], $first)); ?>">
                                </label>
                                <label><?php _e('Currency', 'lms'); ?>
                                    <select name="currency" class="form-select form-select-sm">
                                        <?php foreach ($positive as $code => $micros) { ?>
                                            <option value="<?php echo osc_esc_html((string) $code); ?>"><?php echo osc_esc_html($code . ' · ' . Report::money($micros, (string) $code)); ?></option>
                                        <?php } ?>
                                    </select>
                                </label>
                                <label><?php _e('Date paid', 'lms'); ?>
                                    <input type="date" name="paid_on" class="form-control form-control-sm" required max="<?php echo osc_esc_html(date('Y-m-d')); ?>" value="<?php echo osc_esc_html(date('Y-m-d')); ?>">
                                </label>
                                <label><?php _e('Reference', 'lms'); ?>
                                    <input type="text" name="reference" class="form-control form-control-sm" maxlength="190">
                                </label>
                            </div>
                            <p class="help-box"><?php _e('Pay the teacher yourself first, by bank or PayPal. This only records it: the balance goes down and the teacher gets an e-mail.', 'lms'); ?></p>
                            <div class="acts">
                                <button type="submit" class="btn btn-sm btn-submit"><?php _e('Record payout', 'lms'); ?></button>
                                <a class="btn btn-sm btn-dim" href="<?php echo osc_esc_html(Teachers::url($here)); ?>"><?php _e('Cancel', 'lms'); ?></a>
                            </div>
                        </form>
                    <?php } ?>
                </td></tr>
            <?php }
        } ?>
        </tbody>
    </table>
</div>
<?php
osc_admin_pager(array(
    'total'    => $view['total'],
    'per_page' => Teachers::PER_PAGE,
    'page'     => $view['page'],
    'base_url' => $listUrl,
    'params'   => array_filter(array('month' => $here['month'], 'q' => $find), static fn ($v): bool => $v !== ''),
));
?>
<p class="lms-muted small"><?php echo osc_esc_html(sprintf(__('Site rate: %d %%.', 'lms'), (int) $view['site'])); ?>
    <a href="<?php echo osc_esc_html(osc_settings_page_url(Plugin::PAGE)); ?>"><?php _e('Change it in Settings', 'lms'); ?></a></p>
<p class="lms-muted small"><?php _e('A part refund by amount does not lower a teacher’s share. Refund the course line to take it back.', 'lms'); ?></p>
