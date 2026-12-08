<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The enrol post gives one seat in a free course, and Mark done changes something only for an active
 * student on an open lesson. The quiz post gives a try only to an active student on an open quiz.
 */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Front\Actions;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;

Actions::$csrf = static function (): void {
    $GLOBALS['csrf']++;
};

$enrol = lms_world(0);
$rows  = static fn (): int => count($enrol->rows);
$lessonUrl = static fn (string $title): string => 'https://example.test/lms-learn-lesson/' . lms_lesson_id($title);

harness_section('method');
$GLOBALS['flashes'] = array();
$to = Actions::handle('GET', 5, 10);
pin('a GET goes home and does nothing', array('https://example.test/', 0, 0, array()), array($to, $rows(), $GLOBALS['csrf'], $GLOBALS['flashes']));

harness_section('free course');
$to = Actions::handle('POST', 5, 10);
pin('the token is checked', 1, $GLOBALS['csrf']);
pin('the student is enrolled and sent to the first lesson', array(1, $lessonUrl('Welcome <b>all</b>')), array($rows(), $to));
pin('with a word of welcome', array('ok:You are enrolled.'), $GLOBALS['flashes']);
$to = Actions::handle('POST', 5, 10);
pin('a second enrol makes no second seat', array(1, $lessonUrl('Welcome <b>all</b>')), array($rows(), $to));
$enrol->setStatus(1, 'revoked', null);
Actions::handle('POST', 5, 10);
pin('a revoked seat is not brought back by a click', 'revoked', $enrol->rows[1]['status']);

harness_section('refusals');
$enrol = lms_world(500);
$GLOBALS['flashes'] = array();
$to = Actions::handle('POST', 5, 10);
pin('a priced course is refused and goes back to the product', array(0, 'https://example.test/p/10'), array(count($enrol->rows), $to));
check('with the reason', count($GLOBALS['flashes']) === 1 && str_contains($GLOBALS['flashes'][0], 'has a price'), implode('|', $GLOBALS['flashes']));
$enrol = lms_world(null);
$GLOBALS['flashes'] = array();
Actions::handle('POST', 5, 10);
pin('a product with no price is refused', array(0, array('error:This course is not open for enrolment.')), array(count($enrol->rows), $GLOBALS['flashes']));
$enrol = lms_world(0);
$GLOBALS['flashes'] = array();
$to = Actions::handle('POST', 5, 99);
pin('a product that is not a course is refused', array(0, 'https://example.test/'), array(count($enrol->rows), $to));
$to = Actions::handle('POST', 0, 10);
check('signed out goes to login and comes back to the product', str_contains($to, 'login?return=' . rawurlencode('https://example.test/p/10')) && count($enrol->rows) === 0, $to);
Actions::handle('POST', 5, 0);
pin('no course in the post enrols no one', 0, count($enrol->rows));

harness_section('mark done: who may');
$enrolledAt = strtotime('2026-11-18 10:00:00 UTC');
$early      = strtotime('2026-11-20 12:00:00 UTC');
$late       = strtotime('2026-11-26 12:00:00 UTC');
$enrol      = lms_world();
$seat       = $enrol->insert(5, 10, null, $enrolledAt);
$enrol->insert(6, 20, null, $enrolledAt);
$welcome    = lms_lesson_id('Welcome <b>all</b>');
$typing     = lms_lesson_id('Typing data');
$quiz       = lms_lesson_id('Quiz one');
$formulas   = lms_lesson_id('Formulas');
$stored     = static fn (): array => array_map(static fn (array $r): array => array($r['progress'], $r['done'], $r['completedAt']), $enrol->rows);
$untouched  = $stored();
$GLOBALS['csrf'] = 0;
$r = Actions::mark('GET', 5, $formulas, true, $early);
pin('a GET goes home, checks no token and marks nothing', array('redirect', 'https://example.test/', 0, $untouched), array($r['kind'], $r['to'] ?? '', $GLOBALS['csrf'], $stored()));
$r = Actions::mark('POST', 0, $formulas, true, $early);
check('signed out goes to login with the lesson page as the way back', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return=' . rawurlencode($lessonUrl('Formulas'))), json_encode($r));
pin('after the token check, with nothing marked', array(1, $untouched), array($GLOBALS['csrf'], $stored()));
foreach (array(
    'a student of another course'  => array(6, $formulas, $early),
    'a visitor with no seat'       => array(8, $formulas, $early),
    'a preview without a seat'     => array(8, $welcome, $early),
    'a locked lesson'              => array(5, $typing, $early),
    'a quiz'                       => array(5, $quiz, $early),
    'a lesson that is not there'   => array(5, 99999, $early),
    'a lesson id of 0'             => array(5, 0, $early),
) as $label => [$user, $lesson, $at]) {
    $r = Actions::mark('POST', $user, $lesson, true, $at);
    pin($label . ': 404 and nothing marked', array(array('kind' => 'not_found'), $untouched), array($r, $stored()));
}
$enrol->setStatus($seat->id, 'revoked', null);
$r = Actions::mark('POST', 5, $formulas, true, $early);
pin('a revoked student: 404 and nothing marked', array(array('kind' => 'not_found'), $untouched), array($r, $stored()));
$enrol->setStatus($seat->id, 'active', null);
Actions::$csrf = static function (): void {
    throw new RuntimeException('bad token');
};
$said = '';
try {
    Actions::mark('POST', 5, $formulas, true, $early);
} catch (RuntimeException $e) {
    $said = $e->getMessage();
}
pin('a post without a valid token stops at the check and marks nothing', array('bad token', $untouched), array($said, $stored()));
Actions::$csrf = static function (): void {
    $GLOBALS['csrf']++;
};

harness_section('mark done: an open lesson');
$r = Actions::mark('POST', 5, $formulas, true, $early);
pin('it is marked', array(array($formulas), 1), array(array_keys($enrol->rows[$seat->id]['progress']), $enrol->rows[$seat->id]['done']));
pin('and the visitor goes back to the lesson page', array('done', $lessonUrl('Formulas')), array($r['kind'], $r['to']));
pin('the answer has these keys', array('ok', 'done', 'count', 'total', 'percent', 'completed', 'finished', 'section'), array_keys($r['data']));
pin('with the counts of the course and of the lesson\'s section', array('ok' => true, 'done' => true, 'count' => 1, 'total' => 4, 'percent' => 25, 'completed' => false, 'finished' => false, 'section' => array('no' => 2, 'count' => 1, 'total' => 1)), $r['data']);
$json = (string) json_encode($r['data']);
check('and no lesson text, title or address', !str_contains($json, 'SECRET') && !str_contains($json, 'Formulas') && !str_contains($json, 'http'), $json);
Actions::mark('POST', 5, $formulas, true, $early);
pin('marking again counts once', 1, $enrol->rows[$seat->id]['done']);
$r = Actions::mark('POST', 5, $welcome, true, $early);
pin('a second lesson counts in its own section', array(2, 50, array('no' => 1, 'count' => 1, 'total' => 3)), array($r['data']['count'], $r['data']['percent'], $r['data']['section']));
$r = Actions::mark('POST', 5, $formulas, false, $early);
pin('un-marking takes it off', array(array($welcome), 1, false, 1), array(array_keys($enrol->rows[$seat->id]['progress']), $enrol->rows[$seat->id]['done'], $r['data']['done'], $r['data']['count']));
Actions::mark('POST', 5, $formulas, true, $late);
$r = Actions::mark('POST', 5, $typing, true, $late);
pin('every lesson done with a quiz left is not Completed', array(3, 75, false, null), array($r['data']['count'], $r['data']['percent'], $r['data']['completed'], $enrol->rows[$seat->id]['completedAt']));

harness_section('mark done: the request');
$enrol = lms_world();
$seat  = $enrol->insert(5, 10, null, time() - 86400);
$formulas = lms_lesson_id('Formulas');
$GLOBALS['lmsUser'] = 5;
Params::$server = array('REQUEST_METHOD' => 'POST');
Params::$params = array('lesson' => (string) $formulas, 'done' => '1', 'return' => 'https://evil.test/a', 'to' => 'https://evil.test/b', 'course' => '99');
Pages::takeSent();
$to = '';
try {
    Actions::complete();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('the redirect goes to the stored lesson\'s page, whatever address was posted', $lessonUrl('Formulas'), $to);
pin('the lesson is marked', array($formulas), array_keys($enrol->rows[$seat->id]['progress']));
pin('and the reply is private', array('Cache-Control: private, no-store'), Pages::takeSent());
Params::$params = array('lesson' => (string) $formulas, 'done' => '0');
try {
    Actions::complete();
} catch (Redirected $e) {
}
pin('done=0 un-marks', array(), $enrol->rows[$seat->id]['progress']);
Params::$params = array('lesson' => (string) $formulas, 'done' => 'yes');
try {
    Actions::complete();
} catch (Redirected $e) {
}
pin('only done=1 marks', array(), $enrol->rows[$seat->id]['progress']);
Params::$server = array('REQUEST_METHOD' => 'GET');
Params::$params = array('lesson' => (string) $formulas, 'done' => '1');
$to = '';
try {
    Actions::complete();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('a GET request goes home and marks nothing', array('https://example.test/', array()), array($to, $enrol->rows[$seat->id]['progress']));
Params::$server = array();
Params::$params = array();
$GLOBALS['lmsUser'] = 0;

harness_section('quiz post: who may');
$enrol   = lms_world();
$seat    = $enrol->insert(5, 10, null, $enrolledAt);
$enrol->insert(6, 20, null, $enrolledAt);
$quizId  = lms_real_quiz(array('attempts' => 2));
$quizUrl = $lessonUrl('Quiz one');
$rev     = Quiz::rev(Plugin::lessons()->find($quizId)->quiz);
$typing  = lms_lesson_id('Typing data');
$formulas = lms_lesson_id('Formulas');
$stored  = static fn (): array => array_map(static fn (array $r): array => array($r['progress'], $r['done'], $r['completedAt']), $enrol->rows);
$untouched = $stored();
$GLOBALS['csrf'] = 0;
$r = Actions::submitQuiz('GET', 5, $quizId, lms_answers(3), $rev, $early);
pin('a GET goes home, checks no token and counts no try', array(array('kind' => 'redirect', 'to' => 'https://example.test/'), 0, $untouched), array($r, $GLOBALS['csrf'], $stored()));
$r = Actions::submitQuiz('POST', 0, $quizId, lms_answers(3), $rev, $early);
check('signed out goes to login with the quiz page as the way back', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return=' . rawurlencode($quizUrl)), json_encode($r));
pin('after the token check, with no try counted', array(1, $untouched), array($GLOBALS['csrf'], $stored()));
$draft = Plugin::lessons()->create(10, 'quiz', 'Empty quiz');
$late7 = Plugin::lessons()->create(10, 'quiz', 'Later quiz');
$late7->drip = 7;
$late7->quiz = Plugin::lessons()->find($quizId)->quiz;
Plugin::lessons()->save($late7);
$taster = Plugin::lessons()->create(10, 'quiz', 'Taster quiz');
$taster->preview = true;
$taster->quiz    = $late7->quiz;
Plugin::lessons()->save($taster);
$outline = Plugin::courses()->find(10);
$outline->sections[1]['items'] = array($formulas, $draft->id, $late7->id, $taster->id);
Plugin::courses()->save($outline);
foreach (array(
    'a student of another course'       => array(6, $quizId),
    'a stranger'                        => array(8, $quizId),
    'a preview quiz without a seat'     => array(8, $taster->id),
    'a quiz before its day'             => array(5, $late7->id),
    'a lesson id'                       => array(5, $formulas),
    'a quiz with no questions'          => array(5, $draft->id),
    'a quiz that is not there'          => array(5, 99999),
    'a quiz id of 0'                    => array(5, 0),
) as $label => [$user, $lesson]) {
    $r = Actions::submitQuiz('POST', $user, $lesson, lms_answers(3), $rev, $early);
    pin($label . ': 404 and no try counted', array(array('kind' => 'not_found'), $untouched), array($r, $stored()));
}
$GLOBALS['lmsAdmin'] = true;
$r = Actions::submitQuiz('POST', 9, $quizId, lms_answers(3), $rev, $early);
pin('an administrator with no seat: 404 and no try counted', array(array('kind' => 'not_found'), $untouched), array($r, $stored()));
$GLOBALS['lmsAdmin'] = false;
$enrol->setStatus($seat->id, 'revoked', null);
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(3), $rev, $early);
pin('a revoked student: 404 and no try counted', array(array('kind' => 'not_found'), $untouched), array($r, $stored()));
$enrol->setStatus($seat->id, 'active', null);
Actions::$csrf = static function (): void {
    throw new RuntimeException('bad token');
};
$said = '';
try {
    Actions::submitQuiz('POST', 5, $quizId, lms_answers(3), $rev, $early);
} catch (RuntimeException $e) {
    $said = $e->getMessage();
}
pin('a post without a valid token stops at the check and counts no try', array('bad token', $untouched), array($said, $stored()));
Actions::$csrf = static function (): void {
    $GLOBALS['csrf']++;
};

harness_section('quiz post: a try');
$entry = static fn (): array => $enrol->rows[$seat->id]['progress'][$quizId] ?? array();
$GLOBALS['flashes'] = array();
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(3), 'not-the-mark', $early);
pin('a form of another shape of the quiz goes back to the questions with a word why', array('kind' => 'redirect', 'to' => $quizUrl . '?take=1', 'flash' => 'This quiz was changed while you were answering. Please answer it again.'), $r);
pin('and counts no try', $untouched, $stored());
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(1), $rev, $early);
pin('a valid post goes back to the quiz page, which shows the result', array('kind' => 'redirect', 'to' => $quizUrl), $r);
pin('and is marked as one failed try', array(1, false, 1, 3, 33), array($entry()['attempts'], $entry()['passed'], $entry()['right'], $entry()['total'], $entry()['score']));
check('the reply carries no answer, score or question', !preg_match('~right|score|wrong|[?&]~', (string) json_encode($r)), (string) json_encode($r));
Actions::submitQuiz('POST', 5, $quizId, array('101' => array('111', '112'), '102' => array('121', '122', '111'), '103' => array('132'), '999' => array('132')), $rev, $early);
pin('two options on a one-answer question are wrong, and an option of another question is dropped', array(2, 2, array(101)), array($entry()['attempts'], $entry()['last']['right'], $entry()['last']['wrong']));
$before = $stored();
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(3), $rev, $early);
pin('with no try left the post goes to the result and writes nothing', array(array('kind' => 'redirect', 'to' => $quizUrl), $before), array($r, $stored()));

harness_section('quiz post: the pass that finishes the course');
$enrol  = lms_world();
$seat   = $enrol->insert(5, 10, null, $enrolledAt);
$quizId = lms_real_quiz();
$rev    = Quiz::rev(Plugin::lessons()->find($quizId)->quiz);
foreach (array('Welcome <b>all</b>', 'Typing data', 'Formulas') as $title) {
    Plugin::enrolments()->mark(5, 10, lms_lesson_id($title), true);
}
pin('every lesson done is not Completed while the quiz is open', null, $enrol->rows[$seat->id]['completedAt']);
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(1), $rev, $late);
pin('a failed try does not finish it', array($quizUrl, null), array($r['to'], $enrol->rows[$seat->id]['completedAt']));
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(3), $rev, $late);
pin('the pass does, and the way back says so', $quizUrl . '?finished=1', $r['to']);
check('the course is Completed', $enrol->rows[$seat->id]['completedAt'] !== null && $enrol->rows[$seat->id]['done'] === 4);
$before = array($enrol->rows[$seat->id]['progress'], $enrol->rows[$seat->id]['completedAt']);
$r = Actions::submitQuiz('POST', 5, $quizId, lms_answers(0), $rev, $late);
pin('a post after the pass goes to the result, with no finished mark and no write', array($quizUrl, $before), array($r['to'], array($enrol->rows[$seat->id]['progress'], $enrol->rows[$seat->id]['completedAt'])));
$second       = Plugin::lessons()->create(10, Lesson::QUIZ, 'Quiz two');
$second->quiz = Plugin::lessons()->find($quizId)->quiz;
Plugin::lessons()->save($second);
$outline = Plugin::courses()->find(10);
$outline->sections[0]['items'][] = $second->id;
Plugin::courses()->save($outline);
$r = Actions::submitQuiz('POST', 5, $second->id, lms_answers(3), $rev, $late + 60);
pin('the pass of a quiz added to a completed course is no new finish', array(Routes::url(Routes::LESSON, array('id' => $second->id)), $before[1], 5), array($r['to'], $enrol->rows[$seat->id]['completedAt'], $enrol->rows[$seat->id]['done']));

harness_section('quiz post: the request');
$enrol  = lms_world();
$seat   = $enrol->insert(5, 10, null, time() - 86400);
$quizId = lms_real_quiz();
$rev    = Quiz::rev(Plugin::lessons()->find($quizId)->quiz);
check('the route is hooked', (static function (): bool {
    $GLOBALS['added'] = array();
    Actions::register();

    return ($GLOBALS['added'][\mindstellar\lms\Front\Routes::QUIZ] ?? null) === array(Actions::class, 'quiz');
})());
$GLOBALS['lmsUser'] = 5;
Params::$server = array('REQUEST_METHOD' => 'POST');
Params::$params = array('lesson' => (string) $quizId, 'rev' => $rev, 'used' => '0', 'a' => lms_answers(1), 'return' => 'https://evil.test/a', 'to' => 'https://evil.test/b', 'course' => '99', 'id' => '1');
Pages::takeSent();
$to = '';
try {
    Actions::quiz();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('the redirect goes to the stored quiz\'s page, whatever address was posted', $quizUrl, $to);
pin('one try is counted', 1, $enrol->rows[$seat->id]['progress'][$quizId]['attempts']);
pin('and the reply is private', array('Cache-Control: private, no-store'), Pages::takeSent());
$to = '';
try {
    Actions::quiz();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('the same form sent again goes to the result and counts no try', array($quizUrl, 1), array($to, $enrol->rows[$seat->id]['progress'][$quizId]['attempts']));
Params::$params = array('lesson' => (string) $quizId, 'rev' => $rev, 'a' => lms_answers(1));
try {
    Actions::quiz();
} catch (Redirected $e) {
}
pin('a form without the count of tries counts none', 1, $enrol->rows[$seat->id]['progress'][$quizId]['attempts']);
Params::$params = array('lesson' => (string) $quizId, 'rev' => $rev, 'used' => '1', 'a' => 'junk');
try {
    Actions::quiz();
} catch (Redirected $e) {
}
pin('answers that are not a list count as a try with nothing right', array(2, 0), array($enrol->rows[$seat->id]['progress'][$quizId]['attempts'], $enrol->rows[$seat->id]['progress'][$quizId]['last']['right']));
$GLOBALS['flashes'] = array();
Params::$params = array('lesson' => (string) $quizId, 'rev' => 'old', 'used' => '2', 'a' => lms_answers(3));
$to = '';
try {
    Actions::quiz();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('a changed quiz flashes, goes back to the questions and counts no try', array($quizUrl . '?take=1', array('info:This quiz was changed while you were answering. Please answer it again.'), 2), array($to, $GLOBALS['flashes'], $enrol->rows[$seat->id]['progress'][$quizId]['attempts']));
Params::$server = array('REQUEST_METHOD' => 'GET');
Params::$params = array('lesson' => (string) $quizId, 'rev' => $rev, 'used' => '2', 'a' => lms_answers(3));
$to = '';
try {
    Actions::quiz();
} catch (Redirected $e) {
    $to = $e->getMessage();
}
pin('a GET request goes home and counts no try', array('https://example.test/', 2), array($to, $enrol->rows[$seat->id]['progress'][$quizId]['attempts']));
Params::$server = array();
Params::$params = array();
$GLOBALS['lmsUser'] = 0;

exit(harness_result());
