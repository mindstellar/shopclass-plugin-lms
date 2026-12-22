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

use mindstellar\api\ApiCall;
use mindstellar\api\Problem;
use mindstellar\api\ProblemException;
use mindstellar\api\Response;
use mindstellar\lms\Front\ContinueLearning;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Teacher\Api as TeacherApi;
use mindstellar\lms\Teacher\EarningsPage;
use mindstellar\lms\Teacher\TeacherPolicy;

/**
 * The endpoints under /api/v1/ext/lms/: a signed-in caller's courses, a course outline, a lesson
 * and Mark done. Each asks Access, as the web pages do.
 */
final class ApiRoutes
{
    public const READ = 'ext:lms:read';

    public const WRITE = 'ext:lms:write';

    public const LOCKED = 'ext_lms_locked';

    private const NO_STORE = 'private, no-store';

    public static function register(): void
    {
        if (!function_exists('osc_api_register_route') || !function_exists('osc_api_register_schema')) {
            return;
        }
        osc_add_filter('api_scopes', array(self::class, 'scopes'));
        osc_add_filter('api_problem_codes', array(self::class, 'problemCodes'));
        $refs = array();
        foreach (self::schemas() as $name => $schema) {
            $refs[$name] = osc_api_register_schema(Plugin::PAGE, $name, $schema);
        }
        $one  = static fn (string $name): array => array('type' => 'object', 'required' => array('data'), 'properties' => array('data' => $refs[$name]));
        $base = array('auth' => 'user', 'plugin' => Plugin::PAGE, 'tags' => array('LMS'));
        osc_api_register_route('GET', 'ext/lms/courses', $base + array(
            'handler'     => array(self::class, 'listCourses'),
            'scope'       => self::READ,
            'summary'     => 'The caller\'s courses',
            'description' => 'Every course the caller is enrolled in or lost access to, newest first, 200 at most. No paging.',
            'responses'   => array(200 => array('type' => 'object', 'required' => array('data'), 'properties' => array('data' => array('type' => 'array', 'items' => $refs['Course'])))),
        ));
        osc_api_register_route('GET', 'ext/lms/courses/{id}', $base + array(
            'handler'     => array(self::class, 'showCourse'),
            'scope'       => self::READ,
            'summary'     => 'A course\'s outline with the caller\'s progress',
            'description' => 'Only for a caller with access to the course; anyone else gets 404.',
            'responses'   => array(200 => $one('Outline')),
        ));
        osc_api_register_route('GET', 'ext/lms/lessons/{id}', $base + array(
            'handler'     => array(self::class, 'showLesson'),
            'scope'       => self::READ,
            'summary'     => 'A lesson, or a quiz\'s state',
            'description' => 'A lesson that is not open yet answers 403 ext_lms_locked with opens_at. A preview lesson is readable without a seat and has no files. A quiz gives the caller\'s state, never its questions.',
            'responses'   => array(200 => $one('Lesson')),
        ));
        osc_api_register_route('POST', 'ext/lms/lessons/{id}/complete', $base + array(
            'handler'     => array(self::class, 'completeLesson'),
            'scope'       => self::WRITE,
            'summary'     => 'Mark a lesson done or not done',
            'description' => 'Only an open lesson of a course the caller has access to. Safe to repeat.',
            'body'        => $refs['Mark'],
            'responses'   => array(200 => $one('Marked')),
        ));
        TeacherApi::register($base);
        osc_api_register_route('GET', 'ext/lms/teach/earnings', $base + array(
            'handler'     => array(self::class, 'showEarnings'),
            'scope'       => TeacherApi::SCOPE,
            'summary'     => 'The teacher\'s own earnings',
            'description' => 'The balance, the rate, one month by course, its sales and refunds (50 a page, newest first) and the payouts. No buyer or order is named. A caller who is not a teacher and has no earnings gets 404.',
            'query'       => array('type' => 'object', 'properties' => array(
                'month' => array('type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}$', 'description' => 'YYYY-MM, the current month back 12 months. Anything else answers the current month.'),
                'page'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'A page of the month\'s sales; past the end answers the last page.'),
            )),
            'responses'   => array(200 => $one('Earnings')),
        ));
    }

    /** The api_scopes filter. */
    public static function scopes(mixed $scopes): mixed
    {
        if (is_array($scopes)) {
            $scopes[self::READ]  = array('description' => 'Read own courses, lessons and progress.', 'audience' => 'user');
            $scopes[self::WRITE] = array('description' => 'Mark own lessons done.', 'audience' => 'user');
            $scopes[TeacherApi::SCOPE] = array('description' => 'Read own teacher courses, their students\' names and progress, and own earnings and payouts.', 'audience' => 'user');
        }

        return $scopes;
    }

    /** The api_problem_codes filter. */
    public static function problemCodes(mixed $codes): mixed
    {
        if (is_array($codes)) {
            $codes[self::LOCKED] = array(403, 'This lesson is not open yet.');
        }

        return $codes;
    }

    /**
     * The component schemas by name; core names them ExtLms<name>.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function schemas(): array
    {
        $int   = array('type' => 'integer');
        $bool  = array('type' => 'boolean');
        $text  = array('type' => 'string');
        $date  = array('type' => 'string', 'format' => 'date-time');
        $link  = array('type' => 'string', 'format' => 'uri');
        $step  = array('type' => array('object', 'null'), 'required' => array('id', 'title'), 'properties' => array('id' => $int, 'title' => $text));
        $cert  = $link + array('description' => 'The certificate page; only when the course gives certificates and the caller completed it.');
        $count = array('done' => $int + array('description' => 'Lessons and quizzes done.'), 'total' => $int + array('description' => 'Lessons and quizzes in the course.'));

        $amount = array('type' => 'object', 'required' => array('amount', 'currency', 'formatted'), 'properties' => array(
            'amount'    => $text + array('description' => 'A decimal string, negative for a refund.'),
            'currency'  => $text,
            'formatted' => $text + array('description' => 'As the site writes it.'),
        ));
        $amounts = array('type' => 'array', 'items' => $amount, 'description' => 'One amount per currency.');
        $day     = array('type' => 'string', 'description' => 'A date in the site\'s time, YYYY-MM-DD.');

        return array(
            'Earnings' => array(
                'type'       => 'object',
                'required'   => array('month', 'rate', 'balances', 'negative', 'courses', 'totals', 'sales', 'payouts', 'page', 'pages', 'total'),
                'properties' => array(
                    'month'    => $text + array('description' => 'YYYY-MM.'),
                    'rate'     => array('type' => 'object', 'required' => array('percent', 'custom'), 'properties' => array('percent' => $int, 'custom' => $bool + array('description' => 'False when the site rate applies.'))),
                    'balances' => $amounts + array('description' => 'What is owed per currency; below zero comes off the next payout.'),
                    'negative' => $bool,
                    'courses'  => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('title', 'sales', 'refunds', 'gross', 'share'),
                        'properties' => array('title' => $text, 'sales' => $int, 'refunds' => $int, 'gross' => $amounts, 'share' => $amounts),
                    )),
                    'totals'   => array('type' => 'object', 'required' => array('sales', 'refunds', 'gross', 'share'), 'properties' => array('sales' => $int, 'refunds' => $int, 'gross' => $amounts, 'share' => $amounts)),
                    'sales'    => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('date', 'kind', 'course', 'gross', 'share'),
                        'properties' => array('date' => $day, 'kind' => array('type' => 'string', 'enum' => array('sale', 'refund')), 'course' => $text, 'gross' => $amount, 'share' => $amount),
                    )),
                    'payouts'  => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('date', 'amount', 'reference'),
                        'properties' => array('date' => $day, 'amount' => $amount, 'reference' => $text),
                    )),
                    'page'     => $int,
                    'pages'    => $int,
                    'total'    => $int + array('description' => 'Sales and refunds in the month.'),
                ),
            ),
            'Course'  => array(
                'type'       => 'object',
                'required'   => array('id', 'title', 'status', 'url', 'enrolled_at', 'done', 'total', 'completed', 'completed_at'),
                'properties' => array(
                    'id'              => $int + array('description' => 'The course\'s product id.'),
                    'title'           => $text,
                    'status'          => array('type' => 'string', 'enum' => array('active', 'ended')),
                    'url'             => $link + array('description' => 'The course page; the product page once access has ended; the certificate page when the course is no longer sold.'),
                    'enrolled_at'     => $date,
                    'completed'       => $bool,
                    'completed_at'    => array('type' => array('string', 'null'), 'format' => 'date-time'),
                    'certificate_url' => $cert,
                ) + $count,
            ),
            'Outline' => array(
                'type'       => 'object',
                'required'   => array('id', 'title', 'done', 'total', 'completed', 'resume_lesson', 'sections'),
                'properties' => array(
                    'id'            => $int,
                    'title'         => $text,
                    'completed'     => $bool,
                    'resume_lesson' => array('type' => array('integer', 'null'), 'description' => 'The next open lesson or quiz that is not done.'),
                    'sections'      => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('title', 'items'),
                        'properties' => array(
                            'title' => $text,
                            'items' => array('type' => 'array', 'items' => array(
                                'type'       => 'object',
                                'required'   => array('id', 'type', 'title', 'state', 'opens_at', 'done', 'seconds', 'questions'),
                                'properties' => array(
                                    'id'        => $int,
                                    'type'      => array('type' => 'string', 'enum' => array(Lesson::LESSON, Lesson::QUIZ)),
                                    'title'     => $text,
                                    'state'     => array('type' => 'string', 'enum' => array(Decision::OPEN, Decision::LOCKED, Decision::PREVIEW)),
                                    'opens_at'  => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'Set while the entry is locked.'),
                                    'done'      => $bool,
                                    'seconds'   => $int,
                                    'questions' => $int + array('description' => '0 for a lesson.'),
                                ),
                            )),
                        ),
                    )),
                ) + $count,
            ),
            'Lesson'  => array(
                'type'                 => 'object',
                'description'          => 'A lesson has body, video, done, previous and next, and files when the caller has a seat. A quiz has questions, passed, score, attempts, attempts_left and url.',
                'required'             => array('id', 'course', 'type', 'title'),
                'properties'           => array(
                    'id'            => $int,
                    'course'        => $int + array('description' => 'The course\'s product id.'),
                    'type'          => array('type' => 'string', 'enum' => array(Lesson::LESSON, Lesson::QUIZ)),
                    'title'         => $text,
                    'body'          => $text + array('description' => 'HTML, cleaned when the lesson was saved.'),
                    'video'         => array('type' => array('object', 'null'), 'required' => array('provider', 'id'), 'properties' => array('provider' => $text, 'id' => $text, 'hash' => $text + array('description' => 'Only for an unlisted Vimeo video; the player needs it.'))),
                    'files'         => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('id', 'name', 'size', 'url'),
                        'properties' => array('id' => $int, 'name' => $text, 'size' => $int + array('description' => 'Bytes.'), 'url' => $link),
                    )),
                    'done'          => $bool,
                    'previous'      => $step,
                    'next'          => $step,
                    'questions'     => $int,
                    'passed'        => $bool,
                    'score'         => $int + array('description' => 'The best try, in percent.'),
                    'attempts'      => $int + array('description' => 'Tries used.'),
                    'attempts_left' => array('type' => array('integer', 'null'), 'description' => 'Null when the quiz has no limit.'),
                    'url'           => $link + array('description' => 'The quiz page on the site.'),
                ),
                'additionalProperties' => false,
            ),
            'Mark'    => array(
                'type'                 => 'object',
                'properties'           => array('done' => $bool + array('description' => 'False un-marks the lesson. True when left out.')),
                'additionalProperties' => false,
            ),
            'Marked'  => array(
                'type'       => 'object',
                'required'   => array('done', 'total', 'completed', 'lesson_done'),
                'properties' => array('completed' => $bool, 'lesson_done' => $bool, 'certificate_url' => $cert) + $count,
            ),
        );
    }

    public static function listCourses(ApiCall $call): Response
    {
        return self::answer(static fn (): array => self::courses($call->userId()));
    }

    public static function showEarnings(ApiCall $call): Response
    {
        $request = $call->request();
        $month   = $request->queryString('month');
        $page    = max(1, $request->queryInt('page', 1));

        return self::answer(static fn (): array => self::earnings($call->userId(), $month, $page));
    }

    /**
     * The caller's own earnings, as the Earnings page has them.
     *
     * @return array<string,mixed>
     * @throws ApiRefusal
     */
    public static function earnings(int $userId, string $month, int $page, ?EarningsPage $source = null, ?TeacherPolicy $policy = null): array
    {
        $source ??= EarningsPage::real();
        if ($userId < 1 || !$source->mayOpen(($policy ?? TeacherPolicy::real())->isTeacher($userId), $userId)) {
            throw new ApiRefusal('not_found', __('No earnings here.', 'lms'));
        }
        $data = $source->data($userId, $month, $page);

        return array(
            'month'    => $data['month'],
            'rate'     => $data['rate'],
            'balances' => $data['balances'],
            'negative' => $data['negative'],
            'courses'  => $data['courses'],
            'totals'   => $data['totals'],
            'sales'    => array_map(static fn (array $r): array => array('date' => substr($r['date'], 0, 10)) + $r, $data['sales']),
            'payouts'  => array_map(static fn (array $p): array => array('date' => substr($p['date'], 0, 10), 'amount' => $p['amount'], 'reference' => $p['reference']), $data['payouts']),
            'page'     => $data['page'],
            'pages'    => $data['pages'],
            'total'    => $data['total'],
        );
    }

    public static function showCourse(ApiCall $call): Response
    {
        return self::answer(static fn (): array => self::course($call->userId(), $call->intArg('id'), time()));
    }

    public static function showLesson(ApiCall $call): Response
    {
        return self::answer(static fn (): array => self::lesson($call->userId(), $call->intArg('id'), time()));
    }

    public static function completeLesson(ApiCall $call): Response
    {
        $done = $call->input()['done'] ?? true;

        return self::answer(static fn (): array => self::complete($call->userId(), $call->intArg('id'), $done !== false, time()));
    }

    /**
     * The caller's seats as My courses lists them: active and ended, newest first.
     *
     * @return list<array<string,mixed>>
     */
    public static function courses(int $userId): array
    {
        $out = array();
        foreach (ContinueLearning::seats(Plugin::enrolments()->all($userId)) as $row) {
            $seat    = $row['seat'];
            $course  = $row['course'];
            $summary = Progress::summary($course, Plugin::lessons()->many($course->lessonIds()), $seat->progress);
            $url     = match (true) {
                !$row['live']                             => Certificates::sheetUrl($seat->itemId),
                $row['state'] === ContinueLearning::ENDED => (string) ($row['product']['url'] ?? ''),
                default                                   => Routes::url(Routes::COURSE, array('id' => $seat->itemId)),
            };
            $out[] = array(
                'id'           => $seat->itemId,
                'title'        => (string) $row['product']['title'],
                'status'       => $row['state'] === ContinueLearning::ENDED ? 'ended' : 'active',
                'url'          => $url,
                'enrolled_at'  => self::time($seat->enrolledAt),
                'done'         => $summary['done'],
                'total'        => $summary['total'],
                'completed'    => $seat->completedAt !== null,
                'completed_at' => self::time($seat->completedAt),
            ) + self::certificate($seat, $course);
        }

        return $out;
    }

    /**
     * A course's outline with the caller's progress, for an active seat of a live course.
     *
     * @return array<string,mixed>
     * @throws ApiRefusal
     */
    public static function course(int $userId, int $itemId, int $now): array
    {
        $course  = $itemId > 0 ? Plugin::courses()->find($itemId) : null;
        $product = $course === null ? null : Products::find($itemId);
        $seat    = $product === null || !$product['live'] ? null : Plugin::enrolments()->active($userId, $itemId);
        if ($course === null || $seat === null) {
            throw new ApiRefusal('not_found', __('No such course.', 'lms'));
        }
        $lessons  = Plugin::lessons()->many($course->lessonIds());
        $items    = PageData::items($course, $seat, false, $now, true, $lessons);
        $summary  = Progress::summary($course, $lessons, $seat->progress);
        $sections = array();
        foreach ($items as $row) {
            $sections[$row['section']] ??= array('title' => Text::typed((string) $course->sections[$row['section']]['title']), 'items' => array());
            $sections[$row['section']]['items'][] = array(
                'id'        => $row['id'],
                'type'      => $row['type'],
                'title'     => Text::typed($row['title']),
                'state'     => $row['state'],
                'opens_at'  => self::time($row['opensAt']),
                'done'      => $row['done'],
                'seconds'   => $row['seconds'],
                'questions' => $row['questions'],
            );
        }

        return array(
            'id'            => $itemId,
            'title'         => (string) $product['title'],
            'done'          => $summary['done'],
            'total'         => $summary['total'],
            'completed'     => $seat->completedAt !== null,
            'resume_lesson' => PageData::resume($items)['id'],
            'sections'      => array_values($sections),
        );
    }

    /**
     * A lesson's content, or a quiz's state, when Access says the caller may read it.
     *
     * @return array<string,mixed>
     * @throws ApiRefusal
     */
    public static function lesson(int $userId, int $lessonId, int $now): array
    {
        $decision = self::decide($userId, $lessonId, $now);
        $lesson   = $decision->lesson;
        $course   = $decision->course;
        $open     = $decision->state === Decision::OPEN;
        $seat     = Plugin::enrolments()->active($userId, $course->itemId);
        $entry    = $open && is_array($seat?->progress[$lesson->id] ?? null) ? $seat->progress[$lesson->id] : array();
        $view     = LessonView::of($decision);
        $out      = array('id' => $lesson->id, 'course' => $course->itemId, 'type' => $lesson->type, 'title' => Text::typed($view['title']));
        if ($lesson->type === Lesson::QUIZ) {
            $state = Progress::quiz($entry, Quiz::limit($lesson->quiz));

            return $out + array(
                'questions'     => Quiz::count($lesson->quiz),
                'passed'        => $state['passed'],
                'score'         => $state['score'],
                'attempts'      => $state['attempts'],
                'attempts_left' => $state['left'],
                'url'           => Routes::url(Routes::LESSON, array('id' => $lesson->id)),
            );
        }
        $out['body']  = $view['body'];
        $out['video'] = $view['video'] === null ? null : array_intersect_key($view['video'], array_flip(array('provider', 'id', 'hash')));
        if ($open) {
            $out['files'] = $view['files'];
        }
        $out['done'] = $open && Progress::isDone($lesson, $entry);
        $items       = PageData::items($course, $seat, false, $now);
        $at          = array_search($lesson->id, array_column($items, 'id'), true);
        foreach (array('previous' => -1, 'next' => 1) as $key => $dir) {
            $row       = $at === false ? null : ($items[$at + $dir] ?? null);
            $out[$key] = $row === null ? null : array('id' => $row['id'], 'title' => Text::typed($row['title']));
        }

        return $out;
    }

    /**
     * Mark an open lesson done or not done, and answer the course's new counts.
     *
     * @return array<string,mixed>
     * @throws ApiRefusal
     */
    public static function complete(int $userId, int $lessonId, bool $done, int $now): array
    {
        $decision = self::decide($userId, $lessonId, $now);
        $seat     = $decision->state === Decision::OPEN && $decision->lesson->type === Lesson::LESSON
            ? Plugin::enrolments()->mark($userId, $decision->course->itemId, $decision->lesson->id, $done)
            : null;
        if ($seat === null) {
            throw self::missing();
        }
        $marked = PageData::marked($decision->course, $seat, $decision->lesson->id, $now);

        return array(
            'done'        => $marked['count'],
            'total'       => $marked['total'],
            'completed'   => $marked['completed'],
            'lesson_done' => $marked['done'],
        ) + self::certificate($seat, $decision->course);
    }

    /**
     * Access's answer for a caller who is never an admin here. Open and preview come back; a locked
     * lesson and everything else is refused, and no seat reads the same as no lesson.
     *
     * @throws ApiRefusal
     */
    private static function decide(int $userId, int $lessonId, int $now): Decision
    {
        $decision = $userId > 0 && $lessonId > 0 ? Access::lesson($userId, $lessonId, false, $now) : new Decision(Decision::NOT_FOUND);
        if ($decision->lesson === null || $decision->course === null) {
            throw self::missing();
        }
        if ($decision->state === Decision::LOCKED) {
            throw new ApiRefusal(self::LOCKED, __('This lesson is not open yet.', 'lms'), array(
                'opens_at' => self::time($decision->opensAt),
                'lesson'   => array('id' => $decision->lesson->id, 'title' => Text::typed($decision->lesson->title)),
            ));
        }
        if (!in_array($decision->state, array(Decision::OPEN, Decision::PREVIEW), true)) {
            throw self::missing();
        }

        return $decision;
    }

    private static function missing(): ApiRefusal
    {
        return new ApiRefusal('not_found', __('No such lesson.', 'lms'));
    }

    /** @return array{certificate_url?:string} */
    private static function certificate(Enrolment $seat, Course $course): array
    {
        return array_filter(array('certificate_url' => Certificates::urlFor($seat, $course)));
    }

    /** A Unix time as RFC 3339 in UTC; anything else is null. */
    public static function time(mixed $timestamp): ?string
    {
        return is_int($timestamp) ? gmdate('Y-m-d\TH:i:s\Z', $timestamp) : null;
    }

    /**
     * Runs a route's pure method; a refusal becomes core's problem answer, which core never lets a cache keep.
     *
     * @param \Closure(): (array<mixed>|Response) $fn
     */
    public static function answer(\Closure $fn): Response
    {
        try {
            $out = $fn();

            return ($out instanceof Response ? $out : Response::ok($out))->withHeader('Cache-Control', self::NO_STORE);
        } catch (ApiRefusal $e) {
            throw ProblemException::from(Problem::make($e->problem, $e->getMessage(), $e->extra));
        }
    }
}
