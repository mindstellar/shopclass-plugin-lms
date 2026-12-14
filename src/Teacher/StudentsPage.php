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

use mindstellar\lms\Admin\Students as AdminStudents;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;

/**
 * What the Students page prints: the course picker, one page of names with progress, and one student's outline.
 * Every id comes from the request, so each one is checked against the teacher's own courses through Students.
 */
final class StudentsPage
{
    /** @param (\Closure(int):list<array{name:string,course:string,item:int,enrolled:int}>)|null $recent replaces the newest-seats read, in tests */
    public function __construct(private Students $students, private ?\Closure $recent = null)
    {
    }

    public static function real(): self
    {
        return new self(Students::real());
    }

    /**
     * The newest enrolments for the Teaching home, each with the page of its course.
     *
     * @return list<array{name:string,course:string,enrolled:string,url:string}>
     */
    public function recent(int $teacherId): array
    {
        $rows = $this->recent !== null ? ($this->recent)($teacherId) : $this->students->recent($teacherId);

        return array_map(static fn (array $row): array => array(
            'name'     => $row['name'],
            'course'   => $row['course'],
            'enrolled' => self::date($row['enrolled']),
            'url'      => Routes::url(Routes::STUDENTS, array('course' => $row['item'])),
        ), $rows);
    }

    /**
     * The view, or null when the course or the student is not the teacher's, or the two do not belong together.
     *
     * @return array<string,mixed>|null
     */
    public function build(int $teacherId, int $courseId, int $enrolmentId, string $find, int $number): ?array
    {
        $courses = $this->students->courses($teacherId);
        $detail  = null;
        if ($enrolmentId > 0) {
            $detail = $this->students->one($teacherId, $enrolmentId);
            if ($detail === null || ($courseId > 0 && $detail['course'] !== $courseId)) {
                return null;
            }
            $courseId = $detail['course'];
        }
        if ($courseId === 0 && $courses !== array()) {
            $courseId = $this->firstWithStudents($courses);
        }
        if ($courseId > 0 && !isset($courses[$courseId])) {
            return null;
        }
        $view = array(
            'page'    => 'students',
            'courses' => array(),
            'course'  => $courseId,
            'find'    => trim($find),
            'rows'    => array(),
            'total'   => 0,
            'from'    => 0,
            'to'      => 0,
            'number'  => 1,
            'last'    => 1,
            'prev'    => '',
            'next'    => '',
            'student' => null,
            'action'  => Routes::url(Routes::STUDENTS),
        );
        foreach ($courses as $id => $course) {
            $view['courses'][] = array(
                'id'       => $id,
                'title'    => $course['title'],
                'students' => $course['students'],
                'selected' => $id === $courseId,
            );
        }
        if ($courseId === 0) {
            return $view;
        }
        $page = $this->students->page($teacherId, $courseId, $find, $number);
        if ($page === null) {
            return null;
        }
        $query = array('course' => $courseId);
        if ($view['find'] !== '') {
            $query['q'] = $view['find'];
        }
        $view['rows']   = array_map(fn (array $row): array => $this->row($row, $query), $page['rows']);
        $view['total']  = $page['total'];
        $view['number'] = $page['page'];
        $view['last']   = $page['pages'];
        $view['from']   = $page['total'] > 0 ? ($page['page'] - 1) * $page['per'] + 1 : 0;
        $view['to']     = $page['total'] > 0 ? $view['from'] + count($page['rows']) - 1 : 0;
        $view['prev']   = $page['page'] > 1 ? Routes::url(Routes::STUDENTS, $query + array('iPage' => $page['page'] - 1)) : '';
        $view['next']   = $page['page'] < $page['pages'] ? Routes::url(Routes::STUDENTS, $query + array('iPage' => $page['page'] + 1)) : '';
        if ($detail !== null) {
            $view['student'] = $this->detail($detail, $query + array('iPage' => $page['page']));
            $view['openId']  = $detail['id'];
        }

        return $view;
    }

    /**
     * @param array{id:int,name:string,enrolled:int,status:string,done:int,total:int,completed:bool} $row
     * @param array<string,scalar>                                                                   $query
     *
     * @return array<string,mixed>
     */
    private function row(array $row, array $query): array
    {
        $off = $row['status'] !== 'active';

        return array(
            'id'        => $row['id'],
            'name'      => $row['name'],
            'initials'  => self::initials($row['name']),
            'enrolled'  => self::date($row['enrolled']),
            'done'      => $row['done'],
            'total'     => $row['total'],
            'percent'   => $row['total'] > 0 ? intdiv($row['done'] * 100, $row['total']) : 0,
            'completed' => $row['completed'],
            'off'       => $off,
            'url'       => $off ? '' : Routes::url(Routes::STUDENTS, $query + array('student' => $row['id'])),
        );
    }

    /**
     * @param array<string,mixed>  $one
     * @param array<string,scalar> $closeQuery
     *
     * @return array<string,mixed>
     */
    private function detail(array $one, array $closeQuery): array
    {
        $quizIds = array();
        foreach ($one['outline'] as $section) {
            foreach ($section['items'] as $item) {
                if ($item['quiz'] !== null) {
                    $quizIds[] = $item['id'];
                }
            }
        }
        $quizzes  = $quizIds === array() ? array() : Plugin::lessons()->many($quizIds);
        $sections = array();
        foreach ($one['outline'] as $section) {
            $items = array();
            foreach ($section['items'] as $item) {
                $note = '';
                if ($item['quiz'] !== null) {
                    $note = AdminStudents::quizText($item['quiz']);
                    if ($item['quiz']['tried'] && !$item['quiz']['passed'] && isset($quizzes[$item['id']])) {
                        $note .= ' · ' . sprintf(__('pass mark %d%%', 'lms'), Quiz::passMark($quizzes[$item['id']]->quiz));
                    }
                }
                $items[] = array('title' => $item['title'], 'done' => $item['state'] === 'done', 'note' => $note, 'pass' => $item['quiz']['passed'] ?? false);
            }
            $sections[] = array('title' => $section['title'], 'items' => $items);
        }

        return array(
            'name'     => $one['name'],
            'initials' => self::initials($one['name']),
            'enrolled' => self::date($one['enrolled']),
            'done'     => $one['done'],
            'total'    => $one['total'],
            'last'     => $one['last'] !== null ? self::date($one['last']) : '',
            'sections' => $sections,
            'closeUrl' => Routes::url(Routes::STUDENTS, $closeQuery),
        );
    }

    /**
     * The newest course that has students, else the newest.
     *
     * @param array<int,array{title:string,students:int}> $courses
     */
    private function firstWithStudents(array $courses): int
    {
        foreach ($courses as $id => $course) {
            if ($course['students'] > 0) {
                return $id;
            }
        }

        return (int) array_key_first($courses);
    }

    private static function date(int $stamp): string
    {
        return PageData::date($stamp, (function_exists('osc_date_format') ? (string) osc_date_format() : '') ?: 'j M Y');
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: array();
        $out   = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $out .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $out;
    }
}
