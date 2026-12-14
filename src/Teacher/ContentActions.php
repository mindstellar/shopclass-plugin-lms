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

use mindstellar\listing\ListingStore;
use mindstellar\lms\Admin\ContentActions as AdminContent;
use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Files;
use mindstellar\lms\Front\Pages as FrontPages;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonEditor;

final class ContentActions
{
    private const KEPT = 'lms_teach_content';

    /** @return array{kind:string,to?:string,view?:array<string,mixed>} */
    public static function resolve(string $route, int $id, int $userId, TeacherPolicy $policy): array
    {
        $review = CourseReview::real();
        $lesson = $review->lesson($id);
        $type   = $route === Routes::QUIZ ? Lesson::QUIZ : Lesson::LESSON;
        if ($lesson === null || $lesson->type !== $type) {
            return array('kind' => 'not_found');
        }
        $verdict = $policy->verdict($userId, $lesson->course);
        if ($verdict === TeacherPolicy::WAITING) {
            return array('kind' => 'redirect', 'to' => Routes::url(Routes::OUTLINE, array('id' => $lesson->course)));
        }
        if ($verdict !== TeacherPolicy::EDIT) {
            return array('kind' => 'not_found');
        }
        $course = $review->course($lesson->course);
        if ($course === null) {
            return array('kind' => 'not_found');
        }

        $session = \Session::getInstance();
        $kept    = $session->_get(self::KEPT);
        $session->_drop(self::KEPT);
        if (($kept['user'] ?? null) !== $userId || ($kept['id'] ?? null) !== $id) {
            $kept = null;
        }
        $retry = $kept['post'] ?? null;
        $value = LessonForm::values($lesson, $retry);
        if ($type === Lesson::LESSON && $retry !== null) {
            $value['body'] = osc_sanitize_html($value['body']);
        }
        $immediate = $course->published() && $review->targetFor($course) === 'live';

        $title = $course->published() && !$immediate
            ? ($review->details($course->itemId)['title'] ?? '')
            : (ListingStore::titles(array($course->itemId))[$course->itemId] ?? '');

        $upload = $type === Lesson::LESSON && Files::canUpload();
        $files  = array();
        foreach ($upload ? Files::ofCourse($course->itemId, true) : array() as $file) {
            if (in_array($file['id'], $lesson->files, true)) {
                $files[] = array('id' => $file['id'], 'name' => $file['name'], 'kind' => Files::size($file['size']));
            }
        }

        $view = array(
            'page'      => $type,
            'id'        => $id,
            'course'    => $course->itemId,
            'title'     => $title !== '' ? $title : sprintf(__('Course %d', 'lms'), $course->itemId),
            'where'     => AdminContent::whereIn($course, $lesson),
            'outline'   => Routes::url(Routes::OUTLINE, array('id' => $course->itemId)),
            'immediate' => $immediate,
            'finished'  => $immediate ? $review->finished($course->itemId, $id) : 0,
            'value'     => $value,
            'config'    => $type === Lesson::QUIZ ? LessonForm::quizConfig($lesson, $retry) : null,
            'errors'    => $kept['errors'] ?? array(),
            'head'      => (string) ($kept['head'] ?? ''),
            'upload'    => $upload,
            'files'     => $files,
            'limits'    => $upload ? Files::limitsLine() : '',
        );

        return array('kind' => 'show', 'view' => $view);
    }

    /** The stored lesson decides the course. LessonEditor checks ownership and role again at save time. */
    public static function handle(): void
    {
        FrontPages::noStore();
        if (\Params::getServerParam('REQUEST_METHOD') !== 'POST') {
            FrontPages::notFound();
        }
        osc_csrf_check();
        if (!osc_is_web_user_logged_in()) {
            osc_redirect_to(osc_user_login_url(Routes::url(Routes::COURSES)));

            return;
        }
        $userId = (int) osc_logged_user_id();
        $id     = \Params::getParamInt('id');
        $type   = \Params::getParamString('type');
        if (!in_array($type, array(Lesson::LESSON, Lesson::QUIZ), true)) {
            FrontPages::notFound();
        }

        $post    = LessonForm::posted($type, false);
        $uploads = $type === Lesson::LESSON ? \Params::getFiles('lesson_files') : array();
        $sent    = 0;
        foreach (is_array($uploads['error'] ?? null) ? $uploads['error'] : array() as $error) {
            $sent += (int) $error === UPLOAD_ERR_NO_FILE ? 0 : 1;
        }
        $by     = Editor::teacher($userId, \Params::getParamInt('private_copy') === 1);
        $result = LessonEditor::real()->save($by, $id, $type, $post, $sent > 0 ? $uploads : array(), max(0, \Params::getParamInt('remove_file')));
        if ($result->code === EditResult::NOT_FOUND) {
            FrontPages::notFound();
        }
        if ($result->ok) {
            osc_add_flash_ok_message($result->message);
        }
        if (!$result->ok || $result->errors !== array()) {
            $errors = $result->errors ?: array($result->message);
            if (!$result->ok && $sent > 0) {
                $errors[] = __('Choose the files again.', 'lms');
            }
            $head = $result->ok
                ? sprintf(_n('%d file was not added', '%d files were not added', count($result->errors), 'lms'), count($result->errors))
                : ($type === Lesson::QUIZ ? __('The quiz was not saved', 'lms') : __('The lesson was not saved', 'lms'));
            \Session::getInstance()->_set(self::KEPT, array(
                'user'   => $userId,
                'id'     => $id,
                'post'   => $result->ok ? null : $post,
                'errors' => $errors,
                'head'   => $head,
            ));
        }
        $route = $type === Lesson::QUIZ ? Routes::QUIZ : Routes::LESSON;
        osc_redirect_to(Routes::url($route, array('id' => $id)));
    }
}
