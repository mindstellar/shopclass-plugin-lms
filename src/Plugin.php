<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms;

use mindstellar\migration\MigrationRunner;

/**
 * Registration, the shared store and the hooks.
 */
final class Plugin
{
    public const PAGE = 'lms';

    /** Bump with every new migration file. */
    public const SCHEMA = 4;

    /** The plugin's folder, and its migrations' scope in core's ledger. */
    public const FOLDER = 'lms';

    /** The preferences the settings page saves, under the "lms" section. */
    public const SETTINGS = array('school_name', 'logo', 'signed_by', 'signer_role', 'show_counts', 'check_limit', 'account_menu', 'show_students', 'teacher_share_percent', 'teacher_category_ids', 'teacher_live_edits');

    /** Where tools/seed-demo.php lists the rows it made. */
    public const DEMO_GROUP = 'lms_demo';

    /** Replaces core's key-value store in tests. */
    public static ?Store $store = null;

    /** Replaces the enrolment table in tests. */
    public static ?EnrolmentStore $enrolmentStore = null;

    private static ?Courses $courses = null;

    private static ?Enrolments $enrolments = null;

    private static ?Lessons $lessons = null;

    /** Create the enrolment table. Courses and lessons live in core's key-value table. */
    public static function install(): void
    {
        self::migrate();
    }

    /** Run migrations an update added. A request with nothing to do costs one preference read. */
    public static function upgrade(): void
    {
        if ((int) osc_get_preference('schema', self::PAGE) >= self::SCHEMA) {
            return;
        }
        self::migrate();
    }

    /** Apply the plugin's migrations and record the schema version. A failure is logged and tried again on the next request. */
    public static function migrate(): void
    {
        $runner = MigrationRunner::forPlugin(self::FOLDER);
        $runner->ensureLedger();
        $result = $runner->run();
        if ($result['ok']) {
            osc_set_preference('schema', (string) self::SCHEMA, self::PAGE, 'INTEGER');
            osc_reset_preferences();

            return;
        }
        if ($result['failed'] !== null) {
            error_log('LMS: migration ' . $result['failed'] . ' failed: ' . $result['error']);
        }
    }

    /** Remove the enrolments, every course, lesson and counter, the demo seed's list and the settings. The earnings table stays as an accounting record. */
    public static function uninstall(): void
    {
        // A core without plugin migrations never made the table.
        if (class_exists(MigrationRunner::class)) {
            DbEnrolmentStore::drop();
            MigrationRunner::forPlugin(self::FOLDER)->forget();
        }
        DraftCover::uninstall();
        foreach (array(Course::GROUP, Lesson::GROUP, DraftStore::GROUP, CourseReview::GROUP, KvStore::META, self::DEMO_GROUP) as $group) {
            self::store()->deleteGroup($group);
        }
        foreach (array_merge(self::SETTINGS, array('schema', 'notify_review_courses')) as $name) {
            osc_delete_preference($name, self::PAGE);
        }
        if (function_exists('osc_reset_preferences')) {
            osc_reset_preferences();
        }
    }

    public static function store(): Store
    {
        return self::$store ??= new KvStore();
    }

    public static function courses(): Courses
    {
        return self::$courses ??= new Courses(self::store());
    }

    public static function lessons(): Lessons
    {
        return self::$lessons ??= new Lessons(self::store());
    }

    public static function enrolmentStore(): EnrolmentStore
    {
        return self::$enrolmentStore ??= new DbEnrolmentStore();
    }

    public static function enrolments(): Enrolments
    {
        return self::$enrolments ??= new Enrolments(self::enrolmentStore(), self::courses(), null, null, self::lessons());
    }

    /** Forget the swapped stores; tests call this between cases. */
    public static function reset(): void
    {
        self::$store          = null;
        self::$courses        = null;
        self::$lessons        = null;
        self::$enrolmentStore = null;
        self::$enrolments     = null;
    }

    /**
     * The delete_item hook: a product that was a course takes its lessons and enrolments with it.
     */
    public static function onItemDeleted(mixed $itemId): void
    {
        if (self::courses()->find((int) $itemId) === null) {
            return;
        }
        CourseReview::real()->remove((int) $itemId);
        self::enrolments()->forgetCourse((int) $itemId);
    }

    public static function homeUrl(): string
    {
        return function_exists('osc_home_url') ? osc_home_url() : osc_base_url();
    }

    public static function languageField(): string
    {
        return function_exists('osc_language_field') ? osc_language_field() : '';
    }
}
