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
use mindstellar\lms\EnrolException;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use Params;

/**
 * The posts of the Students screen: enrol by e-mail, revoke, restore and another try at a quiz.
 */
final class StudentActions
{
    /** Read the post, run the action and say what happened: another try goes back to the student's progress, the rest to the list as it was. An unknown action draws the screen. */
    public static function handle(string $do): void
    {
        $result = self::run($do, array(
            'course'  => Params::getParamInt('course'),
            'student' => Params::getParamInt('student'),
            'email'   => trim(Params::getParamString('email', false, true, false)),
            'lesson'  => Params::getParamInt('lesson'),
        ));
        if ($result === null) {
            return;
        }
        if ($result['ok']) {
            osc_add_flash_ok_message($result['message'], 'admin');
        } else {
            osc_add_flash_error_message($result['message'], 'admin');
        }
        $panel = $do === 'retry-quiz' && $result['course'] > 0;
        osc_redirect_to(Students::url(
            $result['course'],
            Params::getParamString('show'),
            Params::getParamString('q', false, true, false),
            Params::getParamInt('iPage', 1),
            $panel ? array('student' => Params::getParamInt('student')) : array()
        ) . ($panel ? '#lms-student-progress' : ''));
    }

    /**
     * @param array{course:int,student:int,email:string,lesson?:int} $in student is an enrolment id, lesson the quiz of retry-quiz
     *
     * @return array{ok:bool,message:string,course:int}|null null for an action that is not ours
     */
    public static function run(string $do, array $in): ?array
    {
        if (!in_array($do, array('enrol-student', 'revoke-student', 'restore-student', 'retry-quiz'), true)) {
            return null;
        }
        $course = Plugin::courses()->find($in['course']);
        if ($course === null) {
            return array('ok' => false, 'message' => __('That course does not exist.', 'lms'), 'course' => 0);
        }
        $id = $course->itemId;
        if ($do === 'enrol-student') {
            return self::enrol($id, $in['email']);
        }
        // The enrolment must be one of the course in the form, so an id from elsewhere changes nothing.
        if (Students::one($id, $in['student']) === null) {
            return self::say(false, __('That student is not in this course. Nothing was changed.', 'lms'), $id);
        }
        if ($do === 'retry-quiz') {
            return self::retry($course, $in['student'], (int) ($in['lesson'] ?? 0));
        }
        if ($do === 'revoke-student') {
            Plugin::enrolments()->revoke($in['student']);

            return self::say(true, __('Their access has ended. Their progress is kept.', 'lms'), $id);
        }
        Plugin::enrolments()->restore($in['student']);

        return self::say(true, __('Their access is back.', 'lms'), $id);
    }

    /**
     * Another try at a quiz of this course's outline, for a student who has not passed it.
     *
     * @return array{ok:bool,message:string,course:int}
     */
    private static function retry(Course $course, int $enrolmentId, int $lessonId): array
    {
        $id   = $course->itemId;
        $quiz = $lessonId > 0 && in_array($lessonId, $course->lessonIds(), true) ? Plugin::lessons()->find($lessonId) : null;
        if ($quiz === null || $quiz->type !== Lesson::QUIZ || $quiz->course !== $id) {
            return self::say(false, __('That quiz is not in this course. Nothing was changed.', 'lms'), $id);
        }
        if (!Plugin::enrolments()->retry($enrolmentId, $lessonId)) {
            return self::say(false, __('Nothing was changed. They passed this quiz or have not used a try.', 'lms'), $id);
        }

        return self::say(true, __('They can take the quiz again. Their best score is kept.', 'lms'), $id);
    }

    /** @return array{ok:bool,message:string,course:int} */
    private static function enrol(int $itemId, string $email): array
    {
        if ($email === '') {
            return self::say(false, __('Type the e-mail of their account.', 'lms'), $itemId);
        }
        $userId = Students::userIdByEmail($email);
        if ($userId === null) {
            return self::say(false, __('No account has that e-mail. The person needs an account on this site first.', 'lms'), $itemId);
        }
        $before = Plugin::enrolments()->seatOf($userId, $itemId);
        if ($before !== null && $before->isActive()) {
            return self::say(true, __('That person is already enrolled.', 'lms'), $itemId);
        }
        try {
            Plugin::enrolments()->enrolByAdmin($userId, $itemId);
        } catch (EnrolException) {
            return self::say(false, __('The product of this course is gone, so no one can be enrolled.', 'lms'), $itemId);
        }

        return self::say(true, $before === null ? __('The student is enrolled.', 'lms') : __('Their access is back.', 'lms'), $itemId);
    }

    /** @return array{ok:bool,message:string,course:int} */
    private static function say(bool $ok, string $message, int $course): array
    {
        return array('ok' => $ok, 'message' => $message, 'course' => $course);
    }
}
