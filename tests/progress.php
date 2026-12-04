<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The progress rule: what counts as done, the percent, Completed, marking one lesson and counting quiz tries. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Progress;

$lesson = static fn (int $id, int $course = 10, string $type = Lesson::LESSON): Lesson => new Lesson($id, $course, $type, 'L' . $id);
$course = new Course(10, false, false, array(
    array('id' => 1, 'title' => 'One', 'items' => array(1, 2)),
    array('id' => 2, 'title' => 'Two', 'items' => array(3)),
));
$three = array(1 => $lesson(1), 2 => $lesson(2), 3 => $lesson(3));

harness_section('lessons only');
pin('none done', array('done' => 0, 'total' => 3, 'percent' => 0, 'doneIds' => array(), 'complete' => false, 'lastAt' => null), Progress::summary($course, $three, array()));
pin(
    'some done',
    array('done' => 2, 'total' => 3, 'percent' => 66, 'doneIds' => array(1, 3), 'complete' => false, 'lastAt' => 500),
    Progress::summary($course, $three, array(3 => array('done' => 500), 1 => array('done' => 400)))
);
pin(
    'all done',
    array('done' => 3, 'total' => 3, 'percent' => 100, 'doneIds' => array(1, 2, 3), 'complete' => true, 'lastAt' => 700),
    Progress::summary($course, $three, array(1 => array('done' => 400), 2 => array('done' => 700), 3 => array('done' => 500)))
);
pin('JSON keys read back as text still count', 2, Progress::summary($course, $three, (array) json_decode('{"1":{"done":400},"2":{"done":401}}', true))['done']);
pin('an entry that is not a list of keys is not done', 0, Progress::summary($course, $three, array(1 => 400, 2 => 'yes', 3 => array('done' => 0)))['done']);

harness_section('quizzes');
$withQuiz       = new Course(10, false, false, array(array('id' => 1, 'title' => 'One', 'items' => array(1, 2, 9))));
$set            = array(1 => $lesson(1), 2 => $lesson(2), 9 => $lesson(9, 10, Lesson::QUIZ));
$lessonsDone    = array(1 => array('done' => 400), 2 => array('done' => 401));
pin('a course with a quiz is not complete on lessons alone', array(2, 3, false), (static fn ($s) => array($s['done'], $s['total'], $s['complete']))(Progress::summary($withQuiz, $set, $lessonsDone)));
pin('a quiz entry with only done does not count', 2, Progress::summary($withQuiz, $set, $lessonsDone + array(9 => array('done' => 402)))['done']);
pin('nor one that failed', 2, Progress::summary($withQuiz, $set, $lessonsDone + array(9 => array('score' => 40, 'attempts' => 2, 'passed' => false)))['done']);
pin('nor a loose passed value', 2, Progress::summary($withQuiz, $set, $lessonsDone + array(9 => array('passed' => 1)))['done']);
$passed = Progress::summary($withQuiz, $set, $lessonsDone + array(9 => array('score' => 90, 'attempts' => 1, 'passed' => true)));
pin('a passed quiz counts and completes the course', array(3, true, 100), array($passed['done'], $passed['complete'], $passed['percent']));
pin('a lesson is not done by passed', false, Progress::isDone($lesson(1), array('passed' => true)));
pin('a quiz is not done by done', false, Progress::isDone($lesson(9, 10, Lesson::QUIZ), array('done' => 5)));

harness_section('quiz attempts');
$res  = static fn (int $right, int $total, bool $passed, array $wrong = array()): array => array('right' => $right, 'total' => $total, 'score' => intdiv($right * 100, $total), 'passed' => $passed, 'wrong' => $wrong);
$try1 = Progress::withAttempt(array(1 => array('done' => 400)), 9, $res(2, 4, false, array(7, 8)), 1000);
pin('a first failed try', array('attempts' => 1, 'score' => 50, 'right' => 2, 'total' => 4, 'passed' => false, 'last' => array('at' => 1000, 'right' => 2, 'total' => 4, 'score' => 50, 'wrong' => array(7, 8))), $try1[9]);
pin('other entries stay', array('done' => 400), $try1[1]);
$try2 = Progress::withAttempt($try1, 9, $res(3, 4, true, array(8)), 2000);
pin('a better try that passes: best, passed and the time of the pass', array(2, 75, 3, 4, true, 2000), array($try2[9]['attempts'], $try2[9]['score'], $try2[9]['right'], $try2[9]['total'], $try2[9]['passed'], $try2[9]['done'] ?? null));
pin('last is the newest try', array('at' => 2000, 'right' => 3, 'total' => 4, 'score' => 75, 'wrong' => array(8)), $try2[9]['last']);
$try3 = Progress::withAttempt($try2, 9, $res(1, 4, false, array(6, 7, 8)), 3000);
pin('a worse try counts, and the best of 50, 75 and 25 is 75', array(3, 75, 3, 4), array($try3[9]['attempts'], $try3[9]['score'], $try3[9]['right'], $try3[9]['total']));
pin('the pass and its time are kept', array(true, 2000), array($try3[9]['passed'], $try3[9]['done']));
pin('last is replaced', array('at' => 3000, 'right' => 1, 'total' => 4, 'score' => 25, 'wrong' => array(6, 7, 8)), $try3[9]['last']);
$try4 = Progress::withAttempt($try3, 9, $res(4, 4, true), 4000);
pin('a second pass keeps the first pass time and takes the better score', array(4, 100, 2000), array($try4[9]['attempts'], $try4[9]['score'], $try4[9]['done']));
$grown = Progress::withAttempt(array(9 => array('attempts' => 1, 'score' => 50, 'right' => 1, 'total' => 2, 'passed' => false)), 9, $res(3, 8, false), 5000);
pin('after the quiz grew, 3 of 8 does not beat 1 of 2', array(2, 50, 1, 2), array($grown[9]['attempts'], $grown[9]['score'], $grown[9]['right'], $grown[9]['total']));
$equal = Progress::withAttempt(array(9 => array('attempts' => 1, 'score' => 50, 'right' => 1, 'total' => 2, 'passed' => false)), 9, $res(2, 4, false), 5000);
pin('an equal score keeps the older best', array(1, 2), array($equal[9]['right'], $equal[9]['total']));
$reset = Progress::withAttempt(array(9 => array('attempts' => 0, 'score' => 75, 'right' => 3, 'total' => 4, 'passed' => false)), 9, $res(1, 4, false), 6000);
pin('a count set back to 0 keeps the best', array(1, 75), array($reset[9]['attempts'], $reset[9]['score']));
pin('a damaged entry starts again', array(1, 25), (static fn (array $p): array => array($p[9]['attempts'], $p[9]['score']))(Progress::withAttempt(array(9 => 'x'), 9, $res(1, 4, false), 6000)));
pin('a text key from JSON is the same quiz', array(9), array_keys(Progress::withAttempt((array) json_decode('{"9":{"attempts":1}}', true), 9, $res(1, 4, false), 6000)));
check('a first pass makes the quiz done', Progress::isDone($lesson(9, 10, Lesson::QUIZ), $try2[9]) && !Progress::isDone($lesson(9, 10, Lesson::QUIZ), $try1[9]));
check('nothing in the entry names an option', !str_contains((string) json_encode($try3), 'option'));
pin('wrong ids are kept as whole numbers, once each', array(7, 8), Progress::withAttempt(array(), 9, array('wrong' => array('7', 7, 8, 'x', -1, array(3))) + $res(2, 4, false), 1)[9]['last']['wrong']);

harness_section('reading a quiz entry');
$zeros = array('attempts' => 0, 'score' => 0, 'right' => 0, 'total' => 0, 'passed' => false, 'left' => null, 'last' => null);
pin('an empty entry', $zeros, Progress::quiz(array(), 0));
pin('a junk entry reads as zeros', $zeros, Progress::quiz(array('attempts' => 'many', 'score' => array(), 'right' => -3, 'total' => '8', 'passed' => 1, 'last' => 'yes'), 0));
pin('a last with no time is dropped', null, Progress::quiz(array('last' => array('right' => 1)), 0)['last']);
pin('a stored entry', array('attempts' => 3, 'score' => 75, 'right' => 3, 'total' => 4, 'passed' => true, 'left' => 0, 'last' => array('at' => 3000, 'right' => 1, 'total' => 4, 'score' => 25, 'wrong' => array(6, 7, 8), 'asked' => null)), Progress::quiz($try3[9], 3));
pin('a try stored with the questions it asked reads them back, once each', array(6, 8, 9), Progress::quiz(Progress::withAttempt(array(), 9, $res(1, 4, false) + array('asked' => array(6, 8, 9, 9, 'x')), 1)[9], 0)['last']['asked']);
pin('a score above 100 is cut', 100, Progress::quiz(array('score' => 400), 0)['score']);
pin('no limit: left is null', null, Progress::quiz($try1[9], 0)['left']);
pin('one try left', 1, Progress::quiz($try1[9], 2)['left']);
pin('none left', 0, Progress::quiz($try1[9], 1)['left']);
pin('a limit lowered under the count is still 0', 0, Progress::quiz($try3[9], 1)['left']);

harness_section('the outline decides');
$gone = Progress::summary($course, $three, array(1 => array('done' => 400), 77 => array('done' => 900)));
pin('an id that left the outline is not counted', array(1, array(1), 400), array($gone['done'], $gone['doneIds'], $gone['lastAt']));
$missing = Progress::summary($course, array(1 => $lesson(1), 2 => $lesson(2)), array(1 => array('done' => 1), 2 => array('done' => 2), 3 => array('done' => 3)));
pin('an outline id with no stored lesson is not counted', array(2, 2), array($missing['done'], $missing['total']));
$stray = Progress::summary($course, array(1 => $lesson(1), 2 => $lesson(2, 14), 3 => $lesson(3)), array(2 => array('done' => 2)));
pin('nor a lesson that belongs to another course', array(0, 2), array($stray['done'], $stray['total']));
$twice = new Course(10, false, false, array(array('id' => 1, 'title' => 'One', 'items' => array(1, 2)), array('id' => 2, 'title' => 'Two', 'items' => array(1, 3))));
$dup   = Progress::summary($twice, $three, array(1 => array('done' => 400)));
pin('a lesson listed in two sections counts once', array(1, 3, array(1)), array($dup['done'], $dup['total'], $dup['doneIds']));
$empty = Progress::summary(new Course(10), array(), array(5 => array('done' => 1)));
pin('an empty outline is never complete', array('done' => 0, 'total' => 0, 'percent' => 0, 'doneIds' => array(), 'complete' => false, 'lastAt' => null), $empty);

harness_section('percent');
$ids  = range(1, 300);
$big  = new Course(10, false, false, array(array('id' => 1, 'title' => 'Big', 'items' => $ids)));
$many = array();
$done = array();
foreach ($ids as $id) {
    $many[$id] = $lesson($id);
    $done[$id] = array('done' => 1000 + $id);
}
unset($done[300]);
pin('299 of 300 shows 99, not 100', array(99, false), (static fn ($s) => array($s['percent'], $s['complete']))(Progress::summary($big, $many, $done)));
pin('1 of 300 shows 0', 0, Progress::summary($big, $many, array(1 => array('done' => 1)))['percent']);

harness_section('marking');
$p = Progress::withMark(array(), 1, true, 400);
pin('mark sets the time', array(1 => array('done' => 400)), $p);
pin('marking again keeps the first time', array(1 => array('done' => 400)), Progress::withMark($p, 1, true, 900));
pin('un-mark drops an entry that is left empty', array(), Progress::withMark($p, 1, false, 900));
pin('un-marking a lesson never marked changes nothing', $p, Progress::withMark($p, 2, false, 900));
$quizKeys = array(9 => array('done' => 5, 'score' => 80, 'attempts' => 2, 'passed' => true), 1 => array('done' => 400));
pin('un-mark keeps quiz keys', array(9 => array('score' => 80, 'attempts' => 2, 'passed' => true), 1 => array('done' => 400)), Progress::withMark($quizKeys, 9, false, 900));
pin('mark keeps other keys', array(9 => array('score' => 10, 'done' => 900)), Progress::withMark(array(9 => array('score' => 10)), 9, true, 900));
pin('a damaged entry is replaced', array(1 => array('done' => 900)), Progress::withMark(array(1 => 'x'), 1, true, 900));
pin('a text key from JSON is the same lesson', array(1 => array('done' => 400)), Progress::withMark(array('1' => array('done' => 400)), 1, true, 900));

exit(harness_result());
