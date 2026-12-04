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
use mindstellar\lms\Files;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use Params;

/**
 * The posts of the lesson and quiz editors: save-lesson, save-quiz and delete, which the builder's rows post too.
 * The course is always the one the stored lesson belongs to, never a request value.
 */
final class ContentActions
{
    /** Replaces the redirect, so a test can see where a post ends. */
    public static ?\Closure $redirect = null;

    public static function handle(string $do): void
    {
        if (!in_array($do, array('save-lesson', 'save-quiz', 'delete'), true)) {
            return;
        }
        $found = self::find($do === 'save-quiz' ? Lesson::QUIZ : ($do === 'save-lesson' ? Lesson::LESSON : null));
        // The builder's delete names its course; a lesson of another course is not its to delete.
        $named = $do === 'delete' ? Params::getParamInt('course') : 0;
        if ($found === null || ($named > 0 && $named !== $found[1]->itemId)) {
            osc_add_flash_error_message(self::notFound(), 'admin');
            self::go(osc_route_admin_url(Screens::COURSES));

            return;
        }
        [$lesson, $course] = $found;
        if ($do === 'delete') {
            if (!Plugin::lessons()->delete($lesson)) {
                osc_add_flash_error_message(CourseActions::busy(), 'admin');
                self::go(osc_route_admin_url(Screens::COURSE, array('course' => $course->itemId)));

                return;
            }
            osc_add_flash_ok_message($lesson->type === Lesson::QUIZ ? __('The quiz is deleted.', 'lms') : __('The lesson is deleted.', 'lms'), 'admin');
            self::go(osc_route_admin_url(Screens::COURSE, array('course' => $course->itemId)));

            return;
        }
        $post = array();
        foreach ($do === 'save-quiz' ? LessonForm::QUIZ_FIELDS : LessonForm::LESSON_FIELDS as $field) {
            if ($field === 'files') {
                $post[$field] = Params::getParamArray($field);
                continue;
            }
            // Raw: LessonForm cleans each value for what it is.
            $value        = Params::getParam($field, false, false, false);
            $post[$field] = is_string($value) ? $value : '';
        }
        // Ticks change only while Digital Goods can list the course's files.
        $courseFiles = $do === 'save-lesson' && Files::available() ? array_column(Files::ofCourse($course->itemId), 'id') : null;
        $result      = LessonForm::read($post, $lesson, static fn (): int => Plugin::store()->nextId(), null, null, $courseFiles);
        if ($result['lesson'] === null) {
            // No redirect: the editor draws this request's values again.
            Screens::$retry = array('post' => $post, 'errors' => $result['errors']);

            return;
        }
        Plugin::lessons()->save($result['lesson']);
        osc_add_flash_ok_message($lesson->type === Lesson::QUIZ ? __('The quiz is saved.', 'lms') : __('The lesson is saved.', 'lms'), 'admin');
        self::go(self::editUrl($lesson));
    }

    private static function go(string $url): void
    {
        self::$redirect === null ? osc_redirect_to($url) : (self::$redirect)($url);
    }

    /**
     * The lesson the request names and its course, or null when either is gone or the type is wrong.
     *
     * @param string|null $type Lesson::LESSON or Lesson::QUIZ; null accepts both
     *
     * @return array{0:Lesson,1:Course}|null
     */
    public static function find(?string $type): ?array
    {
        $lesson = Plugin::lessons()->find(Params::getParamInt('lesson'));
        if ($lesson === null || ($type !== null && $lesson->type !== $type)) {
            return null;
        }
        $course = Plugin::courses()->find($lesson->course);

        return $course === null ? null : array($lesson, $course);
    }

    /** What every missing lesson, quiz or course answers. */
    public static function notFound(): string
    {
        return __('That lesson or quiz no longer exists.', 'lms');
    }

    public static function editUrl(Lesson $lesson): string
    {
        return osc_route_admin_url($lesson->type === Lesson::QUIZ ? Screens::QUIZ : Screens::LESSON, array('lesson' => $lesson->id));
    }

    /** The course product's title, for the editors' rail and back link. */
    public static function courseTitle(Course $course): string
    {
        $item = class_exists('Item') ? \Item::newInstance()->findByPrimaryKey($course->itemId) : null;
        foreach (is_array($item['locale'] ?? null) ? $item['locale'] : array() as $row) {
            if (is_array($row) && trim((string) ($row['s_title'] ?? '')) !== '') {
                return (string) $row['s_title'];
            }
        }

        return sprintf(__('Course %d', 'lms'), $course->itemId);
    }

    /**
     * Which section of its course holds a lesson, and its place among all the items.
     *
     * @return array{section:string,place:int,total:int}
     */
    public static function whereIn(Course $course, Lesson $lesson): array
    {
        $place = 0;
        $total = 0;
        $name  = '';
        foreach ($course->sections as $section) {
            foreach ($section['items'] as $id) {
                $total++;
                if ($id === $lesson->id) {
                    $place = $total;
                    $name  = (string) $section['title'];
                }
            }
        }

        return array('section' => $name, 'place' => $place, 'total' => $total);
    }

    /**
     * Load the editors' stylesheet and a script. The link sits in the page body, because the
     * header is already printed when a plugin screen runs.
     */
    public static function assets(string $script): void
    {
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        echo '<link rel="stylesheet" href="' . osc_esc_html(osc_asset_url_versioned($base . 'admin-content.css')) . '">';
        osc_register_script('lms-' . $script, osc_asset_url_versioned($base . $script . '.js'), 'admin-ui-osc');
        osc_enqueue_script('lms-' . $script);
    }
}
