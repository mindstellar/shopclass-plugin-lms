<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\ReviewView;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Admin\Students;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}
if (!Screens::allowed()) {
    osc_admin_empty(array('icon' => 'bi-shield-lock', 'title' => __('Only an administrator can manage courses.', 'lms')));

    return;
}

CourseList::assets(false);

$listUrl = osc_route_admin_url(Screens::COURSES);
$tab     = Params::getParamEnum('tab', CourseList::TABS, 'all');
$find    = trim(Params::getParamString('q'));
$adding  = Params::getParamInt('add') === 1;
$waiting = $tab === 'waiting';
$courses = $waiting ? CourseList::waiting() : CourseList::catalogue();
$facts   = CourseList::withTeachers($courses);
$view    = CourseList::view($courses, $facts, $tab, $find, Params::getParamInt('iPage', 1));
$empty   = !$waiting && $courses === array();
$adding  = $adding || $empty;

if (!osc_is_shop_mode()) {
    osc_admin_callout('warning', __('Courses are products of a shop. Switch this site to shop mode to use them.', 'lms'));

    return;
}

if ($adding) {
    $pick       = trim(Params::getParamString('pick'));
    $candidates = CourseList::candidates($pick);
    osc_admin_panel_open(__('Add a course', 'lms'), array('hint' => __('A course is a product. Pick the product that students will buy.', 'lms')));
    ?>
    <form class="osc-filter lms-pick" method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>" role="search">
        <input type="hidden" name="page" value="plugins">
        <input type="hidden" name="action" value="renderplugin">
        <input type="hidden" name="route" value="<?php echo osc_esc_html(Screens::COURSES); ?>">
        <input type="hidden" name="add" value="1">
        <label class="visually-hidden" for="lms-pick"><?php _e('Find a product', 'lms'); ?></label>
        <input type="text" id="lms-pick" name="pick" class="form-control form-control-sm" value="<?php echo osc_esc_html($pick); ?>" placeholder="<?php echo osc_esc_html(__('Find a product by title', 'lms')); ?>">
        <button type="submit" class="btn btn-sm btn-dim"><?php _e('Find', 'lms'); ?></button>
    </form>
    <?php if ($candidates === array()) { ?>
        <p class="lms-muted lms-quiet">
            <?php echo osc_esc_html($pick === '' ? __('Every product is a course already, or the shop has no products yet.', 'lms') : __('No product matches that title.', 'lms')); ?>
            <a href="<?php echo osc_esc_html(osc_admin_base_url(true) . '?page=items&action=post'); ?>"><?php _e('Add a product', 'lms'); ?></a>
        </p>
    <?php } else { ?>
        <form class="lms-pick" method="post" action="<?php echo osc_esc_html($listUrl); ?>">
            <input type="hidden" name="<?php echo osc_esc_html(Screens::DO); ?>" value="add-course">
            <label class="visually-hidden" for="lms-product"><?php _e('Product', 'lms'); ?></label>
            <select id="lms-product" name="course" class="form-select form-select-sm">
                <?php foreach ($candidates as $id => $title) { ?>
                    <option value="<?php echo (int) $id; ?>"><?php echo osc_esc_html($title); ?></option>
                <?php } ?>
            </select>
            <button type="submit" class="btn btn-sm btn-submit"><?php _e('Add course', 'lms'); ?></button>
        </form>
        <?php if (count($candidates) >= CourseList::PICK) { ?>
            <p class="lms-muted lms-quiet"><?php echo osc_esc_html(sprintf(__('Only the newest %d products are listed. Find a product by title to see older ones.', 'lms'), CourseList::PICK)); ?></p>
        <?php } ?>
    <?php }
    osc_admin_panel_close();
}
if ($empty) { ?>
    <p class="lms-muted lms-quiet"><?php _e('No courses yet. A course shows here once you add it from a product.', 'lms'); ?></p>
    <?php
    return;
}

$base = static fn (array $args): string => $args === array() ? $listUrl : $listUrl . '&' . http_build_query($args);
$chip = static function (string $key, string $label) use ($tab, $find, $view, $base): array {
    return array(
        'label'  => $label,
        'count'  => $tab === 'waiting' && $key !== $tab ? null : $view['counts'][$key],
        'active' => $tab === $key,
        'url'    => $base(array_filter(array('tab' => $key === 'all' ? '' : $key, 'q' => $find), static fn ($v) => $v !== '')),
    );
};

osc_admin_toolbar_open();
osc_admin_filter_chips(array(
    $chip('all', __('All', 'lms')),
    $chip('waiting', __('Waiting', 'lms')),
    $chip('published', __('Published', 'lms')),
    $chip('hidden', __('Hidden', 'lms')),
    $chip('free', __('Free', 'lms')),
), '', array('aria_label' => __('Show', 'lms')));
?>
<div class="osc-toolbar-group">
    <form class="osc-filter" method="get" action="<?php echo osc_esc_html(osc_admin_base_url(true)); ?>" role="search">
        <input type="hidden" name="page" value="plugins">
        <input type="hidden" name="action" value="renderplugin">
        <input type="hidden" name="route" value="<?php echo osc_esc_html(Screens::COURSES); ?>">
        <?php if ($tab !== 'all') { ?><input type="hidden" name="tab" value="<?php echo osc_esc_html($tab); ?>"><?php } ?>
        <label class="visually-hidden" for="lms-q"><?php _e('Find a course', 'lms'); ?></label>
        <input type="text" id="lms-q" name="q" class="form-control form-control-sm" value="<?php echo osc_esc_html($find); ?>" placeholder="<?php echo osc_esc_html(__('Course or teacher', 'lms')); ?>">
        <button type="submit" class="btn btn-sm btn-primary" title="<?php echo osc_esc_html(__('Find', 'lms')); ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
    </form>
</div>
<?php
osc_admin_toolbar_close();

$shown    = array_map(static fn (array $row): int => $row['course']->itemId, $view['rows']);
$students = $waiting ? array() : Students::countsByCourse($shown);
$images   = CourseList::images($shown);
$col      = static fn (string $name): string => 'data-col-name="' . osc_esc_html($name) . '"';
?>
<div class="table-contains-actions osc-table-stack">
    <table class="table">
        <thead>
        <tr>
            <th scope="col"><?php _e('Course', 'lms'); ?></th>
            <th scope="col"><?php _e('Teacher', 'lms'); ?></th>
            <?php if ($waiting) { ?>
            <th scope="col"><?php _e('Submission', 'lms'); ?></th>
            <th scope="col"><?php _e('Sent', 'lms'); ?></th>
            <th scope="col"><span class="visually-hidden"><?php _e('Review', 'lms'); ?></span></th>
            <?php } else { ?>
            <th scope="col" class="col-numeric"><?php _e('Lessons', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Students', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Completed', 'lms'); ?></th>
            <th scope="col" class="col-numeric"><?php _e('Price', 'lms'); ?></th>
            <th scope="col"><?php _e('Certificate', 'lms'); ?></th>
            <th scope="col"><?php _e('Status', 'lms'); ?></th>
            <?php } ?>
        </tr>
        </thead>
        <tbody>
        <?php if ($view['rows'] === array()) {
            osc_admin_table_empty($waiting ? 5 : 8, $waiting && $find === ''
                ? array('title' => __('No courses waiting for review', 'lms'))
                : array('title' => __('No course matches', 'lms'), 'text' => __('Try another tab, title or teacher.', 'lms')));
        }
        foreach ($view['rows'] as $row) {
            $course = $row['course'];
            $fact   = $row['fact'];
            $id     = $course->itemId;
            $pending = $course->state === Course::WAITING;
            $review = osc_route_admin_url(Screens::REVIEW, array('course' => $id));
            $edit   = osc_route_admin_url(Screens::COURSE, array('course' => $id));
            $live   = $fact !== null && $fact['live']; ?>
            <tr class="<?php echo $live ? 'status-active' : 'status-inactive'; ?>">
                <td class="col-title" <?php echo $col(__('Course', 'lms')); ?>>
                    <div class="lms-course-cell">
                    <span class="lms-course-thumb" aria-hidden="true"><?php if (($images[$id] ?? '') !== '') { ?><img src="<?php echo osc_esc_html($images[$id]); ?>" alt="" loading="lazy" width="64" height="40"><?php } ?></span>
                    <div class="lms-course-text">
                    <strong><a href="<?php echo osc_esc_html($pending ? $review : $edit); ?>"><?php echo osc_esc_html($fact['title'] ?? sprintf(__('Product %d', 'lms'), $id)); ?></a></strong>
                    <?php if ($pending && $course->published) { ?>
                        <small class="text-muted"><?php _e('Students see the approved version.', 'lms'); ?></small>
                    <?php } ?>
                    <div class="actions"><ul>
                    <?php if ($pending) { ?>
                        <li><a href="<?php echo osc_esc_html($review); ?>"><?php _e('Review', 'lms'); ?></a></li>
                        <li><a href="<?php echo osc_esc_html(osc_route_admin_url(Screens::PREVIEW, array('course' => $id))); ?>"><?php _e('Open preview', 'lms'); ?></a></li>
                    <?php } else { ?>
                        <li><a href="<?php echo osc_esc_html($edit); ?>"><?php _e('Edit outline', 'lms'); ?></a></li>
                        <li><a href="<?php echo osc_esc_html(osc_route_admin_url(Screens::STUDENTS, array('course' => $id))); ?>"><?php _e('Students', 'lms'); ?></a></li>
                        <li><a href="<?php echo osc_esc_html(osc_item_admin_edit_url($id)); ?>"><?php _e('Edit product', 'lms'); ?></a></li>
                        <li><a href="<?php echo osc_esc_html(osc_item_url_ns($id)); ?>" target="_blank" rel="noopener"><?php _e('View', 'lms'); ?></a></li>
                    <?php } ?>
                    </ul></div>
                    </div>
                    </div>
                </td>
                <td class="lms-course-teacher" <?php echo $col(__('Teacher', 'lms')); ?>>
                    <?php if (isset($fact['owner'])) { ?>
                        <a href="<?php echo osc_esc_html(osc_admin_base_url(true) . '?page=users&action=edit&id=' . $fact['owner']); ?>"><?php echo osc_esc_html($fact['teacher']); ?></a>
                    <?php } else { ?><span><?php echo osc_esc_html($course->teacher !== '' ? $course->teacher : '—'); ?></span><?php } ?>
                </td>
                <?php if ($waiting) { ?>
                    <td <?php echo $col(__('Submission', 'lms')); ?>><span class="lms-flag"><?php echo osc_esc_html($course->published ? __('Changes', 'lms') : __('New course', 'lms')); ?></span></td>
                    <td <?php echo $col(__('Sent', 'lms')); ?>><?php echo osc_esc_html(ReviewView::date($course->submittedAt)); ?></td>
                    <td><a class="btn btn-sm btn-submit" href="<?php echo osc_esc_html($review); ?>"><?php _e('Review', 'lms'); ?></a></td>
                <?php } else {
                    $counts = $course->counts(Plugin::lessons()->many($course->lessonIds())); ?>
                <td <?php echo $col(__('Lessons', 'lms')); ?> class="col-numeric"><?php
                    echo osc_esc_html(CourseList::contentText($counts['lessons'], $counts['quizzes'])); ?></td>
                <td <?php echo $col(__('Students', 'lms')); ?> class="col-numeric"><?php echo (int) ($students[$id]['students'] ?? 0); ?></td>
                <td <?php echo $col(__('Completed', 'lms')); ?> class="col-numeric"><?php echo (int) ($students[$id]['completed'] ?? 0); ?></td>
                <td <?php echo $col(__('Price', 'lms')); ?> class="col-numeric"><?php
                    if ($fact !== null && $fact['price'] === 0) {
                        echo '<span class="lms-flag is-preview">' . osc_esc_html(__('Free', 'lms')) . '</span>';
                    } elseif ($fact !== null && $fact['price'] !== null) {
                        echo osc_esc_html(osc_admin_money($fact['price'], $fact['currency']));
                    } else {
                        echo '—';
                    } ?></td>
                <td <?php echo $col(__('Certificate', 'lms')); ?>><?php echo osc_esc_html($course->certificate ? __('On', 'lms') : __('Off', 'lms')); ?></td>
                <td <?php echo $col(__('Status', 'lms')); ?>><?php osc_admin_status($live ? 'active' : 'inactive', $live ? __('Published', 'lms') : __('Hidden', 'lms')); ?>
                    <?php if ($pending) { ?><span class="lms-flag is-drip"><?php _e('Waiting', 'lms'); ?></span><?php } ?>
                    <?php if ($course->editedAt !== '') { ?>
                        <small class="d-block text-muted"><?php echo osc_esc_html(sprintf(__('Edited %s', 'lms'), ReviewView::date($course->editedAt))); ?></small>
                    <?php } ?>
                    <?php if ($live && $course->state === Course::LIVE) { ?>
                        <form method="post" action="<?php echo osc_esc_html($review); ?>">
                            <input type="hidden" name="course" value="<?php echo $id; ?>">
                            <button class="btn btn-sm btn-dim" name="lms_do" value="unpublish"><?php _e('Unpublish', 'lms'); ?></button>
                        </form>
                    <?php } ?>
                </td>
                <?php } ?>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php
osc_admin_pager(array(
    'total'    => $view['total'],
    'per_page' => CourseList::PER_PAGE,
    'page'     => $view['page'],
    'base_url' => $listUrl,
    'params'   => array_filter(array('tab' => $tab === 'all' ? '' : $tab, 'q' => $find), static fn ($v) => $v !== ''),
));
