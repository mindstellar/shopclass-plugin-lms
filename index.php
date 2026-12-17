<?php
/*
Plugin Name: LMS
Plugin URI: https://github.com/mindstellar/shopclass-plugin-lms
Description: Sell courses from your shop. Build sections, lessons with video links and files, and quizzes. Students enrol by buying the course, or with one click when it is free, follow their progress, pass the quizzes and get a certificate.
Version: 1.0.0-beta5
Author: Navjot Tomer (Mindstellar)
Author URI: https://mindstellar.com
Short Name: lms
Requires Shopclass: 7.2.0.beta2
Tested up to: 7.2
Requires PHP: 8.2
Support URI: https://github.com/mindstellar/shopclass-plugin-lms/issues
Modes: shop
*/

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use mindstellar\boot\CoreServices;
use mindstellar\listing\ListingInput;
use mindstellar\listing\event\ListingEnabling;
use mindstellar\seo\event\ListingTypesCollecting;
use mindstellar\lms\Admin\CourseNotices;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Api;
use mindstellar\lms\DraftCover;
use mindstellar\lms\Earnings\Ledger;
use mindstellar\lms\Files;
use mindstellar\lms\Front\Actions;
use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\CourseBox;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Front\TeacherPage;
use mindstellar\lms\Plugin;
use mindstellar\lms\Privacy;
use mindstellar\lms\Shop\Cart;
use mindstellar\lms\Shop\Orders;
use mindstellar\lms\Shop\Receipt;
use mindstellar\lms\Teacher\ReviewActions;
use mindstellar\lms\StructuredData;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\Routes as TeacherRoutes;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\lms\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

osc_register_plugin(osc_plugin_path(__FILE__), array(Plugin::class, 'install'));
osc_add_hook(osc_plugin_path(__FILE__) . '_uninstall', array(Plugin::class, 'uninstall'));

// A manual plugin update can arrive before the core update that protects teacher drafts.
if (!function_exists('osc_register_user_role') || !class_exists(ListingEnabling::class) || !method_exists(ListingInput::class, 'withPrivatePhotos')) {
    osc_add_hook('admin_page_header', static function (): void {
        echo '<div class="flashmessage flashmessage-warning" role="status">'
            . osc_esc_html(__('LMS needs Shopclass 7.2.0.beta2 or later with shop mode and is switched off. Update Shopclass to use it.', 'lms'))
            . '</div>';
    }, 10);

    return;
}

osc_register_settings_page(Plugin::PAGE, require __DIR__ . '/settings.php');
osc_add_hook(osc_plugin_path(__FILE__) . '_configure', static function () {
    osc_redirect_to(osc_route_admin_url(Screens::COURSES));
});

// An update ships new migrations; they run on the first request after it.
osc_add_hook('init', array(Plugin::class, 'upgrade'));
osc_add_hook('init_admin', array(Plugin::class, 'upgrade'));

osc_add_hook('delete_item', array(Plugin::class, 'onItemDeleted'), 10);

if (class_exists(ListingTypesCollecting::class)) {
    CoreServices::dispatcher()->listen(ListingTypesCollecting::class, array(StructuredData::class, 'register'));
}

// Course approval runs before the shop enables the product.
CourseNotices::register();
osc_add_hook('register_user_roles', array(Role::class, 'register'));
CoreServices::dispatcher()->listen(ListingEnabling::class, array(Role::class, 'beforeEnable'));

// A user's enrolments go into their personal data export and are removed with the account.
osc_add_filter('personal_data_export', array(Privacy::class, 'export'));
osc_add_hook('delete_user', array(Privacy::class, 'erase'));

foreach (array(
    Screens::COURSES  => 'admin/courses.php',
    Screens::COURSE   => 'admin/course.php',
    Screens::LESSON   => 'admin/lesson.php',
    Screens::QUIZ     => 'admin/quiz.php',
    Screens::REVIEW   => 'admin/review.php',
    Screens::PREVIEW  => 'admin/preview.php',
    Screens::STUDENTS => 'admin/students.php',
    Screens::TEACHERS => 'admin/teachers.php',
) as $lmsRoute => $lmsFile) {
    osc_add_route($lmsRoute, str_replace('-', '/', $lmsRoute), str_replace('-', '/', $lmsRoute), osc_plugin_folder(__FILE__) . $lmsFile);
}
osc_add_hook('init_admin', array(Screens::class, 'handlePost'));
osc_add_hook('init_admin', array(Screens::class, 'download'));
osc_add_hook('admin_menu_init', array(Screens::class, 'menu'));
osc_add_hook('init_admin', array(Screens::class, 'pages'));

// The shop: paid, refunded and cancelled orders, the cart and the receipt.
Orders::register();
// A teacher's share of each paid course line, reversed on a refund, cancel or credit note.
Ledger::register();
Cart::register();
Receipt::register();

// The student pages, the lesson gate and the theme blocks.
Routes::register(osc_plugin_folder(__FILE__));
Files::register();
Api::register();
CourseBox::register();
ContinueLearning::register();
Pages::register();
Actions::register();
TeacherPage::register(osc_plugin_folder(__FILE__));

// The teacher pages under teach/ and the menu entries of a teacher.
TeacherRoutes::register(osc_plugin_folder(__FILE__));
ReviewActions::register();
DraftCover::register();

if (!function_exists('lms_course_outline')) {
    /**
     * For themes: the title and public outline of a course that is on the shop, or null.
     * Rows carry id, title, type, kind (video, read, quiz), questions, seconds, preview and drip; never a lesson's content.
     *
     * @return array{title:string,sections:list<array<string,mixed>>}|null
     */
    function lms_course_outline(int $itemId): ?array
    {
        return CourseBox::outline($itemId);
    }
}
