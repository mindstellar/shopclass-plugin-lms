<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * A teacher's course details against real core in shop mode: the draft product and its course row, what a post
 * may not set, price, description, photo, and who may change which course.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/course-details.php
 */

$cdRoot = sys_get_temp_dir() . '/lms-course-details-' . getmypid() . '/';
@mkdir($cdRoot . 'uploads', 0700, true);
register_shutdown_function(static function () use ($cdRoot): void {
    exec('rm -rf ' . escapeshellarg($cdRoot));
});
define('CONTENT_PATH', $cdRoot);
define('UPLOADS_PATH', $cdRoot . 'uploads/');

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/route-url.php';
require_once __DIR__ . '/lib/teacher-kit.php';

use mindstellar\listing\ListingRole;
use mindstellar\listing\PhotoStore;
use mindstellar\listing\VariantStore;
use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\Courses;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\KvStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;
use mindstellar\moderation\ListingApproval;
use mindstellar\moderation\ListingReviewQuery;
use mindstellar\user\role\UserRoleStore;

$database = 'osc_lms_course_details_' . getmypid();
$admin    = lms_boot($database);
if (!function_exists('osc_base_path')) {
    // The photo service names a stored photo's folder from it; the scratch site has no hDefines.php.
    function osc_base_path()
    {
        return ABS_PATH;
    }
}
ini_set('display_errors', 'stderr');
$p = DB_TABLE_PREFIX;

Plugin::upgrade();
$cat     = lms_teacher_site($admin);
$cooking = seed_category($admin, 'Cooking');
$closed  = seed_category($admin, 'Closed');
foreach (array(
    'moderate_admin_post'       => '1',
    'moderate_admin_edit'       => '1',
    'notify_new_item'           => '1',
    'enableField#images@items'  => '1',
    'numImages@items'           => '3',
    'maxSizeKb'                 => '2048',
    'allowedExt'                => 'png,gif,jpg,jpeg,webp',
    'dimNormal'                 => '640x480',
    'dimPreview'                => '480x340',
    'dimThumbnail'              => '240x200',
) as $name => $value) {
    Preference::getInstance()->set($name, $value);
}
osc_set_preference('teacher_category_ids', $cat . ',' . $cooking, Plugin::PAGE);
scratchdb_forget_cache();
osc_reset_preferences();
Plugin::reset();

$boss   = api_admin_seed_admin($admin, 'boss');
$tess   = seed_user($admin, 'tess', 'tess@example.test');
$tara   = seed_user($admin, 'tara', 'tara@example.test');
$abe    = seed_user($admin, 'abe', 'abe@example.test');
$member = seed_user($admin, 'mo', 'mo@example.test');
lms_teacher_give($tess, $boss);
lms_teacher_give($tara, $boss);
(new UserRoleStore())->put($abe, Role::ID, UserRoleStore::ASKED, 'Please', '2026-12-01 10:00:00');

$fired = array('hook_email_admin_new_item' => 0, 'hook_email_item_validation' => 0, 'hook_email_admin_edited_item' => 0);
foreach (array_keys($fired) as $hook) {
    osc_add_hook($hook, static function () use (&$fired, $hook): void {
        $fired[$hook]++;
    });
}

$jpeg = static function (int $width = 1280, int $height = 720) use ($cdRoot): string {
    $file = $cdRoot . bin2hex(random_bytes(4)) . '.jpg';
    $img  = imagecreatetruecolor($width, $height);
    imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, imagecolorallocate($img, 200, 120, 30));
    imagejpeg($img, $file, 80);

    return $file;
};
$fakeJpeg = static function () use ($cdRoot): string {
    $file = $cdRoot . bin2hex(random_bytes(4)) . '.jpg';
    file_put_contents($file, "<?php echo 'not an image';");

    return $file;
};

$details = CourseDetails::real();
$in      = static fn (array $extra = array()): array => $extra + array(
    'title'       => 'Bread at home',
    'description' => '<p>Six lessons on flour, water, salt and time.</p>',
    'category'    => $cat,
    'price'       => '25',
    'learn'       => "Mix a dough\n\nShape a loaf\n",
    'certificate' => true,
    'photo'       => null,
);
$row    = static fn (int $id): array => (array) $admin->query("SELECT * FROM {$p}t_item WHERE pk_i_id = $id")->fetch_assoc();
$text   = static fn (int $id): array => (array) $admin->query("SELECT s_title, s_description FROM {$p}t_item_description WHERE fk_i_item_id = $id")->fetch_assoc();
$items  = static fn (): int => (int) $admin->query("SELECT COUNT(*) FROM {$p}t_item")->fetch_row()[0];
$fresh  = static fn (int $id): ?Course => (new Courses(new KvStore()))->find($id);
$photos = static fn (int $id): array => array_map(static fn (array $r): int => (int) $r['pk_i_id'], PhotoStore::ofItems(array($id)));
$as     = static fn (int $user): Editor => Editor::teacher($user);

harness_section('a teacher makes a draft');
$waiting = ListingReviewQuery::waiting();
$made    = $details->create($as($tess), $in(array('photo' => $jpeg())));
pin('it is added', array(true, EditResult::ADDED, array()), array($made->ok, $made->code, $made->errors));
$id    = $made->courseId;
$saved = $row($id);
pin('the product is disabled and the teacher\'s', array('0', (string) $tess), array($saved['b_enabled'] ?? null, $saved['fk_i_user_id'] ?? null));
pin('the role is recorded', Role::ID, ListingRole::of($id));
pin('title, description, category, price and currency', array('Bread at home', '<p>Six lessons on flour, water, salt and time.</p>', (string) $cat, (string) (25 * 1000000), 'USD'), array($text($id)['s_title'] ?? '', $text($id)['s_description'] ?? '', $saved['fk_i_category_id'], $saved['i_price'], $saved['fk_c_currency_code']));
pin('it is for sale once live', true, VariantStore::isBuyable($id));
$privateCover = static fn (): string => (new \mindstellar\lms\DraftStore(Plugin::store()))->cover($id);
$private = osc_plugin_data_path('lms');
check('creating a course keeps its photo private', $photos($id) === [] && $privateCover() !== '' && is_file($private . $privateCover()));

$course = $fresh($id);
pin('the course is a draft with its points and certificate', array(Course::DRAFT, array('Mix a dough', 'Shape a loaf'), true), array($course?->state, $course?->learn, $course?->certificate));
pin('no admin mail and no approval row', array(0, 0, null, $waiting), array($fired['hook_email_admin_new_item'], $fired['hook_email_item_validation'], ListingApproval::why($id), ListingReviewQuery::waiting()));
$read = $details->read($as($tess), $id);
pin('read gives the form back', array('Bread at home', $cat, '25', 'USD', "Mix a dough\nShape a loaf", true, Course::DRAFT, 70), array($read['title'] ?? null, $read['category'] ?? null, $read['price'] ?? null, $read['currency'] ?? null, $read['learn'] ?? null, $read['certificate'] ?? null, $read['state'] ?? null, $read['share'] ?? null));
check('with the photo\'s address', str_contains((string) ($read['photo'] ?? ''), 'lms-teach-cover'), (string) ($read['photo'] ?? ''));

harness_section('who may not make one, and what is refused');
$before = array($items(), $admin->query("SELECT COUNT(*) FROM {$p}t_key_value WHERE s_group = 'lms_course'")->fetch_row()[0]);
$count  = static fn (): array => array($items(), $admin->query("SELECT COUNT(*) FROM {$p}t_key_value WHERE s_group = 'lms_course'")->fetch_row()[0]);
pin('a member', EditResult::NOT_FOUND, $details->create($as($member), $in())->code);
pin('a user whose role is asked', EditResult::NOT_FOUND, $details->create($as($abe), $in())->code);
$outside = $details->create($as($tess), $in(array('category' => $closed)));
pin('a category teachers may not use', array(EditResult::INVALID, array('category')), array($outside->code, array_keys($outside->errors)));
$long = $details->create($as($tess), $in(array('title' => str_repeat('Bread ', 40))));
pin('a title core refuses comes back with core\'s message', array(EditResult::INVALID, 'Title too long (English).'), array($long->code, $long->errors['title'] ?? ''));
pin('nothing was written', $before, $count());

$broken = new class (new KvStore()) implements Store {
    public function __construct(private Store $inner)
    {
    }

    public function get(string $group, string $key): mixed
    {
        return $this->inner->get($group, $key);
    }

    public function getMany(string $group, array $keys): array
    {
        return $this->inner->getMany($group, $keys);
    }

    public function set(string $group, string $key, mixed $value): void
    {
        throw new RuntimeException('The course row could not be written.');
    }

    public function delete(string $group, string $key): bool
    {
        return $this->inner->delete($group, $key);
    }

    public function page(string $group, int $limit, ?string $after = null): array
    {
        return $this->inner->page($group, $limit, $after);
    }

    public function nextId(): int
    {
        return $this->inner->nextId();
    }

    public function deleteGroup(string $group): int
    {
        return $this->inner->deleteGroup($group);
    }

    public function withLock(string $name, \Closure $fn, \Closure $busy): mixed
    {
        return $this->inner->withLock($name, $fn, $busy);
    }
};
$failed = (new CourseDetails($broken, TeacherPolicy::real(), new TeacherSettings()))->create($as($tess), $in());
pin('the course row fails: refused and the product is gone again', array(false, EditResult::REFUSED, $before), array($failed->ok, $failed->code, $count()));

harness_section('what a post may not set');
$posing = $details->create($as($tess), $in(array(
    'user' => $tara, 'userId' => $tara, 'fk_i_user_id' => $tara, 'ownerId' => $tara, 'seller' => $tara, 'state' => Course::LIVE, 'b_enabled' => 1,
    'product' => array('sell' => '1', 'variants' => array(array('options' => array('S'), 'price' => '5', 'stock' => '3'))), 'stock' => '9',
    'contactName' => 'Someone', 'contactEmail' => 'someone@example.test',
)));
$posed = $row($posing->courseId);
pin('owner, contact, enabled and state are the account\'s and the draft\'s', array((string) $tess, 'tess@example.test', '0', Course::DRAFT), array($posed['fk_i_user_id'] ?? null, $posed['s_contact_email'] ?? null, $posed['b_enabled'] ?? null, $fresh($posing->courseId)?->state));
pin('one default row with no options or stock', array(array(null, null)), array_map(static fn (array $r): array => array($r['s_options'], $r['i_stock']), VariantStore::ofItem($posing->courseId)));

harness_section('price');
$priced = static function (string $price) use ($details, $as, $tess, $in, $row): array {
    $r = $details->create($as($tess), $in(array('price' => $price)));

    return $r->ok ? array('saved', $row($r->courseId)['i_price']) : array($r->code, $r->errors['price'] ?? '');
};
pin('empty is no price yet', array('saved', null), $priced(''));
pin('0 is free', array('saved', '0'), $priced('0'));
pin('25 is 25 in the site\'s currency', array('saved', (string) (25 * 1000000)), $priced('25'));
pin('a negative price is refused with core\'s message', array(EditResult::INVALID, 'Price must be positive number.'), $priced('-5'));
pin('text is refused with core\'s message', array(EditResult::INVALID, 'Price must be a number.'), $priced('abc'));

harness_section('description');
$markup = '<p><strong>Bold</strong></p><ul><li>One</li></ul><a href="https://example.test/x">a link</a>'
    . '<script>alert(1)</script><img src="x.png" onerror="alert(2)"><a href="javascript:alert(3)">bad</a>';
$body   = $text($details->create($as($tess), $in(array('description' => $markup)))->courseId)['s_description'] ?? '';
pin('no script, handler or javascript: link', array(false, false, false), array(str_contains($body, '<script'), str_contains($body, 'onerror'), str_contains($body, 'javascript:')));
pin('bold, a list and a link survive', array(true, true, true), array(str_contains($body, '<strong>Bold</strong>'), str_contains($body, '<li>One</li>'), str_contains($body, 'href="https://example.test/x"')));

harness_section('saving a draft');
$changed = $details->save($as($tess), $id, $in(array('title' => 'Bread and butter', 'category' => $cooking, 'price' => '30', 'learn' => 'Bake', 'certificate' => false)));
pin('an own draft is saved', array(true, EditResult::SAVED), array($changed->ok, $changed->code));
$course = $fresh($id);
pin('the product and the facts change', array('Bread and butter', (string) $cooking, (string) (30 * 1000000), array('Bake'), false, Course::DRAFT), array($text($id)['s_title'] ?? '', $row($id)['fk_i_category_id'], $row($id)['i_price'], $course?->learn, $course?->certificate, $course?->state));
pin('it stays disabled with no held-edit mail', array('0', 0), array($row($id)['b_enabled'], $fired['hook_email_admin_edited_item']));
pin('an own draft cannot move to a closed category', array('category'), array_keys($details->save($as($tess), $id, $in(array('category' => $closed)))->errors));
osc_set_preference('teacher_category_ids', (string) $cat, Plugin::PAGE);
osc_reset_preferences();
$kept = $details->save($as($tess), $id, $in(array('title' => 'Bread and butter', 'category' => $cooking, 'price' => '30', 'learn' => 'Bake', 'certificate' => false)));
pin('a draft keeps a category teachers can no longer pick', array(true, (string) $cooking), array($kept->ok, $row($id)['fk_i_category_id']));
osc_set_preference('teacher_category_ids', $cat . ',' . $cooking, Plugin::PAGE);
osc_reset_preferences();

// The course goes live after the first check and before the lock: the store flips it on the way into the lock.
require_once dirname(__DIR__) . '/lib/RacingStore.php';
$racing = new RacingStore(new KvStore());
$racingCourses   = new Courses($racing);
$racing->before  = static function () use ($racingCourses, $id): void {
    $course        = $racingCourses->find($id);
    $course->state = Course::LIVE;
    $racingCourses->save($course);
};
$was    = array($text($id), $row($id));
$raced  = (new CourseDetails($racing, TeacherPolicy::real(), new TeacherSettings()))->save($as($tess), $id, $in(array('title' => 'Raced in', 'price' => '99')));
pin('a course put live before the lock: not_found', EditResult::NOT_FOUND, $raced->code);
pin('and the product is unchanged', $was, array($text($id), $row($id)));
$racing->before = null;
$back           = $racingCourses->find($id);
$back->state    = Course::DRAFT;
$racingCourses->save($back);

$published = $details->create($as($tess), $in(array('title' => 'Paid to publish')))->courseId;
$admin->query("UPDATE {$p}t_item SET b_enabled = 1 WHERE pk_i_id = $published");
$was = array($text($published), $row($published));
pin('a draft put live without enable_item (paid publish): still a draft row', Course::DRAFT, $fresh($published)?->state);
pin('but the teacher can no longer save it', EditResult::NOT_FOUND, $details->save($as($tess), $published, $in(array('title' => 'Changed after publish')))->code);
pin('or read it', null, $details->read($as($tess), $published));
pin('and the product is unchanged', $was, array($text($published), $row($published)));

$taraDraft = $details->create($as($tara), $in(array('title' => 'Knife skills')))->courseId;
$live      = $details->create($as($tess), $in(array('title' => 'Sourdough')))->courseId;
$held = $fresh($live);
$held->state = Course::LIVE;
Plugin::courses()->save($held);
$given = seed_item($admin, $cat, $tess, 'Given by the admin', 9.0);
Plugin::courses()->create($given);
$plainProduct = seed_item($admin, $cat, $tess, 'Not a course', 9.0);
foreach (array(
    'another teacher\'s draft' => $taraDraft,
    'a live course disabled by the admin'       => $live,
    'an own course the admin made' => $given,
    'an own product that is no course' => $plainProduct,
) as $label => $other) {
    $was = array($text($other), $row($other), $fresh($other)?->toArray());
    pin($label . ': not_found', EditResult::NOT_FOUND, $details->save($as($tess), $other, $in(array('title' => 'Mine now', 'learn' => 'Mine', 'photo' => $jpeg())))->code);
    pin($label . ': nothing changed', $was, array($text($other), $row($other), $fresh($other)?->toArray()));
    pin($label . ': read gives nothing', null, $details->read($as($tess), $other));
}
pin('a member naming the draft', EditResult::NOT_FOUND, $details->save($as($member), $id, $in())->code);

harness_section('the photo');
$first = $privateCover();
$again = $details->save($as($tess), $id, $in(array('title' => 'Bread and butter', 'category' => $cooking, 'photo' => $jpeg(800, 600))));
check('a replacement removes the old private file', $again->ok && $privateCover() !== $first && !file_exists($private . $first) && !$photos($id));
Preference::getInstance()->set('numImages@items', '1');
scratchdb_forget_cache();
osc_reset_preferences();
$full = $privateCover();
$details->save($as($tess), $id, $in(array('title' => 'Bread and butter', 'category' => $cooking, 'photo' => $jpeg(640, 480))));
$after = $privateCover();
check('with a limit of one photo it is still replaced', $after !== '' && $after !== $full && !file_exists($private . $full));
$fake = $details->save($as($tess), $id, $in(array('title' => 'Fake photo', 'category' => $cooking, 'photo' => $fakeJpeg())));
pin('a PHP file named .jpg is refused with core\'s message and the draft is saved', array(true, 'The file you tried to upload does not have a valid extension', 'Fake photo', $after), array($fake->ok, $fake->errors['photo'] ?? '', $text($id)['s_title'] ?? '', $privateCover()));
Preference::getInstance()->set('maxSizeKb', '16384');
scratchdb_forget_cache();
osc_reset_preferences();
$large = $jpeg();
$handle = fopen($large, 'r+');
ftruncate($handle, 10 * 1024 * 1024 + 1);
fclose($handle);
$largeDraft = $details->create($as($tess), $in(['photo' => $large]));
pin('the course size limit also applies to new photos', 'Choose a photo under 10 MB.', $largeDraft->errors['photo'] ?? '');

harness_section('a required photo');
$without = $details->create($as($tess), $in());
osc_set_preference('item_photos_min', '1');
osc_reset_preferences();
pin('the shop requires one photo', 1, osc_item_photos_min());
$missing = $details->create($as($tess), $in());
check('a missing photo still fails validation', !$missing->ok && isset($missing->errors['photo']));
$attached = $details->save($as($tess), $without->courseId, $in(['photo' => $jpeg()]));
check('an existing draft can add its first required cover', $attached->ok && !$photos($without->courseId));
$required = $details->create($as($tess), $in(['photo' => $jpeg()]));
check('a private cover counts towards the minimum', $required->ok && !$photos($required->courseId));
check('a saved cover counts on later edits', $required->ok && $details->save($as($tess), $required->courseId, $in())->ok);
osc_set_preference('item_photos_min', '2');
osc_reset_preferences();
check('a replacement counts only once', $required->ok && !$details->save($as($tess), $required->courseId, $in(['photo' => $jpeg()]))->ok);
osc_set_preference('item_photos_min', '0');
osc_reset_preferences();

Preference::getInstance()->set('maxSizeKb', '1');
scratchdb_forget_cache();
osc_reset_preferences();
$big = $details->save($as($tess), $id, $in(array('title' => 'Big photo', 'category' => $cooking, 'photo' => $jpeg())));
pin('an oversize file is refused with core\'s message and the draft is saved', array(true, 'One of the files you tried to upload exceeds the maximum size', 'Big photo', $after), array($big->ok, $big->errors['photo'] ?? '', $text($id)['s_title'] ?? '', $privateCover()));
$newBig = $details->create($as($tess), $in(array('title' => 'New with a big photo', 'photo' => $jpeg())));
pin('a new draft with an oversize photo is still made, with no photo', array(true, true, array()), array($newBig->ok, isset($newBig->errors['photo']), $photos($newBig->courseId)));

pin('an oversize photo leaves no private file', '', (new \mindstellar\lms\DraftStore(Plugin::store()))->cover($newBig->courseId));

\mindstellar\lms\CourseReview::real()->remove($id);
check('deleting a never-approved course clears its private photo', $privateCover() === '' && !file_exists($private . $after));

exit(harness_result());
