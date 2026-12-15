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

use mindstellar\database\Db;
use mindstellar\lms\Access;
use mindstellar\lms\Admin\Students as AdminStudents;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Lesson;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;
use mindstellar\lms\Progress;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

/**
 * What a teacher may see of their own students: a display name and progress, nothing else.
 * Every read starts from the teacher's own courses and selects a fixed list of columns, so no e-mail, phone or order is ever read.
 */
final class Students
{
    public const PER_PAGE = 20;

    /** The escape sign of the find box's LIKE; it works whatever the server's SQL mode. */
    private const ESCAPE = '!';

    private const COLUMNS = 'e.pk_i_id, e.fk_i_item_id, e.dt_enrolled, e.dt_completed, e.s_status, e.i_done, e.s_progress, u.s_name, u.s_username';

    public function __construct(private TeacherPolicy $policy, private Lessons $lessons)
    {
    }

    public static function real(): self
    {
        return new self(TeacherPolicy::real(), Plugin::lessons());
    }

    /**
     * The teacher's courses with the number of seats ever given, newest first.
     *
     * @return array<int,array{title:string,students:int}>
     */
    public function courses(int $teacherId): array
    {
        $ids = array_keys($this->policy->coursesOf($teacherId));
        if ($ids === array()) {
            return array();
        }
        $titles = $this->titles($ids);
        $counts = array();
        foreach (Db::select(
            'SELECT fk_i_item_id AS item, COUNT(*) AS n FROM ' . DbEnrolmentStore::table()
            . ' WHERE fk_i_item_id IN (' . self::marks($ids) . ') GROUP BY fk_i_item_id',
            $ids
        ) as $row) {
            $counts[(int) $row['item']] = (int) $row['n'];
        }
        $out = array();
        foreach ($ids as $id) {
            $out[$id] = array('title' => $titles[$id] ?? '', 'students' => $counts[$id] ?? 0);
        }

        return $out;
    }

    /**
     * One page of a course's students, newest first. Taken-away seats are in, with their status.
     *
     * @return array{rows:list<array{id:int,name:string,enrolled:int,status:string,done:int,total:int,completed:bool,completedAt:?int}>,total:int,page:int,pages:int,per:int}|null null when the course is not the teacher's
     */
    public function page(int $teacherId, int $itemId, string $find, int $page, int $per = self::PER_PAGE): ?array
    {
        $course = $this->policy->coursesOf($teacherId)[$itemId] ?? null;
        if ($course === null) {
            return null;
        }
        $per = max(1, $per);
        [$where, $params] = self::where($itemId, $find);
        $total = (int) Db::scalar('SELECT COUNT(*) FROM ' . self::from() . $where, $params);
        $pages = max(1, (int) ceil($total / $per));
        $page  = min(max(1, $page), $pages);
        $rows  = array();
        if ($total > 0) {
            $rows = Db::select(
                'SELECT ' . self::COLUMNS . ' FROM ' . self::from() . $where
                . ' ORDER BY e.dt_enrolled DESC, e.pk_i_id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
                $params
            );
        }
        $lessons = $this->lessons->many($course->lessonIds());

        return array(
            'rows'  => array_map(fn (array $row): array => self::shape($this->seat($row), $row, $course, $lessons), $rows),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
            'per'   => $per,
        );
    }

    /**
     * One seat of one of the teacher's courses with the live outline as the student has it. The draft is never read.
     *
     * @return array<string,mixed>|null null unless the seat's course is the teacher's
     */
    public function one(int $teacherId, int $enrolmentId): ?array
    {
        $courses = $this->policy->coursesOf($teacherId);
        if ($courses === array() || $enrolmentId < 1) {
            return null;
        }
        $ids = array_keys($courses);
        $row = Db::selectOne(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::from() . ' WHERE e.pk_i_id = ? AND e.fk_i_item_id IN (' . self::marks($ids) . ')',
            array_merge(array($enrolmentId), $ids)
        );
        if ($row === null) {
            return null;
        }
        $course  = $courses[(int) $row['fk_i_item_id']];
        $seat    = $this->seat($row);
        $lessons = $this->lessons->many($course->lessonIds());
        $out     = self::shape($seat, $row, $course, $lessons);
        $summary = Progress::summary($course, $lessons, $seat->progress);
        $marks   = array();
        foreach ($lessons as $id => $lesson) {
            if ($lesson->type === Lesson::QUIZ) {
                $marks[$id] = Quiz::passMark($lesson->quiz);
            }
        }

        return $out + array(
            'course'    => $course->itemId,
            'outline'   => AdminStudents::outline($course, $lessons, $seat, Access::zone(function_exists('osc_timezone') ? (string) osc_timezone() : ''), time()),
            'last'      => $summary['lastAt'],
            'passMarks' => $marks,
        );
    }

    /**
     * The newest active seats across the teacher's courses.
     *
     * @return list<array{name:string,course:string,item:int,enrolled:int}>
     */
    public function recent(int $teacherId, int $limit = 5): array
    {
        $ids = array_keys($this->policy->coursesOf($teacherId));
        if ($ids === array() || $limit < 1) {
            return array();
        }
        $rows = Db::select(
            'SELECT e.fk_i_item_id, e.dt_enrolled, u.s_name, u.s_username FROM ' . self::from()
            . ' WHERE e.s_status = ? AND e.fk_i_item_id IN (' . self::marks($ids) . ') ORDER BY e.dt_enrolled DESC, e.pk_i_id DESC LIMIT ' . $limit,
            array_merge(array(Enrolment::ACTIVE), $ids)
        );
        $titles = $this->titles(array_values(array_unique(array_map(static fn (array $r): int => (int) $r['fk_i_item_id'], $rows))));

        return array_map(static fn (array $r): array => array(
            'name'     => Text::userName($r),
            'course'   => $titles[(int) $r['fk_i_item_id']] ?? '',
            'item'     => (int) $r['fk_i_item_id'],
            'enrolled' => self::time((string) $r['dt_enrolled']),
        ), $rows);
    }

    /**
     * The find box as SQL on the display name. The find's own %, _ and ! are plain text.
     *
     * @return array{0:string,1:array<int,int|string>}
     */
    public static function where(int $itemId, string $find): array
    {
        $find = trim($find);
        if ($find === '') {
            return array(' WHERE e.fk_i_item_id = ?', array($itemId));
        }
        $like = '%' . str_replace(array(self::ESCAPE, '%', '_'), array(self::ESCAPE . self::ESCAPE, self::ESCAPE . '%', self::ESCAPE . '_'), $find) . '%';

        return array(" WHERE e.fk_i_item_id = ? AND " . Text::userNameSql('u.') . " LIKE ? ESCAPE '" . self::ESCAPE . "'", array($itemId, $like));
    }

    /**
     * @param array<string,mixed>   $row
     * @param array<int,Lesson>     $lessons
     *
     * @return array{id:int,name:string,enrolled:int,status:string,done:int,total:int,completed:bool,completedAt:?int}
     */
    private static function shape(Enrolment $seat, array $row, Course $course, array $lessons): array
    {
        $summary = Progress::summary($course, $lessons, $seat->progress);
        // The stored finish time; a finished seat without one takes its last lesson's time.
        $at = $seat->completedAt ?? ($summary['complete'] ? $summary['lastAt'] : null);

        return array(
            'id'          => $seat->id,
            'name'        => Text::userName($row),
            'enrolled'    => $seat->enrolledAt,
            'status'      => $seat->status,
            'done'        => $summary['done'],
            'total'       => $summary['total'],
            'completed'   => $at !== null,
            'completedAt' => $at,
        );
    }

    /** A seat with no user id and no order, so nothing past the fixed columns can leave this class. */
    private function seat(array $row): Enrolment
    {
        $progress = is_string($row['s_progress'] ?? null) ? json_decode($row['s_progress'], true) : null;

        return new Enrolment(
            (int) $row['pk_i_id'],
            0,
            (int) $row['fk_i_item_id'],
            null,
            (string) $row['s_status'],
            self::time((string) $row['dt_enrolled']),
            isset($row['dt_completed']) ? self::time((string) $row['dt_completed']) : null,
            null,
            (int) ($row['i_done'] ?? 0),
            is_array($progress) ? $progress : array()
        );
    }

    private static function time(string $date): int
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp();
    }

    private static function from(): string
    {
        return DbEnrolmentStore::table() . ' e INNER JOIN ' . DB_TABLE_PREFIX . 't_user u ON u.pk_i_id = e.fk_i_user_id';
    }

    /** @param int[] $ids */
    private static function marks(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /**
     * Titles in the site's language, else the first one stored.
     *
     * @param int[] $ids
     *
     * @return array<int,string>
     */
    private function titles(array $ids): array
    {
        if ($ids === array()) {
            return array();
        }
        $want = function_exists('osc_current_user_locale') ? (string) osc_current_user_locale() : '';
        $out  = array();
        foreach (Db::select(
            'SELECT fk_i_item_id, fk_c_locale_code, s_title FROM ' . DB_TABLE_PREFIX . 't_item_description WHERE fk_i_item_id IN (' . self::marks($ids) . ') ORDER BY fk_c_locale_code',
            $ids
        ) as $row) {
            $id = (int) $row['fk_i_item_id'];
            if (!isset($out[$id]) || $row['fk_c_locale_code'] === $want) {
                $out[$id] = (string) $row['s_title'];
            }
        }

        return $out;
    }
}
