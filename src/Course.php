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

    /** A teacher's course while they build it: the product is off and nothing is public. */
    public const DRAFT = 'draft';

    public const WAITING = 'waiting';
    public const REFUSED = 'refused';
    public const WAITING_EDIT = 'waiting-edit';
    public const REFUSED_EDIT = 'refused-edit';
    public const CHANGES = 'changes';

    /** A teacher's course once its product was put live. An admin-made course has no state (''). */
    public const LIVE = 'live';

    /**
     * @param array<int,array{id:int,title:string,items:int[]}> $sections
     * @param string                                            $teacher  the teacher's name, as Text stores it
     * @param string[]                                          $learn    what a student will learn, one point each, as Text stores it
     * @param string                                            $state    review state or '' for an admin course
     */
    public function __construct(
        public int $itemId,
        public bool $certificate = false,
        public array $sections = array(),
        public string $teacher = '',
        public array $learn = array(),
        public string $state = '',
        public string $note = '',
        public string $editedAt = '',
        public string $submittedAt = ''
    ) {
    }

    /**
     * What a student will learn, from a box typed one point per line, held to the limits a course keeps.
     *
     * @return string[]
     */
    public static function learnFromText(string $typed): array
    {
        $lines = array_map(static fn (string $line): string => Text::line($line, self::MAX_LEARN_LINE), preg_split('/\R/u', mb_scrub($typed, 'UTF-8')) ?: array());

        return array_slice(array_values(array_filter($lines, static fn (string $line): bool => $line !== '')), 0, self::MAX_LEARN);
    }

    public function published(): bool
    {
        return in_array($this->state, [self::LIVE, self::CHANGES, self::WAITING_EDIT, self::REFUSED_EDIT], true);
    }

    public function waiting(): bool
    {
        return $this->state === self::WAITING || $this->state === self::WAITING_EDIT;
    }

    /** The two review paths share labels on teacher screens. */
    public function status(): string
    {
        return match ($this->state) {
            self::WAITING_EDIT => self::WAITING,
            self::REFUSED_EDIT => self::REFUSED,
            default => $this->state,
        };
    }

    public function hasDraft(): bool
    {
        return in_array($this->state, [self::CHANGES, self::WAITING_EDIT, self::REFUSED_EDIT], true);
    }

    public function canDiscard(): bool
    {
        return $this->hasDraft() && !$this->waiting();
    }

    public function pendingChanges(): bool
    {
        return $this->waiting() || $this->hasDraft();
    }

    /** Hidden products on a published course are under admin control. */
    public function editable(bool $enabled): bool
    {
        return match ($this->state) {
            self::DRAFT, self::REFUSED => !$enabled,
            self::LIVE, self::CHANGES, self::REFUSED_EDIT => $enabled,
            default => false,
        };
    }

    public function sendForReview(string $at): void
    {
        $this->state = $this->published() ? self::WAITING_EDIT : self::WAITING;
        $this->submittedAt = $at;
        $this->note = '';
    }

    /** Withdrawal keeps the work. A refusal also carries the admin's note. */
    public function returnToTeacher(string $note = ''): void
    {
        $this->state = $note === ''
            ? ($this->published() ? self::CHANGES : self::DRAFT)
            : ($this->published() ? self::REFUSED_EDIT : self::REFUSED);
        $this->submittedAt = '';
        $this->note = $note;
    }

    /** A stored state; anything else reads as no state. */
    private static function state(mixed $stored): string
    {
        return in_array($stored, [self::DRAFT, self::LIVE, self::CHANGES, self::WAITING, self::REFUSED, self::WAITING_EDIT, self::REFUSED_EDIT], true) ? $stored : '';
    }

    /** Stored text held to one line of $max typed characters. Anything but a string gives ''. */
    private static function plain(mixed $stored, int $max): string
    {
        return is_string($stored) ? Text::line(Text::typed($stored), $max) : '';
    }

    /**
     * The points a course keeps: stored lines, empty ones dropped, the first MAX_LEARN.
     *
     * @return string[]
     */
    private static function points(mixed $lines): array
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

        $state = self::state($data['state'] ?? '');
        if (!empty($data['published'])) {
            $state = match ($state) {
                self::WAITING => self::WAITING_EDIT,
                self::REFUSED => self::REFUSED_EDIT,
                default => $state,
            };
        }

        return new self(
            $itemId,
            !empty($data['certificate']),
            $sections,
            self::plain($data['teacher'] ?? '', self::MAX_TEACHER),
            self::points($data['learn'] ?? array()),
            $state,
            (string) ($data['note'] ?? ''),
            (string) ($data['editedAt'] ?? ''),
            (string) ($data['submittedAt'] ?? '')
        );
    }

    /** @return array<string,mixed> the stored value; teacher, learn and state are left out when empty */
    public function toArray(): array
    {
        $sections = array();
        foreach ($this->sections as $s) {
            $sections[] = array('id' => $s['id'], 'title' => $s['title'], 'items' => array_values($s['items']));
        }

        $facts = array_filter(array('teacher' => self::plain($this->teacher, self::MAX_TEACHER), 'learn' => self::points($this->learn), 'state' => self::state($this->state)), static fn (mixed $fact): bool => $fact !== '' && $fact !== array());

        foreach (['note', 'editedAt', 'submittedAt'] as $field) {
            if ($this->$field !== '') {
                $facts[$field] = $this->$field;
            }
        }

        return array('v' => 1, 'certificate' => $this->certificate, 'sections' => $sections) + $facts;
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
