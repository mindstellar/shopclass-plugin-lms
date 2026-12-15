<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The demo seed against a real database: what one run makes, that a second run makes the same,
 * that --clear leaves every row it did not make, and that it writes nothing when refused.
 * No network and no photos; with a Digital Goods checkout beside the plugin the practice files are checked too.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/seed.php
 */

// Core finds plugin migrations under PLUGINS_PATH/<folder>/, so the checkout is linked in as "lms".
$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
$lmsUploads = sys_get_temp_dir() . '/lms-uploads-' . getmypid() . '/';
@mkdir($lmsUploads, 0700, true);
register_shutdown_function(static function () use ($lmsPlugins, $lmsUploads): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
    exec('rm -rf ' . escapeshellarg($lmsUploads));
});
define('PLUGINS_PATH', $lmsPlugins);
define('UPLOADS_PATH', $lmsUploads);
// Digital Goods keeps its files outside uploads; here that is a folder of the test's own.
define('DG_PRIVATE_PATH', $lmsUploads . 'downloads/');
if (!defined('OSC_LOCK_WAIT')) {
    define('OSC_LOCK_WAIT', 0);
}

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\comment\CommentQuery;
use mindstellar\lms\Access;
use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Decision;
use mindstellar\lms\demo\Seed;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Files;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Progress;
use mindstellar\lms\Quiz;
use mindstellar\widgets\WidgetStore;

$database = 'osc_lms_seed_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
if (!function_exists('osc_base_path')) {
    function osc_base_path()
    {
        return UPLOADS_PATH;
    }
}
foreach (array('hItems', 'hUtils') as $helper) {
    require_once ABS_PATH . 'oc-includes/osclass/helpers/' . $helper . '.php';
}
$p = DB_TABLE_PREFIX;
seed_locale($admin);
seed_currency($admin);
foreach (array('moderate_items' => '-1', 'items_wait_time' => '0', 'language' => 'en_US', 'admin_language' => 'en_US',
    'title_character_length' => '100', 'description_character_length' => '5000', 'currency' => 'USD',
    'enableField#f_price@items' => '1', 'enableField#images@items' => '1', 'maxSizeKb' => '5000', 'dimThumbnail' => '240x200', 'dimPreview' => '480x340', 'dimNormal' => '640x480', 'allowedExt' => 'png,gif,jpg,jpeg,webp', 'enabled_comments' => '1', 'moderate_comments' => '0', 'billing_invoice_on' => '1', 'timezone' => 'UTC') as $k => $v) {
    osc_set_preference($k, $v);
}
scratchdb_forget_cache();
osc_reset_preferences();
$_SERVER['REMOTE_ADDR'] = '192.0.2.77';
Plugin::upgrade();
lms_load_plugin();

// Digital Goods, when its checkout is there: its classes and its table, as the plugin installs them.
$dgDir   = rtrim(getenv('DIGITAL_GOODS') ?: dirname(__DIR__, 3) . '/shopclass-plugin-digital-goods', '/');
$withDg  = is_file($dgDir . '/src/Files.php');
if (!$withDg) {
    echo "SKIP  practice files: Digital Goods not found (DIGITAL_GOODS)\n";
    if (getenv('REQUIRE_CORE') === '1') {
        exit(1);
    }
}
if ($withDg) {
    spl_autoload_register(static function (string $class) use ($dgDir): void {
        if (strncmp($class, 'mindstellar\\digitalgoods\\', 25) === 0 && is_file($file = $dgDir . '/src/' . str_replace('\\', '/', substr($class, 25)) . '.php')) {
            require $file;
        }
    });
    require_once ABS_PATH . 'oc-includes/osclass/helpers/hDatabase.php';
    \mindstellar\digitalgoods\Files::install();
}

require_once dirname(__DIR__, 2) . '/tools/demo/Seed.php';
$seed   = new Seed(dirname(__DIR__, 2) . '/tools/demo');
$scalar = static fn (string $sql) => $admin->query($sql)->fetch_row()[0] ?? null;
$count  = static fn (string $table, string $where = '1') => (int) $scalar("SELECT COUNT(*) FROM {$p}{$table} WHERE {$where}");
$rowOf  = static fn (string $sql): ?array => $admin->query($sql)->fetch_assoc();
// Row counts of every table the seed writes to.
$sizes  = static fn (): array => array(
    'items'    => $count('t_item'),
    'users'    => $count('t_user'),
    'cats'     => $count('t_category'),
    'widgets'  => $count('t_widget'),
    'seats'    => $count('t_lms_enrolment'),
    'orders'   => $count('t_billing_order'),
    'lines'    => $count('t_billing_order_line'),
    'docs'     => $count('t_billing_document'),
    'comments' => $count('t_item_comment'),
    'courses'  => $count('t_key_value', "s_group = 'lms_course'"),
    'lessons'  => $count('t_key_value', "s_group = 'lms_lesson'"),
    // Core writes its own api_webhooks_on flag on the first product save.
    'prefs'    => $count('t_preference', "s_name <> 'api_webhooks_on'"),
    'jobs'     => $count('t_job_queue'),
);

harness_section('a site with its own rows');
$ownCat  = seed_category($admin, 'Own things');
$owner   = seed_user($admin, 'owner', 'owner@example.test');
$ownItem = seed_item($admin, $ownCat, $owner, 'The owner\'s own course', 12.0);
$ownHome = seed_widget($admin, 'home', 'The owner\'s section', '<p>Mine</p>', 0);
$admin->query("UPDATE {$p}t_widget SET s_type = 'core.rich_text', s_config = '{\"text\":\"Mine\"}' WHERE pk_i_id = {$ownHome}");
scratchdb_forget_cache();
Plugin::reset();
$ownLesson = Plugin::lessons()->create($ownItem, Lesson::LESSON, 'Mine');
$ownCourse = Plugin::courses()->create($ownItem);
$ownCourse->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($ownLesson->id)));
Plugin::courses()->save($ownCourse);
$ownSeat = (new DbEnrolmentStore())->insert($owner, $ownItem, null, time())->id;
osc_set_preference('school_name', 'My School', 'lms');
osc_set_preference('announcement', 'Open on Sundays', 'campus');
osc_reset_preferences();
$snapshot = static fn (): array => array(
    'item'    => $rowOf("SELECT * FROM {$p}t_item WHERE pk_i_id = {$ownItem}"),
    'user'    => $rowOf("SELECT * FROM {$p}t_user WHERE pk_i_id = {$owner}"),
    'cat'     => $rowOf("SELECT * FROM {$p}t_category WHERE pk_i_id = {$ownCat}"),
    'seat'    => $rowOf("SELECT * FROM {$p}t_lms_enrolment WHERE pk_i_id = {$ownSeat}"),
    'section' => $rowOf("SELECT * FROM {$p}t_widget WHERE pk_i_id = {$ownHome}"),
    'course'  => $rowOf("SELECT s_value FROM {$p}t_key_value WHERE s_group = 'lms_course' AND s_key = '{$ownItem}'"),
    'prefs'   => $admin->query("SELECT s_section, s_name, s_value, e_type FROM {$p}t_preference WHERE s_name NOT IN ('schema', 'api_webhooks_on') ORDER BY s_section, s_name")->fetch_all(MYSQLI_NUM),
);
$before      = $snapshot();
$sizesBefore = $sizes();
check('the site has its own course, seat, section and settings', $before['item'] !== null && $before['seat'] !== null && $before['section'] !== null && $before['course'] !== null);

harness_section('refused: nothing is written');
$run = array('yes' => true, 'password' => 'fernhill-demo', 'home' => true, 'photos' => $lmsUploads . 'no-photos');
$no  = $seed->run(array('yes' => false) + $run);
pin('without --yes it says so', array(false, true), array($no['ok'], str_contains($no['error'], '--yes')));
$web = $seed->run($run, 'fpm-fcgi');
pin('through a web server it refuses', array(false, true), array($web['ok'], str_contains($web['error'], 'command line')));
scratchdb_pin_site_mode($admin, 'classifieds');
$classifieds = $seed->run($run);
pin('outside shop mode it refuses', array(false, true), array($classifieds['ok'], str_contains($classifieds['error'], 'shop mode')));
pin('and --clear refuses there too', false, $seed->clear(array('yes' => true))['ok']);
scratchdb_pin_site_mode($admin, 'shop');
pin('a short password is refused', false, $seed->run(array('password' => 'abc') + $run)['ok']);
pin('no row was written by any of them', array($sizesBefore, $before, 0), array($sizes(), $snapshot(), $count('t_key_value', "s_group = 'lms_demo'")));

harness_section('one run');
$first = $seed->run($run);
check('the run finishes: ' . $first['error'], $first['ok']);
pin('it says nothing was skipped but what is not on this site', array_merge($withDg ? array() : array('Digital Goods is off, so the lessons have no practice files.'), osc_billing_enabled() ? array() : array('Billing is off on this site, so nobody can buy a course or open the orders page. Switch it on under Settings > Billing.')), $first['notes']);
$courses = array();
foreach (Plugin::courses()->page(100)['items'] as $course) {
    if ($course->itemId !== $ownItem) {
        $courses[$course->itemId] = $course;
    }
}
$titles = array();
foreach ($admin->query("SELECT fk_i_item_id, s_title FROM {$p}t_item_description")->fetch_all(MYSQLI_NUM) as [$id, $title]) {
    $titles[$title] = (int) $id;
}
$stats = array('quiz' => 0, 'free' => 0, 'paid' => 0, 'preview' => 0, 'drip' => 0, 'certificate' => 0, 'short' => 0, 'video' => 0, 'unlisted' => 0, 'teacher' => 0, 'learn' => 0);
$listed = array_column(require dirname(__DIR__, 2) . '/tools/demo/videos.php', 'url');
foreach ($courses as $course) {
    $lessons = Plugin::lessons()->many($course->lessonIds());
    $product = \mindstellar\lms\Products::find($course->itemId);
    $counts  = $course->counts($lessons);
    $stats['short']       += $counts['items'] < 10 || count($lessons) !== $counts['items'] ? 1 : 0;
    $stats['quiz']        += $counts['quizzes'] > 0 ? 1 : 0;
    $stats['free']        += $product['price'] === 0 ? 1 : 0;
    $stats['paid']        += $product['price'] > 0 && $product['live'] ? 1 : 0;
    $stats['certificate'] += $course->certificate ? 1 : 0;
    $stats['teacher']     += $course->teacher !== '' ? 1 : 0;
    $stats['learn']       += count($course->learn) >= 4 ? 1 : 0;
    $stats['preview']     += count(array_filter($lessons, static fn (Lesson $l): bool => $l->preview)) > 0 ? 1 : 0;
    $stats['drip']        += count(array_filter($lessons, static fn (Lesson $l): bool => $l->drip > 0)) > 0 ? 1 : 0;
    foreach ($lessons as $lesson) {
        if ($lesson->type === Lesson::QUIZ) {
            $stats['short'] += Quiz::ready($lesson->quiz) ? 0 : 1;
            continue;
        }
        $stats['short'] += mb_strlen(strip_tags($lesson->body)) < 80 ? 1 : 0;
        if ($lesson->video !== null) {
            $stats['video']++;
            $stats['unlisted'] += in_array('https://www.youtube.com/watch?v=' . $lesson->video['id'], $listed, true) && str_contains($lesson->body, 'Blender Foundation') ? 0 : 1;
        }
    }
}
pin('12 courses', 12, count($courses));
pin('in 6 categories', 6, (int) $scalar("SELECT COUNT(DISTINCT fk_i_category_id) FROM {$p}t_item WHERE pk_i_id IN (" . implode(',', array_keys($courses)) . ')'));
pin('every course has 10 or more entries, each stored, each lesson with text and each quiz with questions', 0, $stats['short']);
check('8 or more have a quiz', $stats['quiz'] >= 8, (string) $stats['quiz']);
check('some are free and some are paid, and they add up', $stats['free'] >= 1 && $stats['paid'] >= 1 && $stats['free'] + $stats['paid'] === 12, json_encode($stats));
check('every course has a preview lesson and 3 or more drip', $stats['preview'] === 12 && $stats['drip'] >= 3, json_encode($stats));
check('most give a certificate', $stats['certificate'] >= 7 && $stats['certificate'] < 12, (string) $stats['certificate']);
pin('every course names its teacher and what you will learn', array(12, 12), array($stats['teacher'], $stats['learn']));
check('videos are only the listed open films, and their lessons say so', $stats['video'] >= 6 && $stats['unlisted'] === 0, json_encode($stats));
pin('the mockup\'s course has its outline', array(5, 21, 3), (static function (Course $c): array {
    $n = $c->counts(Plugin::lessons()->many($c->lessonIds()));

    return array($n['sections'], $n['lessons'], $n['quizzes']);
})($courses[$titles['Spreadsheets for Everyday Work']]));
if ($withDg) {
    $sheetFiles = Files::ofCourse($titles['Spreadsheets for Everyday Work']);
    $ticked     = array_merge(...array_values(array_map(static fn (Lesson $l): array => $l->files, Plugin::lessons()->many($courses[$titles['Spreadsheets for Everyday Work']]->lessonIds()))));
    pin('the practice files are stored with Digital Goods and ticked on lessons', array(6, 6, true), array(count($sheetFiles), count(array_unique($ticked)), in_array('lookup-cheatsheet.pdf', array_column($sheetFiles, 'name'), true)));
    $pdf = $rowOf('SELECT s_key, s_content_type, i_size FROM ' . \mindstellar\digitalgoods\Files::table() . " WHERE s_name = 'lookup-cheatsheet.pdf'");
    pin('a PDF among them is a PDF, kept in the Digital Goods folder', array('application/pdf', '%PDF-1.4', (int) ($pdf['i_size'] ?? 0)), array($pdf['s_content_type'] ?? null, (string) @file_get_contents(DG_PRIVATE_PATH . ($pdf['s_key'] ?? ''), false, null, 0, 8), (int) @filesize(DG_PRIVATE_PATH . ($pdf['s_key'] ?? ''))));
}

harness_section('students at every state');
$user = static fn (string $key): int => (int) $scalar("SELECT pk_i_id FROM {$p}t_user WHERE s_email = 'demo-{$key}@example.com'");
$item = static fn (string $title): int => $titles[$title];
$sheets = $item('Spreadsheets for Everyday Work');
$sheetIds = $courses[$sheets]->lessonIds();
$sheetLessons = Plugin::lessons()->many($sheetIds);
$summary = static function (int $userId, int $itemId) use ($courses): array {
    $seat = Plugin::enrolments()->seatOf($userId, $itemId);

    return Progress::summary($courses[$itemId], Plugin::lessons()->many($courses[$itemId]->lessonIds()), $seat?->progress ?? array());
};
pin('10 students, each named as a demo', array(10, 10), array($count('t_user', "s_email LIKE 'demo-%@example.com'"), $count('t_user', "s_email LIKE 'demo-%@example.com' AND s_name LIKE '% (demo)'")));
check('a student can sign in with the given password', password_verify('fernhill-demo', (string) $scalar("SELECT s_password FROM {$p}t_user WHERE pk_i_id = " . $user('jordan'))));

$luca = $user('luca');
pin('not enrolled: no seat, and a lesson that is not a preview stays shut', array(array(), Decision::NOT_ENROLLED), array(Plugin::enrolments()->all($luca), Access::lesson($luca, $sheetIds[2])->state));

$ben = $user('ben');
$sql = $item('Data Analysis with SQL: First Steps');
pin('enrolled, nothing done: an active seat from a paid order, 0 of 31', array(true, true, 0, 31), array(Plugin::enrolments()->active($ben, $sql) !== null, Plugin::enrolments()->seatOf($ben, $sql)?->orderId > 0, $summary($ben, $sql)['done'], $summary($ben, $sql)['total']));
pin('and the order is paid', 'paid', $scalar("SELECT s_status FROM {$p}t_billing_order WHERE pk_i_id = " . (int) Plugin::enrolments()->seatOf($ben, $sql)?->orderId));

$ines = $user('ines');
$states = array_count_values(array_map(static fn (int $id): string => Access::lesson($ines, $id)->state, $sheetIds));
pin('mid-way: 15 of 24 done; the first three sections and the later quiz are open, the 7 later lessons locked', array(15, 17, 7), array($summary($ines, $sheets)['done'], $states[Decision::OPEN] ?? 0, $states[Decision::LOCKED] ?? 0));
check('a locked lesson says when it opens', Access::lesson($ines, $sheetIds[23])->opensAt > time());

$samuel = $user('samuel');
$quiz   = $sheetIds[10];
$tried  = Progress::quiz(Plugin::enrolments()->seatOf($samuel, $sheets)?->progress[$quiz] ?? array(), Quiz::limit($sheetLessons[$quiz]->quiz));
pin('quiz failed with tries left: one try, not passed, two left', array(Lesson::QUIZ, 1, false, 2), array($sheetLessons[$quiz]->type, $tried['attempts'], $tried['passed'], $tried['left']));
pin('he was added by the admin, with no order', null, Plugin::enrolments()->seatOf($samuel, $sheets)?->orderId);

$grace = $user('grace');
$seat  = Plugin::enrolments()->seatOf($grace, $sheets);
pin('completed: every entry done and a certificate that checks out', array(true, Certificates::VALID, Certificates::VALID), array($summary($grace, $sheets)['complete'], Certificates::status($seat, $courses[$sheets]), Certificates::find((string) $seat?->certCode)['status']));

$hannah = $user('hannah');
$photo  = $item('Photography Basics: Light and Composition');
$ended  = Plugin::enrolments()->seatOf($hannah, $photo);
pin('refunded: the seat is revoked, the order refunded, the lessons shut and the progress kept', array(Enrolment::REVOKED, 'refunded', Decision::NOT_ENROLLED, 3), array($ended?->status, $scalar("SELECT s_status FROM {$p}t_billing_order WHERE pk_i_id = " . (int) $ended?->orderId), Access::lesson($hannah, $courses[$photo]->lessonIds()[3])->state, $summary($hannah, $photo)['done']));

$jordan = $user('jordan');
$mine   = Plugin::enrolments()->all($jordan);
pin('the showcase student has six courses: three under way, two completed, one ended', array(6, 2, 1), array(count($mine), count(array_filter($mine, static fn (Enrolment $e): bool => $e->completedAt !== null)), count(array_filter($mine, static fn (Enrolment $e): bool => !$e->isActive()))));

harness_section('reviews, home page and settings');
$reviews = $admin->query("SELECT c.fk_i_item_id, c.fk_i_user_id, c.i_rating, c.s_author_name, c.b_active FROM {$p}t_item_comment c")->fetch_all(MYSQLI_ASSOC);
$real    = array_filter($reviews, static fn (array $r): bool => (int) $r['b_active'] === 1 && (int) $r['i_rating'] >= 1 && str_ends_with((string) $r['s_author_name'], '(demo)')
    && Plugin::enrolments()->active((int) $r['fk_i_user_id'], (int) $r['fk_i_item_id']) !== null);
check('reviews are live, star-rated, named as demo and written by enrolled students', count($reviews) >= 12 && count($real) === count($reviews), count($real) . ' of ' . count($reviews));
check('most courses have one', count(array_unique(array_column($reviews, 'fk_i_item_id'))) >= 7);
pin('the rating a course shows is the average of its real rows', array(3, 4.7), (static fn (array $s): array => array($s['count'], round((float) $s['average'], 1)))((new CommentQuery())->summary(array($sheets))[$sheets]));
$home = array();
foreach (WidgetStore::rowsAt('home') as $row) {
    $home[(string) $row['s_type']] = (array) json_decode((string) $row['s_config'], true);
}
pin('the home page has the five sections and the owner\'s one is hidden, not gone', array('core.rich_text', 'campus.hero', 'campus.featured', 'campus.catalogue', 'campus.teachers', 'campus.promise', false), array_merge(array_keys($home), array($home['core.rich_text']['_enabled'] ?? true)));
pin('featured courses are picked by product number', array('picked', 4, true), array($home['campus.featured']['source'], count(explode(',', $home['campus.featured']['ids'])), in_array((string) $sheets, array_map('trim', explode(',', $home['campus.featured']['ids'])), true)));
pin('six teachers, each one the teacher of a course', array(), array_diff(array_filter(array_map(static fn (Course $c): string => $c->teacher, $courses)), array_map(static fn (int $n): string => (string) $home['campus.teachers'][$n . '_name'], range(1, 6))));
pin('the hero card shows the first featured course', $sheets, $home['campus.hero']['course'] ?? null);
check('the featured and teacher sections have their line of text', ($home['campus.featured']['text'] ?? '') !== '' && ($home['campus.teachers']['text'] ?? '') !== '');
pin('without photos the image fields are empty', array('', ''), array($home['campus.hero']['image'], $home['campus.teachers']['1_photo']));
osc_reset_preferences();
pin('the site title, the school, the notice and the footer say it is a demo', array(true, true, true, true, 'My School'), array(str_contains((string) osc_page_title(), '(demo)'), str_contains((string) osc_get_preference('school_name', 'lms'), '(demo)'), str_starts_with((string) osc_get_preference('announcement', 'campus'), 'Demo site.'), str_contains((string) osc_get_preference('footer_note', 'campus'), 'demo'), $before['prefs'][array_search('school_name', array_column($before['prefs'], 1), true)][2]));
pin('invoices and comment mail are as they were, and none was issued or queued', array('1', 0, 0, $sizesBefore['jobs']), array((string) $scalar("SELECT s_value FROM {$p}t_preference WHERE s_name = 'billing_invoice_on'"), $count('t_preference', "s_name IN ('notify_new_comment', 'billing_receipt_email')"), $count('t_billing_document'), $sizes()['jobs']));
pin('the counts it prints are the rows', array(12, 2, 214, 24, 6, 10, $count('t_lms_enrolment', "s_status = 'active'") - 1, 2, $count('t_billing_order'), count($reviews), 5), array($first['counts']['courses'], $first['counts']['free courses'], $first['counts']['lessons'], $first['counts']['quizzes'], $first['counts']['topics'], $first['counts']['students'], $first['counts']['seats'], $first['counts']['seats ended'], $first['counts']['orders'], $first['counts']['reviews'], $first['counts']['home sections']));
pin('ten logins and the password', array(10, 'demo-jordan@example.com', 'fernhill-demo'), array(count($first['logins']), $first['logins'][0]['email'], $first['password']));

harness_section('a second run');
$sizesFirst = $sizes();
$second     = $seed->run($run);
check('the second run finishes: ' . $second['error'], $second['ok']);
pin('the same counts', $first['counts'], $second['counts']);
pin('and the same number of rows in every table: no second user, category, section or course', $sizesFirst, $sizes());
pin('each demo e-mail and each topic is there once', array(10, 6), array((int) $scalar("SELECT COUNT(DISTINCT s_email) FROM {$p}t_user WHERE s_email LIKE 'demo-%'"), (int) $scalar("SELECT COUNT(*) FROM {$p}t_category_description WHERE s_name IN ('Data and spreadsheets', 'Design', 'Photography', 'Languages', 'Business', 'Web development')")));
pin('the owner\'s section is hidden once, not twice', array(1, 5), array($count('t_widget', "s_config LIKE '%\"_enabled\":false%'"), $count('t_widget', "s_type LIKE 'campus.%'")));
// Photos the test draws itself: one course photo and the hero. The scratch uploads folder is outside the site folder.
$photoDir = $lmsUploads . 'photos/';
mkdir($photoDir);
foreach (array('c-spreadsheets.jpg' => array(1200, 675), 'hero.jpg' => array(1600, 900)) as $name => [$w, $h]) {
    $image = imagecreatetruecolor($w, $h);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 40, 90, 70));
    imagejpeg($image, $photoDir . $name, 80);
}
$random = $seed->run(array('password' => null, 'photos' => $photoDir) + $run);
check('with no password given, one is made up', $random['ok'] && strlen($random['password']) >= 10 && $random['password'] !== 'fernhill-demo', $random['password']);
$withPhoto = (int) $scalar("SELECT fk_i_item_id FROM {$p}t_item_description WHERE s_title = 'Spreadsheets for Everyday Work'");
pin('a course photo in the folder becomes the product\'s photo, and the folder keeps its copy', array(1, 1, true), array($count('t_resource'), $count('t_resource', "i_owner_id = {$withPhoto}"), is_file($photoDir . 'c-spreadsheets.jpg')));
pin('the home page photos are left out with a note when uploads are outside the site folder', array('The uploads folder is outside the site folder, so the home page has no photos.'), array_values(array_diff($random['notes'], $first['notes'])));

harness_section('--clear');
// Rows the seed made and the owner has since taken over: each is in the ledger and must stay.
$design      = (int) $scalar("SELECT fk_i_category_id FROM {$p}t_category_description WHERE s_name = 'Design'");
$squatter    = seed_item($admin, $design, $owner, 'The owner\'s product in a demo topic', 5.0);
$keptCourse  = (int) $scalar("SELECT pk_i_id FROM {$p}t_item WHERE fk_i_category_id = {$design} AND s_contact_email = 'demo-school@example.com' ORDER BY pk_i_id LIMIT 1");
$keptLessons = count(Plugin::courses()->find($keptCourse)->lessonIds());
$keptUser    = $user('luca');
$keptSection = (int) $scalar("SELECT pk_i_id FROM {$p}t_widget WHERE s_type = 'campus.promise'");
$keptOrder   = (int) $scalar("SELECT MIN(pk_i_id) FROM {$p}t_billing_order");
$keptLines   = $count('t_billing_order_line', "fk_i_order_id = {$keptOrder}");
$ordersMade  = $count('t_billing_order');
$admin->query("UPDATE {$p}t_item SET s_contact_email = 'school@example.test' WHERE pk_i_id = {$keptCourse}");
$admin->query("UPDATE {$p}t_user SET s_email = 'luca@example.test' WHERE pk_i_id = {$keptUser}");
$admin->query("UPDATE {$p}t_widget SET s_type = 'core.rich_text' WHERE pk_i_id = {$keptSection}");
$admin->query("UPDATE {$p}t_billing_order SET fk_i_user_id = {$owner} WHERE pk_i_id = {$keptOrder}");
scratchdb_forget_cache();
if ($withDg) {
    $held  = $sizes();
    $files = (int) $scalar('SELECT COUNT(*) FROM ' . \mindstellar\digitalgoods\Files::table());
    Seed::$digitalGoods = false;
    $refused = array($seed->clear(array('yes' => true)), $seed->run($run));
    Seed::$digitalGoods = null;
    pin('with Digital Goods off, --clear and a new run refuse before removing anything', array(false, false, true, $held, $files), array($refused[0]['ok'], $refused[1]['ok'], str_contains($refused[0]['error'], 'Digital Goods is off'), $sizes(), (int) $scalar('SELECT COUNT(*) FROM ' . \mindstellar\digitalgoods\Files::table())));
}
$cleared = $seed->clear(array('yes' => true));
check('clear finishes: ' . $cleared['error'], $cleared['ok']);
scratchdb_forget_cache();
osc_reset_preferences();
Plugin::reset();
pin('the owner\'s product, user, category, seat, section, course and settings are as they were', $before, $snapshot());
pin('a product, a student, a section and an order that are no longer the seed\'s stay, and so does the topic that holds products', array(1, 1, 1, 1, 1, true), array($count('t_item', "pk_i_id = {$keptCourse}"), $count('t_user', "pk_i_id = {$keptUser}"), $count('t_widget', "pk_i_id = {$keptSection}"), $count('t_billing_order', "pk_i_id = {$keptOrder}"), $count('t_category', "pk_i_id = {$design}"), Plugin::courses()->find($keptCourse) !== null));
pin('it says why the topic stays', array('The category "Design" now holds other products or categories, so it stays.'), $cleared['notes']);
pin('every table is back to its size but for those rows', array('items' => 2, 'users' => 1, 'cats' => 1, 'widgets' => 1, 'orders' => 1, 'lines' => $keptLines, 'courses' => 1, 'lessons' => $keptLessons), array_filter(array_combine(array_keys($sizesBefore), array_map(static fn (int $now, int $was): int => $now - $was, $sizes(), $sizesBefore))));
pin('the ledger is empty', 0, $count('t_key_value', "s_group = 'lms_demo'"));
pin('it says what it removed', array(11, 9, 5, 4, 1, $ordersMade - 1), array($cleared['removed']['courses'], $cleared['removed']['students'], $cleared['removed']['categories'], $cleared['removed']['sections'], $cleared['removed']['shown'], $cleared['removed']['orders']));
pin('a second clear finds nothing', array(true, 0), (static fn (array $r): array => array($r['ok'], array_sum($r['removed'])))($seed->clear(array('yes' => true))));
pin('the course photo went with its course', 0, $count('t_resource'));
if ($withDg) {
    $left = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DG_PRIVATE_PATH, FilesystemIterator::SKIP_DOTS)), false);
    pin('the practice files went with their courses, rows and stored files', array(0, 0), array((int) $scalar('SELECT COUNT(*) FROM ' . \mindstellar\digitalgoods\Files::table()), count(array_filter($left, static fn (SplFileInfo $f): bool => preg_match('#/digital-goods/\d+/#', $f->getPathname()) === 1))));
    check('and clear counted them', $cleared['removed']['practice files'] === 26, (string) $cleared['removed']['practice files']);
}

exit(harness_result());
