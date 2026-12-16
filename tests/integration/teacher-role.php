<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The teacher role against real core: the plugin registers it, who holds it, who owns which course, the
 * draft that needs approval, and the plugin's core version check.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teacher-role.php
 */

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as "lms".
$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
});
define('PLUGINS_PATH', $lmsPlugins);

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\container\Container;
use mindstellar\listing\ListingEnableVetoException;
use mindstellar\listing\ListingService;
use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\market\Compatibility;
use mindstellar\user\role\UserRoles;
use mindstellar\user\role\UserRoleStore;

$database = 'osc_lms_teacher_role_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
// Another plugin's role, so a user can hold one that is not the teacher's.
osc_add_hook(UserRoles::HOOK, static function (): void {
    osc_register_user_role('employer', array('label' => 'Employer', 'plugin' => 'Jobs'));
});
$cat  = lms_teacher_site($admin);
$boss = api_admin_seed_admin($admin, 'boss');
Plugin::reset();

harness_section('the plugin registers the role');
$role = Container::root()->get(UserRoles::class)->get(Role::ID);
check('loading the plugin registers teacher', $role !== null);
pin('it posts products, is public and comes from the LMS', array(true, true, 'LMS'), array($role?->postsProducts, $role?->public, $role?->plugin));
pin('its words', array('Teacher', 'Make and sell your own courses.', 'Go to Teaching', 'What you teach and for how long.'), array($role?->label(), $role?->about(), $role?->linkLabel(), $role?->noteHint()));
pin('its link is the Teaching home', osc_route_url(Role::HOME), $role?->link());
check('which names that route', str_contains((string) $role?->link(), Role::HOME), (string) $role?->link());

harness_section('who holds it');
$tess     = seed_user($admin, 'tess', 'tess@example.test');
$tara     = seed_user($admin, 'tara', 'tara@example.test');
$abe      = seed_user($admin, 'abe', 'abe@example.test');
$rex      = seed_user($admin, 'rex', 'rex@example.test');
$tim      = seed_user($admin, 'tim', 'tim@example.test');
$bob      = seed_user($admin, 'bob', 'bob@example.test', 1, 0);
$una      = seed_user($admin, 'una', 'una@example.test', 0, 1);
$emma     = seed_user($admin, 'emma', 'emma@example.test');
$both     = seed_user($admin, 'bea', 'bea@example.test');
$member   = seed_user($admin, 'mo', 'mo@example.test');
$store    = new UserRoleStore();
foreach (array($tess, $tara, $tim, $bob, $una, $both) as $id) {
    lms_teacher_give($id, $boss);
}
$store->put($abe, Role::ID, UserRoleStore::ASKED, 'Please', '2026-12-01 10:00:00');
$store->put($rex, Role::ID, UserRoleStore::REFUSED, 'No', '2026-12-01 10:00:00');
$store->put($emma, 'employer', UserRoleStore::HELD, null, '2026-12-01 10:00:00');
$store->put($both, 'employer', UserRoleStore::HELD, null, '2026-12-01 10:00:00');
check('a held row makes osc_user_has_role true', osc_user_has_role(Role::ID, $tess));

// Their courses, made before the role is taken from tim.
$tessDraft  = lms_teacher_draft($tess, $cat, 'Bread at home');
$tessLive   = lms_teacher_draft($tess, $cat, 'Sourdough');
$taraDraft  = lms_teacher_draft($tara, $cat, 'Knife skills');
$timDraft   = lms_teacher_draft($tim, $cat, 'Pasta');
$bothDraft  = lms_teacher_draft($both, $cat, 'Hiring a baker');
$given      = seed_item($admin, $cat, $tess, 'Given by the admin', 9.0);
$noOwner    = seed_item($admin, $cat, null, 'School course', 9.0);
$notCourse  = seed_item($admin, $cat, $tess, 'A plain product', 9.0);
$memberGift = seed_item($admin, $cat, $member, 'Given to a member', 9.0);
$gone       = lms_teacher_draft($tess, $cat, 'Deleted later');
$courses    = Plugin::courses();
foreach (array($given, $noOwner, $memberGift) as $id) {
    $courses->create($id);
}
lms_teacher_take($tim, $boss);
$admin->query("DELETE FROM {$p}t_item WHERE pk_i_id = {$gone}");
scratchdb_forget_cache();

$posted = (array) $admin->query("SELECT b_enabled, fk_i_user_id FROM {$p}t_item WHERE pk_i_id = {$tessDraft}")->fetch_assoc();
pin('a holder posts a product as teacher: disabled and theirs', array('b_enabled' => '0', 'fk_i_user_id' => (string) $tess), $posted);

$policy = TeacherPolicy::real();
$draft  = static fn (int $id): Course => (new Courses(new KvStore()))->find($id);
$cases  = array(
    'a holder'                    => array($tess, $tessDraft, true),
    'a holder of two roles'       => array($both, $bothDraft, true),
    'a user whose role is asked'  => array($abe, 0, false),
    'a user who was refused'      => array($rex, 0, false),
    'a user whose role was taken' => array($tim, $timDraft, false),
    'a blocked account'           => array($bob, 0, false),
    'an account not confirmed'    => array($una, 0, false),
    'a holder of another role'    => array($emma, 0, false),
    'user id 0'                   => array(0, $tessDraft, false),
);
foreach ($cases as $label => [$user, $course, $yes]) {
    pin($label . ': isTeacher', $yes, $policy->isTeacher($user));
    if ($course > 0) {
        pin($label . ': mayEdit on their draft', $yes, $policy->mayEdit($user, $draft($course)));
    }
}
osc_set_preference('site_mode', 'classifieds');
osc_reset_preferences();
pin('a holder on a site that is not a shop: isTeacher', false, $policy->isTeacher($tess));
osc_set_preference('site_mode', 'shop');
osc_reset_preferences();
pin('back in shop mode: isTeacher', true, $policy->isTeacher($tess));
check('owns is about the row, not the role: a user whose role was taken still owns the course', $policy->owns($tim, $timDraft));
check('but user id 0 owns nothing', !$policy->owns(0, $tessDraft));

harness_section('who owns a course');
pin('an own course', true, $policy->owns($tess, $tessDraft));
pin('another teacher\'s course', false, $policy->owns($tess, $taraDraft));
pin('an admin-made course with no owner', false, $policy->owns($tess, $noOwner));
pin('a product of theirs that is not a course', false, $policy->owns($tess, $notCourse));
pin('a deleted product whose course row is still there', array(true, false), array($courses->find($gone) !== null, $policy->owns($tess, $gone)));
pin('an id that never was', false, $policy->owns($tess, 999999));
$_GET['fk_i_user_id'] = $_POST['fk_i_user_id'] = $_REQUEST['fk_i_user_id'] = (string) $tara;
$_GET['userId']       = $_POST['userId'] = $_REQUEST['userId'] = (string) $tara;
pin('the owner comes from the row even when the request names another user', array(false, true), array($policy->owns($tara, $tessDraft), $policy->owns($tess, $tessDraft)));
unset($_GET['fk_i_user_id'], $_POST['fk_i_user_id'], $_REQUEST['fk_i_user_id'], $_GET['userId'], $_POST['userId'], $_REQUEST['userId']);

harness_section('mayEdit and the state');
pin('an own draft', true, $policy->mayEdit($tess, $draft($tessDraft)));
pin('another teacher\'s draft', false, $policy->mayEdit($tess, $draft($taraDraft)));
pin('an own course with no state (given by the admin)', false, $policy->mayEdit($tess, $draft($given)));
$asDraft = $draft($given);
$asDraft->state = Course::DRAFT;
pin('a course handed in as a draft is still checked for its owner', false, $policy->mayEdit($tara, $asDraft));

harness_section('enabling the product cannot bypass approval');
$lessons = new Lessons(Plugin::store());
$lesson  = $lessons->create($tessLive, 'lesson', 'Starter');
$withOutline = $draft($tessLive);
$withOutline->sections = array(array('id' => Plugin::store()->nextId(), 'title' => 'Week one', 'items' => array($lesson->id)));
$withOutline->learn    = array('Feed a starter');
$courses->save($withOutline);
$enabled = [];
osc_add_hook('enable_item', static function ($id) use (&$enabled): void {
    $enabled[] = (int) $id;
});
$reason = static function (int $id): string {
    try {
        (new ListingService())->enable($id);
    } catch (ListingEnableVetoException $e) {
        return $e->getMessage();
    }

    return '';
};
$message = $reason($tessLive);
check('an unsent course must be submitted first', str_contains($message, 'submit this draft') && !str_contains($message, 'Waiting'));
$withOutline->sendForReview('2026-12-09 12:00:00');
$courses->save($withOutline);
check('a waiting course directs the admin to the review queue', str_contains($reason($tessLive), 'LMS → Courses → Waiting'));
$withOutline->returnToTeacher('Add a lesson');
$courses->save($withOutline);
$message = $reason($tessLive);
check('a refused course must be resubmitted', str_contains($message, 'resubmit') && !str_contains($message, 'Waiting'));
$withOutline->returnToTeacher();
$courses->save($withOutline);
pin('no publication hooks or alerts run', [], $enabled);
$after = $draft($tessLive);
pin('the course still needs approval', Course::DRAFT, $after->state);
pin('and keeps its outline and points', array(array($lesson->id), array('Feed a starter')), array($after->lessonIds(), $after->learn));
pin('the teacher can edit the draft', true, $policy->mayEdit($tess, $after));
pin('the product stays off in the database', '0', (string) $admin->query("SELECT b_enabled FROM {$p}t_item WHERE pk_i_id = {$tessLive}")->fetch_row()[0]);
$admin->query("UPDATE {$p}t_item SET b_enabled = 0 WHERE pk_i_id = {$noOwner}");
scratchdb_forget_cache();
$before = $courses->find($noOwner)->toArray();
check('an admin-made course is enabled', (new ListingService())->enable($noOwner));
pin('an ordinary enable still fires its hook once', [$noOwner], $enabled);
pin('and its course is unchanged', $before, $courses->find($noOwner)->toArray());
pin('a draft whose product is still off stays a draft', Course::DRAFT, $draft($tessDraft)->state);

harness_section('a draft enabled by hand before course review existed');
$admin->query("UPDATE {$p}t_item SET b_enabled = 1 WHERE pk_i_id = {$tessLive}");
scratchdb_forget_cache();
$changed = (new ListingService())->enable($tessLive);
pin('an already enabled product repeats the hook without a veto', [true, [$noOwner, $tessLive]], [$changed, $enabled]);
pin('the upgrade preserves the product flag', '1', (string) $admin->query("SELECT b_enabled FROM {$p}t_item WHERE pk_i_id = {$tessLive}")->fetch_row()[0]);
pin('an old product flag does not grant course approval', Course::DRAFT, $draft($tessLive)->state);

harness_section('the closed area');
pin('a holder is not closed', false, $policy->closed($tess));
pin('a user whose role was taken and who owns a course is', true, $policy->closed($tim));
pin('a member the admin gave a course to is not', false, $policy->closed($member));
pin('a user with no course is not', false, $policy->closed($rex));
pin('user id 0 is not', false, $policy->closed(0));

harness_section('the courses of a teacher');
pin('newest first, only their courses, the one the admin gave them too', array($given, $tessLive, $tessDraft), array_keys($policy->coursesOf($tess)));
pin('nobody has none', array(), $policy->coursesOf(0));
$many  = seed_user($admin, 'many', 'many@example.test');
$few   = seed_user($admin, 'few', 'few@example.test');
$make  = static function (int $user, int $n) use ($admin, $cat, $courses): void {
    for ($i = 0; $i < $n; $i++) {
        $courses->create(seed_item($admin, $cat, $user, 'Course ' . $i, 5.0));
    }
};
$make($few, 3);
$make($many, 30);
scratchdb_forget_cache();
$fresh = TeacherPolicy::real();
$fewQ  = harness_query_count(static fn () => $fresh->coursesOf($few));
$manyQ = harness_query_count(static fn () => $fresh->coursesOf($many));
pin('the same number of queries for 3 and for 30 courses', $fewQ, $manyQ);
check('and it is a small fixed number', $manyQ > 0 && $manyQ <= 2, (string) $manyQ);
pin('all 30 come back', 30, count($fresh->coursesOf($many)));

harness_section('the plugin\'s core version');
$info = Plugins::getInfo('lms/index.php');
pin('it needs Shopclass 7.2.0.beta2', '7.2.0.beta2', $info['requires'] ?? null);
foreach (array('7.1.9' => true, '7.2.0.dev11' => false, '7.2.0.beta1' => false, '7.2.0.beta2' => false, '7.2.0' => false) as $core => $blocked) {
    pin('core ' . $core . ($blocked ? ' is blocked' : ' is fine'), $blocked, Compatibility::evaluate($info, $core, PHP_VERSION)['blocked']);
}

exit(harness_result());
