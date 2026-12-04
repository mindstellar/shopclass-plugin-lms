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
 * A course: the switches and the outline of one product. Lessons are held by id.
 */
final class Course
{
    public const GROUP = 'lms_course';

    public const MAX_ITEMS = 500;

    public const MAX_SECTIONS = 100;

    public const MAX_TITLE = 200;

    public const MAX_TEACHER = 80;

    public const MAX_LEARN = 8;

    public const MAX_LEARN_LINE = 140;

    /**
     * @param array<int,array{id:int,title:string,items:int[]}> $sections
     * @param string                                            $teacher  the teacher's name, plain text
     * @param string[]                                          $learn    what a student will learn, one point each
     */
    public function __construct(
        public int $itemId,
        public bool $free = false,
        public bool $certificate = false,
        public array $sections = array(),
        public string $teacher = '',
        public array $learn = array()
    ) {
    }

    /** One line of plain text, cut at $max characters. Anything but a string gives ''. */
    public static function plain(mixed $text, int $max): string
    {
        $text = is_string($text) ? trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '') : '';

        return rtrim(mb_substr($text, 0, $max));
    }

    /** Stored text as a person typed it: the cleaner leaves entities such as &amp; in it. Escape it on output. */
    public static function typed(string $stored): string
    {
        return html_entity_decode($stored, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The points a course keeps: plain lines, empty ones dropped, the first MAX_LEARN.
     *
     * @return string[]
     */
    public static function points(mixed $lines): array
    {
        $out = array();
        foreach (is_array($lines) ? $lines : array() as $line) {
            $line = self::plain($line, self::MAX_LEARN_LINE);
            if ($line !== '' && count($out) < self::MAX_LEARN) {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * @param mixed $data the stored value; anything but the stored shape gives null
     */
    public static function fromArray(int $itemId, $data): ?self
    {
        if (!is_array($data) || ($data['v'] ?? null) !== 1 || !isset($data['sections']) || !is_array($data['sections'])) {
            return null;
        }
        $sections = array();
        foreach ($data['sections'] as $section) {
            if (!is_array($section) || !is_int($section['id'] ?? null) || $section['id'] < 1
                || !is_string($section['title'] ?? null) || !is_array($section['items'] ?? null)
            ) {
                return null;
            }
            $items = array();
            foreach ($section['items'] as $id) {
                if (!is_int($id) || $id < 1) {
                    return null;
                }
                $items[] = $id;
            }
            $sections[] = array('id' => $section['id'], 'title' => $section['title'], 'items' => $items);
        }

        return new self(
            $itemId,
            !empty($data['free']),
            !empty($data['certificate']),
            $sections,
            self::plain($data['teacher'] ?? '', self::MAX_TEACHER),
            self::points($data['learn'] ?? array())
        );
    }

    /** @return array<string,mixed> the stored value; teacher and learn are left out when empty */
    public function toArray(): array
    {
        $sections = array();
        foreach ($this->sections as $s) {
            $sections[] = array('id' => $s['id'], 'title' => $s['title'], 'items' => array_values($s['items']));
        }

        $facts = array_filter(array('teacher' => self::plain($this->teacher, self::MAX_TEACHER), 'learn' => self::points($this->learn)), static fn (mixed $fact): bool => $fact !== '' && $fact !== array());

        return array('v' => 1, 'free' => $this->free, 'certificate' => $this->certificate, 'sections' => $sections) + $facts;
    }

    /** @return int[] every lesson and quiz id, in outline order */
    public function lessonIds(): array
    {
        $ids = array();
        foreach ($this->sections as $s) {
            foreach ($s['items'] as $id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Sections and entries. Pass the course's lessons (by id) to tell quizzes from lessons; without them every entry counts as a lesson.
     *
     * @param array<int,Lesson> $lessons
     *
     * @return array{sections:int,items:int,lessons:int,quizzes:int}
     */
    public function counts(array $lessons = array()): array
    {
        $ids     = $this->lessonIds();
        $quizzes = 0;
        foreach ($ids as $id) {
            if (isset($lessons[$id]) && $lessons[$id]->type === Lesson::QUIZ) {
                $quizzes++;
            }
        }

        return array('sections' => count($this->sections), 'items' => count($ids), 'lessons' => count($ids) - $quizzes, 'quizzes' => $quizzes);
    }
}
