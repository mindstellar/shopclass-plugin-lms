<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Teachers through real code: the plugin registers its role, a full admin gives it, and a teacher posts a product
 * as the role with a draft course on it. Load it after boot.php, on a site made with lms_boot().
 */

require_once $lmsCore . '/tests/lib/role-kit.php';

use mindstellar\auth\Actor;
use mindstellar\container\Container;
use mindstellar\listing\ListingInput;
use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Role;
use mindstellar\user\role\RolePolicy;
use mindstellar\user\role\RoleService;

const LMS_TEACHER_IP = '192.0.2.40';

/**
 * What a role post needs on the site: a language, the currency, a country and a course category.
 * Loads the plugin, so its own role hook is the one core fires. Returns the category id.
 */
function lms_teacher_site(mysqli $admin): int
{
    $locale = seed_locale($admin);
    seed_currency($admin);
    seed_country($admin, 'US', 'United States');
    $cat = seed_category($admin, 'Courses', null, $locale);
    foreach (array(
        'currency'                     => 'USD',
        'enableField#f_price@items'    => '1',
        'moderate_items'               => '0',
        'logged_user_item_validation'  => '0',
        'items_wait_time'              => '0',
        'description_character_length' => '5000',
        'language'                     => 'en_US',
    ) as $name => $value) {
        Preference::getInstance()->set($name, $value);
    }
    scratchdb_forget_cache();
    osc_reset_preferences();
    $_SERVER['REMOTE_ADDR'] = LMS_TEACHER_IP;
    lms_load_plugin();
    lms_teacher_roles();

    return $cat;
}

/** A fresh role registry and services, so the next read fires the hooks that are added now. */
function lms_teacher_roles(): void
{
    role_kit_reset();
}

/** Give the teacher role, as a full admin does on the user's edit page. */
function lms_teacher_give(int $userId, int $adminId): void
{
    Container::root()->get(RoleService::class)->give($userId, Role::ID, Actor::admin($adminId, LMS_TEACHER_IP));
    Container::root()->get(RolePolicy::class)->forget($userId);
}

/** Take the teacher role away, as a full admin does. */
function lms_teacher_take(int $userId, int $adminId): void
{
    Container::root()->get(RoleService::class)->take($userId, Role::ID, Actor::admin($adminId, LMS_TEACHER_IP));
    Container::root()->get(RolePolicy::class)->forget($userId);
}

/** A product the user posts as a teacher: disabled, owned by them, the role recorded. */
function lms_teacher_post(int $userId, int $categoryId, string $title): int
{
    $actor = Actor::user($userId, LMS_TEACHER_IP)->postingAs(Role::ID);
    $form  = array(
        'catId'        => (string) $categoryId,
        'countryId'    => 'US',
        'country'      => 'United States',
        'title'        => array('en_US' => $title),
        'description'  => array('en_US' => 'Lessons on ' . $title . '.'),
        'price'        => '25',
        'product'      => array('sell' => '1'),
        'contactName'  => 'Teacher',
        'contactEmail' => 'teacher@example.test',
    );

    return (new ListingService())->create(ListingInput::fromArray($form, $actor, true), $actor)->id();
}

/** A teacher's draft course: the product posted as the role and its course row with state draft. */
function lms_teacher_draft(int $userId, int $categoryId, string $title): int
{
    $id     = lms_teacher_post($userId, $categoryId, $title);
    $course = new Course($id, false, array(), '', array(), Course::DRAFT);
    Plugin::courses()->save($course);

    return $id;
}
