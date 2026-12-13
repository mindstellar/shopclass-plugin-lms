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

use mindstellar\lms\Admin\CourseList;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * Changes a course and its outline for the admin builder and the teacher's; a teacher reaches only their own draft.
 * Rows are read and written only through the stores given here.
 */
final class CourseEditor
{
    public function __construct(
        private Courses $courses,
        private Lessons $lessons,
        private Store $store,
        private TeacherPolicy $policy
    ) {
    }

    /** The editor over the site's own stores. */
    public static function real(): self
    {
        return new self(Plugin::courses(), Plugin::lessons(), Plugin::store(), TeacherPolicy::real());
    }

    /** What an editor is told when another save holds the course. */
    public static function busy(): string
    {
        return __('Another save of this course is running. Try again in a moment.', 'lms');
    }

    /** An existing product of the shop becomes a course. Admin only. */
    public function addCourse(Editor $by, int $itemId): EditResult
    {
        if (!$by->isAdmin()) {
            return self::refused();
        }
        if (CourseList::product($itemId) === null) {
            return EditResult::fail(EditResult::NOT_FOUND, __('That product does not exist, or it is not a product of this shop.', 'lms'));
        }
        $known = $this->courses->find($itemId) !== null;
        $this->courses->create($itemId);

        return EditResult::ok(EditResult::ADDED, $known ? __('That product is a course already.', 'lms') : __('The course is added. Build its outline.', 'lms'), $itemId);
    }

    /** Remove a course and its lessons; the product stays and its students keep access with progress cleared. Admin only. */
    public function removeCourse(Editor $by, int $itemId): EditResult
    {
        if (!$by->isAdmin()) {
            return self::refused();
        }
        if ($this->courses->find($itemId) === null) {
            return self::notFound();
        }
        $this->courses->remove($itemId);
        Plugin::enrolments()->resetCourse($itemId);

        return EditResult::ok(EditResult::REMOVED, __('The course and its lessons are removed. The product stays, and its students keep access with their progress and certificates cleared.', 'lms'), $itemId);
    }

    /**
     * Run one builder action. $do is "save-outline", "add-section", "add-lesson" or "add-quiz"; $section is where a new
     * lesson or quiz goes and $title names it. Null for any other action.
     *
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     */
    public function dispatch(Editor $by, int $itemId, string $do, int $section, array $form, string $title = ''): ?EditResult
    {
        return match ($do) {
            'save-outline' => $this->saveOutline($by, $itemId, $form),
            'add-section'  => $this->addSection($by, $itemId, $form),
            'add-lesson'   => $this->addEntry($by, $itemId, $section, Lesson::LESSON, $form, $title),
            'add-quiz'     => $this->addEntry($by, $itemId, $section, Lesson::QUIZ, $form, $title),
            default        => null,
        };
    }

    /**
     * Save the posted outline and, when posted, the certificate switch, the teacher's name (admin only) and the points.
     *
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     */
    public function saveOutline(Editor $by, int $itemId, array $form): EditResult
    {
        return $this->change($by, $itemId, $form, function (Course $course): EditResult {
            $this->courses->save($course);

            return EditResult::ok(EditResult::SAVED, __('The outline is saved.', 'lms'), $course->itemId);
        });
    }

    /**
     * Add a section at the end, after saving the posted form with it.
     *
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     */
    public function addSection(Editor $by, int $itemId, array $form): EditResult
    {
        return $this->change($by, $itemId, $form, function (Course $course): EditResult {
            if (count($course->sections) >= Course::MAX_SECTIONS) {
                return EditResult::fail(EditResult::FULL, __('The course has the most sections it can hold.', 'lms'), $course->itemId);
            }
            $course->sections[] = array('id' => $this->store->nextId(), 'title' => sprintf(__('Section %d', 'lms'), count($course->sections) + 1), 'items' => array());
            $this->courses->save($course);

            return EditResult::ok(EditResult::ADDED, __('The section is added.', 'lms'), $course->itemId);
        });
    }

    /**
     * Make a lesson or quiz at the end of a section, after saving the posted form with it. An empty title gives "New lesson" or "New quiz".
     *
     * @param string                                                                    $type  Lesson::LESSON or Lesson::QUIZ
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     */
    public function addEntry(Editor $by, int $itemId, int $sectionId, string $type, array $form, string $title = ''): EditResult
    {
        if (!in_array($type, array(Lesson::LESSON, Lesson::QUIZ), true)) {
            return EditResult::fail(EditResult::INVALID, __('A course holds lessons and quizzes only.', 'lms'), $itemId);
        }

        return $this->change($by, $itemId, $form, function (Course $course) use ($sectionId, $type, $title): EditResult {
            $found = null;
            foreach ($course->sections as $i => $section) {
                if ($section['id'] === $sectionId) {
                    $found = $i;
                }
            }
            if ($found === null) {
                return EditResult::fail(EditResult::INVALID, __('That section does not exist. Nothing was added.', 'lms'), $course->itemId);
            }
            if (count($course->lessonIds()) >= Course::MAX_ITEMS) {
                return EditResult::fail(EditResult::FULL, sprintf(__('A course has at most %d lessons and quizzes.', 'lms'), Course::MAX_ITEMS), $course->itemId);
            }
            $title = Text::line($title, Course::MAX_TITLE);
            if ($title === '') {
                $title = $type === Lesson::QUIZ ? __('New quiz', 'lms') : __('New lesson', 'lms');
            }
            $entry = $this->lessons->create($course->itemId, $type, $title);
            $course->sections[$found]['items'][] = $entry->id;
            $this->courses->save($course);

            return EditResult::ok(EditResult::ADDED, $type === Lesson::QUIZ ? __('The quiz is added. Write its questions.', 'lms') : __('The lesson is added. Write it.', 'lms'), $course->itemId, $entry->id);
        });
    }

    /**
     * Run $fn on the stored course with its lock held and the posted form applied, once the editor may change it.
     *
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     * @param \Closure(Course):EditResult                                               $fn
     */
    private function change(Editor $by, int $itemId, array $form, \Closure $fn): EditResult
    {
        return $this->courses->change(
            $itemId,
            function (?Course $course) use ($by, $form, $fn): EditResult {
                if (!$this->may($by, $course)) {
                    return self::notFound();
                }
                try {
                    $course = $this->withForm($by, $course, $form);
                } catch (\InvalidArgumentException) {
                    return EditResult::fail(EditResult::BAD_OUTLINE, sprintf(__('The outline could not be read, or it is too long (at most %1$d sections and %2$d lessons and quizzes). Nothing was saved.', 'lms'), Course::MAX_SECTIONS, Course::MAX_ITEMS), $course->itemId);
                }

                return $fn($course);
            },
            static fn (): EditResult => EditResult::fail(EditResult::BUSY, self::busy(), $itemId)
        );
    }

    /** @phpstan-assert-if-true Course $course */
    private function may(Editor $by, ?Course $course): bool
    {
        return $course !== null && ($by->isAdmin() || $this->policy->mayEdit($by->userId(), $course));
    }

    /**
     * The course with the posted outline, certificate switch, teacher and points applied, not yet saved.
     * Nothing is applied without an outline; a teacher's name is an admin's field.
     *
     * @param array{outline?:string,certificate?:bool,teacher?:?string,learn?:?string} $form
     *
     * @throws \InvalidArgumentException when the outline is not readable or too long
     */
    private function withForm(Editor $by, Course $course, array $form): Course
    {
        $outline = $form['outline'] ?? '';
        if (!is_string($outline) || $outline === '') {
            return $course;
        }
        $posted = json_decode($outline, true);
        if (!is_array($posted) || !array_is_list($posted)) {
            throw new \InvalidArgumentException('The outline is not a list.');
        }
        $next = Outline::apply($course, $posted, $this->store);
        if (array_key_exists('certificate', $form)) {
            $next->certificate = (bool) $form['certificate'];
        }
        $teacher = $form['teacher'] ?? null;
        if ($by->isAdmin() && is_string($teacher)) {
            $next->teacher = Text::line($teacher, Course::MAX_TEACHER);
        }
        $learn = $form['learn'] ?? null;
        if (is_string($learn)) {
            $next->learn = Course::learnFromText($learn);
        }

        return $next;
    }

    private static function notFound(): EditResult
    {
        return EditResult::fail(EditResult::NOT_FOUND, __('That course does not exist.', 'lms'));
    }

    private static function refused(): EditResult
    {
        return EditResult::fail(EditResult::REFUSED, __('Only an administrator can add or remove a course.', 'lms'));
    }
}
