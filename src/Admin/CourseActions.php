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

use mindstellar\lms\CourseEditor;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Lesson;
use Params;

/**
 * The posts of the Courses list and the course builder. Each action runs in CourseEditor and returns where to go next and what to say.
 */
final class CourseActions
{
    /** Read the post, run the action, say what happened and go on. An unknown action draws the screen. */
    public static function handle(string $do): void
    {
        $result = self::run($do, array(
            'course'      => Params::getParamInt('course'),
            'section'     => Params::getParamInt('section'),
            'outline'     => Params::getParamString('outline', false, false, false),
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
     * @param array{course:int,section:int,outline:string,certificate:bool,teacher?:?string,learn?:?string} $in
     *
     * @return array{ok:bool,message:string,route:string,args:array<string,int>}|null null for an action that is not ours
     */
    public static function run(string $do, array $in): ?array
    {
        $by     = Editor::admin();
        $editor = CourseEditor::real();
        $form   = array('outline' => $in['outline'], 'certificate' => $in['certificate'], 'teacher' => $in['teacher'] ?? null, 'learn' => $in['learn'] ?? null);
        $result = match ($do) {
            'add-course'    => $editor->addCourse($by, $in['course']),
            'remove-course' => $editor->removeCourse($by, $in['course']),
            'save-outline'  => $editor->saveOutline($by, $in['course'], $form),
            'add-section'   => $editor->addSection($by, $in['course'], $form),
            'add-lesson'    => $editor->addEntry($by, $in['course'], $in['section'], Lesson::LESSON, $form),
            'add-quiz'      => $editor->addEntry($by, $in['course'], $in['section'], Lesson::QUIZ, $form),
            default         => null,
        };

        return $result === null ? null : self::next($do, $result);
    }

    /**
     * Where the admin goes after a builder action: the editor of a new entry, the builder, or the Courses list.
     *
     * @return array{ok:bool,message:string,route:string,args:array<string,int>}
     */
    private static function next(string $do, EditResult $result): array
    {
        if ($result->ok && $result->lessonId > 0) {
            $route = $do === 'add-quiz' ? Screens::QUIZ : Screens::LESSON;
            $args  = array('course' => $result->courseId, 'lesson' => $result->lessonId);
        } elseif (in_array($result->code, array(EditResult::NOT_FOUND, EditResult::REMOVED, EditResult::REFUSED), true) || $result->courseId < 1) {
            $route = Screens::COURSES;
            $args  = array();
        } else {
            $route = Screens::COURSE;
            $args  = array('course' => $result->courseId);
        }

        return array('ok' => $result->ok, 'message' => $result->message, 'route' => $route, 'args' => $args);
    }

    /** What an admin is told when another save holds the course. */
    public static function busy(): string
    {
        return CourseEditor::busy();
    }
}
