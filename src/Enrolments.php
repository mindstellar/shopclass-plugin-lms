<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms;

use mindstellar\lms\Shop\Orders;

/**
 * Who gets a seat: a paid order, a free click or the admin. A refund or a cancel takes it away.
 */
final class Enrolments
{
    /** @var \Closure fn(int $orderId): ?array{user:int,paid:bool,lines:array<int,array{item_id:int,qty:int,title:string}>} */
    private \Closure $orders;

    /** @var \Closure fn(): int */
    private \Closure $clock;

    /** @var \Closure fn(int $userId, int $itemId): int[] the student's orders that may still pay for the course */
    private \Closure $paidOrders;

    public function __construct(
        private EnrolmentStore $store,
        private Courses $courses,
        ?\Closure $orders = null,
        ?\Closure $clock = null,
        private ?Lessons $lessons = null,
        ?\Closure $paidOrders = null
    ) {
        $this->orders     = $orders ?? static fn (int $orderId): ?array => Orders::read($orderId);
        $this->clock      = $clock ?? static fn (): int => time();
        $this->paidOrders = $paidOrders ?? static fn (int $userId, int $itemId): array => Orders::paidFor($userId, $itemId);
    }

    /**
     * An order was paid: one seat per course on it, for its buyer. Runs again safely; an order that
     * is no longer paid enrols no one, so a replayed hook after a refund changes nothing.
     */
    public function onPaid(int $orderId, int $userId): void
    {
        $order = ($this->orders)($orderId);
        if ($order === null || !$order['paid'] || $userId < 1 || $order['user'] !== $userId) {
            return;
        }
        foreach (array_unique(array_column($order['lines'], 'item_id')) as $itemId) {
            $itemId = (int) $itemId;
            if ($itemId < 1 || $this->courses->find($itemId) === null) {
                continue;
            }
            $seat = $this->seat($userId, $itemId, $orderId);
            if ($seat->orderId === $orderId) {
                // A refund may have landed between the read above and the seat.
                $this->settle($seat->id, $orderId, false);
            }
        }
    }

    /**
     * Enrol a signed-in visitor in a free course: the course has the Free switch on and its product
     * is live with a price of 0 right now.
     *
     * @throws EnrolException
     */
    public function enrolFree(int $userId, int $itemId): Enrolment
    {
        if ($userId < 1) {
            throw new EnrolException(EnrolException::SIGN_IN);
        }
        $course = $this->courses->find($itemId);
        if ($course === null) {
            throw new EnrolException(EnrolException::NOT_COURSE);
        }
        $product = Products::find($itemId);
        if ($product === null || !$product['live']) {
            throw new EnrolException(EnrolException::UNAVAILABLE);
        }
        if (!$course->free) {
            throw new EnrolException(EnrolException::NOT_FREE);
        }
        if ($product['price'] !== 0) {
            throw new EnrolException(EnrolException::PRICED);
        }
        $row = $this->store->find($userId, $itemId);
        if ($row !== null && !$row->isActive()) {
            // A seat taken away by a refund or the admin does not come back on a click.
            throw new EnrolException(EnrolException::UNAVAILABLE);
        }

        return $row ?? $this->store->insert($userId, $itemId, null, ($this->clock)());
    }

    /**
     * Give a seat by hand, whatever the price. A revoked seat comes back.
     *
     * @throws EnrolException
     */
    public function enrolByAdmin(int $userId, int $itemId): Enrolment
    {
        if ($userId < 1) {
            throw new EnrolException(EnrolException::SIGN_IN);
        }
        if ($this->courses->find($itemId) === null) {
            throw new EnrolException(EnrolException::NOT_COURSE);
        }
        if (Products::find($itemId) === null) {
            throw new EnrolException(EnrolException::UNAVAILABLE);
        }

        return $this->seat($userId, $itemId, null);
    }

    public function revoke(int $id): void
    {
        $this->store->setStatus($id, Enrolment::REVOKED, null);
    }

    public function restore(int $id): void
    {
        $this->store->setStatus($id, Enrolment::ACTIVE, null);
    }

    /**
     * Mark a lesson done or not done for an active student. Null when there is no active seat, the
     * lesson is not a lesson of this course's outline, or it is a quiz.
     */
    public function mark(int $userId, int $itemId, int $lessonId, bool $done): ?Enrolment
    {
        $seat   = $this->active($userId, $itemId);
        $course = $seat === null ? null : $this->courses->find($itemId);
        if ($seat === null || $course === null || !in_array($lessonId, $course->lessonIds(), true)) {
            return null;
        }
        $lessons = $this->lessons()->many($course->lessonIds());
        $lesson  = $lessons[$lessonId] ?? null;
        if ($lesson === null || $lesson->course !== $itemId || $lesson->type !== Lesson::LESSON) {
            return null;
        }
        $now     = ($this->clock)();
        $written = false;
        // The seat is checked again on the locked row: it may have been revoked since the read above.
        $row = $this->store->locked($seat->id, static function (Enrolment $row) use ($course, $lessons, $lessonId, $done, $now, $userId, $itemId, &$written): ?array {
            if (!$row->isActive() || $row->userId !== $userId || $row->itemId !== $itemId) {
                return null;
            }
            $progress = Progress::withMark($row->progress, $lessonId, $done, $now);
            $summary  = Progress::summary($course, $lessons, $progress);
            $written  = true;

            return self::written($row, $progress, $summary['done'], $summary['complete'], $now);
        });

        return $written ? $row : null;
    }

    /**
     * One try at a quiz for an active student. kind is refused (no active seat, not a quiz of this
     * course's outline, or no questions), changed (the form is of another version of the quiz), closed
     * (passed already or no try left), repeat (the form was drawn before a try that is stored now) or marked; only marked writes.
     *
     * @param array<mixed> $answers the posted a[questionId][] lists, untrusted
     * @param int|null     $used    the tries the form was drawn with; null does not check
     *
     * @return array{kind:string,seat?:Enrolment,result?:array{right:int,total:int,score:int,passed:bool,wrong:int[],completed:bool}} completed: this try finished the course
     */
    public function attempt(int $userId, int $itemId, int $quizId, array $answers, string $rev, ?int $used = null): array
    {
        $seat   = $this->active($userId, $itemId);
        $course = $seat === null ? null : $this->courses->find($itemId);
        if ($seat === null || $course === null || !in_array($quizId, $course->lessonIds(), true)) {
            return array('kind' => 'refused');
        }
        $lessons = $this->lessons()->many($course->lessonIds());
        $quiz    = $lessons[$quizId] ?? null;
        if ($quiz === null || $quiz->course !== $itemId || $quiz->type !== Lesson::QUIZ || !Quiz::ready($quiz->quiz)) {
            return array('kind' => 'refused');
        }
        if (!hash_equals(Quiz::rev($quiz->quiz), $rev)) {
            return array('kind' => 'changed');
        }
        $result = Quiz::mark($quiz->quiz, $answers);
        $asked  = Quiz::questionIds($quiz->quiz);
        $limit  = Quiz::limit($quiz->quiz);
        $now    = ($this->clock)();
        $kind   = 'refused';
        $ended  = false;
        // The count is read on the locked row, so two posts at once cannot both take the last try.
        $row = $this->store->locked($seat->id, static function (Enrolment $row) use ($course, $lessons, $quizId, $result, $asked, $limit, $now, $userId, $itemId, $used, &$kind, &$ended): ?array {
            if (!$row->isActive() || $row->userId !== $userId || $row->itemId !== $itemId) {
                return null;
            }
            $state = Progress::quiz(is_array($row->progress[$quizId] ?? null) ? $row->progress[$quizId] : array(), $limit);
            if ($state['passed'] || $state['left'] === 0) {
                $kind = 'closed';

                return null;
            }
            if ($used !== null && $state['attempts'] !== $used) {
                $kind = 'repeat';

                return null;
            }
            $progress = Progress::withAttempt($row->progress, $quizId, $result + array('asked' => $asked), $now);
            $summary  = Progress::summary($course, $lessons, $progress);
            $kind     = 'marked';
            $ended    = $row->completedAt === null && $summary['complete'];

            return self::written($row, $progress, $summary['done'], $summary['complete'], $now);
        });
        if ($row === null || $kind === 'refused') {
            return array('kind' => 'refused');
        }

        return $kind === 'marked'
            ? array('kind' => $kind, 'seat' => $row, 'result' => $result + array('completed' => $ended))
            : array('kind' => $kind, 'seat' => $row);
    }

    /**
     * Let a student who has not passed take a quiz again: the count of tries goes back to 0, the
     * best score and the last result stay. False when there is nothing to reset.
     */
    public function retry(int $enrolmentId, int $quizId): bool
    {
        $reset = false;
        $this->store->locked($enrolmentId, static function (Enrolment $row) use ($quizId, &$reset): ?array {
            $entry = is_array($row->progress[$quizId] ?? null) ? $row->progress[$quizId] : array();
            $state = Progress::quiz($entry, 0);
            if ($state['passed'] || $state['attempts'] < 1) {
                return null;
            }
            $entry['attempts'] = 0;
            $progress          = $row->progress;
            $progress[$quizId] = $entry;
            $reset             = true;

            return array('progress' => $progress, 'done' => $row->done, 'completedAt' => $row->completedAt);
        });

        return $reset;
    }

    /** @return Enrolment[] the student's seats, active and revoked, newest first; a $limit of 0 reads every one */
    public function all(int $userId, int $limit = 200): array
    {
        return $userId < 1 ? array() : $this->store->forUser($userId, false, $limit);
    }

    /** A deleted account takes its enrolments with it. */
    public function forgetUser(int $userId): int
    {
        return $userId < 1 ? 0 : $this->store->deleteForUser($userId);
    }

    /** A removed course keeps its students' access but clears their progress and certificates, so a course made again starts clean. */
    public function resetCourse(int $itemId): int
    {
        return $itemId < 1 ? 0 : $this->store->resetForItem($itemId);
    }

    /** A deleted course product takes its enrolments with it. */
    public function forgetCourse(int $itemId): int
    {
        return $itemId < 1 ? 0 : $this->store->deleteForItem($itemId);
    }

    /**
     * The student count each course may show: students with access now, in one read. Empty when the setting is off.
     *
     * @param int[] $itemIds
     *
     * @return array<int,int> course id => count; a course with no student is left out
     */
    public function shownCounts(array $itemIds): array
    {
        // An unticked box is stored as 0; nothing stored is the default, on.
        if ($itemIds === array() || (string) osc_get_preference('show_students', Plugin::PAGE) === '0') {
            return array();
        }

        return $this->store->countActive($itemIds);
    }

    /** The student's seat in this course while it is active. */
    public function active(int $userId, int $itemId): ?Enrolment
    {
        if ($userId < 1 || $itemId < 1) {
            return null;
        }
        $row = $this->store->find($userId, $itemId);

        return $row !== null && $row->isActive() ? $row : null;
    }

    /** The student's seat in this course, active or revoked. */
    public function seatOf(int $userId, int $itemId): ?Enrolment
    {
        return $userId < 1 || $itemId < 1 ? null : $this->store->find($userId, $itemId);
    }

    /** @return Enrolment[] the student's active seats, newest first */
    public function mine(int $userId): array
    {
        return $userId < 1 ? array() : $this->store->forUser($userId);
    }

    /**
     * What a mark or a quiz try writes. The write that completes the course sets the date and the
     * certificate code, once.
     *
     * @param array<int|string,mixed> $progress
     *
     * @return array{progress:array<int|string,mixed>,done:int,completedAt:?int,certCode?:string}
     */
    private static function written(Enrolment $row, array $progress, int $done, bool $complete, int $now): array
    {
        $set = array('progress' => $progress, 'done' => $done, 'completedAt' => $row->completedAt);
        if ($row->completedAt === null && $complete) {
            $set['completedAt'] = $now;
            $set['certCode']    = Certificates::newCode();
        }

        return $set;
    }

    private function lessons(): Lessons
    {
        return $this->lessons ??= Plugin::lessons();
    }

    /** Insert a seat, or make a revoked one active again with its first date and progress kept. */
    private function seat(int $userId, int $itemId, ?int $orderId): Enrolment
    {
        $row = $this->store->find($userId, $itemId) ?? $this->store->insert($userId, $itemId, $orderId, ($this->clock)());
        if ($row->isActive()) {
            return $row;
        }
        $this->store->setStatus($row->id, Enrolment::ACTIVE, $orderId);

        return $this->store->find($userId, $itemId) ?? $row;
    }

    /** A refunded or cancelled order takes away the seats it gave, unless another paid order of the student holds the course. */
    public function onRevoked(int $orderId): void
    {
        if ($orderId < 1) {
            return;
        }
        foreach ($this->store->forOrder($orderId) as $row) {
            if ($row->isActive()) {
                $this->settle($row->id, $orderId, true);
            }
        }
    }

    /**
     * With the row locked: a seat of an order that no longer pays moves to another paid order of the
     * student for the course, or is revoked. $ended says the order's refund or cancel is known.
     */
    private function settle(int $seatId, int $orderId, bool $ended): void
    {
        $this->store->lockedStatus($seatId, function (Enrolment $row) use ($orderId, $ended): ?array {
            if (!$row->isActive() || $row->orderId !== $orderId || (!$ended && $this->pays($orderId, $row))) {
                return null;
            }
            foreach (($this->paidOrders)($row->userId, $row->itemId) as $other) {
                if ((int) $other !== $orderId && $this->pays((int) $other, $row)) {
                    return array('status' => Enrolment::ACTIVE, 'orderId' => (int) $other);
                }
            }

            return array('status' => Enrolment::REVOKED, 'orderId' => null);
        });
    }

    /** Whether this order is paid, is the student's and holds the seat's course. */
    private function pays(int $orderId, Enrolment $row): bool
    {
        $order = ($this->orders)($orderId);

        return $order !== null && $order['paid'] && $order['user'] === $row->userId
            && in_array($row->itemId, array_map('intval', array_column($order['lines'], 'item_id')), true);
    }
}
