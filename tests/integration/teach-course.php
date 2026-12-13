<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The course details page and its save route against real core: the form, a new draft, errors that keep what was typed,
 * an edit, and every post that must be refused. Each request runs in a process of its own (lib/teach-child.php).
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/teach-course.php
 */

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
$lmsUploads = sys_get_temp_dir() . '/lms-teach-course-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@mkdir($lmsUploads . 'uploads', 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins, $lmsUploads): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
    exec('rm -rf ' . escapeshellarg($lmsUploads));
});
define('PLUGINS_PATH', $lmsPlugins);
define('CONTENT_PATH', $lmsUploads);
define('UPLOADS_PATH', CONTENT_PATH . 'uploads/');

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/teach-request.php';
require_once __DIR__ . '/lib/cover-request.php';

use mindstellar\listing\PhotoStore;
use mindstellar\lms\Course;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Courses;
use mindstellar\lms\DraftCover;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;

$database = 'osc_lms_teach_course_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
if (!function_exists('osc_base_path')) {
    function osc_base_path(): string
    {
        return ABS_PATH;
    }
}
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat    = lms_teacher_site($admin);
$closed = seed_category($admin, 'Closed to teachers');
foreach (array(
    'enableField#images@items' => '1',
    'numImages@items'          => '3',
    'maxSizeKb'                => '2048',
    'allowedExt'               => 'png,gif,jpg,jpeg,webp',
    'dimNormal'                => '640x480',
    'dimPreview'               => '480x340',
    'dimThumbnail'             => '240x200',
) as $name => $value) {
    osc_set_preference($name, $value);
}
// The kit sets the site's posting preferences in memory; the request processes read them from the database.
foreach (array('currency' => 'USD', 'enableField#f_price@items' => '1', 'moderate_items' => '0', 'logged_user_item_validation' => '0', 'items_wait_time' => '0', 'description_character_length' => '5000', 'language' => 'en_US') as $name => $value) {
    osc_set_preference($name, $value);
}
osc_set_preference('teacher_category_ids', (string) $cat, Plugin::PAGE);
scratchdb_forget_cache();
osc_reset_preferences();
Plugin::reset();

$boss  = api_admin_seed_admin($admin, 'boss');
$tess  = seed_user($admin, 'tess', 'tess@example.test');
$tara  = seed_user($admin, 'tara', 'tara@example.test');
$mo    = seed_user($admin, 'mo', 'mo@example.test');
foreach (array($tess, $tara) as $id) {
    lms_teacher_give($id, $boss);
}
$taraC = lms_teacher_draft($tara, $cat, 'Knife skills');
$live  = lms_teacher_draft($tess, $cat, 'Sourdough');
$approved = Plugin::courses()->find($live);
$approved->state = Course::LIVE;
Plugin::courses()->save($approved);
(new \mindstellar\listing\ListingService())->enable($live);
$given = seed_item($admin, $cat, $tess, 'Given by the admin', 9.0);
Plugin::courses()->create($given);
scratchdb_forget_cache();

$row     = static fn (int $id): array => (array) $admin->query("SELECT * FROM {$p}t_item WHERE pk_i_id = $id")->fetch_assoc();
$text    = static fn (int $id): array => (array) $admin->query("SELECT s_title, s_description FROM {$p}t_item_description WHERE fk_i_item_id = $id")->fetch_assoc();
$course  = static fn (int $id): ?Course => (new Courses(new KvStore()))->find($id);
$items   = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_item")->fetch_row()[0];
$photos  = static fn (int $id): int => count(PhotoStore::ofItems(array($id)));
$newest  = static fn (): int => (int) $admin->query("SELECT MAX(pk_i_id) FROM {$p}t_item")->fetch_row()[0];
$jpeg    = static function () use ($lmsUploads): array {
    $file = $lmsUploads . bin2hex(random_bytes(4)) . '.jpg';
    $img  = imagecreatetruecolor(1280, 720);
    imagefilledrectangle($img, 0, 0, 1279, 719, imagecolorallocate($img, 200, 120, 30));
    imagejpeg($img, $file, 80);

    return array('name' => 'cover.jpg', 'type' => 'image/jpeg', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($file));
};
$fields = static fn (array $extra = array()): array => $extra + array(
    'id' => '0', 'title' => 'Bread at home', 'description' => '<p>Six lessons on <b>flour</b>.</p>', 'category' => (string) $cat,
    'price' => '25', 'learn' => "Mix a dough\nShape a loaf", 'certificate' => '1',
);

harness_section('the new course form');
$r = teachc($tess, Routes::COURSE, '0');
pin('a teacher gets the form', 200, $r['status']);
check('it offers the allowed category and not the closed one', str_contains($r['body'], '>Courses</option>') && !str_contains($r['body'], 'Closed to teachers'), $r['body']);
check('it states the site\'s share', str_contains($r['body'], 'Planned share: 70 % of each sale, before tax.'), $r['body']);
check('it posts to the save route with a token and a hidden id of 0', str_contains($r['body'], 'name="id" value="0"') && str_contains($r['body'], 'CSRFToken') && str_contains($r['body'], 'multipart/form-data'), $r['body']);
check('the certificate is on by default and no Send for review button exists', str_contains($r['body'], 'name="certificate" value="1" checked') && !str_contains($r['body'], 'Send for review'));
osc_set_preference('teacher_share_percent', '55', Plugin::PAGE);
scratchdb_forget_cache();
check('the share follows the setting', str_contains(teachc($tess, Routes::COURSE, '0')['body'], 'Planned share: 55 % of each sale'));
osc_set_preference('teacher_share_percent', '70', Plugin::PAGE);
scratchdb_forget_cache();

harness_section('a new draft');
$before = $items();
$r      = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields());
pin('the post redirects', 302, $r['status']);
$id = $newest();
pin('one product was made', $before + 1, $items());
check('it says it is saved', in_array('The draft is saved.', $r['flash'], true), json_encode($r['flash']));
pin('it is the teacher\'s, disabled', array($tess, 0), array((int) $row($id)['fk_i_user_id'], (int) $row($id)['b_enabled']));
pin('with the typed title and the learn lines', array('Bread at home', array('Mix a dough', 'Shape a loaf'), Course::DRAFT, true), array($text($id)['s_title'], $course($id)?->learn, $course($id)?->state, $course($id)?->certificate));
check('a web post (not the admin path): the description keeps bold and loses nothing else', str_contains($text($id)['s_description'], '<b>flour</b>'), $text($id)['s_description']);
$r = teachc($tess, Routes::COURSES);
check('it shows in Courses I teach', str_contains($r['body'], 'Bread at home'), $r['body']);
$r = teachc($tess, Routes::COURSE, (string) $id);
check('and its details page has the values filled', $r['status'] === 200 && str_contains($r['body'], 'value="Bread at home"') && str_contains($r['body'], 'value="25"') && str_contains($r['body'], 'Mix a dough') && str_contains($r['body'], 'Planned share: <b>'), $r['body']);
check('with the Lessons tab as a link', str_contains($r['body'], 'teach/course/' . $id . '/outline') || str_contains($r['body'], 'lms-teach-outline'), $r['body']);

harness_section('errors keep what was typed');
$before = $items();
$r      = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('title' => '', 'price' => '25', 'category' => (string) $closed, 'description' => '<p>Kept <i>text</i></p>', 'learn' => "Kept one\nKept two")));
pin('the post goes back to the form', 302, $r['status']);
pin('no product was made', $before, $items());
pin('the refused fields are kept for the page', array('title', 'category'), is_array($r['kept']) ? array_keys($r['kept']['errors'] ?? array()) : null);
$page = teachc($tess, Routes::COURSE, '0', 'GET', true, array(), array(), (array) $r['kept']);
check('the page lists the fixes and keeps every typed value', $page['status'] === 200 && str_contains($page['body'], '2 things to fix') && str_contains($page['body'], 'value="25"') && str_contains($page['body'], 'Kept one') && str_contains($page['body'], 'Kept &lt;i&gt;text&lt;/i&gt;') && str_contains($page['body'], 'Add a title.'), $page['body']);
$stale = teachc($tess, Routes::COURSE, (string) $id, 'GET', true, array(), array(), (array) $r['kept']);
check('what was kept for another course is not shown on this one', !str_contains($stale['body'], 'Kept one') && !str_contains($stale['body'], 'things to fix'), $stale['body']);

$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('price' => '-5')));
pin('a negative price is refused with core\'s message and kept', array('price'), is_array($r['kept']) ? array_keys($r['kept']['errors'] ?? array()) : null);
pin('and still no product was made', $before, $items());

harness_section('edit an own draft');
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id, 'title' => 'Bread and butter', 'price' => '30', 'learn' => 'One thing', 'certificate' => '')));
pin('the save goes back to the details', 302, $r['status']);
pin('the values changed', array('Bread and butter', array('One thing'), false), array($text($id)['s_title'], $course($id)?->learn, $course($id)?->certificate));
check('the saved page shows 70 % of 30', str_contains(teachc($tess, Routes::COURSE, (string) $id)['body'], '21'), '');
pin('it is still a draft owned by the teacher', array(Course::DRAFT, $tess), array($course($id)?->state, (int) $row($id)['fk_i_user_id']));

harness_section('the photo');
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id, 'title' => 'Bread and butter')), $jpeg(), array(), $lmsUploads . 'uploads/');
pin('a draft JPG creates no public listing photo', array(302, 0), array($r['status'], $photos($id)));
check('and the page shows it', str_contains(teachc($tess, Routes::COURSE, (string) $id)['body'], 'data-photo-preview'));
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id, 'title' => 'Bread and butter')), $jpeg(), array(), $lmsUploads . 'uploads/');
pin('a replacement stays private', 0, $photos($id));
pin('only the owner can see a draft photo', [200, 404, 404], [
    lms_cover_request($id, $tess)['status'], lms_cover_request($id, $tara)['status'], lms_cover_request($id, 0)['status'],
]);

harness_section('posts that must be refused');
$snapshot = static fn (): array => array($items(), $text($id), $text($taraC), $text($live), $text($given), $course($live)?->state, $course($given)?->state);
$base     = $snapshot();
$r        = teachc($tess, Routes::COURSE_SAVE, '', 'POST', false, $fields(array('id' => (string) $id, 'title' => 'No token')));
check('no token: refused, nothing saved', !in_array('The draft is saved.', $r['flash'], true) && $snapshot() === $base && ($text($id)['s_title'] ?? '') === 'Bread and butter', json_encode(array($r['status'], $r['body'])));
$r = teachc($tess, Routes::COURSE_SAVE, '', 'GET', true, $fields(array('id' => (string) $id, 'title' => 'By GET')));
check('a GET to the save route changes nothing', $snapshot() === $base && ($text($id)['s_title'] ?? '') === 'Bread and butter', json_encode($r['status']));
foreach (array('another teacher\'s draft' => $taraC, 'an admin-made course' => $given, 'a course that is not there' => 999999) as $label => $other) {
    $r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $other, 'title' => 'Taken over', 'price' => '1', 'learn' => 'Mine')));
    pin($label . ': 404', 404, $r['status']);
    check($label . ': nothing changed', $snapshot() === $base && $course($other)?->learn !== array('Mine'), '');
}
$r = teachc($mo, Routes::COURSE_SAVE, '', 'POST', true, $fields());
check('a member: 404 and no product', $r['status'] === 404 && $snapshot() === $base, (string) $r['status']);
$r = teachc($mo, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id)));
check('a member posting to a draft: 404', $r['status'] === 404 && $snapshot() === $base, (string) $r['status']);
$r = teachc(0, Routes::COURSE_SAVE, '', 'POST', true, $fields());
check('signed out: sent to sign in, nothing made', $r['status'] === 302 && $snapshot() === $base, (string) $r['status']);
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id, 'user' => (string) $tara, 'fk_i_user_id' => (string) $tara, 'b_enabled' => '1', 'state' => 'live', 'seller' => (string) $tara)));
pin('posted owner, enabled and state fields change nothing', array($tess, 0, Course::DRAFT), array((int) $row($id)['fk_i_user_id'], (int) $row($id)['b_enabled'], $course($id)?->state));
check('another teacher\'s details page is still not theirs', teachc($tess, Routes::COURSE, (string) $taraC)['status'] === 404);

harness_section('send a complete draft and take it back');
$entry = Plugin::lessons()->create($id, Lesson::LESSON, 'Kneading');
$entry->body = '<p>Fold the dough.</p>';
Plugin::lessons()->save($entry);
$draft = $course($id);
$draft->sections = array(array('id' => Plugin::store()->nextId(), 'title' => 'First steps', 'items' => array($entry->id)));
Plugin::courses()->save($draft);
$r = teachc($tess, Routes::COURSE, (string) $id);
check('the details form offers a review', str_contains($r['body'], 'Send for review'));
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(array('id' => (string) $id, 'send' => '1')));
pin('send keeps the product hidden', array(302, 'waiting', 0), array($r['status'], $course($id)?->state, (int) $row($id)['b_enabled']));
foreach (array(Routes::COURSE, Routes::OUTLINE) as $route) {
    $r = teachc($tess, $route, (string) $id);
    check($route . ': the review date is shown', str_contains($r['body'], 'Waiting for review since '));
    check($route . ': a waiting course shows only the take-back action', str_contains($r['body'], 'Take it back to edit') && !str_contains($r['body'], 'Save draft') && !str_contains($r['body'], 'Save order'));
}
$withdraw = array('id' => (string) $id, 'do' => 'withdraw');
$r = teachc($tara, 'lms-teach-review', '', 'POST', true, $withdraw);
pin('another teacher cannot withdraw it', array(404, 'waiting'), array($r['status'], $course($id)?->state));
teachc($tess, 'lms-teach-review', '', 'POST', false, $withdraw);
pin('a token is required', 'waiting', $course($id)?->state);
$r = teachc($tess, 'lms-teach-review', '', 'POST', true, $withdraw);
pin('the owner takes it back', array(302, Course::DRAFT), array($r['status'], $course($id)?->state));

harness_section('a new cover stays private until first approval');
$review = CourseReview::real();
$teacher = \mindstellar\lms\Editor::teacher($tess);
$pendingKey = (new \mindstellar\lms\DraftStore(Plugin::store()))->cover($id);
$review->submit($teacher, $id);
pin('only the reviewing admin sees the submitted photo outside the teacher account', [200, 404],
    [lms_cover_request($id, 0, $boss)['status'], lms_cover_request($id, 0)['status']]);
$review->refuse($id, $boss, 'Change the title', $course($id)->submittedAt);
pin('refusal keeps the photo private', [0, 200, 404], [$photos($id), lms_cover_request($id, $tess)['status'], lms_cover_request($id, 0, $boss)['status']]);
$review->submit($teacher, $id);
$stop = static fn (\mindstellar\listing\event\ListingEnabling $event) => $event->veto('Wait');
$events = \mindstellar\boot\CoreServices::dispatcher();
$events->listen(\mindstellar\listing\event\ListingEnabling::class, $stop);
$result = $review->approve($id, $boss, $course($id)->submittedAt);
$events->remove(\mindstellar\listing\event\ListingEnabling::class, $stop);
check('a veto leaves no public files', !$result->ok && !$photos($id) && !glob(UPLOADS_PATH . '*/*_preview.*'));
$privateFile = DraftCover::path($id, $pendingKey);
if ($privateFile === null || !rename($privateFile, $privateFile . '.bak')) {
    throw new RuntimeException('Missing private photo fixture');
}
try {
    $result = $review->approve($id, $boss, $course($id)->submittedAt);
    pin('a missing cover leaves the course waiting and hidden', [false, Course::WAITING, 0, 0],
        [$result->ok, $course($id)->state, (int) $row($id)['b_enabled'], $photos($id)]);
} finally {
    rename($privateFile . '.bak', $privateFile);
}
osc_set_preference('item_photos_min', '2');
osc_reset_preferences();
$result = $review->approve($id, $boss, $course($id)->submittedAt);
check('approval respects a raised photo minimum without a price change', !$result->ok && !$photos($id));
osc_set_preference('item_photos_min', '1');
osc_reset_preferences();
$result = $review->approve($id, $boss, $course($id)->submittedAt, '29');
pin('first approval publishes exactly one photo', [true, 1, 1], [$result->ok, $photos($id), (int) $row($id)['b_enabled']]);
check('first approval closes the private preview and removes the file', $pendingKey !== ''
    && !file_exists(osc_plugin_data_path('lms') . $pendingKey) && lms_cover_request($id, $tess)['status'] === 404);

osc_set_preference('item_photos_min', '0');
osc_reset_preferences();

harness_section('the shop turns photos off during review');
$plain = lms_teacher_draft($tess, $cat, 'Bread without a photo');
$plainDraft = $course($plain);
$intro = Plugin::lessons()->create($plain, Lesson::LESSON, 'Starter');
$intro->body = '<p>Mix the ingredients.</p>';
Plugin::lessons()->save($intro);
$plainDraft->sections = [['id' => Plugin::store()->nextId(), 'title' => 'Basics', 'items' => [$intro->id]]];
Plugin::courses()->save($plainDraft);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(['id' => (string) $plain, 'send' => '1']), $jpeg(), [], UPLOADS_PATH);
$plainKey = (new \mindstellar\lms\DraftStore(Plugin::store()))->cover($plain);
check('the new submission has a private photo', DraftCover::path($plain, $plainKey) !== null);
osc_set_preference('enableField#images@items', '0');
osc_reset_preferences();
$r = teachc($tess, Routes::COURSE, '0');
check('the new course form hides photo upload when off', $r['status'] === 200 && !str_contains($r['body'], 'name="photo"'));
$result = $review->approve($plain, $boss, $course($plain)->submittedAt);
pin('approval drops the private cover when photos are off', [true, 0, null], [$result->ok, $photos($plain), DraftCover::path($plain, $plainKey)]);
osc_set_preference('enableField#images@items', '1');
osc_reset_preferences();

harness_section('a teacher edits a live course');
$changed = $fields(['id' => (string) $live, 'title' => 'New title']);
$cover = $jpeg();
$digest = hash_file('sha256', $cover['tmp_name']);
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changed, $cover, [], UPLOADS_PATH);
pin('the shop still shows the approved title', [302, 'Sourdough'], [$r['status'], $text($live)['s_title']]);
$draft = static fn (): array => (new KvStore())->get('lms_draft', 'c' . $live) ?? [];
$key = $draft()['product']['cover'] ?? '';
$private = osc_plugin_data_path('lms');
check('only the file name is stored', $key !== '' && basename($key) === $key);
check('pending covers are in private plugin data', is_file($private . $key) && !file_exists(UPLOADS_PATH . $key));
pin('a stored key is restricted to its course', null, DraftCover::path($taraC, $key));
$outside = dirname($private) . '/' . $key;
check('the same name exists outside the plugin folder', copy($private . $key, $outside) && is_file($outside));
pin('a stored key cannot point outside the cover folder', null, DraftCover::path($live, '../' . $key));
unlink($outside);
check('the draft holds no image bytes', strlen(json_encode($draft())) < 2048 && (new KvStore())->get('lms_draft', 'p' . $live) === null);
$image = lms_cover_request($live, $tess);
pin('the teacher receives the original cover', [200, $digest], [$image['status'], $image['body']]);
check('the image is never cached', in_array('Cache-Control: private, no-store', $image['sent'], true));
pin('a guest cannot see the cover', 404, lms_cover_request($live, 0)['status']);
pin('another teacher cannot see the cover', 404, lms_cover_request($live, $tara)['status']);
pin('an admin cannot see an unsent cover', 404, lms_cover_request($live, 0, $boss)['status']);
$fake = $jpeg();
file_put_contents($fake['tmp_name'], 'plain text');
pin('a non-image cannot be stored', null, DraftCover::store($live, $fake['tmp_name']));
pin('a non-image cannot become a working copy', null, DraftCover::workingCopy($fake['tmp_name']));
$r = teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changed, $fake, [], UPLOADS_PATH);
check('a fake JPG warns the teacher and keeps the valid cover', in_array('The photo could not be uploaded. Try again.', $r['flash'], true)
    && ($draft()['product']['cover'] ?? '') === $key);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changed, [], [], UPLOADS_PATH);
pin('saving text keeps the cover', $digest, lms_cover_request($live, $tess)['body']);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changed, $jpeg(), [], UPLOADS_PATH);
check('a replacement removes the previous file', $key !== '' && !file_exists($private . $key));
$key = $draft()['product']['cover'] ?? '';
$r = teachc($tess, Routes::COURSE, (string) $live);
check('the cover stays private', $photos($live) === 0 && str_contains($r['body'], 'lms-teach-cover') && !str_contains($r['body'], 'data:image/')
    && !str_contains($r['body'], $key));
check('the teacher sees the new title and can discard it', str_contains($r['body'], 'New title') && str_contains($r['body'], 'Discard changes'));
$r = teachc($tess, 'lms-teach-review', '', 'POST', true, array('id' => (string) $live, 'do' => 'discard'), [], [], UPLOADS_PATH);
pin('discard restores the live course', array(302, Course::LIVE), array($r['status'], $course($live)?->state));
$r = teachc($tess, Routes::COURSE, (string) $live);
check('discard removes the pending cover', $key !== '' && !file_exists($private . $key) && !str_contains($r['body'], 'lms-teach-cover'));
check('the new title is gone', str_contains($r['body'], 'Sourdough') && !str_contains($r['body'], 'New title'));

harness_section('review a cover');
$photoCourse = lms_teacher_draft($tess, $cat, 'Pastry');
$pastry = Plugin::courses()->find($photoCourse);
$pastry->state = Course::LIVE;
$intro = Plugin::lessons()->create($photoCourse, Lesson::LESSON, 'Pastry');
$intro->body = '<p>Roll out the dough.</p>';
Plugin::lessons()->save($intro);
$pastry->sections = [['id' => Plugin::store()->nextId(), 'title' => 'Basics', 'items' => [$intro->id]]];
Plugin::courses()->save($pastry);
(new \mindstellar\listing\ListingService())->enable($photoCourse);
$cover = $jpeg();
$digest = hash_file('sha256', $cover['tmp_name']);
$send = $fields(['id' => (string) $photoCourse, 'send' => '1']);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $send, $cover, [], UPLOADS_PATH);
$submitted = $course($photoCourse);
pin('the submission contains a cover', Course::WAITING_EDIT, $submitted->state);
$pending = (new KvStore())->get('lms_draft', 'c' . $photoCourse)['product']['cover'] ?? '';
$mod = api_admin_seed_admin($admin, 'mod', true);
$queue = Plugin::store()->get(CourseReview::GROUP, (string) $photoCourse);
Plugin::store()->set(CourseReview::GROUP, (string) $photoCourse, ['at' => 'stale'] + $queue);
pin('an old submission cannot expose the cover', 404, lms_cover_request($photoCourse, 0, $boss)['status']);
Plugin::store()->set(CourseReview::GROUP, (string) $photoCourse, $queue);
pin('an admin can preview the submitted cover', $digest, lms_cover_request($photoCourse, 0, $boss)['body']);
pin('a moderator cannot preview the submitted cover', 404, lms_cover_request($photoCourse, 0, $mod)['status']);
pin('the owner can preview while waiting', $digest, lms_cover_request($photoCourse, $tess)['body']);
$result = CourseReview::real()->approve($photoCourse, $boss, $submitted->submittedAt);
pin('approval applies the cover to the product', [true, 1], [$result->ok, $photos($photoCourse)]);
check('approval removes the private file', $pending !== '' && !file_exists($private . $pending));
pin('the preview closes', 404, lms_cover_request($photoCourse, 0, $boss)['status']);

harness_section('a refused draft stays private when the setting changes');
$entry = Plugin::lessons()->create($live, Lesson::LESSON, 'Rising');
$entry->body = '<p>Wait one hour.</p>';
Plugin::lessons()->save($entry);
$published = $course($live);
$published->sections = array(array('id' => Plugin::store()->nextId(), 'title' => 'Next steps', 'items' => array($entry->id)));
Plugin::courses()->save($published);
$changes = $fields(array('id' => (string) $live, 'title' => 'Sourdough for beginners'));
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changes + array('send' => '1'));
$pending = $course($live);
check('the edit waits', $pending->state === Course::WAITING_EDIT);
osc_set_preference('teacher_live_edits', 'live', Plugin::PAGE);
$decision = CourseReview::real()->refuse($live, $boss, 'Check <b>title</b> & price', $pending->submittedAt);
check('the admin refuses the waiting edit', $decision->ok);
$r = teachc($tess, Routes::COURSE, (string) $live);
check('refusal offers resubmission and discard', str_contains($r['body'], 'Check title &amp; price')
    && str_contains($r['body'], 'name="send"') && str_contains($r['body'], 'Discard changes') && !str_contains($r['body'], 'name="publish"'));
$r = teachc($tara, 'lms-teach-review', '', 'POST', true, ['id' => $live, 'do' => 'discard']);
pin('foreign discard returns 404', 404, $r['status']);
foreach (['wait', 'live'] as $mode) {
    osc_set_preference('teacher_live_edits', $mode, Plugin::PAGE);
    foreach ([$tara, $tess] as $actor) {
        $r = teachc($actor, Routes::COURSE_SAVE, '', 'POST', true, ['publish' => '1', 'title' => 'Wrong'] + $changes);
        pin('obsolete publish request returns 404 in ' . $mode, 404, $r['status']);
    }
    pin('the shop keeps the old title', 'Sourdough', $text($live)['s_title']);
    $r = teachc($tess, Routes::COURSE, (string) $live);
    check('the edit and refusal note stay intact', str_contains($r['body'], 'Sourdough for beginners') && str_contains($r['body'], 'Check title &amp; price'));
}
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $changes + ['send' => '1']);
$pending = $course($live);
pin('resubmission does not publish', 'Sourdough', $text($live)['s_title']);
check('an admin must approve the edit', CourseReview::real()->approve($live, $boss, $pending->submittedAt)->ok);
pin('approved title', 'Sourdough for beginners', $text($live)['s_title']);

$stale = $fields(['id' => (string) $live, 'title' => 'Not approved']);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $stale + ['send' => '1']);
pin('a stale send button cannot publish', 'Sourdough for beginners', $text($live)['s_title']);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $stale + ['private_copy' => '1']);
pin('a stale draft save cannot publish', 'Sourdough for beginners', $text($live)['s_title']);
teachc($tess, Routes::COURSE_SAVE, '', 'POST', true, $fields(['id' => (string) $live, 'title' => 'Unexpected files']), ['dg_files' => ['error' => [UPLOAD_ERR_OK]]]);
pin('only a cover photo may accompany the form', 'Sourdough for beginners', $text($live)['s_title']);

harness_section('private cover files');
$source = $jpeg()['tmp_name'];
$working = DraftCover::workingCopy($source);
check('working copies are in private plugin data', $working !== null && dirname($working) . '/' === $private && is_file($working));
if ($working !== null) {
    unlink($working);
}
$cover = DraftCover::store($live, $source);
$other = $private . 'cover-' . $live . '-' . bin2hex(random_bytes(16)) . '.image';
symlink($source, $other);
pin('a stored symlink is never read', null, DraftCover::path($live, basename($other)));
$unrelated = $private . 'other.image';
file_put_contents($unrelated, 'keep');
Plugin::uninstall();
check('uninstall removes pending covers only', $cover !== null && !file_exists($private . $cover) && is_link($other) && is_file($source) && is_file($unrelated));
unlink($other);

exit(harness_result());
