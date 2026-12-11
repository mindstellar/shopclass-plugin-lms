<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The Enrolments service on a memory store, with stand-in products and orders. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/MemoryEnrolments.php';

use mindstellar\lms\Certificates;
use mindstellar\lms\Courses;
use mindstellar\lms\EnrolException;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Enrolments;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Products;

$store   = fresh();
$courses = new Courses($store);
$courses->create(10);
$courses->create(11);
$courses->create(12);
$courses->create(13);
$courses->create(14);
$courses->create(15);

$products = array(
    10 => array('title' => 'Paid', 'price' => 39000000, 'currency' => 'USD', 'live' => true, 'url' => 'u10', 'image' => ''),
    11 => array('title' => 'Free', 'price' => 0, 'currency' => 'USD', 'live' => true, 'url' => 'u11', 'image' => ''),
    12 => array('title' => 'Now priced', 'price' => 5000000, 'currency' => 'USD', 'live' => true, 'url' => 'u12', 'image' => ''),
    13 => array('title' => 'Hidden', 'price' => 0, 'currency' => 'USD', 'live' => false, 'url' => 'u13', 'image' => ''),
    14 => array('title' => 'Other', 'price' => 9000000, 'currency' => 'USD', 'live' => true, 'url' => 'u14', 'image' => ''),
    15 => array('title' => 'Ask', 'price' => null, 'currency' => 'USD', 'live' => true, 'url' => 'u15', 'image' => ''),
    20 => array('title' => 'A mug', 'price' => 0, 'currency' => 'USD', 'live' => true, 'url' => 'u20', 'image' => ''),
);
Products::$finder = static function (array $ids) use (&$products): array {
    return array_intersect_key($products, array_flip($ids));
};

/** Orders by id: user, paid now, item lines. */
$orders = array();
$order  = static function (int $id, int $user, bool $paid, array $items) use (&$orders): void {
    $orders[$id] = array('user' => $user, 'paid' => $paid, 'lines' => array_map(static fn ($i) => array('item_id' => $i, 'qty' => 1, 'title' => 'T' . $i), $items));
};
$now   = 1760000000;
$enrol = new MemoryEnrolments();
/** Runs once inside the next order read, as a refund landing between the read and the seat would. */
$hook = null;
$svc  = new Enrolments($enrol, $courses, static function (int $id) use (&$orders, &$hook): ?array {
    $read = $orders[$id] ?? null;
    if ($hook !== null) {
        $run  = $hook;
        $hook = null;
        $run();
    }

    return $read;
}, static function () use (&$now): int {
    return $now;
}, new Lessons($store), static function (int $user, int $item) use (&$orders): array {
    return array_keys($orders);
});
$state = static fn (int $user, int $item): ?string => $enrol->find($user, $item)?->status;

harness_section('paid orders');
$order(1, 7, true, array(10, 20));
$svc->onPaid(1, 7);
$svc->onPaid(1, 7);
pin('paid twice gives one row', 1, count($enrol->rows));
pin('the row is the course, active, from this order', array(7, 10, 1, Enrolment::ACTIVE), (static fn ($e) => array($e->userId, $e->itemId, $e->orderId, $e->status))($enrol->find(7, 10)));
pin('a product that is not a course gives no seat', null, $enrol->find(7, 20));

$order(2, 8, false, array(10));
$svc->onPaid(2, 8);
pin('a pending or unpaid cash order gives none', null, $enrol->find(8, 10));

$order(3, 9, true, array(10));
$svc->onPaid(3, 8);
pin('an order of another user gives none', array(null, null), array($enrol->find(8, 10), $enrol->find(9, 10)));
$svc->onPaid(99, 7);
check('an order that is not there is quiet', count($enrol->rows) === 1);

$orders[4] = array('user' => 9, 'paid' => true, 'lines' => array(array('item_id' => 14, 'qty' => 3, 'title' => 'x')));
$svc->onPaid(4, 9);
pin('a quantity above 1 still gives one seat', 1, count($enrol->forUser(9)));

harness_section('refunds and cancels');
$order(5, 7, true, array(14));
$svc->onPaid(5, 7);
$first = $enrol->find(7, 10)->enrolledAt;
$orders[1]['paid'] = false;
$svc->onRevoked(1);
pin('refunded: the seat is revoked', Enrolment::REVOKED, $state(7, 10));
pin('a seat from another order stays active', Enrolment::ACTIVE, $state(7, 14));
pin('another buyer is untouched', Enrolment::ACTIVE, $state(9, 14));

$svc->onPaid(1, 7);
pin('a replayed paid hook after the refund keeps it revoked', Enrolment::REVOKED, $state(7, 10));

$now += 86400 * 30;
$order(6, 7, true, array(10));
$svc->onPaid(6, 7);
pin('bought again: active, with the new order', array(Enrolment::ACTIVE, 6), array($state(7, 10), $enrol->find(7, 10)->orderId));
pin('and the first enrol date is kept', $first, $enrol->find(7, 10)->enrolledAt);
pin('still one row for the pair', 1, count(array_filter($enrol->rows, static fn ($r) => $r['userId'] === 7 && $r['itemId'] === 10)));

$svc->onRevoked(1);
pin('a late refund of the old order does not touch the new seat', Enrolment::ACTIVE, $state(7, 10));

$svc->onRevoked(5);
pin('cancelled: the seat is revoked', Enrolment::REVOKED, $state(7, 14));
pin('and the course of the other order stays', Enrolment::ACTIVE, $state(7, 10));

harness_section('a refund while the paid hook runs');
$order(60, 50, true, array(10));
$hook = static function () use (&$orders, &$svc): void {
    $orders[60]['paid'] = false;
    $svc->onRevoked(60);
};
$svc->onPaid(60, 50);
pin('a refund between the order read and the seat leaves no access', Enrolment::REVOKED, $state(50, 10));

harness_section('two paid orders for one course');
$order(61, 51, true, array(10));
$order(62, 51, true, array(10, 14));
$order(63, 52, true, array(10));
$svc->onPaid(61, 51);
$svc->onPaid(62, 51);
pin('the seat keeps the first order', 61, $enrol->find(51, 10)->orderId);
$orders[61]['paid'] = false;
$svc->onRevoked(61);
pin('refunding it moves the seat to the order still paid', array(Enrolment::ACTIVE, 62), array($state(51, 10), $enrol->find(51, 10)->orderId));
$orders[62]['paid'] = false;
$svc->onRevoked(62);
pin('refunding that one too takes the seat, and the other course of that order', array(Enrolment::REVOKED, Enrolment::REVOKED), array($state(51, 10), $state(51, 14)));
pin('another buyer\'s paid order is not used', null, $enrol->find(52, 10));

harness_section('free enrol');
$reason = static function (callable $fn): string {
    try {
        $fn();

        return 'none';
    } catch (EnrolException $e) {
        return $e->reason();
    }
};
pin('a priced product is refused', 'priced', $reason(static fn () => $svc->enrolFree(7, 12)));
pin('a product with no price at all is refused', 'unavailable', $reason(static fn () => $svc->enrolFree(7, 15)));
pin('a product that is not a course is refused', 'not_course', $reason(static fn () => $svc->enrolFree(7, 20)));
pin('a hidden product is refused', 'unavailable', $reason(static fn () => $svc->enrolFree(7, 13)));
pin('a visitor is asked to sign in', 'sign_in', $reason(static fn () => $svc->enrolFree(0, 11)));
pin('a product that is gone is refused', 'not_course', $reason(static fn () => $svc->enrolFree(7, 999)));
$before = count($enrol->rows);
$e      = $svc->enrolFree(7, 11);
pin('a free course enrols on a click, with no order', array(Enrolment::ACTIVE, null), array($e->status, $e->orderId));
$svc->enrolFree(7, 11);
pin('a second click makes no second row', $before + 1, count($enrol->rows));
$products[11]['price'] = 5000000;
pin('once the product has a price, a student keeps the course', $e->id, $svc->active(7, 11)?->id);
pin('and a new one must buy it', array('priced', null), array($reason(static fn () => $svc->enrolFree(9, 11)), $svc->active(9, 11)));
$products[11]['price'] = 0;
$svc->revoke($e->id);
pin('a revoked seat does not come back on a click', 'unavailable', $reason(static fn () => $svc->enrolFree(7, 11)));

harness_section('admin and reads');
$a = $svc->enrolByAdmin(8, 10);
pin('the admin enrols in a paid course', Enrolment::ACTIVE, $a->status);
$svc->revoke($a->id);
pin('revoke', null, $svc->active(8, 10));
$svc->restore($a->id);
pin('restore', $a->id, $svc->active(8, 10)?->id);
pin('the admin cannot enrol in a product that is not a course', 'not_course', $reason(static fn () => $svc->enrolByAdmin(8, 20)));
pin('active() is null without a seat', null, $svc->active(8, 14));
pin('mine() lists active seats, newest first', array(10), array_map(static fn ($e) => $e->itemId, $svc->mine(7)));
pin('mine() of a visitor is empty', array(), $svc->mine(0));

harness_section('marking lessons done');
$lessons = new Lessons($store);
$l1      = $lessons->create(10, Lesson::LESSON, 'One');
$l2      = $lessons->create(10, Lesson::LESSON, 'Two');
$quiz    = $lessons->create(10, Lesson::QUIZ, 'Check');
$loose   = $lessons->create(10, Lesson::LESSON, 'Not in the outline');
$foreign = $lessons->create(14, Lesson::LESSON, 'Other course');
$c10     = $courses->find(10);
$c10->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($l1->id, $l2->id, $quiz->id)));
$courses->save($c10);
$c14 = $courses->find(14);
$c14->sections = array(array('id' => 2, 'title' => 'One', 'items' => array($foreign->id, $l2->id)));
$courses->save($c14);
$noQuiz  = $courses->create(15);
$n1      = $lessons->create(15, Lesson::LESSON, 'A');
$n2      = $lessons->create(15, Lesson::LESSON, 'B');
$noQuiz->sections = array(array('id' => 3, 'title' => 'One', 'items' => array($n1->id)), array('id' => 4, 'title' => 'Two', 'items' => array($n2->id)));
$courses->save($noQuiz);
$products[15] = array('title' => 'No quiz', 'price' => 1000000, 'currency' => 'USD', 'live' => true, 'url' => 'u15', 'image' => '');
Products::$finder = static fn (array $ids): array => array_intersect_key($products, array_flip($ids));
$svc->enrolByAdmin(7, 15);
$svc->enrolByAdmin(9, 15);
$row = static fn (int $user, int $item): array => (static fn ($e) => array($e->done, $e->progress, $e->completedAt))($enrol->find($user, $item));

$now    = 1770000000;
$marked = $svc->mark(7, 10, $l1->id, true);
pin('mark returns the seat with the lesson done', array(1, array($l1->id => array('done' => 1770000000))), array($marked?->done, $marked?->progress));
pin('and it is stored', array(1, array($l1->id => array('done' => 1770000000)), null), $row(7, 10));
$now += 60;
$svc->mark(7, 10, $l1->id, true);
pin('marking twice counts once and keeps the first time', array(1, array($l1->id => array('done' => 1770000000)), null), $row(7, 10));
$svc->mark(7, 10, $l2->id, true);
pin('a second lesson', 2, $row(7, 10)[0]);
pin('every lesson done but the quiz not passed: not completed', null, $row(7, 10)[2]);
$svc->mark(7, 10, $l1->id, false);
pin('un-mark lowers the count and drops the entry', array(1, array($l2->id => array('done' => 1770000060)), null), $row(7, 10));

harness_section('marks that are refused');
$svc->revoke($enrol->find(9, 15)->id);
$before = $enrol->rows;
pin('a quiz', null, $svc->mark(7, 10, $quiz->id, true));
pin('a lesson outside the outline', null, $svc->mark(7, 10, $loose->id, true));
pin('another course\'s lesson', null, $svc->mark(7, 10, $foreign->id, true));
pin('user 9 holds an active seat in course 14', true, $svc->active(9, 14) !== null);
pin('a lesson listed in an outline of a course it does not belong to', null, $svc->mark(9, 14, $l2->id, true));
pin('a lesson that does not exist', null, $svc->mark(7, 10, 987654, true));
pin('a student with no seat', null, $svc->mark(11, 10, $l1->id, true));
pin('a visitor', null, $svc->mark(0, 10, $l1->id, true));
pin('a product that is not a course', null, $svc->mark(7, 20, $l1->id, true));
pin('a revoked seat', null, $svc->mark(9, 15, $n1->id, true));
pin('none of them changed a row', $before, $enrol->rows);
pin('the revoked row has no mark', array(0, array(), null), $row(9, 15));

harness_section('completed');
$now = 1770100000;
$svc->mark(7, 15, $n1->id, true);
pin('one of two: not completed', array(1, null), array($row(7, 15)[0], $row(7, 15)[2]));
$now += 100;
$last = $svc->mark(7, 15, $n2->id, true);
pin('the last mark sets completedAt', array(2, 1770100100), array($last?->done, $last?->completedAt));
$now += 100;
$svc->mark(7, 15, $n1->id, false);
pin('un-marking after keeps it', array(1, 1770100100), array($row(7, 15)[0], $row(7, 15)[2]));
$now += 100;
$svc->mark(7, 15, $n1->id, true);
pin('finishing again keeps the first date', array(2, 1770100100), array($row(7, 15)[0], $row(7, 15)[2]));
$svc->revoke($enrol->find(7, 15)->id);
$svc->restore($enrol->find(7, 15)->id);
pin('revoke and restore keep the progress', array(2, 1770100100), array($row(7, 15)[0], $row(7, 15)[2]));

harness_section('the certificate code');
$codeOf = static fn (int $user, int $item): ?string => $enrol->find($user, $item)->certCode;
$enrol->insert(40, 15, null, $now);
$svc->mark(40, 15, $n1->id, true);
pin('a mark that does not complete sets no code', null, $codeOf(40, 15));
$done = $svc->mark(40, 15, $n2->id, true);
check('the mark that completes the course sets one', preg_match('/^[0-9a-f]{16}$/', (string) $done?->certCode) === 1, (string) $done?->certCode);
pin('and it is stored', $done?->certCode, $codeOf(40, 15));
pin('the course\'s Certificate switch is off: the code is issued all the same', false, $courses->find(15)->certificate);
$svc->revoke($enrol->find(40, 15)->id);
pin('revoke keeps it', $done?->certCode, $codeOf(40, 15));
$svc->restore($enrol->find(40, 15)->id);
pin('restore keeps it', $done?->certCode, $codeOf(40, 15));
$enrol->rows[$enrol->find(7, 15)->id]['certCode'] = null;
$svc->mark(7, 15, $n1->id, false);
pin('a row completed before codes were issued gets none from a later mark', array(1770100100, null), (static fn ($e) => array($e?->completedAt, $e?->certCode))($svc->mark(7, 15, $n1->id, true)));
$fixed = array('1111111111111111', '2222222222222222');
Certificates::$generator = static function () use (&$fixed): string {
    return (string) array_shift($fixed);
};
$enrol->insert(42, 15, null, $now);
$svc->mark(42, 15, $n1->id, true);
pin('no code is drawn for a mark that does not complete', 2, count($fixed));
pin('the completing mark stores the drawn code', '1111111111111111', $svc->mark(42, 15, $n2->id, true)?->certCode);
$svc->mark(42, 15, $n2->id, false);
$svc->mark(42, 15, $n2->id, true);
pin('and no second code is drawn after', array(1, '1111111111111111'), array(count($fixed), $codeOf(42, 15)));
Certificates::$generator = null;

harness_section('taking a quiz');
$paper = static fn (int $attempts, int $pass): array => array('intro' => '', 'pass' => $pass, 'attempts' => $attempts, 'shuffle' => false, 'reveal' => true, 'questions' => array(
    array('id' => 901, 'type' => 'single', 'text' => 'Q1', 'options' => array(array('id' => 902, 'text' => 'a', 'right' => true), array('id' => 903, 'text' => 'b', 'right' => false))),
    array('id' => 904, 'type' => 'single', 'text' => 'Q2', 'options' => array(array('id' => 905, 'text' => 'a', 'right' => true), array('id' => 906, 'text' => 'b', 'right' => false))),
));
$allRight = array(901 => array(902), 904 => array(905));
$half     = array(901 => array(902), 904 => array(906));
$addQuiz  = static function (int $course, string $title, ?array $quiz) use ($lessons): Lesson {
    $lesson       = $lessons->create($course, Lesson::QUIZ, $title);
    $lesson->quiz = $quiz;
    $lessons->save($lesson);

    return $lesson;
};
$c16     = $courses->create(16);
$t1      = $lessons->create(16, Lesson::LESSON, 'Read first');
$limited = $addQuiz(16, 'Two tries, all right to pass', $paper(2, 100));
$empty   = $addQuiz(16, 'No questions yet', \mindstellar\lms\Quiz::blank());
$outside = $addQuiz(16, 'Not in the outline', $paper(0, 50));
$c17     = $courses->create(17);
$t2      = $lessons->create(17, Lesson::LESSON, 'Read first');
$closing = $addQuiz(17, 'The last entry', $paper(0, 50));
$stray   = $addQuiz(17, 'Stored under course 17, listed in 16', $paper(0, 50));
$c16->sections = array(array('id' => 5, 'title' => 'One', 'items' => array($t1->id, $limited->id, $empty->id, $stray->id)));
$courses->save($c16);
$c17->sections = array(array('id' => 6, 'title' => 'One', 'items' => array($t2->id, $closing->id)));
$courses->save($c17);
foreach (array(array(30, 16), array(31, 16), array(30, 17), array(32, 17), array(33, 17)) as [$u, $i]) {
    $enrol->insert($u, $i, null, $now);
}
$rev   = static fn (Lesson $quiz): string => \mindstellar\lms\Quiz::rev((array) $quiz->quiz);
$entry = static fn (int $user, int $item, Lesson $quiz): ?array => $enrol->find($user, $item)->progress[$quiz->id] ?? null;

$now = 1771000000;
$one = $svc->attempt(30, 16, $limited->id, $half, $rev($limited));
pin('a try is marked', 'marked', $one['kind']);
pin('with its result', array('right' => 1, 'total' => 2, 'score' => 50, 'passed' => false, 'wrong' => array(904), 'completed' => false), $one['result'] ?? null);
pin('and the seat as stored', array(30, 16, 0), array($one['seat']->userId ?? null, $one['seat']->itemId ?? null, $one['seat']->done ?? null));
pin('the entry', array('attempts' => 1, 'score' => 50, 'right' => 1, 'total' => 2, 'passed' => false, 'last' => array('at' => 1771000000, 'right' => 1, 'total' => 2, 'score' => 50, 'wrong' => array(904), 'asked' => array(901, 904))), $entry(30, 16, $limited));
check('nothing stored says which option was right', !preg_match('/(?<!\d)90[2356](?!\d)/', (string) json_encode($enrol->find(30, 16)->progress)));

harness_section('tries that are refused');
$svc->revoke($enrol->find(31, 16)->id);
$before  = $enrol->rows;
$refused = static fn (array $r): array => array($r['kind'], array_keys($r));
pin('a revoked seat', array('refused', array('kind')), $refused($svc->attempt(31, 16, $limited->id, $allRight, $rev($limited))));
pin('no seat', 'refused', $svc->attempt(34, 16, $limited->id, $allRight, $rev($limited))['kind']);
pin('a visitor', 'refused', $svc->attempt(0, 16, $limited->id, $allRight, $rev($limited))['kind']);
pin('another course\'s quiz', 'refused', $svc->attempt(30, 16, $closing->id, $allRight, $rev($closing))['kind']);
pin('this course\'s quiz asked through another course', 'refused', $svc->attempt(30, 17, $limited->id, $allRight, $rev($limited))['kind']);
pin('a quiz of another course that this outline lists', 'refused', $svc->attempt(30, 16, $stray->id, $allRight, $rev($stray))['kind']);
pin('a quiz outside the outline', 'refused', $svc->attempt(30, 16, $outside->id, $allRight, $rev($outside))['kind']);
pin('a lesson id', 'refused', $svc->attempt(30, 16, $t1->id, $allRight, $rev($limited))['kind']);
pin('a quiz with no questions', 'refused', $svc->attempt(30, 16, $empty->id, array(), \mindstellar\lms\Quiz::rev((array) $empty->quiz))['kind']);
pin('an id that is nothing', 'refused', $svc->attempt(30, 16, 987654, $allRight, $rev($limited))['kind']);
pin('a product that is not a course', 'refused', $svc->attempt(30, 20, $limited->id, $allRight, $rev($limited))['kind']);
pin('a rev of another shape is "changed"', array('changed', array('kind')), $refused($svc->attempt(30, 16, $limited->id, $allRight, 'abcdef012345')));
pin('an empty rev too', 'changed', $svc->attempt(30, 16, $limited->id, $allRight, '')['kind']);
pin('none of them wrote', $before, $enrol->rows);

harness_section('the attempts limit and the best score');
$now += 60;
$two = $svc->attempt(30, 16, $limited->id, array(), $rev($limited));
pin('a worse second try is marked', array('marked', 0), array($two['kind'], $two['result']['score'] ?? null));
pin('the count is 2 and the best stays 50', array(2, 50, 1), array($entry(30, 16, $limited)['attempts'], $entry(30, 16, $limited)['score'], $entry(30, 16, $limited)['right']));
pin('last is the second try, with the questions it asked', array('at' => 1771000060, 'right' => 0, 'total' => 2, 'score' => 0, 'wrong' => array(901, 904), 'asked' => array(901, 904)), $entry(30, 16, $limited)['last']);
$before = $enrol->rows;
$three  = $svc->attempt(30, 16, $limited->id, $allRight, $rev($limited));
pin('with a limit of 2 the third try is closed', array('closed', false, 16), array($three['kind'], isset($three['result']), $three['seat']->itemId ?? null));
pin('and writes nothing, also with every answer right', $before, $enrol->rows);

harness_section('another try');
$seat16 = $enrol->find(30, 16)->id;
pin('retry says it reset', true, $svc->retry($seat16, $limited->id));
pin('the count is 0, best and last stay', array(0, 50, 1771000060), array($entry(30, 16, $limited)['attempts'], $entry(30, 16, $limited)['score'], $entry(30, 16, $limited)['last']['at']));
pin('a second retry has nothing to reset', false, $svc->retry($seat16, $limited->id));
pin('nor a quiz never tried', false, $svc->retry($enrol->find(30, 17)->id, $closing->id));
pin('nor a row that is not there', false, $svc->retry(987654, $limited->id));
$now += 60;
$four = $svc->attempt(30, 16, $limited->id, $allRight, $rev($limited));
pin('the quiz opens again and a pass is marked', array('marked', true, 100), array($four['kind'], $four['result']['passed'] ?? null, $entry(30, 16, $limited)['score']));
pin('passed, with the time of the pass', array(true, 1771000120, 1), array($entry(30, 16, $limited)['passed'], $entry(30, 16, $limited)['done'] ?? null, $entry(30, 16, $limited)['attempts']));
pin('the quiz counts as done', 1, $enrol->find(30, 16)->done);
$before = $enrol->rows;
pin('a try after a pass is closed', 'closed', $svc->attempt(30, 16, $limited->id, array(), $rev($limited))['kind']);
pin('retry leaves a passed quiz alone', false, $svc->retry($seat16, $limited->id));
pin('neither wrote', $before, $enrol->rows);

harness_section('completed with quizzes');
pin('the quiz passed but a lesson and the empty quiz open: not completed', array(false, null), array($four['result']['completed'] ?? null, $enrol->find(30, 16)->completedAt));
$now = 1772000000;
$svc->mark(32, 17, $t2->id, true);
$now += 30;
$fail = $svc->attempt(32, 17, $closing->id, array(), $rev($closing));
pin('a failed try on the last open entry does not complete', array(false, null), array($fail['result']['completed'] ?? null, $enrol->find(32, 17)->completedAt));
$now += 30;
$pass = $svc->attempt(32, 17, $closing->id, $half, $rev($closing));
pin('the pass on the last open entry completes the course', array('marked', true, true, 2, 1772000060), array($pass['kind'], $pass['result']['passed'] ?? null, $pass['result']['completed'] ?? null, $pass['seat']->done ?? null, $pass['seat']->completedAt ?? null));
pin('the failed try before it set no code', null, $fail['seat']->certCode ?? null);
check('the quiz pass that completes the course sets a code', preg_match('/^[0-9a-f]{16}$/', (string) ($pass['seat']->certCode ?? '')) === 1);
pin('no limit: three tries would have been allowed', 2, $entry(32, 17, $closing)['attempts']);
$now += 30;
$quizFirst = $svc->attempt(33, 17, $closing->id, $allRight, $rev($closing));
pin('quiz first: passed, not completed', array(true, false, null, null), array($quizFirst['result']['passed'] ?? null, $quizFirst['result']['completed'] ?? null, $enrol->find(33, 17)->completedAt, $enrol->find(33, 17)->certCode));
$now += 30;
pin('the lesson mark after the quiz pass completes it', array(2, 1772000120), (static fn ($e) => array($e?->done, $e?->completedAt))($svc->mark(33, 17, $t2->id, true)));

harness_section('a quiz edited after a pass');
$edited       = $lessons->find($closing->id);
$edited->quiz = array('pass' => 100, 'attempts' => 1, 'questions' => array(
    array('id' => 950, 'type' => 'bool', 'text' => 'New', 'options' => array(array('id' => 951, 'text' => 'True', 'right' => true), array('id' => 952, 'text' => 'False', 'right' => false))),
)) + $paper(1, 100);
$lessons->save($edited);
check('the edit changed the rev', $rev($edited) !== $rev($closing));
$before = $enrol->rows;
pin('the old form is "changed"', 'changed', $svc->attempt(32, 17, $closing->id, $half, $rev($closing))['kind']);
pin('the new form is closed for a student who passed', 'closed', $svc->attempt(32, 17, $closing->id, array(950 => array(952)), $rev($edited))['kind']);
pin('the pass, the score and the date stay', $before, $enrol->rows);
$now += 30;
$svc->mark(32, 17, $t2->id, false);
$svc->mark(32, 17, $t2->id, true);
pin('a lesson marked again still counts the quiz', array(2, 1772000060, true), array($enrol->find(32, 17)->done, $enrol->find(32, 17)->completedAt, $entry(32, 17, $edited)['passed']));
$now += 30;
$late = $svc->attempt(30, 17, $closing->id, array(950 => array(952)), $rev($edited));
pin('a student who had not tried gets the new quiz and its limit', array('marked', false), array($late['kind'], $late['result']['passed'] ?? null));
pin('then no try is left', 'closed', $svc->attempt(30, 17, $closing->id, array(950 => array(951)), $rev($edited))['kind']);

harness_section('a quiz added after the course was completed');
$added = $addQuiz(17, 'Added later', $paper(0, 50));
$c17->sections = array(array('id' => 6, 'title' => 'One', 'items' => array($t2->id, $closing->id, $added->id)));
$courses->save($c17);
$now += 500;
$again = $svc->attempt(32, 17, $added->id, $allRight, $rev($added));
pin('its pass is marked and counted', array('marked', true, 3), array($again['kind'], $again['result']['passed'] ?? null, $again['seat']->done ?? null));
pin('the first Completed date stays and this is not a new finish', array(1772000060, false), array($again['seat']->completedAt ?? null, $again['result']['completed'] ?? null));
pin('nor a new code', $pass['seat']->certCode ?? null, $again['seat']->certCode ?? 'none');

harness_section('the same form sent twice');
$now += 30;
$first  = $svc->attempt(33, 17, $added->id, array(), $rev($added), 0);
$second = $svc->attempt(33, 17, $added->id, array(), $rev($added), 0);
pin('the first is marked and the second answers the earlier result', array('marked', 'repeat'), array($first['kind'], $second['kind']));
pin('one try is used', 1, $entry(33, 17, $added)['attempts']);
pin('a form drawn after that try is marked', array('marked', 2), array($svc->attempt(33, 17, $added->id, array(), $rev($added), 1)['kind'], $entry(33, 17, $added)['attempts']));

harness_section('a quiz whose key changed while a form was open');
$keyed = $addQuiz(17, 'Key changes', $paper(0, 100));
$c17->sections[0]['items'][] = $keyed->id;
$courses->save($c17);
$open    = $rev($keyed);
$flipped = $keyed->quiz;
foreach ($flipped['questions'][1]['options'] as $i => $option) {
    $flipped['questions'][1]['options'][$i]['right'] = !$option['right'];
}
$saved = \mindstellar\lms\Quiz::clean($flipped, $keyed->quiz, static fn (): int => 99999, static fn (string $s): string => $s);
$keyed->quiz = $saved['quiz'];
$lessons->save($keyed);
pin('a form drawn before the save is "changed"', 'changed', $svc->attempt(33, 17, $keyed->id, $allRight, $open)['kind']);
pin('and uses no try', null, $entry(33, 17, $keyed));

harness_section('every seat of a user');
pin('all() lists active and revoked, newest first', array(array(15, 'active'), array(11, 'revoked'), array(14, 'revoked'), array(10, 'active')), array_map(static fn ($e) => array($e->itemId, $e->status), $svc->all(7)));
pin('all() of a visitor is empty', array(), $svc->all(0));
pin('get() by id', 7, $enrol->get($enrol->find(7, 10)->id)?->userId);
pin('get() of a missing id', null, $enrol->get(987654));
pin('locked() on a missing row answers null and does not call back', null, $enrol->locked(987654, static function () {
    throw new RuntimeException('called');
}));
pin('forgetUser removes that user\'s rows only', array(4, 0), array($svc->forgetUser(7), count($svc->all(7))));
check('and leaves the others', count($enrol->rows) > 0 && $svc->forgetUser(0) === 0);

exit(harness_result());
