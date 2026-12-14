<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The Courses screens against a real database: the token check, who may post, a course built
 * with two sections and five lessons, reordered and read back through a fresh store, and the builder as it is drawn.
 *
 * Needs core's scratch MySQL. Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/builder.php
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
require_once __DIR__ . '/lib/builder-kit.php';

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Admin\Screens;
use mindstellar\lms\Courses;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\KvStore;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;

$database = 'osc_lms_builder_' . getmypid();
$admin    = lms_boot($database);
ini_set('display_errors', 'stderr');

Plugin::upgrade();
$locale = seed_locale($admin);
seed_currency($admin);
$cat   = seed_category($admin, 'Courses', null, $locale);
$user  = seed_user($admin, 'tom', 'tom@example.test');
$free  = seed_item($admin, $cat, $user, 'Spanish for Travellers', 0.0);
$paid  = seed_item($admin, $cat, $user, 'Spreadsheets for Everyday Work', 39.0);
$other = seed_item($admin, $cat, $user, 'SQL: First Steps', 5.0);
scratchdb_forget_cache();

$boss = api_admin_seed_admin($admin, 'boss');
$mod  = api_admin_seed_admin($admin, 'mod', true);

/** What a fresh process would read: a new store over the same table. */
$stored  = static fn (): Courses => new Courses(new KvStore());
$lessons = static fn (): Lessons => new Lessons(new KvStore());
$rowsOf  = static fn (int $id): array => array_map(static fn ($s) => array($s['title'], $s['items']), $stored()->find($id)?->sections ?? array());
$count   = static fn (): int => (int) $admin->query('SELECT COUNT(*) FROM ' . DB_TABLE_PREFIX . 't_key_value')->fetch_row()[0];

harness_section('who may post');

$before = $count();
$send   = static fn (int $as, string $route, array $fields, array $query = array(), bool $token = true): array => lms_post($database, $as, $route, $fields, $query, $token);

$r = $send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $paid), array(), false);
pin('a post with no token changes nothing', $before, $count());
pin('and is sent back with a message', 'error', $r['flash'][0][0] ?? '');
$r = $send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $paid, 'CSRFName' => 'x', 'CSRFToken' => 'y'), array(), false);
pin('a post with a wrong token changes nothing', $before, $count());

$r = $send($mod, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $paid));
pin('a moderator is refused', null, $stored()->find($paid));
pin('and told so', 'error', $r['flash'][0][0] ?? '');

$r = $send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => 99999));
pin('a product that does not exist is refused', array(null, 'error'), array($stored()->find(99999), $r['flash'][0][0] ?? ''));
$r = $send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $paid));
pin('an admin adds a course', array(true, 'ok'), array($stored()->find($paid) !== null, $r['flash'][0][0] ?? ''));

harness_section('product facts');

$facts = CourseList::facts(array($free, $paid, 99999));
pin('the titles, prices and states come from the shop', array('Spanish for Travellers', 0, true), array($facts[$free]['title'], $facts[$free]['price'], $facts[$free]['live']));
pin('a price is in micros', 39000000, $facts[$paid]['price']);
pin('a product that is gone has no facts', false, isset($facts[99999]));
pin('the Add course list leaves out courses', array(false, true), array(isset(CourseList::candidates('')[$paid]), isset(CourseList::candidates('')[$free])));
pin('and narrows by title', array($other), array_keys(CourseList::candidates('SQL')));

harness_section('building a course');

$post = static function (string $do, array $more = array()) use ($paid, $send, $boss): array {
    return $send($boss, Screens::COURSE, array('lms_do' => $do, 'course' => $paid) + $more, array('course' => $paid) + (isset($more['section']) ? array('section' => $more['section']) : array()));
};
$form = static fn (): array => array('outline' => json_encode(array_map(static fn ($s) => array('id' => $s['id'], 'title' => $s['title'], 'items' => $s['items']), $stored()->find($paid)->sections)));

$post('add-section', $form());
$post('add-section', $form());
$ids = array_column($stored()->find($paid)->sections, 'id');
pin('two sections', 2, count($ids));
foreach (array(0, 0, 1, 1, 1) as $at) {
    $post('add-lesson', $form() + array('section' => $ids[$at]));
}
$w = array_merge(...array_map(static fn ($s) => $s['items'], $stored()->find($paid)->sections));
pin('five lessons, two in the first section and three in the second', array(5, 2, 3), array(count($w), count($stored()->find($paid)->sections[0]['items']), count($stored()->find($paid)->sections[1]['items'])));
pin('each lesson knows its course', array($paid), array_values(array_unique(array_map(static fn ($id) => $lessons()->find($id)->course, $w))));

$sec = $stored()->find($paid)->sections;
$r   = $send($boss, Screens::COURSE, array(
    'lms_do'      => 'save-outline',
    'course'      => $paid,
    'certificate' => '1',
    'outline'     => json_encode(array(
        array('id' => $sec[1]['id'], 'title' => 'Second first', 'items' => array($w[4], $w[2])),
        array('id' => $sec[0]['id'], 'title' => 'First second', 'items' => array($w[3], $w[1], $w[0])),
    )),
), array('course' => $paid));
pin('the outline is saved', 'ok', $r['flash'][0][0] ?? '');
pin('sections and lessons read back in the new order', array(array('Second first', array($w[4], $w[2])), array('First second', array($w[3], $w[1], $w[0]))), $rowsOf($paid));
pin('the certificate switch is stored', true, $stored()->find($paid)->certificate);

$send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $free));
$html = lms_builder_screen($database, $boss, $free);
check('a course at 0 shows Free as its price and has no switch for it', str_contains($html, 'Free · <a') && !str_contains($html, 'name="free"') && str_contains($html, 'name="certificate"'), $html);

$r = $send($boss, Screens::COURSE, array('lms_do' => 'add-lesson', 'course' => $paid, 'outline' => $form()['outline']), array('course' => $paid, 'section' => 424242));
pin('a lesson on an unknown section is refused', array('error', 5), array($r['flash'][0][0] ?? '', count($stored()->find($paid)->lessonIds())));

harness_section('the builder as it is drawn');

$admin->query('UPDATE ' . DB_TABLE_PREFIX . "t_item_description SET s_title = 'Sheets <i>&</i> \"more\"' WHERE fk_i_item_id = {$paid}");
scratchdb_forget_cache();
$filed        = $lessons()->find($w[4]);
$filed->files = array(11, 12);
$lessons()->save($filed);
$quizId = (int) (new Lessons(new KvStore()))->create($paid, Lesson::QUIZ, 'Check <b>one</b>')->id;
$built  = $stored()->find($paid);
$built->sections[0]['items'][] = $quizId;
$stored()->save($built);
$r = $post('save-outline', $form() + array('certificate' => '1', 'teacher' => 'Ana <b>"Q"</b> & co', 'learn' => "Tidy data\r\n\r\nRead a <i>chart</i> & more"));
pin('the save keeps the teacher and the points', array('ok', 2), array($r['flash'][0][0] ?? '', count($stored()->find($paid)->learn)));
(new DbEnrolmentStore())->insert($user, $paid, null, time());

$html = lms_builder_screen($database, $boss, $paid);
check('the screen draws to its end with no notice', str_contains($html, 'id="lms-remove"') && preg_match('~(Warning|Notice|Deprecated|Fatal error):~', $html) !== 1, substr($html, -1500));
check('the product name is the title, escaped', (bool) preg_match('~<h[12] class="render-title osc-page-title">Sheets &lt;i&gt;&amp;&lt;/i&gt; &quot;more&quot;</h[12]>~', $html), substr($html, 0, 1500));
check('with a link to the course on the site', (bool) preg_match('~<a\b[^>]*href="https://example\.test/item/' . $paid . '"[^>]*>(?:\s|<i[^>]*></i>)*View course\s*</a>~', $html), substr($html, 0, 1500));
check('and a link to the product editor', (bool) preg_match('~<a\b[^>]*href="https://example\.test/oc-admin/index\.php\?page=items&amp;action=item_edit&amp;id=' . $paid . '"[^>]*>\s*Edit product\s*</a>~', $html), substr($html, 0, 1500));
$rowOf = static function (int $lessonId) use (&$html): string {
    $from = strpos($html, '<li class="lms-item" data-sort-item data-id="' . $lessonId . '"');

    return $from === false ? '' : substr($html, $from, (int) strpos($html, '</li>', $from) - $from);
};
check('a row with two files shows 2', str_contains($rowOf($w[4]), '2 files'), $rowOf($w[4]));
check('a row with no file shows no count', $rowOf($w[2]) !== '' && !str_contains($rowOf($w[2]), ' file'), $rowOf($w[2]));
check('each lesson and quiz row has a delete button named after it', substr_count($html, 'data-entry-delete') === 6 && str_contains($rowOf($quizId), 'aria-label="Delete Check &lt;b&gt;one&lt;/b&gt;"'), $rowOf($quizId));
preg_match('~<dialog id="lms-delete-entry".*?</dialog>~s', $html, $dialog);
preg_match_all('~name="([^"]+)"\s+value="([^"]*)"~', $dialog[0] ?? '', $f);
pin('the delete dialog posts delete for this course to the lesson route', array(true, array('lms_do' => 'delete', 'course' => (string) $paid, 'lesson' => '')), array(str_contains($dialog[0] ?? '', 'method="post"') && str_contains($dialog[0] ?? '', 'route=lms-lesson"'), array_combine($f[1], $f[2])));
check('the teacher input shows the stored name, escaped', (bool) preg_match('~<input\b[^>]*name="teacher"[^>]*value="Ana &lt;b&gt;&quot;Q&quot;&lt;/b&gt; &amp; co"~', $html), (string) strstr($html, 'name="teacher"'));
check('the points are one per line in their box, escaped', (bool) preg_match('~<textarea\b[^>]*name="learn"[^>]*>Tidy data\nRead a &lt;i&gt;chart&lt;/i&gt; &amp; more</textarea>~', $html), (string) strstr($html, 'name="learn"'));
check('the rail counts the students and links to them', (bool) preg_match('~<a href="[^"]*route=lms-students&amp;course=' . $paid . '">1 enrolled · 0 completed</a>~', $html), (string) strstr($html, 'osc-editor-side'));

$_GET = array('route' => Screens::COURSE, 'course' => $paid);
Params::init();
Screens::pages();
pin('the header core draws takes the product name as its title', 'Sheets <i>&</i> "more"', osc_admin_plugin_page(Screens::COURSE)['title'] ?? null);
$_GET = array('route' => Screens::COURSE, 'course' => $other);
Params::init();
Screens::pages();
pin('a product that is not a course keeps the plain title', 'Course', osc_admin_plugin_page(Screens::COURSE)['title'] ?? null);
$_GET = array();
Params::init();

harness_section('a course about code');
$tags    = 'The <h1> & &lt;p&gt; "tags"';
$answers = array('<h1>Hello</h1>', '<h1>Hello<h1>', '<hello</h1>');
$asked   = static fn (array $texts, int $right = 0): string => (string) json_encode(array(array('type' => 'single', 'text' => $tags, 'options' => array_map(static fn (string $t, int $i): array => array('text' => $t, 'right' => $i === $right), $texts, array_keys($texts)))));
$outline = json_decode($form()['outline'], true);
$outline[0]['title'] = $tags;
$post('save-outline', array('outline' => json_encode($outline), 'certificate' => '1', 'teacher' => $tags, 'learn' => $tags . "\nSecond"));
$r = $send($boss, Screens::QUIZ, array('lms_do' => 'save-quiz', 'lesson' => $quizId, 'title' => $tags, 'intro' => $tags, 'pass' => '70', 'questions' => $asked($answers)));
pin('the quiz of the report is saved', array('ok', 'The quiz is saved.'), $r['flash'][0] ?? null);
$html = lms_builder_screen($database, $boss, $paid);
pin('the builder posts the section name back as typed', $tags, json_decode((string) lms_browser_value($html, '//input[@name="outline"]', 'value'), true)[0]['title'] ?? null);
pin('and shows section, quiz, teacher and points as typed', array($tags, $tags, $tags, $tags . "\nSecond"), array(
    lms_browser_value($html, '//input[@data-section-name]', 'value'),
    lms_browser_value($html, '//li[@data-id="' . $quizId . '"]//*[@data-title]'),
    lms_browser_value($html, '//input[@name="teacher"]', 'value'),
    lms_browser_value($html, '//textarea[@name="learn"]'),
));
$editor = static function (string $html): array {
    $config = json_decode((string) lms_browser_value($html, '//*[@data-quiz-builder]', 'data-config'), true);

    return array(lms_browser_value($html, '//input[@name="title"]', 'value'), lms_browser_value($html, '//textarea[@name="intro"]'), $config['questions'][0]['text'] ?? null, array_column($config['questions'][0]['options'] ?? array(), 'text'));
};
pin('the quiz editor shows everything as typed', array($tags, $tags, $tags, $answers), $editor(lms_admin_screen($database, $boss, 'quiz.php', array('lesson' => $quizId))));
pin('and so does the form after an error', array($tags, $tags, $tags, array('&lt;b&gt;', '<b>')), $editor(lms_admin_screen($database, $boss, 'quiz.php', array('lesson' => $quizId), array('title' => $tags, 'intro' => $tags, 'pass' => '500', 'questions' => $asked(array('&lt;b&gt;', '<b>'))))));
$code = '<p>Write &lt;h1&gt; &amp; &amp;lt;</p>';
$send($boss, Screens::LESSON, array('lms_do' => 'save-lesson', 'lesson' => $w[2], 'title' => $tags, 'body' => $code));
$drawn = static fn (?array $refused = null): array => (static fn (string $html): array => array(lms_browser_value($html, '//input[@name="title"]', 'value'), html_entity_decode(strip_tags((string) lms_browser_value($html, '//textarea[@name="body"]')))))(lms_admin_screen($database, $boss, 'lesson.php', array('lesson' => $w[2]), $refused));
pin('the lesson editor keeps code in the title and the text', array($tags, 'Write <h1> & &lt;'), $drawn());
pin('also after an error', array($tags, 'Write <h1> & &lt;'), $drawn(array('title' => $tags, 'body' => $code, 'video' => 'x')));
$html = lms_admin_screen($database, $boss, 'courses.php', array());
pin('the Courses list shows the teacher as typed', $tags, lms_browser_value($html, '//*[contains(@class, "lms-course-teacher")]/span'));

harness_section('deleting a row');

$send($boss, Screens::COURSES, array('lms_do' => 'add-course', 'course' => $other));
$alien  = (new Lessons(new KvStore()))->create($other, Lesson::LESSON, 'Of another course');
$theirs = $stored()->find($other);
$theirs->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($alien->id)));
$stored()->save($theirs);
$delete = static fn (int $lessonId, bool $token = true): array => $send($boss, Screens::LESSON, array('lms_do' => 'delete', 'course' => $paid, 'lesson' => $lessonId), array(), $token);
$kept   = $rowsOf($paid);

$r = $delete($quizId, false);
pin('a delete with no token changes nothing', array($kept, true), array($rowsOf($paid), $lessons()->find($quizId) !== null));
$r = $send($mod, Screens::LESSON, array('lms_do' => 'delete', 'course' => $paid, 'lesson' => $quizId));
pin('a moderator\'s delete changes nothing', array($kept, true), array($rowsOf($paid), $lessons()->find($quizId) !== null));
$r = $delete($alien->id);
pin('a lesson of another course is refused', array('error', true, array(array('One', array($alien->id))), $kept), array($r['flash'][0][0] ?? '', $lessons()->find($alien->id) !== null, $rowsOf($other), $rowsOf($paid)));
$r = $delete($quizId);
pin('a delete takes the entry out of the outline and says so', array(array('ok', 'The quiz is deleted.'), false), array($r['flash'][0] ?? null, in_array($quizId, $stored()->find($paid)->lessonIds(), true)));
pin('and deletes its stored value', null, $lessons()->find($quizId));
pin('the other entries stay, in order', array_map(static fn (array $s): array => array($s[0], array_values(array_diff($s[1], array($quizId)))), $kept), $rowsOf($paid));

harness_section('two admins adding at once');
// The racer stands in for a save that holds the course; both posts carry the same outline, drawn before either was sent.
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
$lock  = Courses::lockName($paid);
pin('the racer holds the course', '1', (string) $racer->query("SELECT GET_LOCK('" . $racer->real_escape_string($lock) . "', 0)")->fetch_row()[0]);
$had    = count($stored()->find($paid)->lessonIds());
$fields = array('lms_do' => 'add-lesson', 'course' => $paid, 'section' => $ids[0]) + $form();
$kids   = array();
foreach (array(1, 2) as $unused) {
    $pipes  = array();
    $proc   = proc_open(
        array(PHP_BINARY, __DIR__ . '/lib/post-child.php', $database, (string) $boss, Screens::COURSE, (string) json_encode($fields), (string) json_encode(array('course' => $paid, 'section' => $ids[0])), '1'),
        array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes,
        null,
        array('SHOPCLASS_CORE' => $lmsCore) + getenv()
    );
    $kids[] = array($proc, $pipes);
}
$waiting = 0;
for ($until = microtime(true) + 30; microtime(true) < $until; usleep(20000)) {
    $waiting = 0;
    foreach ($admin->query('SHOW FULL PROCESSLIST')->fetch_all(MYSQLI_ASSOC) as $thread) {
        $waiting += $thread['db'] === DB_NAME && str_contains((string) $thread['Info'], 'GET_LOCK(\'' . $lock) ? 1 : 0;
    }
    if ($waiting >= 2 || count(array_filter($kids, static fn (array $k): bool => proc_get_status($k[0])['running'])) < 2) {
        break;
    }
}
pin('both posts wait for the course', 2, $waiting);
$racer->query("SELECT RELEASE_LOCK('" . $racer->real_escape_string($lock) . "')");
$said = array();
foreach ($kids as [$proc, $pipes]) {
    $out = (string) stream_get_contents($pipes[1]);
    proc_close($proc);
    $said[] = preg_match('/LMS_RESULT (.*)$/m', $out, $m) === 1 ? ((array) json_decode($m[1], true))['flash'][0][0] ?? '' : 'crashed';
}
$racer->close();
pin('both are added', array('ok', 'ok'), $said);
pin('and the outline keeps both lessons', $had + 2, count($stored()->find($paid)->lessonIds()));

harness_section('a delete while a save holds the course');
$gone  = $stored()->find($paid)->lessonIds()[0];
$racer = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) ini_get('mysqli.default_port'));
pin('the racer holds the course', '1', (string) $racer->query("SELECT GET_LOCK('" . $racer->real_escape_string($lock) . "', 0)")->fetch_row()[0]);
$pipes = array();
$proc  = proc_open(
    array(PHP_BINARY, __DIR__ . '/lib/post-child.php', $database, (string) $boss, Screens::LESSON, (string) json_encode(array('lms_do' => 'delete', 'course' => $paid, 'lesson' => $gone)), '[]', '1'),
    array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes,
    null,
    array('SHOPCLASS_CORE' => $lmsCore) + getenv()
);
$waiting = 0;
for ($until = microtime(true) + 30; microtime(true) < $until && proc_get_status($proc)['running']; usleep(20000)) {
    $waiting = 0;
    foreach ($admin->query('SHOW FULL PROCESSLIST')->fetch_all(MYSQLI_ASSOC) as $thread) {
        $waiting += $thread['db'] === DB_NAME && str_contains((string) $thread['Info'], 'GET_LOCK(\'' . $lock) ? 1 : 0;
    }
    if ($waiting >= 1) {
        break;
    }
}
pin('the delete waits for the course', 1, $waiting);
// What the save holding the lock writes: one more lesson in the outline.
$late   = $lessons()->create($paid, Lesson::LESSON, 'Added while the delete waited');
$course = $stored()->find($paid);
$course->sections[0]['items'][] = $late->id;
$stored()->save($course);
$racer->query("SELECT RELEASE_LOCK('" . $racer->real_escape_string($lock) . "')");
stream_get_contents($pipes[1]);
proc_close($proc);
$racer->close();
$left = $stored()->find($paid)->lessonIds();
pin('the delete reads the outline fresh: its lesson goes and the new one stays', array(false, true), array(in_array($gone, $left, true), in_array($late->id, $left, true)));

harness_section('removing');

$r = $send($boss, Screens::COURSES, array('lms_do' => 'remove-course', 'course' => $paid));
pin('the course goes', null, $stored()->find($paid));
pin('with its lessons', array(null, null), array($lessons()->find($w[0]), $lessons()->find($w[4])));
check('and the product stays', isset(CourseList::facts(array($paid))[$paid]));

exit(harness_result());
