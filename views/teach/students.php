<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Students: names and progress for the teacher's own courses, and one student's outline. Data comes from Teacher\StudentsPage.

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
if (($view['page'] ?? '') !== 'students') {
    return;
}
$say = static fn (string $text): string => osc_esc_html($text);
?>
<div class="lms-t">
    <div class="lms-t-head">
        <h1><?php echo $say(__('Students', 'lms')); ?></h1>
    </div>
    <p class="lms-t-quiet lms-t-lead"><?php echo $say(__('Who learns in your courses and how far they are. Names and progress only.', 'lms')); ?></p>
    <?php if ($view['courses'] === array()) { ?>
        <p class="lms-t-quiet"><?php echo $say(__('You have no courses yet, so no students.', 'lms')); ?></p>
    <?php } else { ?>
        <form class="lms-t-toolbar" method="get" action="<?php echo osc_esc_html($view['action']); ?>" role="search">
            <?php echo Plugin::languageField(); ?>
            <label class="lms-t-hide" for="lms-st-course"><?php echo $say(__('Course', 'lms')); ?></label>
            <select id="lms-st-course" name="course">
                <?php foreach ($view['courses'] as $c) { ?>
                    <option value="<?php echo (int) $c['id']; ?>"<?php echo $c['selected'] ? ' selected' : ''; ?>><?php echo $say(sprintf(_n('%1$s · %2$d student', '%1$s · %2$d students', $c['students'], 'lms'), $c['title'], $c['students'])); ?></option>
                <?php } ?>
            </select>
            <label class="lms-t-hide" for="lms-st-find"><?php echo $say(__('Find a student', 'lms')); ?></label>
            <input id="lms-st-find" type="search" name="q" value="<?php echo osc_esc_html($view['find']); ?>" placeholder="<?php echo $say(__('Find by name', 'lms')); ?>">
            <button class="lms-btn lms-btn-2" type="submit"><?php echo $say(__('Show', 'lms')); ?></button>
        </form>
        <?php if ($view['rows'] === array()) { ?>
            <p class="lms-t-quiet"><?php echo $say($view['find'] !== '' ? __('No student matches that name.', 'lms') : __('No students in this course yet. They show here once someone enrols.', 'lms')); ?></p>
        <?php } else { ?>
            <table class="lms-t-table">
                <thead><tr>
                    <th><?php echo $say(__('Student', 'lms')); ?></th>
                    <th><?php echo $say(__('Enrolled', 'lms')); ?></th>
                    <th><?php echo $say(__('Progress', 'lms')); ?></th>
                    <th><?php echo $say(__('Completed', 'lms')); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($view['rows'] as $row) { ?>
                    <tr class="<?php echo $row['off'] ? 'is-off' : ''; ?><?php echo ($view['openId'] ?? 0) === $row['id'] ? ' is-open' : ''; ?>">
                        <td class="lead">
                            <?php $lmsWho = '<span class="lms-t-ava" aria-hidden="true">' . osc_esc_html($row['initials']) . '</span>' . osc_esc_html($row['name']); ?>
                            <?php echo $row['url'] !== '' ? '<a class="lms-t-name" href="' . osc_esc_html($row['url']) . '">' . $lmsWho . '</a>' : '<span class="lms-t-name">' . $lmsWho . '</span>'; ?>
                        </td>
                        <td data-label="<?php echo $say(__('Enrolled', 'lms')); ?>"><?php echo $say($row['enrolled']); ?></td>
                        <td data-label="<?php echo $say(__('Progress', 'lms')); ?>">
                            <span class="lms-t-prog<?php echo $row['completed'] ? ' done' : ''; ?>"><i><b style="width:<?php echo (int) $row['percent']; ?>%"></b></i><?php echo $say(sprintf(__('%1$d of %2$d', 'lms'), $row['done'], $row['total'])); ?></span>
                        </td>
                        <td data-label="<?php echo $say(__('Completed', 'lms')); ?>">
                            <?php if ($row['off']) { ?>
                                <span class="lms-t-revoked"><?php echo $say(__('No longer enrolled', 'lms')); ?></span>
                            <?php } elseif ($row['finished'] !== '') { ?>
                                <?php echo $say($row['finished']); ?>
                            <?php } else { ?>
                                <span class="lms-t-dim">&mdash;</span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
            <?php if ($view['student'] !== null) { $s = $view['student']; ?>
                <section class="lms-t-student" aria-labelledby="lms-st-h">
                    <div class="lms-t-student-head">
                        <div>
                            <h2 id="lms-st-h"><span class="lms-t-ava" aria-hidden="true"><?php echo $say($s['initials']); ?></span><?php echo $say($s['name']); ?></h2>
                            <p class="lms-t-sub"><?php echo $say(sprintf(__('Enrolled %1$s · %2$d of %3$d done', 'lms'), $s['enrolled'], $s['done'], $s['total'])); ?><?php echo $s['last'] !== '' ? ' · ' . $say(sprintf(__('last lesson %s', 'lms'), $s['last'])) : ''; ?><?php echo $s['finished'] !== '' ? ' · ' . $say(sprintf(__('completed %s', 'lms'), $s['finished'])) : ''; ?></p>
                        </div>
                        <a class="lms-btn lms-btn-2" href="<?php echo osc_esc_html($s['closeUrl']); ?>"><?php echo $say(__('Close', 'lms')); ?></a>
                    </div>
                    <?php foreach ($s['sections'] as $i => $section) { ?>
                        <h3><?php echo $say(($i + 1) . '. ' . $section['title']); ?></h3>
                        <ul class="lms-t-ol">
                            <?php foreach ($section['items'] as $item) { ?>
                                <li>
                                    <span class="lms-t-mark<?php echo $item['done'] ? ' done' : ''; ?>" aria-hidden="true"><?php echo $item['done'] ? '&#10003;' : ''; ?></span>
                                    <span class="lms-t-sr"><?php echo $say($item['done'] ? __('Done:', 'lms') : __('Not done:', 'lms')); ?></span>
                                    <?php echo $say($item['title']); ?>
                                    <?php if ($item['note'] !== '') { ?><span class="lms-t-score<?php echo $item['pass'] ? ' pass' : ''; ?>"><?php echo $say($item['note']); ?></span><?php } ?>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </section>
            <?php } ?>
            <p class="lms-t-pages">
                <span><?php echo $say(sprintf(__('%1$d–%2$d of %3$d', 'lms'), $view['from'], $view['to'], $view['total'])); ?></span>
                <?php if ($view['last'] > 1) { ?>
                    <?php if ($view['prev'] !== '') { ?><a href="<?php echo osc_esc_html($view['prev']); ?>"><?php echo $say(__('Previous', 'lms')); ?></a><?php } ?>
                    <span><?php echo $say(sprintf(__('Page %1$d of %2$d', 'lms'), $view['number'], $view['last'])); ?></span>
                    <?php if ($view['next'] !== '') { ?><a href="<?php echo osc_esc_html($view['next']); ?>"><?php echo $say(__('Next', 'lms')); ?></a><?php } ?>
                <?php } ?>
            </p>
        <?php } ?>
    <?php } ?>
</div>
