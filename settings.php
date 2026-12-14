<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * The settings page declaration. Core draws the form, checks CSRF and the admin's capability,
 * and stores each field as a preference in the "lms" section.
 */

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Certificates;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\TeacherSettings;

return array(
    'title'      => __('LMS', 'lms'),
    'menu'       => '',
    'intro'      => __('What a certificate says, how often one address may check codes, what a course page shows, the label of the student menu link, and what teachers may do.', 'lms'),
    'groups'     => array(
        array(
            'title'  => __('Certificate', 'lms'),
            'fields' => array(
                array(
                    'type'      => 'text',
                    'name'      => 'school_name',
                    'label'     => __('School name', 'lms'),
                    'help'      => __('Printed at the top of every certificate and on the check page.', 'lms'),
                    'maxlength' => 100,
                    'default'   => '',
                ),
                array(
                    'type'  => 'image',
                    'name'  => 'logo',
                    'label' => __('Logo', 'lms'),
                    'help'  => __('Shown beside the school name. A square PNG or SVG works best.', 'lms'),
                ),
                array(
                    'type'      => 'text',
                    'name'      => 'signed_by',
                    'label'     => __('Signed by', 'lms'),
                    'help'      => __('The name written in the signature line.', 'lms'),
                    'maxlength' => 100,
                    'default'   => '',
                ),
                array(
                    'type'      => 'text',
                    'name'      => 'signer_role',
                    'label'     => __('Their role', 'lms'),
                    'maxlength' => 100,
                    'default'   => '',
                ),
                array(
                    'type'    => 'checkbox',
                    'name'    => 'show_counts',
                    'label'   => __('Show the number of lessons and quizzes on the certificate', 'lms'),
                    // Drawn with the form: the sample is the certificate of the oldest course that gives one.
                    'help_html' => static function (): string {
                        $help = osc_esc_html(__('The student\'s name, course title, date and check code are always shown.', 'lms'));
                        $ids  = array_map(static fn ($course): int => $course->itemId, array_filter(CourseList::all(Plugin::courses()), static fn ($course): bool => $course->certificate));
                        if ($ids === array()) {
                            return $help;
                        }

                        return $help . ' <a href="' . osc_esc_html(Certificates::sheetUrl(min($ids))) . '" target="_blank" rel="noopener">' . osc_esc_html(__('See a sample certificate', 'lms')) . '</a>';
                    },
                    'default' => true,
                ),
                array(
                    'type'    => 'number',
                    'name'    => 'check_limit',
                    'label'   => __('Certificate checks per hour from one address', 'lms'),
                    'help'    => __('0 means no limit. Wrong codes count; a real certificate does not. Behind a proxy or CDN that hides visitors\' addresses all visitors share one count, so set 0 there.', 'lms'),
                    'min'     => 0,
                    'default' => Certificates::DEFAULT_LIMIT,
                ),
            ),
        ),
        array(
            'title'  => __('Course page', 'lms'),
            'fields' => array(
                array(
                    'type'    => 'checkbox',
                    'name'    => 'show_students',
                    'label'   => __('Show how many students a course has', 'lms'),
                    'help'    => __('Counts students who have access now. A course with no student shows no number. The count shows in the course box (Storefront and other themes that print it) and on Campus course pages; Aisle has no course box.', 'lms'),
                    'default' => true,
                ),
            ),
        ),
        array(
            'title'  => __('Teachers', 'lms'),
            'fields' => array(
                array(
                    'type'    => 'select',
                    'name'    => 'teacher_live_edits',
                    'label'   => __('Changes to a live course', 'lms'),
                    'options' => array(
                        'wait' => __('Wait for approval', 'lms'),
                        'live' => __('Go live at once', 'lms'),
                    ),
                    'default' => 'wait',
                    'help'    => __('New courses always need approval. Changing this setting keeps open drafts private.', 'lms'),
                ),
                array(
                    'type'    => 'text',
                    'name'    => 'teacher_share_percent',
                    'label'   => __('Teacher\'s share', 'lms'),
                    'help'    => __('What a teacher will get from each sale, after discounts and without tax. Teachers see it as their planned share; nothing is paid out yet.', 'lms'),
                    'suffix'  => '%',
                    'width'   => 'num',
                    'attrs'   => array('inputmode' => 'numeric'),
                    'default'  => (string) TeacherSettings::DEFAULT_SHARE,
                    'validate' => static fn ($value): ?string => TeacherSettings::shareError((string) $value),
                ),
                // Drawn as ticks; the hidden field below keeps the saved list and reads the ticks on save.
                array(
                    'type'   => 'custom',
                    'name'   => 'teacher_category_pick',
                    'label'  => __('Categories teachers can post in', 'lms'),
                    'help'   => __('Teachers pick from these when they make a course. None ticked means every category.', 'lms'),
                    'render' => static function (): void {
                        $settings = new TeacherSettings();
                        $ticked   = TeacherSettings::ticked();
                        $depths   = $settings->depths();
                        echo '<div class="lms-pick-list" role="group" aria-label="' . osc_esc_html(__('Categories teachers can post in', 'lms')) . '" style="max-block-size:16rem;max-inline-size:24rem;overflow:auto;padding:.5rem .75rem;border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);background:var(--bs-body-bg)">';
                        foreach ($settings->everyCategory() as $id => $name) {
                            echo '<div class="form-label-checkbox" style="padding-inline-start:' . (1.25 * ($depths[$id] ?? 0)) . 'rem"><label><input type="checkbox" name="teacher_category_pick[]" value="' . (int) $id . '"'
                                . (in_array($id, $ticked, true) ? ' checked' : '') . '> ' . osc_esc_html($name) . '</label></div>';
                        }
                        echo '</div>';
                    },
                ),
                array(
                    'type'     => 'hidden',
                    'name'     => 'teacher_category_ids',
                    'default'  => '',
                    'collect'  => static fn (): string => TeacherSettings::listFrom(
                        \Params::getParamArray('teacher_category_pick'),
                        array_keys((new TeacherSettings())->everyCategory())
                    ),
                ),
                array(
                    'type'   => 'custom',
                    'name'   => 'teacher_who',
                    'label'  => __('Who can teach', 'lms'),
                    'render' => static function (): void {
                        $link = '<a href="' . osc_esc_html(osc_admin_base_url(true) . '?page=users&action=settings') . '">' . osc_esc_html(__('Users → Settings → Roles', 'lms')) . '</a>';
                        echo '<p class="osc-quiet-line">' . sprintf(osc_esc_html(__('Users with the Teacher role. Choose how people get it in %s.', 'lms')), $link) . '</p>';
                    },
                ),
            ),
        ),
        array(
            'title'  => __('Student account', 'lms'),
            'fields' => array(
                array(
                    'type'      => 'text',
                    'name'      => 'account_menu',
                    'label'     => __('Menu label', 'lms'),
                    'help'      => __('The link to a student\'s courses in their account menu.', 'lms'),
                    'maxlength' => 40,
                    'default'   => __('My courses', 'lms'),
                ),
            ),
        ),
    ),
);
