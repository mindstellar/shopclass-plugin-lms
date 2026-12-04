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

namespace mindstellar\lms\Admin;

use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Outline;
use mindstellar\lms\Plugin;
use Params;

/**
 * The posts of the Courses list and the course builder. Each action returns where to go next and what to say.
 */
final class CourseActions
{
    /** The actions that carry the builder form, so the outline is saved with them. */
    private const BUILDER = array('save-outline', 'add-section', 'add-lesson', 'add-quiz');

    /** Read the post, run the action, say what happened and go on. An unknown action draws the screen. */
    public static function handle(string $do): void
    {
        $result = self::run($do, array(
            'course'      => Params::getParamInt('course'),
            'section'     => Params::getParamInt('section'),
            'outline'     => Params::getParamString('outline', false, false, false),
            'free'        => Params::getParamBool('free'),
            'certificate' => Params::getParamBool('certificate'),
            // A form without the input leaves the stored value alone.
            'teacher'     => Params::existParam('teacher') ? Params::getParamString('teacher', false, false, false) : null,
            'learn'       => Params::existParam('learn') ? Params::getParamString('learn', false, false, false) : null,
        ));
        if ($result === null) {
            return;
        }
        if ($result['ok']) {
            osc_add_flash_ok_message($result['message'], 'admin');
        } else {
            osc_add_flash_error_message($result['message'], 'admin');
        }
        osc_redirect_to(osc_route_admin_url($result['route'], $result['args']));
    }

    /**
     * @param array{course:int,section:int,outline:string,free:bool,certificate:bool,teacher?:?string,learn?:?string} $in
     *
     * @return array{ok:bool,message:string,route:string,args:array<string,int>}|null null for an action that is not ours
     */
    public static function run(string $do, array $in): ?array
    {
        if ($do === 'add-course') {
            return self::addCourse($in['course']);
        }
        if ($do === 'remove-course') {
            return self::removeCourse($in['course']);
        }

        return in_array($do, self::BUILDER, true) ? self::build($do, $in) : null;
    }

    private static function addCourse(int $itemId): array
    {
        if (CourseList::product($itemId) === null) {
            return self::say(false, __('That product does not exist, or it is not a product of this shop.', 'lms'), Screens::COURSES);
        }
        $courses = Plugin::courses();
        $known   = $courses->find($itemId) !== null;
        $courses->create($itemId);

        return self::say(true, $known ? __('That product is a course already.', 'lms') : __('The course is added. Build its outline.', 'lms'), Screens::COURSE, $itemId);
    }

    private static function removeCourse(int $itemId): array
    {
        if (Plugin::courses()->find($itemId) === null) {
            return self::say(false, __('That course does not exist.', 'lms'), Screens::COURSES);
        }
        Plugin::courses()->remove($itemId);
        Plugin::enrolments()->resetCourse($itemId);

        return self::say(true, __('The course and its lessons are removed. The product stays, and its students keep access with their progress and certificates cleared.', 'lms'), Screens::COURSES);
    }

    /**
     * A builder action on the course as stored now, with its lock held.
     *
     * @param array{course:int,section:int,outline:string,free:bool,certificate:bool,teacher?:?string,learn?:?string} $in
     */
    private static function build(string $do, array $in): array
    {
        return Plugin::courses()->change(
            $in['course'],
            static fn (?Course $course): array => self::buildLocked($do, $in, $course),
            static fn (): array => self::say(false, self::busy(), Screens::COURSE, $in['course'])
        );
    }

    /**
     * @param array{course:int,section:int,outline:string,free:bool,certificate:bool,teacher?:?string,learn?:?string} $in
     */
    private static function buildLocked(string $do, array $in, ?Course $course): array
    {
        $courses = Plugin::courses();
        if ($course === null) {
            return self::say(false, __('That course does not exist.', 'lms'), Screens::COURSES);
        }
        $id = $course->itemId;
        if ($in['outline'] !== '') {
            try {
                $course = self::withForm($course, $in);
            } catch (\InvalidArgumentException) {
                return self::say(false, sprintf(__('The outline could not be read, or it is too long (at most %1$d sections and %2$d lessons and quizzes). Nothing was saved.', 'lms'), Course::MAX_SECTIONS, Course::MAX_ITEMS), Screens::COURSE, $id);
            }
            if ($course === null) {
                return self::say(false, __('A course is free only when the product price is 0. Nothing was saved.', 'lms'), Screens::COURSE, $id);
            }
        }

        if ($do === 'add-section') {
            if (count($course->sections) >= Course::MAX_SECTIONS) {
                return self::say(false, __('The course has the most sections it can hold.', 'lms'), Screens::COURSE, $id);
            }
            $course->sections[] = array('id' => Plugin::store()->nextId(), 'title' => sprintf(__('Section %d', 'lms'), count($course->sections) + 1), 'items' => array());
            $courses->save($course);

            return self::say(true, __('The section is added.', 'lms'), Screens::COURSE, $id);
        }

        if ($do !== 'save-outline') {
            return self::addEntry($do === 'add-quiz' ? Lesson::QUIZ : Lesson::LESSON, $course, $in['section']);
        }
        $courses->save($course);

        return self::say(true, __('The outline is saved.', 'lms'), Screens::COURSE, $id);
    }

    /** Make a lesson or quiz, put it at the end of the section and open its editor. */
    private static function addEntry(string $type, Course $course, int $sectionId): array
    {
        $id    = $course->itemId;
        $found = null;
        foreach ($course->sections as $i => $section) {
            if ($section['id'] === $sectionId) {
                $found = $i;
            }
        }
        if ($found === null) {
            return self::say(false, __('That section does not exist. Nothing was added.', 'lms'), Screens::COURSE, $id);
        }
        if (count($course->lessonIds()) >= Course::MAX_ITEMS) {
            return self::say(false, sprintf(__('A course has at most %d lessons and quizzes.', 'lms'), Course::MAX_ITEMS), Screens::COURSE, $id);
        }
        $title = $type === Lesson::QUIZ ? __('New quiz', 'lms') : __('New lesson', 'lms');
        $entry = Plugin::lessons()->create($id, $type, $title);
        $course->sections[$found]['items'][] = $entry->id;
        Plugin::courses()->save($course);

        return array(
            'ok'      => true,
            'message' => $type === Lesson::QUIZ ? __('The quiz is added. Write its questions.', 'lms') : __('The lesson is added. Write it.', 'lms'),
            'route'   => $type === Lesson::QUIZ ? Screens::QUIZ : Screens::LESSON,
            'args'    => array('course' => $id, 'lesson' => $entry->id),
        );
    }

    /**
     * The course with the posted outline, switches, teacher and points applied, not yet saved.
     *
     * @param array{course:int,section:int,outline:string,free:bool,certificate:bool,teacher?:?string,learn?:?string} $in
     *
     * @return Course|null null when the free switch is refused
     * @throws \InvalidArgumentException when the outline is not readable or too long
     */
    private static function withForm(Course $course, array $in): ?Course
    {
        $posted = json_decode($in['outline'], true);
        if (!is_array($posted) || !array_is_list($posted)) {
            throw new \InvalidArgumentException('The outline is not a list.');
        }
        foreach ($posted as $i => $section) {
            if (is_array($section) && is_string($section['title'] ?? null)) {
                $posted[$i]['title'] = osc_sanitize_text($section['title']);
            }
        }
        $next              = Outline::apply($course, $posted);
        $next->certificate = $in['certificate'];
        $teacher           = $in['teacher'] ?? null;
        $learn             = $in['learn'] ?? null;
        $next->teacher     = $teacher === null ? $course->teacher : Course::plain(osc_sanitize_text($teacher), Course::MAX_TEACHER);
        $next->learn       = $learn === null ? $course->learn : Course::points(array_map('osc_sanitize_text', preg_split('/\R/u', $learn) ?: array()));
        $free = $in['free'];
        if ($free) {
            $product = CourseList::product($course->itemId);
            if ($product === null || $product['price'] !== 0) {
                // A course that was free and whose product now has a price loses the switch.
                if (!$course->free) {
                    return null;
                }
                $free = false;
            }
        }
        $next->free = $free;

        return $next;
    }

    /** What an admin is told when another save holds the course. */
    public static function busy(): string
    {
        return __('Another save of this course is running. Try again in a moment.', 'lms');
    }

    /** @return array{ok:bool,message:string,route:string,args:array<string,int>} */
    private static function say(bool $ok, string $message, string $route, int $course = 0): array
    {
        return array('ok' => $ok, 'message' => $message, 'route' => $route, 'args' => $course > 0 ? array('course' => $course) : array());
    }
}
