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

require_once $lmsCore . '/tests/lib/mail-recorder.php';
if (!function_exists('osc_translations_path')) {
    function osc_translations_path(): string
    {
        return ABS_PATH . 'oc-content/languages/';
    }
}
if (!function_exists('osc_themes_path')) {
    function osc_themes_path(): string
    {
        return PLUGINS_PATH . 'themes/';
    }
}
test_record_mail();
osc_set_preference('mailserver_mail_from', 'site@example.test');
osc_set_preference('mailserver_name_from', 'Site');
osc_set_preference('admin_review_mail', 'each');
osc_reset_preferences();
