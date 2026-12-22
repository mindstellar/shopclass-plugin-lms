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

/**
 * A lesson or a quiz. A quiz keeps its questions in $quiz as the Quiz class writes them.
 */
final class Lesson
{
    public const GROUP = 'lms_lesson';

    public const LESSON = 'lesson';

    public const QUIZ = 'quiz';

    /**
     * @param array{provider:string,id:string,hash?:string}|null $video
     * @param int[]                                 $files
     * @param array<string,mixed>|null              $quiz
     */
    public function __construct(
        public int $id,
        public int $course,
        public string $type,
        public string $title,
        public string $body = '',
        public ?array $video = null,
        public int $seconds = 0,
        public int $drip = 0,
        public bool $preview = false,
        public array $files = array(),
        public ?array $quiz = null
    ) {
    }

    /**
     * @param mixed $data the stored value; anything but the stored shape gives null
     */
    public static function fromArray(int $id, $data): ?self
    {
        if (!is_array($data) || ($data['v'] ?? null) !== 1
            || !is_int($data['course'] ?? null) || $data['course'] < 1
            || !in_array($data['type'] ?? null, array(self::LESSON, self::QUIZ), true)
            || !is_string($data['title'] ?? null)
        ) {
            return null;
        }
        $files = array();
        foreach (is_array($data['files'] ?? null) ? $data['files'] : array() as $f) {
            if (is_int($f) && $f > 0) {
                $files[] = $f;
            }
        }

        return new self(
            $id,
            $data['course'],
            $data['type'],
            $data['title'],
            is_string($data['body'] ?? null) ? $data['body'] : '',
            Video::valid($data['video'] ?? null) ? array_intersect_key($data['video'], array_flip(array('provider', 'id', 'hash'))) : null,
            is_int($data['seconds'] ?? null) ? max(0, $data['seconds']) : 0,
            is_int($data['drip'] ?? null) ? max(0, $data['drip']) : 0,
            !empty($data['preview']),
            $files,
            is_array($data['quiz'] ?? null) ? $data['quiz'] : null
        );
    }

    /** Whether a student would open it to nothing: a quiz with no question, or a lesson with no text, video or file. */
    public function isEmpty(): bool
    {
        if ($this->type === self::QUIZ) {
            return Quiz::count($this->quiz) === 0;
        }

        return trim(strip_tags($this->body)) === '' && $this->video === null && $this->files === array();
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'v'       => 1,
            'course'  => $this->course,
            'type'    => $this->type,
            'title'   => $this->title,
            'body'    => $this->body,
            'video'   => $this->video,
            'seconds' => $this->seconds,
            'drip'    => $this->drip,
            'preview' => $this->preview,
            'files'   => array_values($this->files),
            'quiz'    => $this->quiz,
        );
    }
}
