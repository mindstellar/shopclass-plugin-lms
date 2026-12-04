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

return array(
    'title'      => __('LMS', 'lms'),
    'menu'       => '',
    'intro'      => __('What a certificate says, how often one address may check codes, what a course page shows, and the label of the student menu link.', 'lms'),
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
