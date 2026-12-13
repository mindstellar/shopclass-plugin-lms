<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The course, lesson and quiz pages: each access state leads to the right outcome and prints only what it may. */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Access;
use mindstellar\lms\Course;
use mindstellar\lms\Decision;
use mindstellar\lms\Front\Actions;
use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Quiz;

$enrolledAt = strtotime('2026-11-18 10:00:00 UTC');
$early      = strtotime('2026-11-20 12:00:00 UTC');
$late       = strtotime('2026-11-26 12:00:00 UTC');

$enrol = lms_world();
lms_files();
$typing = Plugin::lessons()->find(lms_lesson_id('Typing data'));
$typing->body  = 'TYPING SECRET TEXT';
$typing->video = array('provider' => 'vimeo', 'id' => '12345678');
Plugin::lessons()->save($typing);
$quiz = Plugin::lessons()->find(lms_lesson_id('Quiz one'));
$quiz->quiz = array('questions' => array(array('q' => 'SECRET QUESTION', 'options' => array(array('text' => 'SECRET OPTION', 'right' => true)))));
Plugin::lessons()->save($quiz);
$welcome = lms_lesson_id('Welcome <b>all</b>');
$typingId = lms_lesson_id('Typing data');
$quizId   = lms_lesson_id('Quiz one');
$formulas = lms_lesson_id('Formulas');

$go = static fn (int $lesson, int $user, bool $admin = false, ?int $now = null): array => PageData::resolve(Routes::LESSON, $lesson, $user, $admin, $now ?? $early);

harness_section('lesson outcomes');
pin('a lesson that is not there is 404', 'not_found', $go(99999, 5)['kind']);
$r = $go($typingId, 0);
check('signed out: login with the lesson as the way back', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return=' . rawurlencode('https://example.test/lms-learn-lesson/' . $typingId)), json_encode($r));
$r = $go($welcome, 0);
pin('signed out on a preview lesson: shown', array('show', Decision::PREVIEW), array($r['kind'], $r['view']['state'] ?? ''));
$GLOBALS['flashes'] = array();
$r = $go($typingId, 5);
pin('no seat: back to the product page', array('redirect', 'https://example.test/p/10'), array($r['kind'], $r['to'] ?? ''));
check('no seat: with a plain message', ($r['flash'] ?? '') !== '');
$seat = $enrol->insert(5, 10, null, $enrolledAt);
pin('a student before the drip day: locked page', array('show', Decision::LOCKED), array($go($typingId, 5)['kind'], $go($typingId, 5)['view']['state']));
pin('a student on an open lesson: shown', Decision::OPEN, $go($formulas, 5)['view']['state']);
pin('after the drip day it opens', Decision::OPEN, $go($typingId, 5, false, $late)['view']['state']);
pin('an administrator: shown with the preview bar state', Decision::ADMIN, $go($typingId, 0, true)['view']['state']);
$enrol->setStatus($seat->id, 'revoked', null);
pin('a revoked seat goes back to the product page', 'redirect', $go($formulas, 5)['kind']);
$enrol->setStatus($seat->id, 'active', null);
Products::$finder = static fn (array $ids): array => array(10 => array('title' => 'Hidden', 'price' => 0, 'currency' => 'EUR', 'live' => false, 'url' => 'https://example.test/p/10', 'image' => ''));
pin('a hidden product is 404 for a student', 'not_found', $go($formulas, 5)['kind']);
pin('and shown to an administrator', 'show', $go($formulas, 0, true)['kind']);
lms_world();
lms_files();

harness_section('course and My courses outcomes');
$enrol = Plugin::$enrolmentStore;
$course = static fn (int $id, int $user, bool $admin = false): array => PageData::resolve(Routes::COURSE, $id, $user, $admin, $early);
pin('a product that is not a course is 404', 'not_found', $course(99, 5)['kind']);
$r = $course(10, 0);
check('signed out: login', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return='), json_encode($r));
pin('a stranger goes to the product page', array('redirect', 'https://example.test/p/10'), array($course(10, 5)['kind'], $course(10, 5)['to']));
$enrol->insert(5, 10, null, $enrolledAt);
$r = $course(10, 5);
pin('a student sees the course page', array('show', 'course', false), array($r['kind'], $r['view']['page'], $r['view']['admin']));
$html = lms_render($r['view']);
check('rows link to open lessons', str_contains($html, 'href="https://example.test/lms-learn-lesson/' . $formulas . '"'));
check('a quiz row links to its page', str_contains($html, 'href="https://example.test/lms-learn-lesson/' . $quizId . '"'));
check('a locked row says when it opens and has no link', str_contains($html, 'Opens ') && !str_contains($html, 'lms-learn-lesson/' . $typingId));
check('the course title is escaped', str_contains($html, 'Spreadsheets &lt;i&gt;101&lt;/i&gt;') && !str_contains($html, '<i>101</i>'));
check('nothing private', !str_contains($html, 'SECRET') && !str_contains($html, 'TOKEN'));
check('a start link to the first open lesson', str_contains($html, 'Start the course') && str_contains($html, 'href="https://example.test/lms-learn-lesson/' . $welcome . '"'));
pin('an administrator sees it with the bar', array('show', true), array($course(10, 0, true)['kind'], $course(10, 0, true)['view']['admin']));
pin('My courses: signed out goes to login', 'redirect', PageData::resolve(Routes::MINE, 0, 0, false, $early)['kind']);
pin('My courses: signed in is shown', 'show', PageData::resolve(Routes::MINE, 0, 5, false, $early)['kind']);

harness_section('the request');
Pages::$view = null;
Routes::$current = Routes::LESSON;
Params::$params  = array('id' => (string) $formulas);
$GLOBALS['lmsUser'] = 5;
Pages::takeSent();
Pages::prepare($early);
pin('a student request is shown and keeps the view', array('lesson', Decision::OPEN), array(Pages::$view['page'] ?? '', Pages::$view['state'] ?? ''));
pin('and is marked private', array('Cache-Control: private, no-store'), Pages::takeSent());
pin('with the page style and script', array('style:lms-front', 'script:lms-front'), $GLOBALS['enqueued']);
Params::$params = array('id' => (string) $typingId);
$GLOBALS['lmsUser'] = 6;
$to = '';
try {
    Pages::prepare($early);
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('a stranger is sent to the product page, also private', array('https://example.test/p/10', 1), array($to, count(Pages::takeSent())));
check('with a message', count($GLOBALS['flashes']) === 1 && str_starts_with($GLOBALS['flashes'][0], 'info:'));
Routes::$current = 'lms-enrol';
Pages::prepare($early);
pin('another route is left alone', array(), Pages::takeSent());
Routes::$current = null;
$GLOBALS['lmsUser'] = 0;

harness_section('what a lesson page prints');
lms_world();
lms_files();
$enrol = Plugin::$enrolmentStore;
$enrol->insert(5, 10, null, $enrolledAt);
$typing = Plugin::lessons()->find($typingId = lms_lesson_id('Typing data'));
$typing->body  = 'TYPING SECRET TEXT';
$typing->video = array('provider' => 'vimeo', 'id' => '12345678');
Plugin::lessons()->save($typing);
$quiz = Plugin::lessons()->find(lms_lesson_id('Quiz one'));
$quiz->quiz = array('questions' => array(array('q' => 'SECRET QUESTION', 'options' => array(array('text' => 'SECRET OPTION', 'right' => true)))));
Plugin::lessons()->save($quiz);
$welcome = lms_lesson_id('Welcome <b>all</b>');
$quizId  = lms_lesson_id('Quiz one');
$formulas = lms_lesson_id('Formulas');

$GLOBALS['hooks'] = array();
$view = $go($typingId, 5)['view'];
pin('a locked lesson keeps only its title and day', array('state', 'title', 'opensAt'), array_keys($view['lesson']));
$html = lms_render($view);
check('the locked page says when', str_contains($html, 'Opens on') && str_contains($html, 'Wednesday 25 November'), substr($html, 0, 200));
check('no text, video or file token on the locked page', !str_contains($html, 'TYPING SECRET') && !str_contains($html, '12345678') && !str_contains($html, 'TOKEN') && !str_contains($html, 'data-embed'));
check('it links to the next open lesson and the outline', str_contains($html, '<a class="lms-btn lms-next-open" href="https://example.test/lms-learn-lesson/' . $quizId . '">Go to the next open lesson</a>') && str_contains($html, 'lms-learn-course/10'), $html);
check('it lists what else is waiting, behind a lock', str_contains($html, '<li><span class="lms-ico lms-ico-lock" aria-hidden="true"></span>Section 1 · 1 lesson<span>25 Nov</span></li>'), $html);
check('the theme hook runs once in the top bar', $GLOBALS['hooks'] === array('lms_lesson_top'));
check('the rail shows the opening day, with a link for it', str_contains($html, 'Opens 25 Nov'));
$bar = substr($html, (int) strpos($html, 'lms-phone-bar'));
check('the phone bar is there, with a lock and the short date', str_contains($bar, 'disabled') && str_contains($bar, '<span class="lms-ico lms-ico-lock" aria-hidden="true"></span>Opens 25 Nov</button>'), $bar);
check('with the way on to the next open lesson', str_contains($bar, '<a class="lms-btn lms-btn-2 lms-next-open" href="https://example.test/lms-learn-lesson/' . $quizId . '" aria-label="Go to the next open lesson">') && !str_contains($bar, 'aria-label="Next lesson"'), $bar);

$view = $go($welcome, 0)['view'];
$html = lms_render($view);
check('a preview shows its text and the bar', str_contains($html, 'SECRET BODY') && str_contains($html, 'lms-preview-bar') && str_contains($html, 'free preview'));
check('a preview lists file names and asks to enrol', str_contains($html, 'notes.pdf') && str_contains($html, 'Enrol to download') && !str_contains($html, 'Download<'));
check('a preview carries no file token or download link', !str_contains($html, 'TOKEN') && !str_contains($html, 'digital-goods-download'));
check('the video waits for a click', str_contains($html, 'data-embed="https://www.youtube-nocookie.com/embed/SECRETVIDEO1"') && str_contains($html, 'lms-play') && !str_contains($html, '<iframe'));
check('the title is escaped', str_contains($html, 'Welcome &lt;b&gt;all&lt;/b&gt;') && !str_contains($html, '<b>all</b>'));
check('the course name is escaped', str_contains($html, 'Spreadsheets &lt;i&gt;101&lt;/i&gt;'));
check('the position line', str_contains($html, 'Section 1 · Lesson 1 of 4'));
check('a named section carries its number on the rail, an unnamed one only "Section n"', str_contains($html, '<summary><b>1. Start</b>') && str_contains($html, '<summary><b>Section 2</b>'), $html);
check('a file row has its mark and says its kind and size', (bool) preg_match('~<li>\s*<span class="lms-ico lms-ico-file" aria-hidden="true"></span>\s*<div><b>notes\.pdf</b><small>PDF · [0-9.]+ (B|KB|MB)</small></div>~', $html), $html);
$small            = Products::$finder;
Products::$finder = static fn (array $ids): array => array_map(static fn (array $p): array => $p + array('photo' => 'https://example.test/i/10-full.jpg'), $small($ids));
pin('the poster is the full-size photo, the small one when there is no other', array('https://example.test/i/10-full.jpg', 'https://example.test/i/10.jpg'), array($go($welcome, 0)['view']['poster'], $view['poster']));
Products::$finder = $small;
$welcomeLesson       = Plugin::lessons()->find($welcome);
$welcomeLesson->drip = 3;
Plugin::lessons()->save($welcomeLesson);
$view = $go($welcome, 5)['view'];
pin('an enrolled student on a preview not yet open sees the preview', Decision::PREVIEW, $view['state']);
check('and gets no enrol bar', !str_contains(lms_render($view), 'lms-preview-bar'));
$welcomeLesson->drip = 0;
Plugin::lessons()->save($welcomeLesson);

$view = $go($typingId, 5, false, $late)['view'];
$html = lms_render($view);
check('an open lesson with files has download links', str_contains($html, 'href="https://example.test/digital-goods-download/TOKENEIGHT"') && str_contains($html, 'Download') && !str_contains($html, 'TOKENSEVEN'));
check('the vimeo link is the privacy one', str_contains($html, 'data-embed="https://player.vimeo.com/video/12345678?dnt=1"'));

$view = $go($quizId, 5)['view'];
$html = lms_render($view);
pin('a quiz with no usable question is a draft', 'draft', $view['quiz']['mode']);
check('its page has the title and says it is not ready', str_contains($html, 'Quiz one') && str_contains($html, 'This quiz is not ready yet.') && !str_contains($html, '<form'), $html);
check('and none of its questions or answers', !str_contains($html, 'SECRET QUESTION') && !str_contains($html, 'SECRET OPTION'));
pin('the quiz view holds no quiz array', false, array_key_exists('quiz', $view['lesson']));

harness_section('previous and next');
$nav = static fn (int $id): array => array(($go($id, 5, false, $late)['view']['prev']['title'] ?? null), ($go($id, 5, false, $late)['view']['next']['title'] ?? null));
pin('the first lesson has no previous', array(null, 'Typing data'), $nav($welcome));
pin('the quiz is the next one after the lesson before it', array('Welcome <b>all</b>', 'Quiz one'), $nav($typingId));
pin('on the quiz page itself', array('Typing data', 'Formulas'), $nav($quizId));
pin('the last has no next, and the quiz before it', array('Quiz one', null), $nav($formulas));
$early_view = $go($welcome, 5)['view'];
pin('a locked row is still the next one', 'Typing data', $early_view['next']['title']);
check('the position in the second section', str_contains(lms_render($go($formulas, 5)['view']), 'Section 2 · Lesson 4 of 4'));

harness_section('the rail follows Access');
$course10 = Plugin::courses()->find(10);
foreach (array(
    'signed out'       => array(0, false, $early),
    'a stranger'       => array(6, false, $early),
    'a student early'  => array(5, false, $early),
    'a student late'   => array(5, false, $late),
    'an administrator' => array(0, true, $early),
    'a student admin'  => array(5, true, $early),
) as $label => [$user, $admin, $at]) {
    $seat = $user > 0 ? $enrol->find($user, 10) : null;
    $rows = array();
    foreach (PageData::items($course10, $seat !== null && $seat->isActive() ? $seat : null, $admin, $at) as $row) {
        $rows[$row['id']] = $row['state'];
    }
    $want = array();
    foreach ($rows as $id => $_) {
        $want[$id] = str_replace(Decision::SIGN_IN, Decision::NOT_ENROLLED, Access::lesson($user, $id, $admin, $at)->state);
    }
    pin($label . ': every row says what Access says', $want, $rows);
}

harness_section('progress on the lesson page');
$ticks = static fn (string $html): array => preg_match_all('~<i class="lms-st (is-[a-z]+)" role="img" aria-label="([^"]+)"~', $html, $m) > 0 ? array_map(null, $m[1], $m[2]) : array();
$todo  = array('is-todo', 'Not done');
$done  = array('is-done', 'Done');
$lock  = array('is-locked', 'Locked');
$view  = $go($formulas, 5)['view'];
$html  = lms_render($view);
check('a student sees the count and the bar in the top bar', str_contains($html, 'lms-top-progress') && str_contains($html, '<b data-lms-count>0</b> of 4 done') && str_contains($html, 'aria-valuenow="0"') && str_contains($html, 'data-lms-bar'), $html);
check('and a short count for a narrow bar, hidden from screen readers', str_contains($html, '<span class="lms-progress-label lms-progress-short" aria-hidden="true"><b data-lms-count>0</b> of 4</span>'), $html);
pin('every rail row starts with its tick', array($todo, $lock, $todo, $todo), $ticks($html));
check('each section says how many are done', str_contains($html, '<small data-lms-section="1"><span data-lms-n>0</span> of 3 done</small>') && str_contains($html, '<small data-lms-section="2"><span data-lms-n>0</span> of 1 done</small>'));
pin('the Mark done form is in the title bar and the phone bar', 2, substr_count($html, '<form class="lms-done-form nocsrf" method="post" action="https://example.test/lms-complete"'));
pin('each with its token', 2, substr_count($html, 'FORMTOKEN'));
check('the form carries the lesson id and asks for done', substr_count($html, 'name="lesson" value="' . $formulas . '"') === 2 && substr_count($html, 'name="done" value="1"') === 2 && !str_contains($html, 'name="done" value="0"'));
check('the button is not pressed and says Mark done', substr_count($html, 'aria-pressed="false"') === 2 && str_contains($html, 'Mark done') && !str_contains($html, 'aria-pressed="true"'));
check('the Completed note waits hidden', preg_match('~<p class="lms-completed"[^>]* hidden>~', $html) === 1, $html);
Plugin::enrolments()->mark(5, 10, $formulas, true);
$view = $go($formulas, 5)['view'];
$html = lms_render($view);
pin('after a mark the row is ticked', array($todo, $lock, $todo, $done), $ticks($html));
check('the count and the bar move', str_contains($html, '<b data-lms-count>1</b> of 4 done') && str_contains($html, 'aria-valuenow="25"') && str_contains($html, 'style="width:25%"'));
check('the section count moves', str_contains($html, '<small data-lms-section="2"><span data-lms-n>1</span> of 1 done</small>'));
check('the form now asks to un-mark and the button is pressed', substr_count($html, 'name="done" value="0"') === 2 && substr_count($html, 'aria-pressed="true"') === 2 && !str_contains($html, 'name="done" value="1"'));
pin('the view says so', array(1, 4, 25, true, true), array($view['progress']['done'], $view['progress']['total'], $view['progress']['percent'], $view['done'], $view['markable']));
$html = lms_render($go($typingId, 5)['view']);
check('the locked page has the count and the ticks', str_contains($html, '<b data-lms-count>1</b> of 4 done') && $ticks($html) === array($todo, $lock, $todo, $done));
check('and no form', !str_contains($html, 'lms-done-form') && !str_contains($html, 'FORMTOKEN'));
$html = lms_render($go($quizId, 5)['view']);
check('a quiz page has the count and no form', str_contains($html, 'data-lms-count') && !str_contains($html, 'lms-done-form'));
check('a quiz row has a todo tick and a link', $ticks($html)[2] === $todo && str_contains($html, 'href="https://example.test/lms-learn-lesson/' . $quizId . '"'));
check('a quiz page has no phone bar', !str_contains($html, 'lms-phone-bar'), $html);
foreach (array('a preview visitor' => $go($welcome, 0)['view'], 'a signed-in visitor on a preview' => $go($welcome, 6)['view'], 'an admin preview' => $go($formulas, 0, true)['view']) as $label => $view) {
    $html = lms_render($view);
    check($label . ' gets no form, no counts and no ticks', !str_contains($html, 'lms-done-form') && !str_contains($html, 'FORMTOKEN') && !str_contains($html, 'lms-progress') && !str_contains($html, 'data-lms-count') && !str_contains($html, 'data-lms-section') && !str_contains($html, 'lms-st') && !str_contains($html, 'lms-completed'), $html);
    pin($label . ': the view carries no progress', array(null, false, false), array($view['progress'], $view['markable'], $view['done']));
}

harness_section('progress on the course page');
$lessonUrl = static fn (int $id): string => 'https://example.test/lms-learn-lesson/' . $id;
$html = lms_render($course(10, 5)['view']);
check('the bar and the count are under the title', str_contains($html, 'aria-valuenow="25"') && str_contains($html, '1 of 4 done'), $html);
pin('every row has its tick', array($todo, $lock, $todo, $done), $ticks($html));
check('the button says Continue and goes to the first lesson not done', preg_match('~<a class="lms-btn" href="' . preg_quote($lessonUrl($welcome), '~') . '">Continue</a>~', $html) === 1 && !str_contains($html, 'Start the course'), $html);
check('no Completed line yet', !str_contains($html, 'lms-completed'));
check('and no Certificate button on an unfinished course', !str_contains($html, 'lms-cert-link') && $course(10, 5)['view']['certificateUrl'] === '');
$html = lms_render($course(10, 0, true)['view']);
check('an admin preview has no bar, count or tick', !str_contains($html, 'lms-progress') && !str_contains($html, 'lms-st') && str_contains($html, 'Start the course'));
$resume = static fn (int $now): string => PageData::resume(PageData::items(Plugin::courses()->find(10), $enrol->find(5, 10), false, $now))['url'];
pin('resume: the first open lesson that is not done', $lessonUrl($welcome), $resume($early));
Plugin::enrolments()->mark(5, 10, $welcome, true);
pin('resume skips done and locked rows and a quiz with no questions, and has nothing left', '', $resume($early));
pin('resume: a lesson that has opened since', $lessonUrl($typingId), $resume($late));
$html = lms_render($course(10, 5)['view']);
check('with nothing left to open the button says Review lessons', preg_match('~<a class="lms-btn" href="' . preg_quote($lessonUrl($welcome), '~') . '">Review lessons</a>~', $html) === 1, $html);

harness_section('Completed');
$outline = Plugin::courses()->find(10);
Plugin::courses()->save(new Course(10, true, array(
    array('id' => 1, 'title' => 'Start', 'items' => array($welcome, $typingId)),
    array('id' => 2, 'title' => '', 'items' => array($formulas)),
)));
pin('two of three done is not Completed', null, $enrol->find(5, 10)->completedAt);
Plugin::enrolments()->mark(5, 10, $typingId, true);
$completedAt = $enrol->find(5, 10)->completedAt;
check('the last mark completes the course', $completedAt !== null);
$r = PageData::resolve(Routes::COURSE, 10, 5, false, $late);
$html = lms_render($r['view']);
check('the course page says Completed with the date', str_contains($html, '<p class="lms-completed">') && str_contains($html, 'Completed on ' . PageData::date((int) $completedAt, 'j F Y')), $html);
check('with a full bar and Review lessons', str_contains($html, 'aria-valuenow="100"') && str_contains($html, '3 of 3 done') && str_contains($html, 'Review lessons'));
$view = $go($typingId, 5, false, $late)['view'];
check('a visit to a lesson of a completed course keeps the Completed note hidden', preg_match('~<p class="lms-completed"[^>]*>~', lms_render($view), $m) === 1 && str_contains($m[0], 'hidden'));
$sheet = 'https://example.test/lms-learn-certificate/10';
$certButton = '<a class="lms-btn lms-btn-2 lms-cert-link" href="' . $sheet . '"><span class="lms-ico lms-ico-award" aria-hidden="true"></span>Certificate</a>';
$html = lms_render($r['view']);
check('the completed course page has the Certificate button after the Completed line', preg_match('~<p class="lms-completed">Completed on [^<]+</p>\s*' . preg_quote($certButton, '~') . '~', $html) === 1, $html);
pin('its view carries the sheet address', $sheet, $r['view']['certificateUrl']);
$note = static fn (string $html): string => preg_match('~<p class="lms-completed" role="status"[^>]*>.*?</p>~s', $html, $m) === 1 ? $m[0] : '';
pin('the lesson view carries it too, for the note', $sheet, $view['certificateUrl']);
check('the hidden note already links the certificate, so the script needs no address', str_contains($note(lms_render($view)), '<a href="' . $sheet . '">See your certificate</a>') && !str_contains($note(lms_render($view)), 'lms-learn"'), $note(lms_render($view)));
$html = lms_render(array('finished' => true) + $view);
check('after the finishing mark the note shows, with the certificate link in place of My courses', preg_match('~<p class="lms-completed"[^>]*>~', $html, $m) === 1 && !str_contains($m[0], 'hidden') && str_contains($note($html), 'You have completed this course. <a href="' . $sheet . '">See your certificate</a>') && !str_contains($note($html), 'My courses'), $html);
$switchOn = Plugin::courses()->find(10);
Plugin::courses()->save(new Course(10, false, $switchOn->sections));
$off  = PageData::resolve(Routes::COURSE, 10, 5, false, $late)['view'];
$html = lms_render($off);
check('a course without certificates: Completed line and no button', str_contains($html, 'Completed on ') && !str_contains($html, 'lms-cert-link') && !str_contains($html, 'lms-learn-certificate') && $off['certificateUrl'] === '', $html);
$offView = $go($typingId, 5, false, $late)['view'];
$html    = lms_render(array('finished' => true) + $offView);
check('and its lesson note links My courses', $offView['certificateUrl'] === '' && str_contains($note($html), '<a href="https://example.test/lms-learn">My courses</a>') && !str_contains($html, 'certificate'), $html);
Plugin::courses()->save($switchOn);
check('an admin preview of a switch-on course has no button and no address', $course(10, 0, true)['view']['certificateUrl'] === '' && !str_contains(lms_render($course(10, 0, true)['view']), 'lms-cert-link') && $go($typingId, 0, true)['view']['certificateUrl'] === '');
pin('all done on a completed seat is finished', true, PageData::finished($enrol->find(5, 10), array('complete' => true)));
pin('one un-marked is not', false, PageData::finished($enrol->find(5, 10), array('complete' => false)));
$r = Actions::mark('POST', 5, $typingId, false, $late);
pin('un-marking goes back to the plain lesson page', 'https://example.test/lms-learn-lesson/' . $typingId, $r['to']);
$r = Actions::mark('POST', 5, $typingId, true, $late);
pin('the mark that leaves the course finished goes back with finished=1', 'https://example.test/lms-learn-lesson/' . $typingId . '?finished=1', $r['to']);
Plugin::enrolments()->mark(5, 10, $typingId, false);
$html = lms_render(PageData::resolve(Routes::COURSE, 10, 5, false, $late)['view']);
check('un-marking keeps Completed and lowers the count', str_contains($html, 'Completed on ') && str_contains($html, '2 of 3 done') && str_contains($html, 'Continue'));
check('and keeps the Certificate button', str_contains($html, $certButton));
$enrol->setStatus($enrol->find(5, 10)->id, 'revoked', null);
pin('a revoked student gets no course page, so no button', 'redirect', PageData::resolve(Routes::COURSE, 10, 5, false, $late)['kind']);
$enrol->setStatus($enrol->find(5, 10)->id, 'active', null);
Plugin::courses()->save($outline);
Plugin::enrolments()->mark(5, 10, $typingId, false);
Plugin::enrolments()->mark(5, 10, $welcome, false);

harness_section('quiz: the page by state');
lms_world();
$enrol    = Plugin::$enrolmentStore;
$seat     = $enrol->insert(5, 10, null, $enrolledAt);
$welcome  = lms_lesson_id('Welcome <b>all</b>');
$typingId = lms_lesson_id('Typing data');
$formulas = lms_lesson_id('Formulas');
$quizId   = lms_real_quiz(array('attempts' => 2, 'pass' => 60, 'intro' => 'Read <b>each</b> one twice.'));
$quizUrl  = $lessonUrl($quizId);
$quizView = static fn (bool $take = false, int $user = 5, bool $admin = false): array => PageData::resolve(Routes::LESSON, $quizId, $user, $admin, $early, $take)['view'];
$try      = static fn (int $right): string => Plugin::enrolments()->attempt(5, 10, $quizId, lms_answers($right), Quiz::rev(Plugin::lessons()->find($quizId)->quiz))['kind'];
$quizHtml = '';

$view = $quizView();
pin('a first visit shows the questions', array('take', array('count' => 3, 'pass' => 60, 'limit' => 2, 'try' => 1, 'left' => 2)), array($view['quiz']['mode'], $view['quiz']['rules']));
$html = lms_render($view);
$quizHtml .= $html;
check('the rules line counts', str_contains($html, '<li class="lms-rule-count">3 questions</li>') && str_contains($html, '<li class="lms-rule-pass">Pass mark 60%</li>') && str_contains($html, '<li class="lms-rule-tries">Attempt 1 of 2</li>'), $html);
check('the position line and the intro, escaped', str_contains($html, 'Section 1 · Quiz') && str_contains($html, 'Read &lt;b&gt;each&lt;/b&gt; one twice.'));
check('the form posts to the quiz route with one token, the quiz id and the shape mark', substr_count($html, '<form class="lms-quiz-form nocsrf" method="post" action="https://example.test/lms-learn-quiz"') === 1 && substr_count($html, 'FORMTOKEN') === 1 && str_contains($html, 'name="lesson" value="' . $quizId . '"') && str_contains($html, 'name="rev" value="' . Quiz::rev(Plugin::lessons()->find($quizId)->quiz) . '"'), $html);
check('one answer and true or false are radios that must be filled, several is a set of ticks', substr_count($html, 'type="radio" name="a[101][]"') === 3 && substr_count($html, 'type="radio" name="a[103][]"') === 2 && substr_count($html, 'type="checkbox" name="a[102][]"') === 3 && substr_count($html, ' required>') === 5, $html);
check('each kind has its hint', str_contains($html, 'Choose one answer.') && str_contains($html, 'Choose all that apply.') && str_contains($html, 'True or false?'));
check('no Mark done form on a quiz', !str_contains($html, 'lms-done-form'));
check('the rail row is a link with the question count', preg_match('~<a href="' . preg_quote($quizUrl, '~') . '" aria-current="page">.*?<small>' . preg_quote('<span class="lms-ty lms-ty-quiz" aria-hidden="true"></span>', '~') . '3 questions</small>~s', $html) === 1, $html);
check('the course page row too', preg_match('~<a class="lms-t" href="' . preg_quote($quizUrl, '~') . '">Quiz one</a>\s*<span class="lms-d">' . preg_quote('<span class="lms-ty lms-ty-quiz" aria-hidden="true"></span>', '~') . '3 questions</span>~', lms_render($course(10, 5)['view'])) === 1);

pin('a failed try is marked', 'marked', $try(1));
$view = $quizView();
pin('after a failed try: the result, not passed', array('result', 'fail'), array($view['quiz']['mode'], $view['quiz']['result']['verdict']));
$html = lms_render($view);
$quizHtml .= $html;
check('it says so with the numbers of that try', str_contains($html, '<div class="lms-result is-fail">') && str_contains($html, 'Not passed') && str_contains($html, 'Not this time. You can try again.') && str_contains($html, 'You got 1 of 3 right (33%). The pass mark is 60%.'), $html);
check('score, attempts and course facts', str_contains($html, '<dd>1 of 3 · 33%</dd>') && str_contains($html, '<dd>1 of 2 used · 1 left</dd>') && str_contains($html, '<dd>0 of 4 done</dd>'), $html);
check('the bar is as wide as the score, with the pass line', str_contains($html, 'class="lms-score-fill" style="width:33%"') && str_contains($html, 'class="lms-passline" style="inset-inline-start:60%"><span>Pass 60%</span>'), $html);
check('Try again opens the questions, Back to the lessons the outline', str_contains($html, '<a class="lms-btn" href="' . $quizUrl . '?take=1">Try again</a>') && str_contains($html, 'href="https://example.test/lms-learn-course/10">Back to the lessons</a>'), $html);
check('no form and no question on a result', !str_contains($html, '<form') && !str_contains($html, 'OPT-'));
$view = $quizView(true);
pin('with take=1 the questions are back, as the second try', array('take', 2, 1), array($view['quiz']['mode'], $view['quiz']['rules']['try'], $view['quiz']['rules']['left']));
check('and the rules line follows', str_contains(lms_render($view), 'Attempt 2 of 2'));

$try(0);
$view = $quizView();
pin('no try left: the result says so', array('result', 'none'), array($view['quiz']['mode'], $view['quiz']['result']['verdict']));
pin('take=1 does not bring the questions back', 'result', $quizView(true)['quiz']['mode']);
$html = lms_render($view);
$quizHtml .= $html;
check('with the best score, not the last', str_contains($html, '<div class="lms-result is-none">') && str_contains($html, 'No attempts left') && str_contains($html, 'You have used all 2 attempts.') && str_contains($html, 'Your best score is 1 of 3 (33%), and the pass mark is 60%.') && str_contains($html, '<dd>Best 1 of 3 · 33%</dd>') && str_contains($html, '<dd>2 of 2 used</dd>'), $html);
check('and a way to ask for another try', str_contains($html, '<a class="lms-btn" href="https://example.test/contact">Contact the academy</a>') && str_contains($html, 'Back to the lessons') && !str_contains($html, 'Try again'), $html);
pin('the third post is closed', 'closed', $try(3));

Plugin::enrolments()->retry($seat->id, $quizId);
pin('after the admin allows another try the last result shows, with a way in', array('result', 'fail', 0), array($quizView()['quiz']['mode'], $quizView()['quiz']['result']['verdict'], $quizView()['quiz']['result']['used']));
$try(2);
$view = $quizView();
pin('passed: the result', array('result', 'pass'), array($view['quiz']['mode'], $view['quiz']['result']['verdict']));
pin('take=1 after a pass stays the result', 'result', $quizView(true)['quiz']['mode']);
$html = lms_render($view);
$quizHtml .= $html;
check('it says passed and goes on to the next lesson', str_contains($html, '<div class="lms-result is-pass">') && str_contains($html, 'Well done, that quiz counts as done.') && str_contains($html, 'You got 2 of 3 right (66%). The pass mark is 60%.') && str_contains($html, '<dd>1 of 4 done</dd>') && preg_match('~<a class="lms-btn" href="' . preg_quote($lessonUrl($formulas), '~') . '">Next lesson ~', $html) === 1, $html);
check('the rail ticks the quiz', $ticks($html)[2] === $done);
check('no Completed note on a pass that did not finish the course', !str_contains($html, 'lms-completed'));
$html = lms_render(array('finished' => true) + $view);
check('the pass that finished the course shows it, with the certificate link', str_contains($html, '<p class="lms-completed" role="status">You have completed this course. <a href="https://example.test/lms-learn-certificate/10">See your certificate</a></p>'), $html);
$stored = Plugin::lessons()->find($quizId);
$stored->quiz['questions'] = array();
Plugin::lessons()->save($stored);
pin('a pass stays a pass when the quiz loses its questions', array('result', 'pass'), array($quizView()['quiz']['mode'], $quizView()['quiz']['result']['verdict']));

harness_section('quiz: who sees what');
lms_real_quiz(array('attempts' => 0));
$view = $quizView(false, 0, true);
pin('an administrator previews the questions', 'admin', $view['quiz']['mode']);
$html = lms_render($view);
$quizHtml .= $html;
check('with every question disabled and nothing to post', substr_count($html, '<fieldset class="lms-question"') === 3 && substr_count($html, ' disabled>') === 3 && !str_contains($html, '<form') && !str_contains($html, 'FORMTOKEN') && !str_contains($html, 'type="submit"') && !str_contains($html, 'data-lms-quiz') && str_contains($html, 'Admin preview. Answers are not marked.') && str_contains($html, 'No attempt limit'), $html);
$enrol->setStatus($seat->id, 'revoked', null);
pin('a revoked student gets no quiz page', 'redirect', PageData::resolve(Routes::LESSON, $quizId, 5, false, $early)['kind']);
$enrol->setStatus($seat->id, 'active', null);
pin('a stranger gets none either', 'redirect', PageData::resolve(Routes::LESSON, $quizId, 6, false, $early)['kind']);
$stored          = Plugin::lessons()->find($quizId);
$stored->preview = true;
$stored->drip    = 7;
Plugin::lessons()->save($stored);
foreach (array('a signed-out visitor' => 0, 'a signed-in visitor' => 6) as $label => $user) {
    $view = $quizView(false, $user);
    $html = lms_render($view);
    $quizHtml .= $html;
    pin($label . ' on a preview quiz is asked to enrol', array('enrol', false), array($view['quiz']['mode'], array_key_exists('paper', $view['quiz'])));
    check($label . ' sees the rules and no question', str_contains($html, '3 questions') && str_contains($html, 'Enrol in this course to take the quiz.') && str_contains($html, 'href="https://example.test/p/10"') && !str_contains($html, 'QTEXT') && !str_contains($html, 'OPT-') && !str_contains($html, '<form'), $html);
}
$view = $quizView();
pin('a student before the day of a preview quiz waits', array('wait', false), array($view['quiz']['mode'], array_key_exists('paper', $view['quiz'])));
$html = lms_render($view);
$quizHtml .= $html;
check('and reads the day, with no question', str_contains($html, 'You can take this quiz from Wednesday 25 November.') && !str_contains($html, 'QTEXT') && !str_contains($html, '<form'), $html);
$stored->preview = false;
Plugin::lessons()->save($stored);
$view = $quizView();
pin('a quiz before its day is the locked page', array(Decision::LOCKED, false), array($view['state'], array_key_exists('quiz', $view)));
$html = lms_render($view);
check('with no question and no form', str_contains($html, 'Opens on') && !str_contains($html, 'QTEXT') && !str_contains($html, 'OPT-') && !str_contains($html, '<form'), $html);
check('its rail row says how many questions and when', str_contains($html, '<small><span class="lms-ty lms-ty-quiz" aria-hidden="true"></span>3 questions · Opens 25 Nov</small>'), $html);
check('and its course page row', str_contains(lms_render($course(10, 5)['view']), '<span class="lms-d"><span class="lms-ty lms-ty-quiz" aria-hidden="true"></span>3 questions · Opens 25 Nov</span>'));
$view = PageData::resolve(Routes::LESSON, $quizId, 5, false, $late, false)['view'];
pin('on its day the quiz page is back', array(Decision::OPEN, 'result'), array($view['state'], $view['quiz']['mode']));
$stored->drip = 0;
Plugin::lessons()->save($stored);

harness_section('quiz: Continue');
lms_world();
$enrol  = Plugin::$enrolmentStore;
$seat   = $enrol->insert(5, 10, null, $enrolledAt);
$quizId = lms_real_quiz(array('attempts' => 1));
Plugin::enrolments()->mark(5, 10, $welcome, true);
$next = static fn (): array => array_slice(array_values(PageData::resume(PageData::items(Plugin::courses()->find(10), $enrol->find(5, 10), false, $early))), 0, 2);
pin('resume stops at an open quiz that is not passed', array($lessonUrl($quizId), 'Quiz one'), $next());
pin('a new student still starts at the first lesson', $lessonUrl($welcome), PageData::startUrl(10, 5, $early));
$try(0);
pin('with no try left it goes past the quiz', array($lessonUrl($formulas), 'Formulas'), $next());
Plugin::enrolments()->mark(5, 10, $formulas, true);
pin('and never sticks on it', array('', ''), $next());
lms_real_quiz(array('attempts' => 0));
pin('once the limit is lifted the quiz is the next stop again', array($lessonUrl($quizId), 'Quiz one'), $next());
$try(3);
pin('a passed quiz is done', array('', ''), $next());

harness_section('rows: type icon and length');
lms_world();
$enrol    = Plugin::$enrolmentStore;
$enrol->insert(5, 10, null, $enrolledAt);
$welcome  = lms_lesson_id('Welcome <b>all</b>');
$typingId = lms_lesson_id('Typing data');
$formulas = lms_lesson_id('Formulas');
$quizId   = lms_real_quiz();
$ty       = static fn (string $kind): string => '<span class="lms-ty lms-ty-' . $kind . '" aria-hidden="true"></span>';
pin('each row knows its kind', array('video', 'read', 'quiz', 'read'), array_column(PageData::items(Plugin::courses()->find(10), $enrol->find(5, 10), false, $early), 'kind'));
$rail = lms_render($go($formulas, 5)['view']);
$rail = substr($rail, 0, (int) strpos($rail, '<article'));
check('rail: a video lesson has the play icon before its length', str_contains($rail, '<small>' . $ty('video') . '3 min</small>'), $rail);
check('rail: a text lesson has the read icon and says read; a locked one keeps its length', str_contains($rail, '<small>' . $ty('read') . '1 h read</small>') && str_contains($rail, '<small>' . $ty('read') . '9 min read · Opens 25 Nov</small>'), $rail);
check('rail: a quiz row has the quiz icon and its question count', str_contains($rail, '<small>' . $ty('quiz') . '3 questions</small>'), $rail);
pin('rail: one icon a row', 4, substr_count($rail, 'class="lms-ty '));
check('rail: no question, option or answer of the quiz', !str_contains($rail, 'QTEXT') && !str_contains($rail, 'OPT-') && stripos($rail, 'right') === false, $rail);
$page = lms_render($course(10, 5)['view']);
check('course page: the same icons and lengths', str_contains($page, '<span class="lms-d">' . $ty('video') . '3 min</span>') && str_contains($page, '<span class="lms-d">' . $ty('read') . '9 min read · Opens 25 Nov</span>') && str_contains($page, '<span class="lms-d">' . $ty('quiz') . '3 questions</span>') && str_contains($page, '<span class="lms-d">' . $ty('read') . '1 h read</span>'), $page);
check('course page: no question, option or answer of the quiz', !str_contains($page, 'QTEXT') && !str_contains($page, 'OPT-') && stripos($page, 'right') === false, $page);
$plain          = Plugin::lessons()->find($formulas);
$plain->seconds = 0;
Plugin::lessons()->save($plain);
check('a lesson with no length keeps its icon and says nothing', str_contains(lms_render($course(10, 5)['view']), '<span class="lms-d">' . $ty('read') . '</span>'));
lms_real_quiz(array('attempts' => 1));
Plugin::enrolments()->attempt(5, 10, $quizId, lms_answers(0), Quiz::rev(Plugin::lessons()->find($quizId)->quiz));
check('a quiz with no try left says so after the count', str_contains(lms_render($go($formulas, 5)['view']), '<small>' . $ty('quiz') . '3 questions · No attempts left</small>'));

harness_section('locked: the next open lesson');
lms_world();
$enrol    = Plugin::$enrolmentStore;
$enrol->insert(5, 10, null, $enrolledAt);
$welcome  = lms_lesson_id('Welcome <b>all</b>');
$typingId = lms_lesson_id('Typing data');
$formulas = lms_lesson_id('Formulas');
$quizId   = lms_real_quiz();
$drip     = static function (int $id, int $days): void {
    $lesson       = Plugin::lessons()->find($id);
    $lesson->drip = $days;
    Plugin::lessons()->save($lesson);
};
$nextOpen = static fn (string $html): array => preg_match_all('~<a class="[^"]*lms-next-open[^"]*" href="([^"]+)"~', $html, $m) > 0 ? $m[1] : array();
pin('the link and the phone bar go to the first open lesson after this one', array($lessonUrl($quizId), $lessonUrl($quizId)), $nextOpen(lms_render($go($typingId, 5)['view'])));
$drip($quizId, 7);
pin('a locked row in between is passed over', array($lessonUrl($formulas), $lessonUrl($formulas)), $nextOpen(lms_render($go($typingId, 5)['view'])));
$drip($formulas, 14);
$view = $go($typingId, 5)['view'];
$html = lms_render($view);
pin('with only earlier lessons open there is no such link', array('', array()), array($view['locked']['go'], $nextOpen($html)));
check('and no such words, but the outline button stays', !str_contains($html, 'Go to the next open lesson') && str_contains($html, '>Course outline</a>'), $html);
$bar = substr($html, (int) strpos($html, 'lms-phone-bar'));
check('the phone bar then keeps the plain way on', str_contains($bar, 'aria-label="Next lesson"') && str_contains($bar, $lessonUrl($quizId)), $bar);
pin('every waiting row starts with a lock', array(2, 2), array(count($view['locked']['waiting']), substr_count($html, '<li><span class="lms-ico lms-ico-lock" aria-hidden="true"></span>Section ')));
check('the rows say what waits and when', str_contains($html, 'Section 1 · 2 lessons<span>25 Nov</span>') && str_contains($html, 'Section 2 · 1 lesson<span>2 Dec</span>'), $html);
$html = lms_render($go($formulas, 5)['view']);
check('the last lesson, locked: no link to a next open one', $nextOpen($html) === array() && !str_contains($html, 'Go to the next open lesson'), $html);
$titled        = Plugin::lessons()->find($typingId);
$titled->title = 'Typing "data" <i>x</i>';
Plugin::lessons()->save($titled);
$html = lms_render($go($typingId, 5)['view']);
check('the locked title is escaped', str_contains($html, 'Typing &quot;data&quot; &lt;i&gt;x&lt;/i&gt;') && !str_contains($html, '<i>x</i>'));

harness_section('empty states');
lms_world();
$enrol    = Plugin::$enrolmentStore;
$enrol->insert(5, 10, null, $enrolledAt);
$formulas = lms_lesson_id('Formulas');
$welcome  = lms_lesson_id('Welcome <b>all</b>');
$full     = Plugin::courses()->find(10);
$emptyRow = '<p class="lms-empty">No lessons in this section yet.</p>';
$noLesson = '<p class="lms-empty">This course has no lessons yet.</p>';
$html = lms_render($course(10, 5)['view']);
check('a course with lessons prints neither line', !str_contains($html, 'lms-empty'), $html);
Plugin::courses()->save(new Course(10, true, array(
    array('id' => 1, 'title' => 'Start', 'items' => array($welcome)),
    array('id' => 2, 'title' => 'Later <b>on</b>', 'items' => array()),
    array('id' => 3, 'title' => '', 'items' => array(9999)),
    array('id' => 4, 'title' => 'End', 'items' => array($formulas)),
)));
$view = $course(10, 5)['view'];
$html = lms_render($view);
pin('a section with no entry stays in the outline', array(1, 2, 3, 4), array_column($view['sections'], 'no'));
pin('the course page says so once for each, and keeps the titles', array(2, 4), array(substr_count($html, $emptyRow), substr_count($html, '<section class="lms-course-section">')));
check('the empty section title is escaped', str_contains($html, 'Later &lt;b&gt;on&lt;/b&gt;') && !str_contains($html, '<b>on</b>'));
check('not the whole-course line', !str_contains($html, $noLesson));
$view = $go($formulas, 5)['view'];
$html = lms_render($view);
pin('the rail says it too, and the lesson keeps its section number', array(2, 4, 'Section 4 · Lesson 2 of 2'), array(substr_count($html, $emptyRow), substr_count($html, '<details class="lms-section"'), preg_match('~Section \d · Lesson \d of \d~', $html, $m) === 1 ? $m[0] : ''));
check('an empty section counts nothing', str_contains($html, '<small data-lms-section="2"><span data-lms-n>0</span> of 0 done</small>'), $html);
$railOnly = lms_render(array('sections' => array()) + $view);
check('a rail with no section says the course has no lessons', str_contains(substr($railOnly, 0, (int) strpos($railOnly, '<article')), $noLesson), $railOnly);
Plugin::courses()->save(new Course(10, true, array(array('id' => 1, 'title' => 'Start', 'items' => array()), array('id' => 2, 'title' => '', 'items' => array(9999)))));
$view = $course(10, 5)['view'];
$html = lms_render($view);
pin('a course with no lesson at all: one line, no section and no start button', array(1, 0, 0, ''), array(substr_count($html, $noLesson), substr_count($html, $emptyRow), substr_count($html, 'lms-course-section'), $view['start']));
check('the page still has its title, its count and the way back', str_contains($html, 'Spreadsheets &lt;i&gt;101&lt;/i&gt;') && str_contains($html, '0 lessons') && str_contains($html, 'https://example.test/lms-learn"'), $html);
Plugin::courses()->save(new Course(10, true, array()));
check('a course with no section says the same', substr_count(lms_render($course(10, 5)['view']), $noLesson) === 1 && substr_count(lms_render($course(10, 0, true)['view']), $noLesson) === 1);
Plugin::courses()->save($full);

harness_section('My courses and the Continue strip: empty states');
lms_world();
$enrol    = Plugin::$enrolmentStore;
$welcome  = lms_lesson_id('Welcome <b>all</b>');
$formulas = lms_lesson_id('Formulas');
$quizId   = lms_real_quiz();
$minePage = static function (int $user, string $show = ''): string {
    $GLOBALS['lmsUser'] = $user;
    Params::$params     = $show === '' ? array() : array('show' => $show);
    ob_start();
    require dirname(__DIR__) . '/views/courses.php';

    return (string) ob_get_clean();
};
$strip = static function (int $user): string {
    $GLOBALS['lmsUser'] = $user;
    ob_start();
    ContinueLearning::strip();

    return (string) ob_get_clean();
};
$html = $minePage(5);
check('no course: one line with the way to the courses, and no tabs', substr_count($html, 'lms-empty') === 1 && str_contains($html, 'You are not enrolled in any course yet.') && str_contains($html, 'href="https://example.test/catalogue"') && !str_contains($html, 'lms-tabs'), $html);
pin('no course: the strip prints nothing', '', $strip(5));
$seat = $enrol->insert(5, 10, null, time() - 86400);
$html = $minePage(5);
check('with a course the All tab has a card and no empty line', str_contains($html, '<article') && !str_contains($html, 'lms-empty'), $html);
$lines = array('done' => 'You have not completed a course yet.', 'ended' => 'You have no course whose access has ended.');
foreach ($lines as $show => $line) {
    $html = $minePage(5, $show);
    check($show . ': its own quiet line, the tabs stay and no card', str_contains($html, '<p class="lms-empty">' . $line . '</p>') && substr_count($html, 'lms-empty') === 1 && str_contains($html, 'lms-tabs') && !str_contains($html, '<article'), $html);
}
$enrol->setStatus($seat->id, 'revoked', null);
$html = $minePage(5, 'progress');
check('progress: its own quiet line', str_contains($html, '<p class="lms-empty">You have no course in progress.</p>') && substr_count($html, 'lms-empty') === 1 && !str_contains($html, '<article'), $html);
$enrol->setStatus($seat->id, 'active', null);
pin('with no course at all every tab says the same', array('You are not enrolled in any course yet.'), array_values(array_unique(array(ContinueLearning::mine(6, '')['empty'], ContinueLearning::mine(6, 'progress')['empty'], ContinueLearning::mine(6, 'done')['empty'], ContinueLearning::mine(6, 'ended')['empty']))));
pin('a tab with cards has no line', '', ContinueLearning::mine(5, 'progress')['empty']);
check('something to continue: the strip prints the card', str_contains($strip(5), 'lms-continue') && str_contains($strip(5), 'Next: Welcome &lt;b&gt;all&lt;/b&gt;'), $strip(5));
foreach (array($welcome, $formulas) as $id) {
    Plugin::enrolments()->mark(5, 10, $id, true);
}
Plugin::enrolments()->attempt(5, 10, $quizId, lms_answers(3), Quiz::rev(Plugin::lessons()->find($quizId)->quiz));
pin('every open lesson done and the rest locked: the course is not completed', null, $enrol->find(5, 10)->completedAt);
pin('and the strip prints nothing', '', $strip(5));
check('My courses still lists it', str_contains($minePage(5, 'progress'), '<article'));
Plugin::courses()->save(new Course(10, true, array()));
pin('a course with no lessons yet: the strip prints nothing', '', $strip(5));
$GLOBALS['lmsUser'] = 0;
Params::$params     = array();
lms_world();
Plugin::$enrolmentStore->insert(5, 10, null, $enrolledAt);

harness_section('classes');
$html = $quizHtml . $rail . $page . $railOnly . lms_render($go($welcome, 0)['view']) . lms_render($go($typingId, 5)['view']) . lms_render($go($formulas, 5)['view']) . lms_render($course(10, 5)['view']);
preg_match_all('~class="([^"]*)"~', $html, $found);
$bad = array_values(array_filter(array_merge(...array_map(static fn (string $c): array => preg_split('~\s+~', trim($c)) ?: array(), $found[1])), static fn (string $c): bool => $c !== '' && !str_starts_with($c, 'lms-') && !in_array($c, array('nocsrf', 'is-done', 'is-todo', 'is-locked', 'is-pass', 'is-fail', 'is-none', 'is-right', 'is-wrong'), true)));
pin('every class starts with lms-, but the tick and result states and core\'s nocsrf', array(), $bad);
check('the quiz pages were in that check', str_contains($quizHtml, 'lms-quiz-form') && str_contains($quizHtml, 'lms-result-card') && str_contains($quizHtml, 'lms-answers'));

harness_section('the My courses menu entry');
$mine = Routes::menu(array(array('class' => 'opt_dashboard')))[1];
pin('it sits in the main group after Messages and Your orders', array('', 35, 'graduation'), array($mine['group'], $mine['order'], $mine['icon']));
check('it lights up on the learner pages', in_array('route:' . Routes::LESSON, $mine['match'], true) && in_array('route:' . Routes::MINE, $mine['match'], true));

exit(harness_result());
