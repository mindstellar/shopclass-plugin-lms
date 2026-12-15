<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * A teacher's lesson files through Digital Goods, with both edit settings: files added to a draft stay with the owner until
 * approval, a discard deletes them, a file removed from its last lesson is deleted, and the lesson route refuses other teachers.
 * Needs the Digital Goods checkout (DIGITAL_GOODS, or ../shopclass-plugin-digital-goods) with Uploads::attach().
 */

declare(strict_types=1);

$lmsPlugins = sys_get_temp_dir() . '/lms-plugins-' . getmypid() . '/';
$dgRoot     = sys_get_temp_dir() . '/lms-dg-files-' . getmypid() . '/';
@mkdir($lmsPlugins, 0700, true);
@mkdir($dgRoot, 0700, true);
@symlink(dirname(__DIR__, 2), $lmsPlugins . 'lms');
register_shutdown_function(static function () use ($lmsPlugins, $dgRoot): void {
    @unlink($lmsPlugins . 'lms');
    @rmdir($lmsPlugins);
    exec('rm -rf ' . escapeshellarg($dgRoot));
});
define('PLUGINS_PATH', $lmsPlugins);
define('DG_PRIVATE_PATH', $dgRoot);

require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/teacher-kit.php';
require_once __DIR__ . '/lib/route-url.php';

use mindstellar\digitalgoods\Access as DgAccess;
use mindstellar\digitalgoods\Files as DgFiles;
use mindstellar\digitalgoods\Uploads;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\CourseEditor;
use mindstellar\lms\CourseReview;
use mindstellar\lms\DraftStore;
use mindstellar\lms\Editor;
use mindstellar\lms\Files;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;

$dgDir = rtrim(getenv('DIGITAL_GOODS') ?: dirname(__DIR__, 3) . '/shopclass-plugin-digital-goods', '/');
if (!is_file($dgDir . '/src/Uploads.php')) {
    echo "SKIP  Digital Goods not found (DIGITAL_GOODS)\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
spl_autoload_register(static function (string $class) use ($dgDir): void {
    if (strncmp($class, 'mindstellar\\digitalgoods\\', 25) === 0 && is_file($file = $dgDir . '/src/' . str_replace('\\', '/', substr($class, 25)) . '.php')) {
        require $file;
    }
});

$database = 'osc_lms_teach_files_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');
require_once ABS_PATH . 'oc-includes/osclass/helpers/hDatabase.php';
Plugin::upgrade();
$cat = lms_teacher_site($admin);
DgFiles::install();
foreach (array('allowed_ext' => 'pdf,txt', 'max_mb' => '1', 'max_files' => '10', 'require_purchase' => '0') as $name => $value) {
    osc_set_preference($name, $value, 'digital_goods');
}
osc_reset_preferences();
scratchdb_forget_cache();
define('DG_TESTING', true);
Uploads::$uploadedCheck = static fn (string $path): bool => is_file($path);
if (!Files::canUpload()) {
    echo "FAIL  Digital Goods has no Uploads::attach() (needs 2.6.0)\n";
    exit(1);
}

$boss    = api_admin_seed_admin($admin, 'boss');
$teacher = seed_user($admin, 'tess', 'tess@example.test');
$rival   = seed_user($admin, 'tara', 'tara@example.test');
$student = seed_user($admin, 'sam', 'sam@example.test');
lms_teacher_give($teacher, $boss);
lms_teacher_give($rival, $boss);
$by = Editor::teacher($teacher);

// Files on disk to post: two small PDFs, one too big for the 1 MB limit, one of a type that is not allowed.
$src  = $dgRoot . 'src/';
@mkdir($src, 0700, true);
$pdf  = static fn (string $name, int $pad = 0): string => (string) file_put_contents($src . $name, "%PDF-1.4\n1 0 obj<<>>endobj\n" . str_repeat(' ', $pad) . "trailer<<>>\n%%EOF\n") ? $src . $name : '';
$one  = $pdf('phrases.pdf');
$two  = $pdf('dialogues.pdf');
$big  = $pdf('street-walk.pdf', 1300000);
file_put_contents($src . 'flashcards.exe', "MZ\x90\x00binary");
$exe  = $src . 'flashcards.exe';
$posted = static function (string ...$paths): array {
    $out = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
    foreach ($paths as $path) {
        $out['name'][]     = basename($path);
        $out['type'][]     = 'application/octet-stream';
        $out['tmp_name'][] = $path;
        $out['error'][]    = UPLOAD_ERR_OK;
        $out['size'][]     = (int) filesize($path);
    }

    return $out;
};
$fresh = static function (): void {
    Plugin::reset();
    scratchdb_forget_cache();
};
$rows   = static fn (int $item): array => array_column(DgFiles::forItem($item), null, 'pk_i_id');
$keyOf  = static fn (int $item, int $file): string => (string) ($rows($item)[$file]['s_key'] ?? '');
$bytes  = static fn (string $key): bool => $key !== '' && is_file($dgRoot . $key);
// What Digital Goods answers for the user and the file, through the LMS filter. Each time Files::allow() alone disagrees is noted.
$disagree = array();
$gets = static function (int $user, int $item, int $file) use ($rows, &$disagree): bool {
    $row = $rows($item)[$file] ?? null;
    if ($row === null) {
        return false;
    }
    $dg = DgAccess::answer($item, $user, null, $row);
    if ($dg !== Files::allow(false, $item, $user, $row)) {
        $disagree[] = $user . '/' . $file;
    }

    return $dg;
};
/** What the download route answers the signed-in user (0: signed out) for a file's key. */
$route = static function (int $user, int $item, int $file) use ($rows): int {
    View::getInstance()->_exportVariableToView('_loggedUser', $user > 0 ? User::getInstance()->findByPrimaryKey($user) : null);
    $status = DgAccess::forKey((string) ($rows($item)[$file]['s_token'] ?? ''))[0];
    View::getInstance()->_exportVariableToView('_loggedUser', null);

    return $status;
};
$mode = static function (string $mode): void {
    osc_set_preference('teacher_live_edits', $mode, Plugin::PAGE);
    osc_reset_preferences();
};
$body = static fn (string $title): array => array('title' => $title, 'body' => '<p>Ask for the way.</p>', 'video' => '', 'length' => '', 'drip' => '0', 'preview' => '');

/** A live course of the teacher with two open lessons and an enrolled student. @return array{0:int,1:int,2:int} */
$liveCourse = static function (string $title) use ($by, $cat, $boss, $student, $body, $fresh): array {
    $details = CourseDetails::real();
    $id      = $details->create($by, array('title' => $title, 'description' => 'Travel words.', 'price' => '25', 'learn' => 'Ask', 'certificate' => false, 'category' => $cat))->courseId;
    CourseEditor::real()->addSection($by, $id, array());
    $section = Plugin::courses()->find($id)->sections[0]['id'];
    $first   = CourseEditor::real()->addEntry($by, $id, $section, Lesson::LESSON, array(), 'Directions')->lessonId;
    $second  = CourseEditor::real()->addEntry($by, $id, $section, Lesson::LESSON, array(), 'Shops')->lessonId;
    LessonEditor::real()->save($by, $first, Lesson::LESSON, $body('Directions'));
    LessonEditor::real()->save($by, $second, Lesson::LESSON, $body('Shops'));
    $review = CourseReview::real();
    $review->submit($by, $id);
    $ok = $review->approve($id, $boss, $review->course($id)->submittedAt)->ok;
    $fresh();
    Plugin::enrolments()->enrolByAdmin($student, $id);
    $fresh();
    check($title . ': the course is live with a student', $ok && Plugin::enrolments()->active($student, $id) !== null);

    return array($id, $first, $second);
};
$save = static function (int $lesson, array $files = array(), int $remove = 0, ?Editor $as = null) use ($by, $body, $fresh) {
    $result = LessonEditor::real()->save($as ?? $by, $lesson, Lesson::LESSON, $body('Directions'), $files, $remove);
    $fresh();

    return $result;
};

harness_section('path A: edits wait for review');
$mode('wait');
[$a, $a1, $a2] = $liveCourse('Spanish A');
$r = $save($a1, $posted($one));
$added = array_keys($rows($a));
check('the upload is saved with the lesson', $r->ok && count($added) === 1 && $r->errors === array(), json_encode($r));
$file = (int) ($added[0] ?? 0);
pin('it waits on the draft', array($file), (new DraftStore(Plugin::store()))->files($a)['added']);
pin('the draft lesson ticks it, the live one does not', array(array($file), array()), array(CourseReview::real()->lesson($a1)->files, Plugin::lessons()->find($a1)->files));
pin('the enrolled student is refused', false, $gets($student, $a, $file));
pin('the owner gets it', true, $gets($teacher, $a, $file));
pin('another teacher is refused', false, $gets($rival, $a, $file));
$plain = new \mindstellar\digitalgoods\event\DownloadRefused(seed_item($admin, $cat, $rival, 'A mug', 10), $student, array());
Files::refused($plain);
pin('a refused file of a listing that is not a course keeps its 403', false, $plain->hidden());
pin('the download route: another teacher, the student and a visitor get 404, the owner 200', array(404, 404, 404, 200), array($route($rival, $a, $file), $route($student, $a, $file), $route(0, $a, $file), $route($teacher, $a, $file)));
pin('the course list leaves it out, the editor list keeps it', array(array(), array($file)), array(array_column(Files::ofCourse($a), 'id'), array_column(Files::ofCourse($a, true), 'id')));
$review = CourseReview::real();
$review->submit($by, $a);
check('approve', $review->approve($a, $boss, $review->course($a)->submittedAt)->ok);
$fresh();
pin('after approval the live lesson ticks it and nothing waits', array(array($file), array('added' => array(), 'removed' => array())), array(Plugin::lessons()->find($a1)->files, (new DraftStore(Plugin::store()))->files($a)));
pin('the student gets it once the lesson is open', true, $gets($student, $a, $file));

$r   = $save($a1, $posted($two));
$new = (int) (array_values(array_diff(array_keys($rows($a)), array($file)))[0] ?? 0);
$key = $keyOf($a, $new);
check('a second upload waits', $r->ok && $new > 0 && $bytes($key));
check('discard', CourseReview::real()->discard($by, $a)->ok);
$fresh();
pin('discard deletes its row and bytes, the approved file stays', array(false, false, true), array(isset($rows($a)[$new]), $bytes($key), isset($rows($a)[$file])));
pin('nothing waits after discard', array('added' => array(), 'removed' => array()), (new DraftStore(Plugin::store()))->files($a));

$r = $save($a1, array(), $file);
pin('removing a live file waits too: the student keeps it', array(true, true, array($file)), array($r->ok, $gets($student, $a, $file), (new DraftStore(Plugin::store()))->files($a)['removed']));
$save($a2, $posted($two));
$kept = (int) (array_values(array_diff(array_keys($rows($a)), array($file)))[0] ?? 0);
$review = CourseReview::real();
$review->submit($by, $a);
$screen = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/review-files-child.php') . ' ' . escapeshellarg($database) . ' ' . $boss
    . ' review.php ' . escapeshellarg((string) json_encode(array('course' => $a))) . ' 2>&1');
check('the admin review lists the files added and removed', str_contains($screen, 'Files added') && str_contains($screen, 'dialogues.pdf')
    && str_contains($screen, 'Files removed') && str_contains($screen, 'phrases.pdf'), substr($screen, 0, 400));
$key = $keyOf($a, $file);
check('approve the removal', $review->approve($a, $boss, $review->course($a)->submittedAt)->ok);
$fresh();
pin('approved: the file from its last lesson is deleted', array(false, false), array(isset($rows($a)[$file]), $bytes($key)));
pin('approved: the added file stays and opens for the student', array(true, true), array(isset($rows($a)[$kept]), $gets($student, $a, $kept)));

$before = array_keys($rows($a));
$r      = $save($a1, $posted($one));
$wait   = (int) (array_values(array_diff(array_keys($rows($a)), $before))[0] ?? 0);
$r     = $save($a1, array(), $wait);
pin('removing a file that waits deletes it at once', array(true, false, array()), array($r->ok, isset($rows($a)[$wait]), (new DraftStore(Plugin::store()))->files($a)['added']));
CourseReview::real()->discard($by, $a);
$fresh();

harness_section('path B: edits go live');
$mode('live');
[$b, $b1, $b2] = $liveCourse('Spanish B');
$r    = $save($b1, $posted($one, $two));
$both = array_keys($rows($b));
check('two uploads are saved', $r->ok && count($both) === 2, json_encode($r));
pin('the live lesson ticks them at once', $both, Plugin::lessons()->find($b1)->files);
pin('the student gets them at once', array(true, true), array($gets($student, $b, $both[0]), $gets($student, $b, $both[1])));
pin('nothing waits', array('added' => array(), 'removed' => array()), (new DraftStore(Plugin::store()))->files($b));
$shared = Plugin::lessons()->find($b2);
$shared->files = array($both[1]);
Plugin::lessons()->save($shared);
$fresh();
$keys = array($keyOf($b, $both[0]), $keyOf($b, $both[1]));
$save($b1, array(), $both[0]);
pin('removed from its last lesson: row and bytes gone', array(false, false), array(isset($rows($b)[$both[0]]), $bytes($keys[0])));
$save($b1, array(), $both[1]);
pin('still ticked on another lesson: kept', array(true, true, array()), array(isset($rows($b)[$both[1]]), $bytes($keys[1]), Plugin::lessons()->find($b1)->files));
pin('the other lesson still opens it for the student', true, $gets($student, $b, $both[1]));

harness_section('refused files');
$before = array_keys($rows($b));
$r      = $save($b1, $posted($big, $exe));
pin('the lesson saves, each file says why', array(true, array('street-walk.pdf: Files must be 1 MB or smaller.', 'flashcards.exe: Only these file types are accepted: pdf, txt')), array($r->ok, $r->errors));
pin('no row is added', $before, array_keys($rows($b)));
$r = $save($b1, $posted($one), 0, Editor::teacher($rival));
pin('another teacher: not found, no row', array('not_found', $before), array($r->code, array_keys($rows($b))));
$r = $save($b1, array(), $both[1], Editor::teacher($rival));
pin('another teacher removing: not found, the file stays', array('not_found', true), array($r->code, isset($rows($b)[$both[1]])));
$r = $save($b1, array(), $both[1]);
pin('a file that is not on this lesson: not found, the file stays', array('not_found', true), array($r->code, isset($rows($b)[$both[1]])));

harness_section('the lesson route');
/** One request to a teacher route in a child process, with posted files. */
$route = static function (int $user, string $route, string $id = '', string $method = 'GET', bool $token = true, array $fields = array(), array $files = array(), array $kept = array(), bool $dg = true) use ($database, $lmsPlugins, $dgRoot): array {
    $env = 'LMS_CHILD_SETUP=' . escapeshellarg(__DIR__ . '/lib/teach-files-setup.php')
        . ' LMS_FILES=' . escapeshellarg($files === array() ? '' : (string) json_encode(array('lesson_files' => $files)))
        . ' LMS_KEPT=' . escapeshellarg($kept === array() ? '' : (string) json_encode($kept))
        . ' LMS_DG_ROOT=' . escapeshellarg($dgRoot) . ' LMS_NO_DG=' . ($dg ? '0' : '1');
    $cmd = $env . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg($id) . ' ' . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg('{}') . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    $r   = array('status' => -1, 'flash' => array(), 'body' => $out, 'kept' => null);
    if (preg_match('/^LMS_RESULT (.*)$/m', $out, $m) === 1 && is_array($decoded = json_decode($m[1], true))) {
        $r = $decoded + $r;
    }
    if (preg_match('/^LMS_KEPT (.*)$/m', $out, $m) === 1) {
        $r['kept'] = json_decode($m[1], true);
    }

    return $r;
};
$fields = array('id' => (string) $b1, 'type' => 'lesson', 'private_copy' => '0') + array_map('strval', $body('Directions'));
$page   = $route($teacher, Routes::LESSON, (string) $b1);
check('the form is multipart with a file input and the limits line', $page['status'] === 200 && str_contains($page['body'], 'enctype="multipart/form-data"')
    && str_contains($page['body'], 'name="lesson_files[]"') && str_contains($page['body'], 'PDF, TXT · up to 1 MB each · 10 files per course'), substr((string) $page['body'], 0, 300));
check('a file of another lesson is not listed here', !str_contains($page['body'], 'name="remove_file" value="' . $both[1] . '"')
    && str_contains($page['body'], 'Students download them once the lesson opens.'));
$noDg = $route($teacher, Routes::LESSON, (string) $b1, dg: false);
check('no files card without Digital Goods 2.6.0', $noDg['status'] === 200 && str_contains($noDg['body'], 'Lesson text') && !str_contains($noDg['body'], 'lesson_files'));

$before = array_keys($rows($b));
$r      = $route($rival, Routes::CONTENT_SAVE, '', 'POST', true, $fields, $posted($one));
$fresh();
pin('another teacher posting a file: 404 and no row', array(404, $before), array($r['status'], array_keys($rows($b))));
$r = $route($rival, Routes::CONTENT_SAVE, '', 'POST', true, array('remove_file' => (string) $both[1]) + $fields);
$fresh();
pin('another teacher posting a remove: 404 and the file stays', array(404, true), array($r['status'], isset($rows($b)[$both[1]])));
$r = $route($teacher, Routes::CONTENT_SAVE, '', 'POST', false, $fields, $posted($one));
$fresh();
check('no token: refused, no row', in_array('Probable invalid request.', $r['flash'], true) && array_keys($rows($b)) === $before, json_encode($r['flash']));

$r = $route($teacher, Routes::CONTENT_SAVE, '', 'POST', true, $fields, $posted($one, $big, $exe));
$fresh();
$after = array_keys($rows($b));
pin('the owner posts three: one is added', count($before) + 1, count($after));
$shown = $route($teacher, Routes::LESSON, (string) $b1, kept: (array) $r['kept']);
check('the page says which were not added', str_contains($shown['body'], '2 files were not added') && str_contains($shown['body'], 'street-walk.pdf: Files must be 1 MB or smaller.')
    && str_contains($shown['body'], 'flashcards.exe: Only these file types are accepted: pdf, txt'), json_encode($r['kept']));
$added = (int) (array_values(array_diff($after, $before))[0] ?? 0);
check('the new file is listed with a remove button', str_contains($shown['body'], 'phrases.pdf') && str_contains($shown['body'], 'name="remove_file" value="' . $added . '"'));
$r = $route($teacher, Routes::CONTENT_SAVE, '', 'POST', true, array('remove_file' => (string) $added) + $fields);
$fresh();
pin('the remove button deletes it', array(302, false), array($r['status'], isset($rows($b)[$added])));
$r = $route($teacher, Routes::CONTENT_SAVE, '', 'POST', true, array('video' => 'not a link') + $fields, $posted($one));
$fresh();
pin('a refused lesson adds no file', $before, array_keys($rows($b)));
$shown = $route($teacher, Routes::LESSON, (string) $b1, kept: (array) $r['kept']);
check('and asks for the files again', str_contains($shown['body'], 'The lesson was not saved') && str_contains($shown['body'], 'Choose the files again.'));

harness_section('a deleted lesson takes its files');
$key = $keyOf($b, $both[1]);
check('delete the only lesson that ticks a file', LessonEditor::real()->delete($by, $b2, $b)->ok);
$fresh();
pin('its file is deleted, row and bytes', array(false, false), array(isset($rows($b)[$both[1]]), $bytes($key)));

harness_section('the role taken away');
pin('the owner gets a file of their course', true, $gets($teacher, $a, $kept));
lms_teacher_take($teacher, $boss);
$fresh();
pin('a former teacher keeps their own course files, as any seller does', true, $gets($teacher, $a, $kept));
pin('Files::allow() agrees with what Digital Goods answers every time', array(), $disagree);

exit(harness_result());
