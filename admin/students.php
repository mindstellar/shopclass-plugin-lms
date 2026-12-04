<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Access;
use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Students;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Progress;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage students.', 'lms')));

    return;
}

Students::assets();

if (!osc_is_shop_mode()) {
    osc_admin_callout('warning', __('Courses are products of a shop. Switch this site to shop mode to use them.', 'lms'));

    return;
}

$listUrl = osc_route_admin_url(Screens::STUDENTS);
$courses = CourseList::all(Plugin::courses());
if ($courses === array()) {
    echo Students::quietLine(0, 0);

    return;
}
usort($courses, static fn ($a, $b): int => $b->itemId <=> $a->itemId);
$facts  = CourseList::facts(array_map(static fn ($c) => $c->itemId, $courses));
$course = $courses[0];
foreach ($courses as $c) {
    if ($c->itemId === Params::getParamInt('course')) {
        $course = $c;
    }
}
$id      = $course->itemId;
$titleOf = static fn (int $itemId): string => $facts[$itemId]['title'] ?? sprintf(__('Product %d', 'lms'), $itemId);
$show    = Params::getParamEnum('show', Students::FILTERS, 'all');
$find    = trim(Params::getParamString('q', false, true, false));
$view    = Students::view($id, $show, $find, Params::getParamInt('iPage', 1));
$lessons = Plugin::lessons()->many($course->lessonIds());
$zone    = Access::zone((string) osc_timezone());
$day     = static fn (int $time): string => (new DateTimeImmutable('@' . $time))->setTimezone($zone)->format(osc_admin_date_format(true));
$nameOf  = static fn (array $row): string => trim($row['name']) !== '' ? $row['name'] : $row['email'];
// The list as it is now: the links and the forms keep the course, the chip, the find and the page.
$here = static fn (array $more = array()): string => Students::url($id, $show, $find, $view['page'], $more);
$keep  = static function (array $fields) { ?>
    <input type="hidden" name="page" value="plugins">
    <input type="hidden" name="action" value="renderplugin">
    <input type="hidden" name="route" value="<?php echo osc_esc_html(Screens::STUDENTS); ?>">
    <?php foreach ($fields as $name => $value) { ?>
        <input type="hidden" name="<?php echo osc_esc_html($name); ?>" value="<?php echo osc_esc_html((string) $value); ?>">
    <?php }
};

osc_admin_panel_open(__('Enrol a student', 'lms'), array('hint' => __('No order needed; they get access at once', 'lms')));
?>
<form class="lms-enrol-row" method="post" action="<?php echo osc_esc_html($listUrl); ?>">
    <input type="hidden" name="<?php echo osc_esc_html(Screens::DO); ?>" value="enrol-student">
    <input type="hidden" name="course" value="<?php echo (int) $id; ?>">
    <div class="osc-field">
        <label class="form-label" for="lms-enrol-mail"><?php _e('E-mail of their account', 'lms'); ?></label>
        <input type="email" id="lms-enrol-mail" name="email" class="input-text field-text" required maxlength="100" autocomplete="off" placeholder="<?php echo osc_esc_html(__('name@example.com', 'lms')); ?>">
    </div>
    <button type="submit" class="btn btn-sm btn-submit"><?php _e('Enrol', 'lms'); ?></button>
    <p class="help-box"><?php echo osc_esc_html(sprintf(__('This enrols them in "%s". The person needs an account on this site. They see the course under My courses the next time they sign in.', 'lms'), $titleOf($id))); ?></p>
</form>
<?php
osc_admin_panel_close();

$picked = Students::one($id, Params::getParamInt('student'));
if ($picked !== null) {
    $seat    = $picked['seat'];
    $summary = Progress::summary($course, $lessons, $seat->progress);
    osc_admin_panel_open(sprintf(__('Progress of %s', 'lms'), $nameOf($picked)), array(
        'id'      => 'lms-student-progress',
        'hint'    => Students::progressText($summary),
        'actions' => array(array('label' => __('Close', 'lms'), 'url' => $here(), 'variant' => 'dim')),
    ));
    $outline = Students::outline($course, $lessons, $seat, $zone, time());
    $kept    = array_filter(array('iPage' => $view['page'] > 1 ? $view['page'] : '', 'show' => $show === 'all' ? '' : $show, 'q' => $find), static fn ($v) => $v !== '');
    if ($summary['total'] === 0) { ?>
        <p class="lms-muted lms-quiet"><?php _e('This course has no lessons yet.', 'lms'); ?></p>
    <?php }
    foreach ($outline as $section) {
        if ($section['items'] === array()) {
            continue;
        } ?>
        <h4 class="lms-steps-title"><?php echo osc_esc_html($section['title']); ?></h4>
        <ul class="lms-steps">
            <?php foreach ($section['items'] as $entry) {
                $quiz = $entry['quiz'];
                $text = match (true) {
                    $quiz !== null && ($quiz['tried'] || $entry['state'] !== 'locked') => Students::quizText($quiz, $entry['state'] === 'done' && $entry['at'] !== null ? $day($entry['at']) : ''),
                    $entry['state'] === 'done'   => $entry['at'] === null ? __('Done', 'lms') : sprintf(__('Done on %s', 'lms'), $day($entry['at'])),
                    $entry['state'] === 'locked' => sprintf(__('Opens %s', 'lms'), $day($entry['at'])),
                    default                      => __('Not done', 'lms'),
                }; ?>
                <li class="lms-step is-<?php echo osc_esc_html($entry['state']); ?>">
                    <i class="bi <?php echo $entry['state'] === 'done' ? 'bi-check-circle-fill' : ($entry['state'] === 'locked' ? 'bi-lock' : 'bi-circle'); ?>" aria-hidden="true"></i>
                    <span class="lms-step-title"><?php echo osc_esc_html($entry['title']); ?><?php if ($entry['type'] === Lesson::QUIZ) { ?> <span class="lms-flag"><?php _e('Quiz', 'lms'); ?></span><?php } ?></span>
                    <span class="lms-step-state"><?php echo osc_esc_html($text); ?></span>
                    <?php if (Students::canRetry($quiz)) { ?>
                        <form class="lms-step-act" method="post" action="<?php echo osc_esc_html($listUrl); ?>">
                            <input type="hidden" name="<?php echo osc_esc_html(Screens::DO); ?>" value="retry-quiz">
                            <input type="hidden" name="course" value="<?php echo (int) $id; ?>">
                            <input type="hidden" name="student" value="<?php echo (int) $seat->id; ?>">
                            <input type="hidden" name="lesson" value="<?php echo (int) $entry['id']; ?>">
                            <?php foreach ($kept as $name => $value) { ?>
                                <input type="hidden" name="<?php echo osc_esc_html($name); ?>" value="<?php echo osc_esc_html((string) $value); ?>">
                            <?php } ?>
                            <button type="submit" class="btn btn-sm btn-dim" aria-label="<?php echo osc_esc_html(sprintf(__('Allow another try at %s', 'lms'), $entry['title'])); ?>"><?php _e('Allow another try', 'lms'); ?></button>
                        </form>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>
    <?php }
    osc_admin_panel_close();
}

$chip = static fn (string $key, string $label): array => array(
    'label'  => $label,
    'count'  => $view['counts'][$key],
    'active' => $show === $key,
    'url'    => Students::url($id, $key, $find),
);

osc_admin_toolbar_open();
?>
<div class="osc-toolbar-group">
    <form class="lms-course-pick" method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>">
        <?php $keep(array()); ?>
        <label class="visually-hidden" for="lms-st-course"><?php _e('Course', 'lms'); ?></label>
        <select id="lms-st-course" name="course" class="form-select form-select-sm" data-lms-submit>
            <?php foreach ($courses as $c) { ?>
                <option value="<?php echo (int) $c->itemId; ?>"<?php echo $c->itemId === $id ? ' selected' : ''; ?>><?php echo osc_esc_html($titleOf($c->itemId)); ?></option>
            <?php } ?>
        </select>
        <button type="submit" class="btn btn-sm btn-dim" data-lms-submit-btn><?php _e('Show', 'lms'); ?></button>
    </form>
</div>
<?php
osc_admin_filter_chips(array(
    $chip('all', __('All', 'lms')),
    $chip('progress', __('In progress', 'lms')),
    $chip('done', __('Completed', 'lms')),
    $chip('ended', __('Access ended', 'lms')),
), '', array('aria_label' => __('Show', 'lms')));
?>
<div class="osc-toolbar-group">
    <form class="osc-filter" method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>" role="search">
        <?php $keep(array_filter(array('course' => $id, 'show' => $show === 'all' ? '' : $show), static fn ($v) => $v !== '')); ?>
        <label class="visually-hidden" for="lms-st-q"><?php _e('Find a student', 'lms'); ?></label>
        <input type="text" id="lms-st-q" name="q" class="form-control form-control-sm" value="<?php echo osc_esc_html($find); ?>" placeholder="<?php echo osc_esc_html(__('Name or e-mail', 'lms')); ?>">
        <button type="submit" class="btn btn-sm btn-primary" title="<?php echo osc_esc_html(__('Find', 'lms')); ?>" aria-label="<?php echo osc_esc_html(__('Find', 'lms')); ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
    </form>
</div>
<?php
osc_admin_toolbar_close();

$quiet = Students::quietLine(count($courses), $view['counts']['all'], $find);
if ($quiet !== '') {
    echo $quiet;

    return;
}
$col = static fn (string $name): string => 'data-col-name="' . osc_esc_html($name) . '"';
?>
<div class="table-contains-actions osc-table-stack">
    <table class="table">
        <thead>
        <tr>
            <th scope="col"><?php _e('Student', 'lms'); ?></th>
            <th scope="col"><?php _e('Enrolled', 'lms'); ?></th>
            <th scope="col"><?php _e('Progress', 'lms'); ?></th>
            <th scope="col"><?php _e('Completed', 'lms'); ?></th>
            <th scope="col"><?php _e('Order', 'lms'); ?></th>
            <th scope="col"><?php _e('Status', 'lms'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php if ($view['rows'] === array()) {
            osc_admin_table_empty(6, array('title' => __('No student matches', 'lms'), 'text' => __('Try another chip, or another name or e-mail.', 'lms')));
        }
        foreach ($view['rows'] as $row) {
            $seat   = $row['seat'];
            $status = Students::status($seat);
            $bar    = Progress::summary($course, $lessons, $seat->progress); ?>
            <tr class="<?php echo osc_esc_html($status['row']); ?>">
                <td class="col-title" <?php echo $col(__('Student', 'lms')); ?>>
                    <?php echo Students::nameCell($row['name'], $row['email']); ?>
                    <div class="actions"><ul>
                        <li><a href="<?php echo osc_esc_html($here(array('student' => $seat->id)) . '#lms-student-progress'); ?>"><?php _e('Progress', 'lms'); ?></a></li>
                        <?php if ($seat->isActive()) { ?>
                            <li><a href="#" data-osc-dialog-open="#lms-revoke-<?php echo (int) $seat->id; ?>"><?php _e('Revoke access', 'lms'); ?></a></li>
                        <?php } else { ?>
                            <li><a href="#" data-osc-dialog-open="#lms-restore-<?php echo (int) $seat->id; ?>"><?php _e('Restore access', 'lms'); ?></a></li>
                        <?php }
                        echo Students::certificateAction($seat, $course); ?>
                    </ul></div>
                </td>
                <td <?php echo $col(__('Enrolled', 'lms')); ?>><?php echo osc_esc_html($day($seat->enrolledAt)); ?></td>
                <td <?php echo $col(__('Progress', 'lms')); ?>>
                    <div class="lms-st-bar">
                        <span class="lms-st-bar-track" aria-hidden="true"><i style="width:<?php echo (int) $bar['percent']; ?>%"></i></span>
                        <small><?php echo osc_esc_html(Students::progressText($bar)); ?></small>
                    </div>
                </td>
                <td <?php echo $col(__('Completed', 'lms')); ?>><?php
                    echo $seat->completedAt === null ? '<span class="lms-muted">—</span>' : osc_esc_html($day($seat->completedAt)); ?></td>
                <td <?php echo $col(__('Order', 'lms')); ?>><?php echo Students::orderCell($seat->orderId); ?></td>
                <td <?php echo $col(__('Status', 'lms')); ?>><?php osc_admin_status($status['state'], $status['word']); ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php
$list = array_filter(array('show' => $show === 'all' ? '' : $show, 'q' => $find), static fn ($v) => $v !== '');
osc_admin_pager(array(
    'total'    => $view['total'],
    'per_page' => Students::PER_PAGE,
    'page'     => $view['page'],
    'base_url' => $listUrl,
    'params'   => array('course' => $id) + $list,
));
foreach ($view['rows'] as $row) {
    $seat   = $row['seat'];
    $fields = array('course' => $id, 'student' => $seat->id, 'iPage' => $view['page']) + $list;
    if ($seat->isActive()) {
        osc_admin_confirm_dialog(array(
            'id'      => 'lms-revoke-' . $seat->id,
            'url'     => $listUrl,
            'fields'  => array(Screens::DO => 'revoke-student') + $fields,
            'title'   => sprintf(__('Revoke access for %s?', 'lms'), $nameOf($row)),
            'text'    => __('They can no longer open lessons, download the files or show their certificate. Their progress is kept, so Restore access puts everything back. The order and payment are not changed.', 'lms'),
            'confirm' => __('Revoke access', 'lms'),
        ));
    } else {
        osc_admin_confirm_dialog(array(
            'id'      => 'lms-restore-' . $seat->id,
            'tone'    => 'plain',
            'url'     => $listUrl,
            'fields'  => array(Screens::DO => 'restore-student') + $fields,
            'title'   => sprintf(__('Restore access for %s?', 'lms'), $nameOf($row)),
            'text'    => __('They can open the course again, with their progress as it was.', 'lms'),
            'confirm' => __('Restore access', 'lms'),
        ));
    }
}
