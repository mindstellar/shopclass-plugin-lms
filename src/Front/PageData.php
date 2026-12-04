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
use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Decision;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Lesson;
use mindstellar\lms\LessonView;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Progress;
use mindstellar\lms\Quiz;
use mindstellar\lms\Syllabus;

/**
 * What a request for a student page leads to, and the data its view file prints. It asks
 * Access for every state; the views decide nothing.
 */
final class PageData
{
    /**
     * @param bool $take show a failed quiz's questions again
     *
     * @return array{kind:string,to?:string,flash?:string,view?:?array<string,mixed>}
     *         kind is "show" (with view), "redirect" (with to and maybe flash) or "not_found"
     */
    public static function resolve(string $route, int $id, int $userId, bool $admin, int $now, bool $take = false): array
    {
        return match ($route) {
            Routes::MINE   => $userId > 0 ? ['kind' => 'show', 'view' => null] : self::login(Routes::url(Routes::MINE)),
            Routes::COURSE => self::course($id, $userId, $admin, $now),
            Routes::LESSON => self::lesson($id, $userId, $admin, $now, $take),
            default        => ['kind' => 'not_found'],
        };
    }

    /**
     * Every lesson and quiz of a course in outline order, each with its Access::state() and
     * whether the seat has it done. A quiz row is closed when it has no questions or no try left.
     *
     * @param array<int,Lesson>|null $lessons the course's lessons by id, when the caller has read them
     *
     * @return list<array{id:int,title:string,type:string,kind:string,seconds:int,section:int,no:int,state:string,opensAt:?int,url:string,done:bool,questions:int,closed:bool}>
     */
    public static function items(Course $course, ?Enrolment $seat, bool $admin, int $now, bool $live = true, ?array $lessons = null): array
    {
        $lessons ??= Plugin::lessons()->many($course->lessonIds());
        $zone    = self::zone();
        $out     = [];
        $no      = 0;
        foreach ($course->sections as $index => $section) {
            foreach ($section['items'] as $id) {
                $lesson = $lessons[$id] ?? null;
                if ($lesson === null || $lesson->course !== $course->itemId) {
                    continue;
                }
                $opens = $seat === null ? null : Access::opensAt($seat->enrolledAt, $lesson->drip, $zone);
                $state = Access::state($opens, $live && $lesson->preview, $admin, $now);
                $entry = $seat === null ? [] : self::entry($seat, $lesson->id);
                $done  = $seat !== null && Progress::isDone($lesson, $entry);
                $quiz  = $lesson->type === Lesson::QUIZ;
                $count = $quiz ? Quiz::count($lesson->quiz) : 0;
                $out[] = [
                    'id'        => $lesson->id,
                    'title'     => $lesson->title,
                    'type'      => $lesson->type,
                    'kind'      => LessonView::kind($lesson),
                    'seconds'   => $lesson->seconds,
                    'section'   => $index,
                    'no'        => ++$no,
                    'state'     => $state,
                    'opensAt'   => $state === Decision::LOCKED ? $opens : null,
                    'url'       => Routes::url(Routes::LESSON, ['id' => $lesson->id]),
                    'done'      => $done,
                    'questions' => $count,
                    'closed'    => $quiz && !$done && ($count === 0 || Progress::quiz($entry, Quiz::limit($lesson->quiz))['left'] === 0),
                ];
            }
        }

        return $out;
    }

    /** Where a new student starts: the first open lesson, else the course page. */
    public static function startUrl(int $itemId, int $userId, int $now): string
    {
        $course = Plugin::courses()->find($itemId);
        if ($course !== null && $userId > 0) {
            $start = self::first(self::items($course, Plugin::enrolments()->active($userId, $itemId), false, $now), [Decision::OPEN]);
            if ($start !== '') {
                return $start;
            }
        }

        return Routes::url(Routes::COURSE, ['id' => $itemId]);
    }

    /**
     * Where a student carries on, from items(): the first open row that is not done or closed
     * (url, title and id) and the first open row for a review. Empty strings and a null id when there is none.
     *
     * @param list<array<string,mixed>> $items
     *
     * @return array{url:string,title:string,first:string,id:?int}
     */
    public static function resume(array $items): array
    {
        $out = ['url' => '', 'title' => '', 'first' => '', 'id' => null];
        foreach ($items as $row) {
            if ($row['state'] !== Decision::OPEN) {
                continue;
            }
            if ($out['first'] === '') {
                $out['first'] = $row['url'];
            }
            if (!$row['done'] && !$row['closed']) {
                $out['url']   = $row['url'];
                $out['title'] = $row['title'];
                $out['id']    = $row['id'];
                break;
            }
        }

        return $out;
    }

    /**
     * What the Mark done action answers after a mark: the counts of the course and of the
     * lesson's section, and nothing of the lesson itself.
     *
     * @return array{ok:bool,done:bool,count:int,total:int,percent:int,completed:bool,finished:bool,section:array{no:int,count:int,total:int}}
     */
    public static function marked(Course $course, Enrolment $seat, int $lessonId, int $now): array
    {
        $lessons = Plugin::lessons()->many($course->lessonIds());
        $summary = Progress::summary($course, $lessons, $seat->progress);
        $section = ['no' => 0, 'count' => 0, 'total' => 0];
        foreach (self::sections($course, self::items($course, $seat, false, $now, true, $lessons)) as $group) {
            if (in_array($lessonId, array_column($group['rows'], 'id'), true)) {
                $section = ['no' => $group['no'], 'count' => $group['count'], 'total' => $group['total']];
            }
        }

        return [
            'ok'        => true,
            'done'      => in_array($lessonId, $summary['doneIds'], true),
            'count'     => $summary['done'],
            'total'     => $summary['total'],
            'percent'   => $summary['percent'],
            'completed' => $seat->completedAt !== null,
            'finished'  => self::finished($seat, $summary),
            'section'   => $section,
        ];
    }

    /**
     * True when a completed course has every entry done now; the Completed note shows after such a mark.
     *
     * @param array<string,mixed> $summary from Progress::summary()
     */
    public static function finished(?Enrolment $seat, array $summary): bool
    {
        return $seat?->completedAt !== null && $summary['complete'];
    }

    /** "8 questions" for a quiz row, "Quiz" when it has none yet; $closed adds that no attempt is left. */
    public static function questionCount(int $count, bool $closed = false): string
    {
        if ($count < 1) {
            return __('Quiz', 'lms');
        }
        $text = sprintf(_n('%d question', '%d questions', $count, 'lms'), $count);

        return $closed ? sprintf(__('%s · No attempts left', 'lms'), $text) : $text;
    }

    /**
     * What a row says after its type icon: its length or question count, and the day a locked row opens.
     *
     * @param array<string,mixed> $row a row of a view's sections
     */
    public static function rowMeta(array $row): string
    {
        $bits = [];
        if ($row['type'] === Lesson::QUIZ) {
            $bits[] = self::questionCount($row['questions'], $row['closed']);
        } elseif ($row['seconds'] > 0) {
            $length = Syllabus::duration($row['seconds']);
            /* translators: %s: a length, like 9 min */
            $bits[] = $row['kind'] === LessonView::READ ? sprintf(__('%s read', 'lms'), $length) : $length;
        }
        if ($row['state'] === Decision::LOCKED) {
            $bits[] = sprintf(__('Opens %s', 'lms'), $row['date']);
        }

        return implode(' · ', $bits);
    }

    /** A date in the site's zone and the site's month and day names. */
    public static function date(int $timestamp, string $format = 'l j F'): string
    {
        $local = (new \DateTimeImmutable('@' . $timestamp))->setTimezone(self::zone());

        return function_exists('osc_format_date')
            ? (string) osc_format_date($local->format('Y-m-d H:i:s'), $format)
            : $local->format($format);
    }

    /** @return array{kind:string,to:string} */
    private static function login(string $returnTo): array
    {
        return ['kind' => 'redirect', 'to' => (string) osc_user_login_url($returnTo)];
    }

    /** @return array{kind:string,to:string,flash:string} */
    private static function toProduct(int $itemId): array
    {
        $url = Products::find($itemId)['url'] ?? '';

        return [
            'kind'  => 'redirect',
            'to'    => $url !== '' ? $url : (string) osc_base_url(),
            'flash' => __('Enrol in this course to read its lessons.', 'lms'),
        ];
    }

    private static function course(int $id, int $userId, bool $admin, int $now): array
    {
        $course  = $id > 0 ? Plugin::courses()->find($id) : null;
        $product = $course === null ? null : Products::find($id);
        if ($course === null || $product === null || (!$product['live'] && !$admin)) {
            return ['kind' => 'not_found'];
        }
        $seat = $userId > 0 ? Plugin::enrolments()->active($userId, $id) : null;
        if ($seat === null && !$admin) {
            return $userId < 1 ? self::login(Routes::url(Routes::COURSE, ['id' => $id])) : self::toProduct($id);
        }
        $stored   = Plugin::lessons()->many($course->lessonIds());
        $items    = self::items($course, $seat, $admin, $now, $product['live'], $stored);
        $lessons  = count(array_filter($items, static fn (array $r): bool => $r['type'] === Lesson::LESSON));
        $progress = $seat === null ? null : Progress::summary($course, $stored, $seat->progress);
        $next     = $seat === null ? '' : self::resume($items)['url'];

        return ['kind' => 'show', 'view' => [
            'page'       => 'course',
            'admin'      => $seat === null,
            'item'       => $id,
            'title'      => $product['title'],
            'productUrl' => $product['url'] ?? '',
            'mineUrl'    => Routes::url(Routes::MINE),
            'lessons'    => $lessons,
            'quizzes'    => count($items) - $lessons,
            'start'      => $next !== '' ? $next : self::first($items, [Decision::OPEN, Decision::ADMIN]),
            'startKind'  => ($progress['done'] ?? 0) === 0 ? 'start' : ($next !== '' ? 'continue' : 'review'),
            'progress'   => $progress,
            'completed'  => $seat?->completedAt === null ? '' : self::date($seat->completedAt, 'j F Y'),
            'certificateUrl' => Certificates::urlFor($seat, $course),
            'sections'   => self::sections($course, $items),
        ]];
    }

    private static function lesson(int $id, int $userId, bool $admin, int $now, bool $take): array
    {
        $decision = Access::lesson($userId, $id, $admin, $now);
        if ($decision->state === Decision::NOT_FOUND || $decision->lesson === null || $decision->course === null) {
            return ['kind' => 'not_found'];
        }
        if ($decision->state === Decision::SIGN_IN) {
            return self::login(Routes::url(Routes::LESSON, ['id' => $id]));
        }
        if ($decision->state === Decision::NOT_ENROLLED) {
            return self::toProduct($decision->course->itemId);
        }

        return ['kind' => 'show', 'view' => self::lessonView($decision, $userId, $admin, $now, $take)];
    }

    /** @return array<string,mixed> */
    private static function lessonView(Decision $decision, int $userId, bool $admin, int $now, bool $take): array
    {
        $course  = $decision->course;
        $lesson  = $decision->lesson;
        $seat    = $userId > 0 ? Plugin::enrolments()->active($userId, $course->itemId) : null;
        $product = Products::find($course->itemId);
        $stored  = Plugin::lessons()->many($course->lessonIds());
        $items   = self::items($course, $seat, $admin, $now, (bool) ($product['live'] ?? false), $stored);
        $at      = null;
        foreach ($items as $i => $row) {
            if ($row['id'] === $lesson->id) {
                $at = $i;
            }
        }
        $view = [
            'page'       => 'lesson',
            'state'      => $decision->state,
            'student'    => $seat !== null,
            'progress'   => $seat === null ? null : Progress::summary($course, $stored, $seat->progress),
            'completed'  => $seat?->completedAt !== null,
            'finished'   => false,
            'markable'   => $seat !== null && $decision->state === Decision::OPEN && $lesson->type === Lesson::LESSON,
            'done'       => $at !== null && $items[$at]['done'],
            'markUrl'    => Routes::url(Routes::COMPLETE),
            'lesson'     => LessonView::of($decision),
            'courseUrl'  => Routes::url(Routes::COURSE, ['id' => $course->itemId]),
            'courseName' => $product['title'] ?? '',
            'productUrl' => $product['url'] ?? '',
            'mineUrl'    => Routes::url(Routes::MINE),
            // The note is in the page before the mark that completes the course, so only the switch decides.
            'certificateUrl' => $seat !== null && $course->certificate ? Certificates::sheetUrl($course->itemId) : '',
            'poster'     => ($product['photo'] ?? '') ?: ($product['image'] ?? ''),
            'sections'   => self::sections($course, $items),
            'current'    => $lesson->id,
            'section'    => $at === null ? 0 : $items[$at]['section'] + 1,
            'no'         => $at === null ? 0 : $items[$at]['no'],
            'total'      => count($items),
            'prev'       => self::step($items, $at, -1),
            'next'       => self::step($items, $at, 1),
        ];
        if ($decision->state === Decision::LOCKED) {
            $view['locked'] = self::locked($decision, $items, $at, $seat);
        } elseif ($lesson->type === Lesson::QUIZ) {
            $view['quiz'] = self::quiz($decision, $seat, $admin, $take, $view);
        }

        return $view;
    }

    /**
     * What the quiz page prints. Questions go out only in the take and admin modes, as Quiz::paper()
     * gives them; a result carries counts and, when the quiz allows it, which questions were right.
     *
     * @param array<string,mixed> $view the lesson view so far
     *
     * @return array<string,mixed> mode is take, result, draft, admin, wait (a seat, not open yet) or enrol
     */
    private static function quiz(Decision $decision, ?Enrolment $seat, bool $admin, bool $take, array $view): array
    {
        $lesson = $decision->lesson;
        $quiz   = $lesson->quiz ?? [];
        $ready  = Quiz::ready($lesson->quiz);
        $limit  = Quiz::limit($quiz);
        $open   = $seat !== null && $decision->state === Decision::OPEN;
        $state  = Progress::quiz($open ? self::entry($seat, $lesson->id) : [], $limit);
        $mode   = match (true) {
            $state['passed'] => 'result',
            !$ready          => 'draft',
            $open            => $state['left'] === 0 || ($state['last'] !== null && !$take) ? 'result' : 'take',
            $admin           => 'admin',
            $seat !== null   => 'wait',
            default          => 'enrol',
        };
        $out = [
            'mode'  => $mode,
            'intro' => is_string($quiz['intro'] ?? null) ? $quiz['intro'] : '',
            'rules' => [
                'count' => Quiz::count($quiz),
                'pass'  => Quiz::passMark($quiz),
                'limit' => $limit,
                'try'   => $open ? $state['attempts'] + 1 : 0,
                'left'  => $open ? $state['left'] : null,
            ],
        ];
        if ($mode === 'take' || $mode === 'admin') {
            $out['paper'] = Quiz::paper($quiz);
        }
        if ($mode === 'take') {
            $out['rev']       = Quiz::rev($quiz);
            $out['used']      = $state['attempts'];
            $out['submitUrl'] = Routes::url(Routes::QUIZ);
        }
        if ($mode === 'wait') {
            $out['opens'] = self::date(Access::opensAt($seat->enrolledAt, $lesson->drip, self::zone()));
        }
        if ($mode === 'result') {
            $verdict = $state['passed'] ? 'pass' : ($state['left'] === 0 ? 'none' : 'fail');
            // A pass or a fail shows the newest try; with no try left the best one counts.
            $shown         = $verdict === 'none' || $state['last'] === null ? $state : $state['last'];
            $out['result'] = [
                'verdict'    => $verdict,
                'right'      => $shown['right'],
                'total'      => $shown['total'],
                'score'      => $shown['score'],
                'pass'       => $out['rules']['pass'],
                'used'       => $state['attempts'],
                'allowed'    => $limit,
                'left'       => $state['left'],
                'answers'    => !empty($quiz['reveal']) && $state['last'] !== null ? self::answers($quiz, $state['last']) : [],
                'nextUrl'    => $view['next']['url'] ?? '',
                'retryUrl'   => $verdict === 'fail' ? Routes::url(Routes::LESSON, ['id' => $lesson->id, 'take' => 1]) : '',
                'courseUrl'  => $view['courseUrl'],
                'contactUrl' => $verdict === 'none' ? (string) osc_contact_url() : '',
            ];
        }

        return $out;
    }

    /**
     * Each question of the quiz with whether the newest try had it right. Empty when the quiz holds a
     * question that try was not asked, or the try was stored before the asked questions were.
     *
     * @param array<mixed>                         $quiz
     * @param array{at:int,right:int,total:int,score:int,wrong:int[],asked:?int[]} $last
     *
     * @return list<array{text:string,right:bool}>
     */
    private static function answers(array $quiz, array $last): array
    {
        $questions = Quiz::paper($quiz);
        foreach ($questions as $q) {
            if (!in_array($q['id'], $last['asked'] ?? [], true)) {
                return [];
            }
        }

        return array_map(
            static fn (array $q): array => ['text' => $q['text'], 'right' => !in_array($q['id'], $last['wrong'], true)],
            $questions
        );
    }

    /**
     * The row before ($dir -1) or after ($dir 1) row $at.
     *
     * @param list<array<string,mixed>> $items
     *
     * @return array{title:string,url:string}|null
     */
    private static function step(array $items, ?int $at, int $dir): ?array
    {
        $row = $at === null ? null : ($items[$at + $dir] ?? null);

        return $row === null ? null : ['title' => $row['title'], 'url' => $row['url']];
    }

    /**
     * The link of the first row in one of $states.
     *
     * @param list<array<string,mixed>> $items
     * @param list<string>              $states
     */
    private static function first(array $items, array $states): string
    {
        foreach ($items as $row) {
            if (in_array($row['state'], $states, true)) {
                return $row['url'];
            }
        }

        return '';
    }

    /** @return array<string,mixed> the seat's stored entry for one lesson */
    private static function entry(Enrolment $seat, int $lessonId): array
    {
        $entry = $seat->progress[$lessonId] ?? null;

        return is_array($entry) ? $entry : [];
    }

    /**
     * What the locked page adds: the day it opens, the first open lesson after it (go, empty when
     * there is none) and what else is waiting.
     *
     * @param list<array<string,mixed>> $items
     *
     * @return array<string,mixed>
     */
    private static function locked(Decision $decision, array $items, ?int $at, ?Enrolment $seat): array
    {
        $go = '';
        foreach ($items as $i => $row) {
            if ($at !== null && $i > $at && in_array($row['state'], [Decision::OPEN, Decision::PREVIEW], true)) {
                $go = $row['url'];
                break;
            }
        }
        $waiting = [];
        foreach ($items as $row) {
            if ($row['state'] !== Decision::LOCKED) {
                continue;
            }
            $key = $row['section'];
            $waiting[$key] ??= ['section' => $key + 1, 'count' => 0, 'opensAt' => (int) $row['opensAt']];
            $waiting[$key]['count']++;
            $waiting[$key]['opensAt'] = min($waiting[$key]['opensAt'], (int) $row['opensAt']);
        }
        $opens = (int) $decision->opensAt;

        return [
            'opensAt'  => $opens,
            'date'     => self::date($opens),
            'short'    => self::date($opens, 'j M'),
            'enrolled' => $seat === null ? '' : self::date($seat->enrolledAt, 'j F'),
            'go'       => $go,
            'waiting'  => array_values(array_map(
                static fn (array $w): array => $w + ['date' => self::date($w['opensAt'], 'j M')],
                $waiting
            )),
        ];
    }

    /**
     * The rows grouped by section, with the section's own number and title and how many of its
     * rows are done. A section with no row stays in; a course with no row at all gives none.
     *
     * @param list<array<string,mixed>> $items
     *
     * @return list<array{no:int,title:string,count:int,total:int,rows:list<array<string,mixed>>}>
     */
    private static function sections(Course $course, array $items): array
    {
        $out = [];
        foreach ($items === [] ? [] : $course->sections as $key => $section) {
            $out[$key] = ['no' => $key + 1, 'title' => $section['title'], 'count' => 0, 'total' => 0, 'rows' => []];
        }
        foreach ($items as $row) {
            $key = $row['section'];
            $out[$key]['total']++;
            $out[$key]['count'] += $row['done'] ? 1 : 0;
            if ($row['state'] === Decision::LOCKED) {
                $row['date'] = self::date((int) $row['opensAt'], 'j M');
            }
            $out[$key]['rows'][] = $row;
        }

        return array_values($out);
    }

    private static function zone(): \DateTimeZone
    {
        return Access::zone(function_exists('osc_timezone') ? (string) osc_timezone() : '');
    }
}
