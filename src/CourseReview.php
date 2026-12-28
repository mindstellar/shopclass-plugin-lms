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

use mindstellar\currency\Money;
use mindstellar\database\Db;
use mindstellar\exception\ConflictException;
use mindstellar\listing\ListingOffReasons;
use mindstellar\listing\ListingService;
use mindstellar\listing\ListingStore;
use mindstellar\lms\Admin\CourseNotices;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;

/** Teacher writes and review decisions take the same course lock. Only a successful decision replaces published work. */
final class CourseReview
{
    public const GROUP = 'lms_review';

    private Courses $courses;
    private Lessons $lessons;
    private DraftStore $drafts;

    public function __construct(private Store $store, private TeacherPolicy $policy, private TeacherSettings $settings = new TeacherSettings())
    {
        $this->courses = new Courses($store);
        $this->lessons = new Lessons($store);
        $this->drafts = new DraftStore($store);
    }

    public static function real(): self
    {
        return new self(Plugin::store(), TeacherPolicy::real());
    }

    /** New courses are hidden products. Only edits to a published course need a separate copy. */
    public function targetFor(Course $course): string
    {
        if (!$course->published()) {
            return 'live';
        }

        return $course->hasDraft() || !$this->settings->immediate() ? 'draft' : 'live';
    }

    private function courseDetails(): CourseDetails
    {
        return new CourseDetails($this->store, $this->policy, $this->settings, review: $this);
    }

    /** Editor and admin preview only. Students always read Courses and Lessons directly. */
    public function course(int $itemId): ?Course
    {
        $live = $this->courses->find($itemId);

        return $live?->hasDraft() ? $this->drafts->course($live) : $live;
    }

    public function details(int $itemId): ?array
    {
        $values = $this->courseDetails()->live($itemId);
        $course = $this->course($itemId);
        if ($course === null || $values === null) {
            return null;
        }

        return ($this->drafts->product($itemId) ?? []) + [
            'learn' => implode("\n", $course->learn),
            'certificate' => $course->certificate,
        ] + $values;
    }

    public function lessonFor(Editor $by, int $id): ?Lesson
    {
        return $by->isAdmin() ? $this->lessons->find($id) : $this->lesson($id);
    }

    public function lesson(int $id): ?Lesson
    {
        $lesson = $this->drafts->lesson($id) ?? $this->lessons->find($id);
        $course = $lesson === null ? null : $this->course($lesson->course);

        return $course !== null && in_array($id, $course->lessonIds(), true) ? $lesson : null;
    }

    /** @return array<int,Lesson> in outline order */
    public function lessons(Course $course): array
    {
        $ids = $course->lessonIds();
        $all = $this->drafts->changed($course) + $this->lessons->many($ids);
        $lessons = [];
        foreach ($ids as $id) {
            if (isset($all[$id]) && $all[$id]->course === $course->itemId) {
                $lessons[$id] = $all[$id];
            }
        }

        return $lessons;
    }

    /**
     * Mutate the outline or a lesson on the selected copy. The caller must validate before writing.
     *
     * @param \Closure(Course,EditTarget):EditResult $write
     */
    public function edit(Editor $by, int $id, \Closure $write): EditResult
    {
        return $this->locked($id, function (Course $live) use ($by, $id, $write): EditResult {
            if (!$by->isAdmin() && !$this->policy->mayEdit($by->userId(), $live)) {
                return self::missing();
            }
            if ($by->isAdmin() && $live->pendingChanges()) {
                return EditResult::fail(EditResult::BUSY, __('Finish the teacher’s pending changes before editing this course.', 'lms'), $id);
            }
            $draft = !$by->isAdmin() && $this->targetFor($live) === 'draft' ? $this->drafts : null;
            if ($by->privateCopy && $live->published() && !$draft) {
                return EditResult::fail(EditResult::INVALID, __('Edits now go live immediately. Review your changes before saving again.', 'lms'), $id);
            }
            $course = $draft?->course($live) ?? $live;
            $target = new EditTarget($this->store, $this->lessons, $draft);
            $result = $write($course, $target);
            if (!$result->ok) {
                return $result;
            }
            if ($draft !== null) {
                $target->saveDraft($course);
                if ($live->state === Course::LIVE) {
                    $live->state = Course::CHANGES;
                }
            } elseif (!$by->isAdmin() && $live->published()) {
                $this->edited($live, $by->userId());
            }
            $this->courses->save($live);

            return $result;
        });
    }

    public function submit(Editor $by, int $id): EditResult
    {
        return $this->locked($id, function (Course $live) use ($by, $id): EditResult {
            $teacher = $by->userId();
            if (!$this->policy->mayEdit($teacher, $live) || $live->state === Course::LIVE) {
                return self::missing();
            }
            $course = $live->published() ? $this->drafts->course($live) : $live;
            if ($error = $this->incomplete($course)) {
                return $error;
            }
            $live->sendForReview((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'));
            $this->courses->save($live);
            $this->store->set(self::GROUP, (string) $id, [
                'teacher' => $teacher, 'at' => $live->submittedAt, 'what' => $live->published() ? 'edit' : 'new',
                'locale' => osc_current_user_locale(),
            ]);
            Db::afterCommit(static fn () => CourseNotices::submitted($id, $teacher, $live->submittedAt));

            return EditResult::ok(EditResult::SAVED, __('Course sent for review.', 'lms'), $id);
        });
    }

    private function incomplete(Course $course): ?EditResult
    {
        $details = $this->details($course->itemId);
        $message = '';
        if (!$details || trim($details['title']) === '' || trim(strip_tags($details['description'])) === ''
            || !$details['category'] || $details['price'] === '') {
            $message = __('Add a title, description, category and price before sending the course.', 'lms');
        } elseif (!$course->lessonIds()) {
            $message = __('Add a lesson or quiz before sending the course.', 'lms');
        } else {
            if (!$course->published() && ($error = $this->courseDetails()->photoError($course->itemId)) !== '') {
                return EditResult::fail(EditResult::INVALID, $error, $course->itemId);
            }
            $lessons = $this->lessons($course);
            foreach ($course->lessonIds() as $id) {
                if (!isset($lessons[$id]) || $lessons[$id]->isEmpty()) {
                    $message = __('Finish each lesson and quiz before sending the course.', 'lms');
                    break;
                }
            }
        }

        return $message === '' ? null : EditResult::fail(EditResult::INVALID, $message, $course->itemId);
    }

    public function withdraw(Editor $by, int $id): EditResult
    {
        return $this->locked($id, function (Course $course) use ($by): EditResult {
            $teacher = $by->userId();
            if (($this->submission($course)['teacher'] ?? null) !== $teacher || !$this->policy->isTeacher($teacher)) {
                return self::missing();
            }
            return $this->returnDraft($course);
        });
    }

    /** Only an admin can close a submission whose teacher no longer has access. */
    public function cancel(int $id, int $adminId, string $at): EditResult
    {
        if (!self::admin($adminId)) {
            return self::missing();
        }

        return $this->locked($id, function (Course $course) use ($at): EditResult {
            return $course->submittedAt === $at && $this->orphaned($course) ? $this->returnDraft($course) : self::missing();
        });
    }

    public function orphaned(Course $course): bool
    {
        $teacher = (int) ($this->store->get(self::GROUP, (string) $course->itemId)['teacher'] ?? 0);

        return $course->waiting() && (!$this->policy->isTeacher($teacher) || !$this->policy->owns($teacher, $course->itemId));
    }

    private function returnDraft(Course $course): EditResult
    {
        $course->returnToTeacher();
        $this->courses->save($course);
        $this->store->delete(self::GROUP, (string) $course->itemId);
        Db::afterCommit(static fn () => CourseNotices::changed());

        return EditResult::ok(EditResult::SAVED, __('The course is back in drafts.', 'lms'), $course->itemId);
    }

    /** When a role is revoked, only the admin can clear an abandoned copy. */
    public function abandoned(Course $course): bool
    {
        if (!$course->canDiscard()) {
            return false;
        }
        $row = ListingStore::find($course->itemId, ['fk_i_user_id']);

        return !$this->policy->isTeacher((int) ($row['fk_i_user_id'] ?? 0));
    }

    public function discard(Editor $by, int $id): EditResult
    {
        return $this->locked($id, function (Course $course) use ($by, $id): EditResult {
            $allowed = $by->isAdmin() ? $this->abandoned($course) : $this->policy->mayEdit($by->userId(), $course);
            if (!$allowed || !$course->canDiscard()) {
                return self::missing();
            }
            $this->drafts->clear($this->drafts->course($course));
            $course->state = Course::LIVE;
            $course->note = '';
            $this->courses->save($course);

            return EditResult::ok(EditResult::REMOVED, __('Changes discarded. The published course is unchanged.', 'lms'), $id);
        });
    }

    public function approve(int $id, int $adminId, string $submittedAt, string $price = ''): EditResult
    {
        try {
            return $this->decide($id, $adminId, $submittedAt, null, trim($price));
        } catch (ConflictException $e) {
            return EditResult::fail(EditResult::REFUSED, $e->getMessage(), $id);
        }
    }

    public function refuse(int $id, int $adminId, string $note, string $submittedAt): EditResult
    {
        $note = trim(strip_tags($note));
        if ($note === '' || mb_strlen($note) > 500) {
            return EditResult::fail(EditResult::INVALID, __('Give the teacher a reason of up to 500 characters.', 'lms'), $id);
        }

        return $this->decide($id, $adminId, $submittedAt, $note);
    }

    private function decide(int $id, int $adminId, string $at, ?string $note, string $price = ''): EditResult
    {
        if (!self::admin($adminId)) {
            return self::missing();
        }

        return $this->locked($id, function (Course $live) use ($id, $adminId, $at, $note, $price): EditResult {
            $submission = $this->submission($live);
            $teacher = (int) ($submission['teacher'] ?? 0);
            if ($submission === null || $live->submittedAt !== $at || !$this->policy->isTeacher($teacher)) {
                return self::missing();
            }
            if ($note === null) {
                $result = $this->release($live, $adminId, $price);
                if (!$result->ok) {
                    return $result;
                }
            } else {
                $live->returnToTeacher($note);
                $this->courses->save($live);
                $result = EditResult::ok(EditResult::SAVED, __('Course returned to the teacher.', 'lms'), $id);
            }
            $this->store->delete(self::GROUP, (string) $id);
            Db::afterCommit(static fn () => CourseNotices::decided($id, $teacher, $note === null, $note ?? '', $submission['locale'] ?? ''));

            return $result;
        });
    }

    /** Only the queued revision from the current owner may be previewed or decided. */
    public function submission(Course $course): ?array
    {
        if (!$course->waiting() || $course->submittedAt === '') {
            return null;
        }
        $row = $this->store->get(self::GROUP, (string) $course->itemId);
        if (($row['at'] ?? null) !== $course->submittedAt || !$this->policy->owns((int) ($row['teacher'] ?? 0), $course->itemId)) {
            return null;
        }

        return $row;
    }

    private function release(Course $live, int $adminId, string $price = ''): EditResult
    {
        $id = $live->itemId;
        if ($live->published() && !self::isOn($id) && !self::offWithParents($id)) {
            return EditResult::fail(EditResult::REFUSED, __('Enable the product before approving these changes.', 'lms'), $id);
        }
        $next = $live->published() ? $this->drafts->course($live) : clone $live;
        if ($error = $this->incomplete($next)) {
            return $error;
        }
        $product = $live->published() ? $this->drafts->product($id) : null;
        if ($price !== '') {
            $amount = Money::parse($price);
            if ($amount === null || $amount < 0) {
                return EditResult::fail(EditResult::INVALID, __('Enter a valid course price.', 'lms'), $id);
            }
            if ($product === null) {
                $product = $this->courseDetails()->live($id);
                unset($product['photo']);
            }
            $product['price'] = $price;
        }
        if ($product !== null) {
            $result = $this->courseDetails()->applyProduct($id, $product, $adminId);
            if (!$result->ok) {
                return $result;
            }
        }
        if ($live->published()) {
            $files = $this->drafts->files($id);
            $gone  = array_values(array_diff($live->lessonIds(), $next->lessonIds()));
            $loose = array_merge($files['added'], $files['removed']);
            foreach ($this->lessons->many($gone) as $lesson) {
                $loose = array_merge($loose, $lesson->files);
            }
            foreach ($this->drafts->changed($next) as $lesson) {
                $this->lessons->save($lesson);
            }
            foreach ($gone as $removed) {
                $this->store->delete(Lesson::GROUP, (string) $removed);
            }
            $this->drafts->saveFiles($id, array(), array());
            $this->drafts->clear($next);
            Files::detachLater($id, Files::unticked(array_values(array_unique($loose)), $this->lessons->many($next->lessonIds())));
        }
        $next->state = Course::LIVE;
        $next->submittedAt = $next->note = '';
        $next->editedAt = '';
        $this->courses->save($next);
        if (!$live->published()) {
            $on = (new ListingService())->enable($id);
            if (!$on && !self::offWithParents($id)) {
                throw new ConflictException(__('The shop could not enable this course.', 'lms'));
            }
            $this->courseDetails()->publishCover($id, $adminId);
        }
        if (!empty(ListingStore::find($id, ['b_spam'])['b_spam'])) {
            return EditResult::ok(EditResult::SAVED, __('The course is approved. It stays hidden while it is marked as spam.', 'lms'), $id);
        }
        if (self::offWithParents($id)) {
            return EditResult::ok(EditResult::SAVED, __('The course is approved. It shows once its category and its teacher\'s account are on.', 'lms'), $id);
        }

        return EditResult::ok(EditResult::SAVED, __('The course is live.', 'lms'), $id);
    }

    private function edited(Course $course, int $teacher): void
    {
        $course->editedAt = gmdate('Y-m-d H:i:s');
        Db::afterCommit(static fn () => CourseNotices::edited($course->itemId, $teacher));
    }

    public function unpublish(int $id, int $adminId): EditResult
    {
        if (!self::admin($adminId)) {
            return self::missing();
        }

        return $this->locked($id, static function (Course $course) use ($id): EditResult {
            if ($course->state !== Course::LIVE) {
                return self::missing();
            }
            // disable() answers false for a product that is already off, but on 7.3 it still keeps it off when its category returns.
            if (self::offWithParents($id)) {
                (new ListingService())->disable($id);
            } elseif (!self::isOn($id) || !(new ListingService())->disable($id)) {
                return self::missing();
            }

            return EditResult::ok(EditResult::SAVED, __('Course unpublished.', 'lms'), $id);
        });
    }

    public function finished(int $itemId, int $lessonId): int
    {
        return DbEnrolmentStore::finishedCounts($itemId, [$lessonId])[$lessonId];
    }

    public function remove(int $id): void
    {
        $course = $this->courses->find($id);
        if ($course === null) {
            return;
        }
        if ($course->hasDraft()) {
            $this->drafts->clear($this->drafts->course($course));
        } elseif (!$course->published()) {
            $this->drafts->clearProduct($id);
        }
        if ($course->waiting() && $this->store->delete(self::GROUP, (string) $id)) {
            Db::afterCommit(static fn () => CourseNotices::changed());
        }
        $this->courses->remove($id);
    }

    private static function isOn(int $id): bool
    {
        return !empty(ListingStore::find($id, ['b_enabled'])['b_enabled']);
    }

    /** Whether only the product's category or its owner keeps it off. Shopclass before 7.3 cannot tell, so the answer is no. */
    private static function offWithParents(int $id): bool
    {
        if (!class_exists(ListingOffReasons::class)) {
            return false;
        }
        $row = ListingStore::find($id, ['pk_i_id', 'fk_i_user_id', 'fk_i_category_id', 'b_enabled', 'b_active', 'b_spam', 'dt_first_pub_date']);

        return $row !== null && ListingOffReasons::onlyParents(ListingOffReasons::of($row));
    }

    private static function admin(int $id): bool
    {
        $row = $id > 0 ? \Admin::getInstance()->findByPrimaryKey($id) : null;

        return $row && empty($row['b_moderator']);
    }

    private function locked(int $id, \Closure $action): EditResult
    {
        return $this->courses->change($id, function (?Course $course) use ($action): EditResult {
            if ($course === null) {
                return self::missing();
            }

            return $this->store instanceof KvStore ? Db::transaction(static fn () => $action($course)) : $action($course);
        }, static fn () => EditResult::fail(EditResult::BUSY, CourseEditor::busy(), $id));
    }

    private static function missing(): EditResult
    {
        return EditResult::fail(EditResult::NOT_FOUND, __('That course does not exist.', 'lms'));
    }
}
