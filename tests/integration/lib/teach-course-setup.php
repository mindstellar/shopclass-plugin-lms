<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * What the details form needs in a teach-child.php process. teach-child.php loads it after the plugin when
 * LMS_CHILD_SETUP names it: a photo upload (LMS_UPLOAD, a $_FILES entry as JSON, with the uploads folder in LMS_UPLOADS)
 * and the values a refused form left for the page (LMS_KEPT, as JSON). It prints what the form left behind
 * as a line starting "LMS_KEPT".
 */

use mindstellar\lms\CourseDetails;
use mindstellar\lms\Teacher\DetailsActions;
use mindstellar\lms\Teacher\Routes;

if (is_string($uploads = getenv('LMS_UPLOADS')) && $uploads !== '' && !defined('UPLOADS_PATH')) {
    define('UPLOADS_PATH', $uploads);
}
if (!function_exists('osc_base_path')) {
    function osc_base_path()
    {
        return ABS_PATH;
    }
}
if (is_string($upload = getenv('LMS_UPLOAD')) && $upload !== '') {
    $file = json_decode($upload, true);
    $_FILES = isset($file['dg_files']) ? $file : ['photo' => $file];
    // The test's file was not sent by PHP, so the save route runs with an upload check that accepts any file.
    osc_remove_hook(Routes::COURSE_SAVE, array(DetailsActions::class, 'handle'));
    osc_add_hook(Routes::COURSE_SAVE, static function (): void {
        (new DetailsActions(CourseDetails::real(), static fn () => osc_csrf_check(), static fn (string $path): bool => is_file($path)))->respond();
    });
}
$formKey = in_array($route, array(Routes::LESSON, Routes::QUIZ, Routes::CONTENT_SAVE), true) ? 'lms_teach_content' : 'lms_teach_form';
if (is_string($kept = getenv('LMS_KEPT')) && $kept !== '') {
    Session::getInstance()->_set($formKey, json_decode($kept, true));
}
register_shutdown_function(static function () use ($formKey): void {
    register_shutdown_function(static function () use ($formKey): void {
        echo 'LMS_KEPT ' . json_encode(Session::getInstance()->_get($formKey)) . "\n";
    });
});
