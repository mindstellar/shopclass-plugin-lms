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
use mindstellar\lms\LessonEditor;

/**
 * The post of the outline page. It reads the form and hands it to the shared editors, which check the role, the owner
 * and the draft state; any course that is not the teacher's answers 404.
 */
final class OutlineActions
{
    /** @param \Closure():void $csrf core's token check */
    public function __construct(
        private CourseEditor $courseEditor,
        private LessonEditor $lessonEditor,
        private \Closure $csrf
    ) {
    }

    public static function real(): self
    {
        return new self(CourseEditor::real(), LessonEditor::real(), static fn () => osc_csrf_check());
    }

    public static function register(): void
    {
        osc_add_hook(Routes::OUTLINE_SAVE, array(self::class, 'handle'));
    }

    /** The learn/teach/outline/save route. */
    public static function handle(): void
    {
        self::real()->respond();
    }

    /**
     * Reads the post and goes back to the outline. Each section's add buttons post "add-lesson-<section>" or
     * "add-quiz-<section>", since the page is one form.
     */
    public function respond(): void
    {
        FrontPages::noStore();
        $userId  = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $do      = \Params::getParamString('do');
        $section = 0;
        if (preg_match('/^(add-lesson|add-quiz)-(\d+)$/', $do, $m) === 1) {
            $do      = $m[1];
            $section = (int) $m[2];
        }
        $out = $this->submit(
            strtoupper((string) \Params::getServerParam('REQUEST_METHOD')),
            $userId,
            \Params::getParamInt('course'),
            $do,
            $section,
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
     * What a post of the outline page leads to. $do is "save-outline", "add-section", "add-lesson", "add-quiz" or
     * "remove-<lesson>"; $section and $title place and name a new lesson or quiz.
     *
     * @param array{outline:string} $form
     *
     * @return array{kind:string,to?:string,flash?:string,ok?:bool} kind is "redirect" or "not_found"
     */
    public function submit(string $method, int $userId, int $courseId, string $do, int $section, array $form, string $title = ''): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSES));
        }
        ($this->csrf)();
        $back = Routes::url(Routes::OUTLINE, array('id' => $courseId));
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url($back));
        }
        $by     = Editor::teacher($userId);
        $result = preg_match('/^remove-(\d+)$/', $do, $m) === 1
            ? $this->lessonEditor->delete($by, (int) $m[1], $courseId)
            : $this->courseEditor->dispatch($by, $courseId, $do, $section, $form, $title);
        if ($result === null || $result->code === EditResult::NOT_FOUND || $result->code === EditResult::REFUSED) {
            return array('kind' => 'not_found');
        }

        return array('kind' => 'redirect', 'to' => $back, 'flash' => self::say($result, $do), 'ok' => $result->ok);
    }

    /** The editors' line for a new lesson or quiz asks to write it next, which only the admin screens open. */
    private static function say(EditResult $result, string $do): string
    {
        if (!$result->ok) {
            return $result->message;
        }

        return match ($do) {
            'add-lesson' => __('The lesson is added. The site owner adds its text and video.', 'lms'),
            'add-quiz'   => __('The quiz is added. The site owner adds its questions.', 'lms'),
            default      => $result->message,
        };
    }
}
