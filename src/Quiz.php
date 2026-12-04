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
 * The quiz array a quiz lesson keeps: marking settings and questions. clean() reads what the
 * editor posts; paper() and mark() are the student's side.
 */
final class Quiz
{
    public const MAX_QUESTIONS = 30;

    public const MAX_OPTIONS = 10;

    public const MIN_OPTIONS = 2;

    public const SINGLE = 'single';

    public const MULTI = 'multi';

    public const BOOL = 'bool';

    public const TYPES = array(self::SINGLE, self::MULTI, self::BOOL);

    public const DEFAULT_PASS = 70;

    public const MAX_ATTEMPTS = 50;

    private const MAX_INTRO = 1000;

    private const MAX_QUESTION = 1000;

    private const MAX_OPTION = 300;

    /** A quiz with no questions and the default marking. */
    public static function blank(): array
    {
        return array('intro' => '', 'pass' => self::DEFAULT_PASS, 'attempts' => 0, 'shuffle' => false, 'reveal' => true, 'questions' => array());
    }

    /**
     * Check a posted quiz and build the stored one; ids already in $old are kept and new ones come from $nextId.
     * Unknown keys are dropped, a quiz with no questions is a draft, and each save is a new version.
     *
     * @param array<mixed>         $in     the decoded post
     * @param array<mixed>|null    $old    the stored quiz being edited
     * @param callable():int       $nextId issues an id
     * @param callable(string):string|null $text cleans plain text; osc_sanitize_text by default
     *
     * @return array{quiz:array<string,mixed>|null,errors:string[]} quiz is null when there are errors
     */
    public static function clean(array $in, ?array $old, callable $nextId, ?callable $text = null): array
    {
        $text   ??= static fn (string $s): string => (string) osc_sanitize_text($s);
        $errors = array();
        $known  = self::knownIds($old);
        $used   = array();
        $take   = static function ($posted) use (&$used, $known, $nextId): int {
            $id = is_int($posted) || (is_string($posted) && ctype_digit($posted)) ? (int) $posted : 0;
            if ($id < 1 || !isset($known[$id]) || isset($used[$id])) {
                $id = $nextId();
            }
            $used[$id] = true;

            return $id;
        };

        $pass = self::number($in['pass'] ?? '', self::DEFAULT_PASS);
        if ($pass === null || $pass < 1 || $pass > 100) {
            $errors[] = __('The pass mark is a number from 1 to 100.', 'lms');
            $pass     = self::DEFAULT_PASS;
        }
        $attempts = self::number($in['attempts'] ?? '', 0);
        if ($attempts === null || $attempts < 0 || $attempts > self::MAX_ATTEMPTS) {
            $errors[] = sprintf(__('Attempts allowed is a number from 0 to %d.', 'lms'), self::MAX_ATTEMPTS);
            $attempts = 0;
        }

        $rawQuestions = is_array($in['questions'] ?? null) ? array_values($in['questions']) : array();
        if (count($rawQuestions) > self::MAX_QUESTIONS) {
            $errors[]     = sprintf(__('A quiz holds at most %d questions.', 'lms'), self::MAX_QUESTIONS);
            $rawQuestions = array();
        }
        $questions = array();
        foreach ($rawQuestions as $i => $raw) {
            $question = is_array($raw) ? self::question($raw, $i + 1, $take, $text, $errors) : null;
            if ($question !== null) {
                $questions[] = $question;
            }
        }

        if ($errors !== array()) {
            return array('quiz' => null, 'errors' => $errors);
        }

        return array('quiz' => array(
            'intro'     => self::cut($text(self::str($in['intro'] ?? '')), self::MAX_INTRO),
            'pass'      => $pass,
            'attempts'  => $attempts,
            'shuffle'   => self::flag($in['shuffle'] ?? false),
            'reveal'    => self::flag($in['reveal'] ?? false),
            'questions' => $questions,
            'version'   => self::version($old) + 1,
        ), 'errors' => array());
    }

    /** A quiz can be taken once it has a question. */
    public static function ready(?array $quiz): bool
    {
        return self::count($quiz) > 0;
    }

    /** How many questions a student gets. */
    public static function count(?array $quiz): int
    {
        return count(self::questions($quiz ?? array()));
    }

    /** Attempts allowed; 0 is no limit. */
    public static function limit(?array $quiz): int
    {
        return is_int($quiz['attempts'] ?? null) ? max(0, $quiz['attempts']) : 0;
    }

    /** The pass mark in percent; the default when the stored one is out of range. */
    public static function passMark(?array $quiz): int
    {
        $pass = $quiz['pass'] ?? null;

        return is_int($pass) && $pass >= 1 && $pass <= 100 ? $pass : self::DEFAULT_PASS;
    }

    /**
     * What a browser may see: questions and option texts, built key by key so nothing else travels.
     * Options are shuffled when the quiz says so; true or false keeps its order.
     *
     * @param array<mixed>                     $quiz
     * @param (\Closure(array):array)|null $shuffle replaces the random order in tests
     *
     * @return list<array{id:int,type:string,text:string,options:list<array{id:int,text:string}>}>
     */
    public static function paper(array $quiz, ?\Closure $shuffle = null): array
    {
        $mix = !empty($quiz['shuffle']);
        $shuffle ??= static function (array $options): array {
            shuffle($options);

            return $options;
        };
        $paper = array();
        foreach (self::questions($quiz) as $question) {
            $options = array();
            foreach ($question['options'] as $o) {
                $options[] = array('id' => $o['id'], 'text' => $o['text']);
            }
            if ($mix && $question['type'] !== self::BOOL) {
                $options = $shuffle($options);
            }
            $paper[] = array('id' => $question['id'], 'type' => $question['type'], 'text' => $question['text'], 'options' => $options);
        }

        return $paper;
    }

    /**
     * A short mark of the quiz's version and shape: question ids, types and option ids in stored order.
     * A form answered against another one is not marked; the right answers stay out of it.
     */
    public static function rev(array $quiz): string
    {
        $shape = array();
        foreach (self::questions($quiz) as $question) {
            $shape[] = array($question['id'], $question['type'], array_column($question['options'], 'id'));
        }

        return substr(hash('sha256', (string) json_encode(array(self::version($quiz), $shape))), 0, 12);
    }

    /** How many times the quiz was saved; 0 for one stored before versions. */
    public static function version(?array $quiz): int
    {
        return is_int($quiz['version'] ?? null) ? max(0, $quiz['version']) : 0;
    }

    /** @return int[] the ids of the questions a student gets */
    public static function questionIds(?array $quiz): array
    {
        return array_column(self::questions($quiz ?? array()), 'id');
    }

    /**
     * Mark the posted answers. A single or true/false question is right with exactly its right option;
     * a multiple one with exactly its right set.
     *
     * @param array<mixed> $quiz
     * @param array<mixed> $answers the posted a[questionId][] lists, untrusted
     *
     * @return array{right:int,total:int,score:int,passed:bool,wrong:int[]}
     */
    public static function mark(array $quiz, array $answers): array
    {
        $right = 0;
        $total = 0;
        $wrong = array();
        foreach (self::questions($quiz) as $question) {
            $total++;
            $key    = array();
            $picked = array();
            foreach ($question['options'] as $o) {
                if ($o['right']) {
                    $key[$o['id']] = true;
                }
            }
            $own    = array_column($question['options'], 'id', 'id');
            $posted = $answers[$question['id']] ?? null;
            foreach (is_array($posted) ? $posted : array() as $value) {
                $id = is_int($value) ? $value : (is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1 ? (int) $value : 0);
                if (isset($own[$id])) {
                    $picked[$id] = true;
                }
            }
            $ok = $question['type'] === self::MULTI
                ? $key !== array() && count($picked) === count($key) && array_diff_key($key, $picked) === array()
                : count($picked) === 1 && count($key) === 1 && isset($key[array_key_first($picked)]);
            if ($ok) {
                $right++;
            } else {
                $wrong[] = $question['id'];
            }
        }
        return array(
            'right'  => $right,
            'total'  => $total,
            'score'  => $total > 0 ? intdiv($right * 100, $total) : 0,
            'passed' => $total > 0 && $right * 100 >= self::passMark($quiz) * $total,
            'wrong'  => $wrong,
        );
    }

    /**
     * The stored questions that have the stored shape; anything else is left out everywhere.
     *
     * @param array<mixed> $quiz
     *
     * @return list<array{id:int,type:string,text:string,options:list<array{id:int,text:string,right:bool}>}>
     */
    private static function questions(array $quiz): array
    {
        $out = array();
        foreach (is_array($quiz['questions'] ?? null) ? $quiz['questions'] : array() as $q) {
            if (!is_array($q) || !is_int($q['id'] ?? null) || !in_array($q['type'] ?? null, self::TYPES, true) || !is_array($q['options'] ?? null)) {
                continue;
            }
            $options = array();
            foreach ($q['options'] as $o) {
                if (is_array($o) && is_int($o['id'] ?? null)) {
                    $options[] = array('id' => $o['id'], 'text' => is_string($o['text'] ?? null) ? $o['text'] : '', 'right' => ($o['right'] ?? null) === true);
                }
            }
            if ($options !== array()) {
                $out[] = array('id' => $q['id'], 'type' => $q['type'], 'text' => is_string($q['text'] ?? null) ? $q['text'] : '', 'options' => $options);
            }
        }

        return $out;
    }

    /**
     * @param array<mixed>    $raw
     * @param callable(mixed):int $take
     * @param string[]        $errors
     *
     * @return array<string,mixed>|null
     */
    private static function question(array $raw, int $n, callable $take, callable $text, array &$errors): ?array
    {
        $type = $raw['type'] ?? '';
        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            $errors[] = sprintf(__('Question %d has an answer type this plugin does not know.', 'lms'), $n);

            return null;
        }
        $id    = $take($raw['id'] ?? 0);
        $label = self::cut($text(self::str($raw['text'] ?? '')), self::MAX_QUESTION);
        $bad   = false;
        if ($label === '') {
            $errors[] = sprintf(__('Question %d needs its question text.', 'lms'), $n);
            $bad      = true;
        }
        $rawOptions = is_array($raw['options'] ?? null) ? array_values($raw['options']) : array();
        $count      = count($rawOptions);
        if ($type === self::BOOL ? $count !== 2 : ($count < self::MIN_OPTIONS || $count > self::MAX_OPTIONS)) {
            $errors[] = $type === self::BOOL
                ? sprintf(__('Question %d is true or false and needs exactly two answers.', 'lms'), $n)
                : sprintf(__('Question %1$d needs %2$d to %3$d answers.', 'lms'), $n, self::MIN_OPTIONS, self::MAX_OPTIONS);

            return null;
        }
        $options = array();
        $right   = 0;
        foreach ($rawOptions as $j => $o) {
            $o     = is_array($o) ? $o : array();
            $isOk  = self::flag($o['right'] ?? false);
            $words = self::cut($text(self::str($o['text'] ?? '')), self::MAX_OPTION);
            if ($type === self::BOOL && $words === '') {
                $words = $j === 0 ? __('True', 'lms') : __('False', 'lms');
            }
            if ($words === '') {
                $errors[] = sprintf(__('Question %1$d: answer %2$d is empty.', 'lms'), $n, $j + 1);
                $bad      = true;
            }
            $right += $isOk ? 1 : 0;
            $options[] = array('id' => $take($o['id'] ?? 0), 'text' => $words, 'right' => $isOk);
        }
        if ($type === self::MULTI ? $right < 1 : $right !== 1) {
            $errors[] = $type === self::MULTI
                ? sprintf(__('Question %d needs at least one right answer.', 'lms'), $n)
                : sprintf(__('Question %d needs exactly one right answer.', 'lms'), $n);
            $bad = true;
        }

        return $bad ? null : array('id' => $id, 'type' => $type, 'text' => $label, 'options' => $options);
    }

    /**
     * Every question and option id a stored quiz holds.
     *
     * @param array<mixed>|null $old
     *
     * @return array<int,true>
     */
    private static function knownIds(?array $old): array
    {
        $ids = array();
        foreach (is_array($old['questions'] ?? null) ? $old['questions'] : array() as $q) {
            if (is_array($q) && is_int($q['id'] ?? null)) {
                $ids[$q['id']] = true;
            }
            foreach (is_array($q['options'] ?? null) ? $q['options'] : array() as $o) {
                if (is_array($o) && is_int($o['id'] ?? null)) {
                    $ids[$o['id']] = true;
                }
            }
        }

        return $ids;
    }

    /** A whole number from a post value; the default when it is empty, null when it is not a number. */
    private static function number($value, int $default): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return $default;
        }

        return preg_match('/^\d{1,6}$/', $value) === 1 ? (int) $value : null;
    }

    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'true';
    }

    private static function str(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    private static function cut(string $text, int $max): string
    {
        return mb_substr(trim($text), 0, $max);
    }
}
