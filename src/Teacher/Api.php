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

use mindstellar\api\ApiCall;
use mindstellar\api\Response;
use mindstellar\lms\ApiRefusal;
use mindstellar\lms\ApiRoutes;
use mindstellar\lms\Course;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

/**
 * The read-only teacher endpoints under /api/v1/ext/lms/teach/: own courses, a course's students and one student.
 * They call the same services as the teacher pages, and anyone who is not the teacher of the course gets not_found.
 */
final class Api
{
    public const SCOPE = 'ext:lms:teach';

    public function __construct(private TeacherPolicy $policy, private Students $students, private CourseRows $rows)
    {
    }

    public static function real(): self
    {
        $policy = TeacherPolicy::real();

        return new self(
            $policy,
            new Students($policy, Plugin::lessons()),
            new CourseRows(
                $policy,
                new DbItemStore(),
                static fn (array $ids): array => Products::many($ids),
                static fn (array $ids): array => Plugin::enrolmentStore()->countActive($ids),
                self::utc(...),
                static fn (int $micros, string $code): string => ''
            )
        );
    }

    /**
     * Adds the scope's routes and schemas; ApiRoutes calls it with its shared route settings.
     *
     * @param array<string,mixed> $base
     */
    public static function register(array $base): void
    {
        $refs = array();
        foreach (self::schemas() as $name => $schema) {
            $refs[$name] = osc_api_register_schema(Plugin::PAGE, $name, $schema);
        }
        $base['scope'] = self::SCOPE;
        $refused       = 'A caller who is not a teacher now, or not the teacher of this course, gets 404.';
        osc_api_register_route('GET', 'ext/lms/teach/courses', $base + array(
            'handler'     => array(self::class, 'listCourses'),
            'summary'     => 'The teacher\'s own courses',
            'description' => 'Every course the caller made as a teacher, newest first. No paging. ' . $refused,
            'responses'   => array(200 => array('type' => 'object', 'required' => array('data'), 'properties' => array('data' => array('type' => 'array', 'items' => $refs['TeachCourse'])))),
        ));
        osc_api_register_route('GET', 'ext/lms/teach/courses/{id}/students', $base + array(
            'handler'     => array(self::class, 'listStudents'),
            'summary'     => 'One page of a course\'s students',
            'description' => 'Display name and progress only, newest first, ' . Students::PER_PAGE . ' a page. Seats taken away are in, with their status. q finds by name. ' . $refused,
            'query'       => array('type' => 'object', 'properties' => array(
                'q'    => array('type' => 'string', 'maxLength' => 100, 'description' => 'Part of the student\'s name.'),
                'page' => array('type' => 'integer', 'minimum' => 1, 'description' => 'A page past the end answers the last page.'),
            )),
            'responses'   => array(200 => array(
                'type'       => 'object',
                'required'   => array('data', 'meta', 'links'),
                'properties' => array(
                    'data'  => array('type' => 'array', 'items' => $refs['TeachStudent']),
                    'meta'  => array('type' => 'object', 'required' => array('page', 'per_page', 'total'), 'properties' => array('page' => array('type' => 'integer'), 'per_page' => array('type' => 'integer'), 'total' => array('type' => 'integer'))),
                    'links' => array('type' => 'object', 'properties' => array('next' => array('type' => array('string', 'null'), 'format' => 'uri'))),
                ),
            )),
        ));
        osc_api_register_route('GET', 'ext/lms/teach/students/{id}', $base + array(
            'handler'     => array(self::class, 'showStudent'),
            'summary'     => 'One student\'s progress in a course',
            'description' => 'The id is the enrolment id from the students list. The outline is the live course as the student has it. ' . $refused,
            'responses'   => array(200 => array('type' => 'object', 'required' => array('data'), 'properties' => array('data' => $refs['TeachStudentDetail']))),
        ));
    }

    /**
     * The component schemas by name; core names them ExtLms<name>.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function schemas(): array
    {
        $int     = array('type' => 'integer');
        $bool    = array('type' => 'boolean');
        $text    = array('type' => 'string');
        $date    = array('type' => 'string', 'format' => 'date-time');
        $maybe   = array('type' => array('string', 'null'), 'format' => 'date-time');
        $student = array(
            'id'           => $int + array('description' => 'The enrolment id.'),
            'name'         => $text + array('description' => 'The student\'s display name.'),
            'enrolled_at'  => $date,
            'status'       => array('type' => 'string', 'enum' => array('active', 'revoked')),
            'done'         => $int + array('description' => 'Lessons and quizzes done.'),
            'total'        => $int + array('description' => 'Lessons and quizzes in the course.'),
            'completed'    => $bool,
            'completed_at' => $maybe + array('description' => 'When the student finished the course, else null.'),
        );

        return array(
            'TeachCourse'        => array(
                'type'       => 'object',
                'required'   => array('id', 'title', 'state', 'published', 'students', 'edited_at'),
                'properties' => array(
                    'id'        => $int + array('description' => 'The course\'s product id.'),
                    'title'     => $text,
                    'state'     => array('type' => 'string', 'enum' => array_values(array_unique(array(Course::DRAFT, Course::WAITING, Course::REFUSED, Course::CHANGES, Course::LIVE, CourseRows::ROW_ON_SHOP, CourseRows::ROW_OFF_SHOP)))),
                    'published' => $bool + array('description' => 'On the shop now.'),
                    'students'  => $int + array('description' => 'Active seats.'),
                    'edited_at' => $maybe + array('description' => 'The last change to a published course.'),
                ),
            ),
            'TeachStudent'       => array(
                'type'       => 'object',
                'required'   => array_keys($student),
                'properties' => $student,
            ),
            'TeachStudentDetail' => array(
                'type'       => 'object',
                'required'   => array_merge(array_keys($student), array('course', 'last_at', 'sections')),
                'properties' => $student + array(
                    'course'   => $int + array('description' => 'The course\'s product id.'),
                    'last_at'  => $maybe + array('description' => 'When the student last marked a lesson done.'),
                    'sections' => array('type' => 'array', 'items' => array(
                        'type'       => 'object',
                        'required'   => array('title', 'items'),
                        'properties' => array(
                            'title' => $text,
                            'items' => array('type' => 'array', 'items' => array(
                                'type'       => 'object',
                                'required'   => array('id', 'type', 'title', 'state', 'done_at', 'opens_at', 'quiz'),
                                'properties' => array(
                                    'id'       => $int,
                                    'type'     => array('type' => 'string', 'enum' => array(Lesson::LESSON, Lesson::QUIZ)),
                                    'title'    => $text,
                                    'state'    => array('type' => 'string', 'enum' => array('done', 'todo', 'locked')),
                                    'done_at'  => $maybe,
                                    'opens_at' => $maybe + array('description' => 'Set while the entry is locked.'),
                                    'quiz'     => array(
                                        'type'        => array('object', 'null'),
                                        'description' => 'Null for a lesson.',
                                        'required'    => array('passed', 'score', 'attempts', 'pass_mark'),
                                        'properties'  => array(
                                            'passed'    => $bool,
                                            'score'     => $int + array('description' => 'The best try, in percent.'),
                                            'attempts'  => $int + array('description' => 'Tries used.'),
                                            'pass_mark' => $int + array('description' => 'The percent a try needs to pass.'),
                                        ),
                                    ),
                                ),
                            )),
                        ),
                    )),
                ),
            ),
        );
    }

    public static function listCourses(ApiCall $call): Response
    {
        return ApiRoutes::answer(static fn (): array => self::real()->courses($call->userId()));
    }

    public static function listStudents(ApiCall $call): Response
    {
        $request = $call->request();
        $itemId  = $call->intArg('id');
        $find    = $request->queryString('q');

        return ApiRoutes::answer(static function () use ($call, $itemId, $find, $request): Response {
            $page = self::real()->students($call->userId(), $itemId, $find, max(1, $request->queryInt('page', 1)));
            $next = null;
            if ($page['meta']['page'] < $page['pages']) {
                $query = array_filter(array('q' => trim($find), 'page' => $page['meta']['page'] + 1), static fn ($v): bool => $v !== '');
                $next  = $call->kit()->links()->api('ext/lms/teach/courses/' . $itemId . '/students?' . http_build_query($query));
            }

            return Response::collection($page['data'], $page['meta'], array('next' => $next));
        });
    }

    public static function showStudent(ApiCall $call): Response
    {
        return ApiRoutes::answer(static fn (): array => self::real()->student($call->userId(), $call->intArg('id')));
    }

    /**
     * The teacher's courses as the Courses page lists them.
     *
     * @return list<array<string,mixed>>
     * @throws ApiRefusal
     */
    public function courses(int $userId): array
    {
        $this->teacher($userId, __('No such course.', 'lms'));

        return array_map(static fn (array $row): array => array(
            'id'        => (int) $row['id'],
            'title'     => (string) $row['title'],
            'state'     => (string) $row['state'],
            'published' => (bool) $row['published'],
            'students'  => (int) $row['students'],
            'edited_at' => $row['edited'] === '' ? null : (string) $row['edited'],
        ), $this->rows->page($userId, PHP_INT_MAX, 0)['rows']);
    }

    /**
     * One page of a course's students.
     *
     * @return array{data:list<array<string,mixed>>,meta:array{page:int,per_page:int,total:int},pages:int}
     * @throws ApiRefusal
     */
    public function students(int $userId, int $itemId, string $find, int $page): array
    {
        $this->teacher($userId, __('No such course.', 'lms'));
        $out = $itemId > 0 ? $this->students->page($userId, $itemId, mb_substr($find, 0, 100), $page) : null;
        if ($out === null) {
            throw self::missing(__('No such course.', 'lms'));
        }

        return array(
            'data'  => array_map(self::row(...), $out['rows']),
            'meta'  => array('page' => $out['page'], 'per_page' => $out['per'], 'total' => $out['total']),
            'pages' => $out['pages'],
        );
    }

    /**
     * One seat of the teacher's course with its live outline.
     *
     * @return array<string,mixed>
     * @throws ApiRefusal
     */
    public function student(int $userId, int $enrolmentId): array
    {
        $this->teacher($userId, __('No such student.', 'lms'));
        $one = $enrolmentId > 0 ? $this->students->one($userId, $enrolmentId) : null;
        if ($one === null) {
            throw self::missing(__('No such student.', 'lms'));
        }
        $sections = array();
        foreach ($one['outline'] as $section) {
            $items = array();
            foreach ($section['items'] as $item) {
                $quiz    = $item['quiz'];
                $items[] = array(
                    'id'       => (int) $item['id'],
                    'type'     => (string) $item['type'],
                    'title'    => Text::typed((string) $item['title']),
                    'state'    => (string) $item['state'],
                    'done_at'  => $item['state'] === 'done' ? ApiRoutes::time($item['at']) : null,
                    'opens_at' => $item['state'] === 'locked' ? ApiRoutes::time($item['at']) : null,
                    'quiz'     => $quiz === null ? null : array('passed' => (bool) $quiz['passed'], 'score' => (int) $quiz['score'], 'attempts' => (int) $quiz['attempts'], 'pass_mark' => (int) ($one['passMarks'][(int) $item['id']] ?? Quiz::DEFAULT_PASS)),
                );
            }
            $sections[] = array('title' => Text::typed((string) $section['title']), 'items' => $items);
        }

        return self::row($one) + array(
            'course'   => (int) $one['course'],
            'last_at'  => ApiRoutes::time($one['last']),
            'sections' => $sections,
        );
    }

    /**
     * A row as the API names it; only these fields leave.
     *
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    private static function row(array $row): array
    {
        return array(
            'id'           => (int) $row['id'],
            'name'         => (string) $row['name'],
            'enrolled_at'  => ApiRoutes::time($row['enrolled']),
            'status'       => (string) $row['status'],
            'done'         => (int) $row['done'],
            'total'        => (int) $row['total'],
            'completed'    => (bool) $row['completed'],
            'completed_at' => ApiRoutes::time($row['completedAt']),
        );
    }

    /** @throws ApiRefusal when the caller does not hold the teacher role now */
    private function teacher(int $userId, string $text): void
    {
        if (!$this->policy->isTeacher($userId)) {
            throw self::missing($text);
        }
    }

    private static function missing(string $text): ApiRefusal
    {
        return new ApiRefusal('not_found', $text);
    }

    /** A stored UTC date as RFC 3339. */
    private static function utc(string $utc): string
    {
        return (string) ApiRoutes::time($utc === '' ? false : strtotime($utc . ' UTC'));
    }
}
