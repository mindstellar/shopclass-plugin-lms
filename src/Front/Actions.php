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

namespace mindstellar\lms\Front;

use mindstellar\lms\Access;
use mindstellar\lms\Decision;
use mindstellar\lms\EnrolException;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;

/**
 * The posts of the student pages: enrol in a free course, mark a lesson done or not done, and
 * hand in a quiz.
 */
final class Actions
{
    /** Replaces core's CSRF check in tests: fn(): void. */
    public static ?\Closure $csrf = null;

    public static function register(): void
    {
        osc_add_hook(Routes::ENROL, array(self::class, 'enrol'));
        osc_add_hook(Routes::COMPLETE, array(self::class, 'complete'));
        osc_add_hook(Routes::QUIZ, array(self::class, 'quiz'));
    }

    /** The learn/quiz route: marks the posted answers and goes back to the quiz page, which shows the result. */
    public static function quiz(): void
    {
        Pages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $out    = self::submitQuiz(
            strtoupper((string) \Params::getServerParam('REQUEST_METHOD')),
            $userId,
            \Params::getParamInt('lesson'),
            \Params::getParamArray('a'),
            \Params::getParamString('rev'),
            time(),
            \Params::getParamInt('used', -1)
        );
        if ($out['kind'] === 'not_found') {
            Pages::notFound();
        }
        if (($out['flash'] ?? '') !== '') {
            osc_add_flash_info_message($out['flash']);
        }
        osc_redirect_to($out['to']);
    }

    /**
     * Only an active student on an open quiz gets a try; every refusal answers like a missing
     * lesson, and the way back is built from the stored lesson.
     *
     * @param array<mixed> $answers the posted a[questionId][] lists, untrusted
     * @param int|null     $used    the tries the form was drawn with; a form sent twice is marked once
     *
     * @return array{kind:string,to?:string,flash?:string} kind is "redirect" or "not_found"
     */
    public static function submitQuiz(string $method, int $userId, int $lessonId, array $answers, string $rev, int $now, ?int $used = null): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => (string) osc_base_url());
        }
        self::$csrf !== null ? (self::$csrf)() : osc_csrf_check();
        if ($userId < 1) {
            $page = $lessonId > 0 ? Routes::url(Routes::LESSON, array('id' => $lessonId)) : (string) osc_base_url();

            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url($page));
        }
        $decision = Access::lesson($userId, $lessonId, false, $now);
        if ($decision->state !== Decision::OPEN || $decision->lesson === null || $decision->course === null || $decision->lesson->type !== Lesson::QUIZ) {
            return array('kind' => 'not_found');
        }
        $quizId = $decision->lesson->id;
        $out    = Plugin::enrolments()->attempt($userId, $decision->course->itemId, $quizId, $answers, $rev, $used);
        if ($out['kind'] === 'changed') {
            return array(
                'kind'  => 'redirect',
                'to'    => Routes::url(Routes::LESSON, array('id' => $quizId, 'take' => 1)),
                'flash' => __('This quiz was changed while you were answering. Please answer it again.', 'lms'),
            );
        }
        if (!in_array($out['kind'], array('marked', 'closed', 'repeat'), true)) {
            return array('kind' => 'not_found');
        }
        $finished = !empty($out['result']['completed']);

        return array('kind' => 'redirect', 'to' => Routes::url(Routes::LESSON, array('id' => $quizId) + ($finished ? array('finished' => 1) : array())));
    }

    /**
     * The learn/complete route. A script that asks for JSON gets the new counts; any other
     * request goes back to the lesson page.
     */
    public static function complete(): void
    {
        Pages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $out    = self::mark(
            strtoupper((string) \Params::getServerParam('REQUEST_METHOD')),
            $userId,
            \Params::getParamInt('lesson'),
            \Params::getParamString('done') === '1',
            time()
        );
        if ($out['kind'] === 'not_found') {
            Pages::notFound();
        }
        if ($out['kind'] === 'done' && str_contains(strtolower((string) \Params::getServerParam('HTTP_ACCEPT')), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($out['data']);
            exit;
        }
        osc_redirect_to($out['to']);
    }

    /**
     * Does the work of a Mark done request. Only an active student on an open lesson changes
     * anything; every refusal answers like a missing lesson.
     *
     * @return array{kind:string,to?:string,data?:array<string,mixed>} kind is "redirect", "not_found" or "done"
     */
    public static function mark(string $method, int $userId, int $lessonId, bool $done, int $now): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => (string) osc_base_url());
        }
        self::$csrf !== null ? (self::$csrf)() : osc_csrf_check();
        $page = $lessonId > 0 ? Routes::url(Routes::LESSON, array('id' => $lessonId)) : (string) osc_base_url();
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url($page));
        }
        $decision = Access::lesson($userId, $lessonId, false, $now);
        if ($decision->state !== Decision::OPEN || $decision->lesson === null || $decision->course === null) {
            return array('kind' => 'not_found');
        }
        $seat = Plugin::enrolments()->mark($userId, $decision->course->itemId, $decision->lesson->id, $done);
        if ($seat === null) {
            return array('kind' => 'not_found');
        }

        $data = PageData::marked($decision->course, $seat, $decision->lesson->id, $now);

        return array(
            'kind' => 'done',
            'to'   => Routes::url(Routes::LESSON, array('id' => $decision->lesson->id) + ($done && $data['finished'] ? array('finished' => 1) : array())),
            'data' => $data,
        );
    }

    /** The learn/enrol route: enrols the signed-in user and goes on to the first lesson or back to the product. */
    public static function enrol(): void
    {
        Pages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        osc_redirect_to(self::handle(strtoupper((string) \Params::getServerParam('REQUEST_METHOD')), $userId, \Params::getParamInt('course')));
    }

    /**
     * Does the work of a request and says where to send the visitor. Nothing but a POST with a
     * valid token changes anything.
     */
    public static function handle(string $method, int $userId, int $courseId): string
    {
        if ($method !== 'POST') {
            return (string) osc_base_url();
        }
        self::$csrf !== null ? (self::$csrf)() : osc_csrf_check();
        $product = $courseId > 0 ? Products::find($courseId) : null;
        $back    = $product['url'] ?? '';
        $back    = $back !== '' ? $back : (string) osc_base_url();
        if ($userId < 1) {
            return (string) osc_user_login_url($back);
        }
        try {
            Plugin::enrolments()->enrolFree($userId, $courseId);
        } catch (EnrolException $e) {
            osc_add_flash_error_message($e->text());

            return $back;
        }
        osc_add_flash_ok_message(__('You are enrolled.', 'lms'));

        return PageData::startUrl($courseId, $userId, time());
    }
}
