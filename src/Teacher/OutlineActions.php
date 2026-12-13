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

namespace mindstellar\lms\Teacher;

use mindstellar\lms\CourseEditor;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Front\Pages as FrontPages;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;

/**
 * The post of the outline page. It reads the form and hands it to the shared editors, which check the role, the owner
 * and the draft state; any course that is not the teacher's answers 404.
 */
final class OutlineActions
{
    /** Replaces core's CSRF check in tests: fn(): void. */
    public static ?\Closure $csrf = null;

    /** Replaces the editors in tests. */
    public static ?CourseEditor $courseEditor = null;
    public static ?LessonEditor $lessonEditor = null;

    public static function register(): void
    {
        osc_add_hook(Routes::OUTLINE_SAVE, array(self::class, 'handle'));
    }

    /** The teach/outline/save route. */
    public static function handle(): void
    {
        FrontPages::noStore();
        $userId  = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $do      = \Params::getParamString('do');
        $section = preg_match('/^add-(?:lesson|quiz)-(\d+)$/', $do, $m) === 1 ? (int) $m[1] : 0;
        $out     = self::submit(
            strtoupper((string) \Params::getServerParam('REQUEST_METHOD')),
            $userId,
            \Params::getParamInt('course'),
            $do,
            array('outline' => \Params::getParamString('outline', false, false, false)),
            \Params::getParamString('new_title_' . $section, false, false, false)
        );
        if ($out['kind'] === 'not_found') {
            FrontPages::notFound();
        }
        if (($out['flash'] ?? '') !== '') {
            $out['ok'] ? osc_add_flash_ok_message($out['flash']) : osc_add_flash_error_message($out['flash']);
        }
        osc_redirect_to($out['to']);
    }

    /**
     * What a post of the outline page leads to. $do is "save-outline", "add-section", "add-lesson-<section>",
     * "add-quiz-<section>" or "remove-<lesson>"; $title names the new lesson or quiz.
     *
     * @param array{outline:string} $form
     *
     * @return array{kind:string,to?:string,flash?:string,ok?:bool} kind is "redirect" or "not_found"
     */
    public static function submit(string $method, int $userId, int $courseId, string $do, array $form, string $title = ''): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSES));
        }
        self::$csrf !== null ? (self::$csrf)() : osc_csrf_check();
        $back = Routes::url(Routes::OUTLINE, array('id' => $courseId));
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url($back));
        }
        $by     = Editor::teacher($userId);
        $editor = self::$courseEditor ?? CourseEditor::real();
        if (preg_match('/^(add-lesson|add-quiz)-(\d+)$/', $do, $m) === 1) {
            $result = $editor->addEntry($by, $courseId, (int) $m[2], $m[1] === 'add-quiz' ? Lesson::QUIZ : Lesson::LESSON, $form, $title);
        } elseif (preg_match('/^remove-(\d+)$/', $do, $m) === 1) {
            $result = (self::$lessonEditor ?? LessonEditor::real())->delete($by, (int) $m[1], $courseId);
        } elseif ($do === 'add-section') {
            $result = $editor->addSection($by, $courseId, $form);
        } elseif ($do === 'save-outline') {
            $result = $editor->saveOutline($by, $courseId, $form);
        } else {
            return array('kind' => 'not_found');
        }
        if ($result->code === EditResult::NOT_FOUND || $result->code === EditResult::REFUSED) {
            return array('kind' => 'not_found');
        }

        return array('kind' => 'redirect', 'to' => $back, 'flash' => self::say($result, $do), 'ok' => $result->ok);
    }

    /** The teacher has no editor for a new lesson yet, so the line does not send them to write it. */
    private static function say(EditResult $result, string $do): string
    {
        if (!$result->ok) {
            return $result->message;
        }

        return match (true) {
            str_starts_with($do, 'add-lesson-') => __('The lesson is added.', 'lms'),
            str_starts_with($do, 'add-quiz-')   => __('The quiz is added.', 'lms'),
            default                              => $result->message,
        };
    }
}
