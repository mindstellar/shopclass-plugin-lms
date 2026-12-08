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
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;
use mindstellar\lms\Video;

/**
 * Reads the lesson and quiz editors' posts. The course and type always come from the stored lesson;
 * file ticks are kept only for files of the course's product.
 */
final class LessonForm
{
    public const MAX_DRIP = 3650;

    public const MAX_SECONDS = 86400;

    /** The post fields of the lesson editor; "files" is a list of file ids. */
    public const LESSON_FIELDS = array('title', 'body', 'video', 'length', 'drip', 'preview', 'files');

    /** The post fields of the quiz editor. */
    public const QUIZ_FIELDS = array('title', 'intro', 'pass', 'attempts', 'shuffle', 'reveal', 'questions');

    /**
     * @param array<string,mixed>      $post   the editor's fields
     * @param callable():int           $nextId issues an id for a new question or answer
     * @param callable(string):string|null $html  rich-text cleaner; osc_sanitize_html by default
     * @param int[]|null                   $courseFiles ids of the product's Digital Goods files; null leaves the ticks as stored
     *
     * @return array{lesson:Lesson|null,errors:string[]} a changed copy of $lesson, or null with the reasons
     */
    public static function read(array $post, Lesson $lesson, callable $nextId, ?callable $html = null, ?array $courseFiles = null): array
    {
        $html ??= static fn (string $s): string => (string) osc_sanitize_html($s);
        $out    = clone $lesson;
        $errors = array();

        $title = Text::store(self::str($post['title'] ?? ''), Course::MAX_TITLE);
        if ($title === '') {
            $errors[] = __('Give it a title.', 'lms');
        }
        $out->title = $title;

        if ($lesson->type === Lesson::QUIZ) {
            $quiz = self::quiz($post, $lesson, $nextId, $errors);
            if ($quiz !== null) {
                $out->quiz = $quiz;
            }
        } else {
            $out->body = trim($html(self::str($post['body'] ?? '')));
            $link      = self::str($post['video'] ?? '');
            if ($link === '') {
                $out->video = null;
            } else {
                $video = Video::parse($link);
                if ($video === null) {
                    $errors[] = __('Use a link to a YouTube or Vimeo video, like https://youtu.be/… or https://vimeo.com/…', 'lms');
                } else {
                    $out->video = $video;
                }
            }
            $seconds = self::seconds(self::str($post['length'] ?? ''));
            if ($seconds === null) {
                $errors[] = __('Write the video length as minutes and seconds, like 14:05.', 'lms');
            } else {
                $out->seconds = $seconds;
            }
            $out->drip    = self::drip(self::str($post['drip'] ?? ''));
            $out->preview = self::on($post['preview'] ?? '');
            if ($courseFiles !== null) {
                $out->files = self::files($post['files'] ?? array(), $courseFiles);
            }
        }

        return $errors === array() ? array('lesson' => $out, 'errors' => array()) : array('lesson' => null, 'errors' => $errors);
    }

    /**
     * @param array<string,mixed> $post
     * @param string[]            $errors
     *
     * @return array<string,mixed>|null
     */
    private static function quiz(array $post, Lesson $lesson, callable $nextId, array &$errors): ?array
    {
        $raw       = self::str($post['questions'] ?? '');
        $questions = $raw === '' ? array() : json_decode($raw, true);
        if (!is_array($questions) || strlen($raw) > 400000) {
            $errors[] = __('The questions could not be read. Reload the page and try again.', 'lms');

            return null;
        }
        $result = Quiz::clean(array(
            'intro'     => $post['intro'] ?? '',
            'pass'      => $post['pass'] ?? '',
            'attempts'  => $post['attempts'] ?? '',
            'shuffle'   => $post['shuffle'] ?? '',
            'reveal'    => $post['reveal'] ?? '',
            'questions' => $questions,
        ), $lesson->quiz, $nextId);
        array_push($errors, ...$result['errors']);

        return $result['quiz'];
    }

    /**
     * A refused post as the editor prints it again: title and note in their stored form, like a saved lesson's.
     *
     * @param array<string,mixed> $post
     *
     * @return array<string,mixed>
     */
    public static function shown(array $post): array
    {
        $post['title'] = Text::store(self::str($post['title'] ?? ''), Course::MAX_TITLE);
        $post['intro'] = Text::store(self::str($post['intro'] ?? ''), Quiz::MAX_INTRO);

        return $post;
    }

    /**
     * Lesson HTML for the rich text field. The field keeps named entities as they are, so &lt;h1&gt; would
     * come back as a real heading; a hex entity comes back as text.
     */
    public static function editorBody(string $html): string
    {
        return strtr($html, array('&lt;' => '&#x3C;', '&gt;' => '&#x3E;', '&amp;' => '&#x26;', '&quot;' => '&#x22;'));
    }

    /** Minutes and seconds as seconds: "14:05", "1:02:03", or a bare number of minutes. Null when it is neither. */
    public static function seconds(string $text): ?int
    {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }
        if (preg_match('/^(\d{1,6})$/', $text, $m)) {
            return min(self::MAX_SECONDS, (int) $m[1] * 60);
        }
        if (preg_match('/^(?:(\d{1,4}):)?(\d{1,6}):([0-5]?\d)$/', $text, $m)) {
            $total = $m[1] === '' ? (int) $m[2] * 60 + (int) $m[3] : ((int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3]);

            return min(self::MAX_SECONDS, $total);
        }

        return null;
    }

    /** Seconds as the editor shows them: "14:05", "1:02:03", or '' for none. */
    public static function showSeconds(int $seconds): string
    {
        if ($seconds < 1) {
            return '';
        }

        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * The posted file ids that belong to the course's product, each once.
     *
     * @param int[] $courseFiles
     *
     * @return int[]
     */
    private static function files(mixed $posted, array $courseFiles): array
    {
        $keep = array();
        foreach (is_array($posted) ? $posted : array() as $id) {
            $id = is_int($id) ? $id : (is_string($id) && ctype_digit($id) ? (int) $id : 0);
            if ($id > 0 && in_array($id, $courseFiles, true) && !in_array($id, $keep, true)) {
                $keep[] = $id;
            }
        }

        return $keep;
    }

    private static function drip(string $text): int
    {
        return preg_match('/^-?\d{1,9}$/', trim($text)) === 1 ? max(0, min(self::MAX_DRIP, (int) trim($text))) : 0;
    }

    private static function on(mixed $value): bool
    {
        return $value === true || $value === '1' || $value === 1 || $value === 'on';
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
