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

use mindstellar\database\Db;
use mindstellar\lms\Access;
use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Decision;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Lesson;
use mindstellar\lms\Progress;
use mindstellar\lms\Quiz;

/**
 * What the Students screen reads and says: the students of one course, the chip counts, and the
 * words for a seat's status, progress and order.
 */
final class Students
{
    public const PER_PAGE = 20;

    public const FILTERS = array('all', 'progress', 'done', 'ended');

    /** The escape sign of the find box's LIKE; it works whatever the server's SQL mode. */
    private const ESCAPE = '!';

    /** The plugin's admin style and the screen's script. */
    public static function assets(): void
    {
        CourseList::assets(false);
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php');
        osc_register_script('lms-students', osc_asset_url_versioned($base . 'assets/admin-students.js'));
        osc_enqueue_script('lms-students');
    }

    /**
     * The screen's address for a course with its chip, find and page; what is at its default is left out.
     *
     * @param array<string,int> $more further arguments, such as the student whose progress to show
     */
    public static function url(int $itemId = 0, string $filter = 'all', string $find = '', int $page = 1, array $more = array()): string
    {
        $args = array_filter(array(
            'course' => $itemId > 0 ? $itemId : '',
            'show'   => in_array($filter, self::FILTERS, true) && $filter !== 'all' ? $filter : '',
            'q'      => trim($find),
            'iPage'  => $page > 1 ? $page : '',
        ), static fn ($v): bool => $v !== '') + $more;

        return osc_route_admin_url(Screens::STUDENTS) . ($args === array() ? '' : '&' . http_build_query($args));
    }

    /**
     * One page of a course's students, newest first, and the count of each chip for the same find.
     *
     * @return array{rows:array<int,array{seat:Enrolment,name:string,email:string}>,counts:array<string,int>,total:int,page:int,pages:int}
     */
    public static function view(int $itemId, string $filter, string $find, int $page, int $per = self::PER_PAGE): array
    {
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $counts = self::counts($itemId, $find);
        $per    = max(1, $per);
        $total  = $counts[$filter];
        $pages  = max(1, (int) ceil($total / $per));
        $page   = min(max(1, $page), $pages);
        $rows   = array();
        if ($total > 0) {
            [$where, $params] = self::where($itemId, $find);
            $rows = Db::select(
                'SELECT e.*, u.s_name, u.s_email' . self::from() . $where . (isset(self::chips()[$filter]) ? ' AND ' . self::chips()[$filter] : '')
                . ' ORDER BY e.dt_enrolled DESC, e.pk_i_id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
                $params
            );
        }

        return array('rows' => array_map(array(self::class, 'row'), $rows), 'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => $pages);
    }

    /**
     * How many students each chip holds, for the find in use.
     *
     * @return array{all:int,progress:int,done:int,ended:int}
     */
    public static function counts(int $itemId, string $find = ''): array
    {
        [$where, $params] = self::where($itemId, $find);
        $sums = '';
        foreach (self::chips() as $key => $rule) {
            $sums .= ', SUM(' . $rule . ') AS n_' . $key;
        }
        $row = Db::selectOne('SELECT COUNT(*) AS n_all' . $sums . self::from() . $where, $params);

        return array(
            'all'      => (int) ($row['n_all'] ?? 0),
            'progress' => (int) ($row['n_progress'] ?? 0),
            'done'     => (int) ($row['n_done'] ?? 0),
            'ended'    => (int) ($row['n_ended'] ?? 0),
        );
    }

    /**
     * The Courses list's numbers: everyone ever enrolled, and those with access who completed.
     *
     * @param int[] $ids course product ids
     *
     * @return array<int,array{students:int,completed:int}> only courses with a student
     */
    public static function countsByCourse(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === array()) {
            return array();
        }
        $rows = Db::select(
            'SELECT e.fk_i_item_id AS item, COUNT(*) AS students, SUM(' . self::chips()['done'] . ') AS completed'
            . ' FROM ' . DbEnrolmentStore::table() . ' e WHERE e.fk_i_item_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY e.fk_i_item_id',
            $ids
        );
        $out = array();
        foreach ($rows as $row) {
            $out[(int) $row['item']] = array('students' => (int) $row['students'], 'completed' => (int) $row['completed']);
        }

        return $out;
    }

    /**
     * One student of this course by enrolment id; null when the id belongs to another course.
     *
     * @return array{seat:Enrolment,name:string,email:string}|null
     */
    public static function one(int $itemId, int $enrolmentId): ?array
    {
        if ($itemId < 1 || $enrolmentId < 1) {
            return null;
        }
        $row = Db::selectOne('SELECT e.*, u.s_name, u.s_email' . self::from() . ' WHERE e.pk_i_id = ? AND e.fk_i_item_id = ?', array($enrolmentId, $itemId));

        return $row === null ? null : self::row($row);
    }

    /** The account with this e-mail, or null. */
    public static function userIdByEmail(string $email): ?int
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }
        $id = Db::scalar('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_user WHERE s_email = ?', array($email));

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /**
     * The pill and the row class of a seat. A seat that was taken away reads Access ended even when completed.
     *
     * @return array{state:string,word:string,row:string}
     */
    public static function status(Enrolment $seat): array
    {
        if (!$seat->isActive()) {
            return array('state' => 'refunded', 'word' => __('Access ended', 'lms'), 'row' => 'status-inactive');
        }
        if ($seat->completedAt !== null) {
            return array('state' => 'active', 'word' => __('Completed', 'lms'), 'row' => 'status-active');
        }

        return array('state' => 'processing', 'word' => __('In progress', 'lms'), 'row' => 'status-active');
    }

    /**
     * "8 of 24 · 33%" from Progress::summary().
     *
     * @param array{done:int,total:int,percent:int} $summary
     */
    public static function progressText(array $summary): string
    {
        return sprintf(__('%1$d of %2$d · %3$d%%', 'lms'), $summary['done'], $summary['total'], $summary['percent']);
    }

    /** The Order cell: a link to the order, or "No order" for a free or hand-given seat. */
    public static function orderCell(?int $orderId): string
    {
        if ($orderId === null || $orderId < 1) {
            return '<span class="lms-muted">' . osc_esc_html(__('No order', 'lms')) . '</span>';
        }

        return '<a href="' . osc_esc_html(osc_admin_billing_order_url($orderId)) . '">' . osc_esc_html('#' . $orderId) . '</a>';
    }

    /** The Certificate row action: the check view a holder shows, also for a seat that was taken away. Empty when there is no certificate. */
    public static function certificateAction(Enrolment $seat, Course $course): string
    {
        if ($seat->certCode === null || Certificates::status($seat, $course) === Certificates::NONE) {
            return '';
        }

        return '<li><a href="' . osc_esc_html(Certificates::checkUrl($seat->certCode)) . '" target="_blank" rel="noopener">' . osc_esc_html(__('Certificate', 'lms')) . '</a></li>';
    }

    /**
     * The one line shown in place of the list: no course on the site, or a course nobody has joined. '' when there is a list to show.
     */
    public static function quietLine(int $courses, int $students, string $find = ''): string
    {
        if ($courses < 1) {
            return '<p class="lms-muted lms-quiet">' . osc_esc_html(__('There is no course yet, so there are no students.', 'lms'))
                . ' <a href="' . osc_esc_html(osc_route_admin_url(Screens::COURSES)) . '">' . osc_esc_html(__('Go to Courses', 'lms')) . '</a></p>';
        }
        if ($students > 0 || trim($find) !== '') {
            return '';
        }

        return '<p class="lms-muted lms-quiet">' . osc_esc_html(__('This course has no students yet. They show here when they buy it or you enrol them above.', 'lms')) . '</p>';
    }

    /** The Student cell's name and e-mail. */
    public static function nameCell(string $name, string $email): string
    {
        if (trim($name) === '') {
            return '<strong>' . osc_esc_html($email) . '</strong>';
        }

        return '<strong>' . osc_esc_html($name) . '</strong> <small class="text-muted">' . osc_esc_html($email) . '</small>';
    }

    /**
     * The course outline as one student has it: each entry done (with its date), to do, or not open yet (with its opening time); a quiz also carries its tries and best score.
     * Open is what Access::state() says, so a preview lesson is to do before its drip day.
     *
     * @param array<int,Lesson> $lessons the course's lessons by id
     *
     * @return array<int,array{title:string,items:array<int,array{id:int,title:string,type:string,state:string,at:?int,quiz:?array{attempts:int,score:int,passed:bool,tried:bool,limit:int,left:?int}}>}>
     */
    public static function outline(Course $course, array $lessons, Enrolment $seat, \DateTimeZone $zone, int $now): array
    {
        $out = array();
        foreach ($course->sections as $section) {
            $items = array();
            foreach ($section['items'] as $id) {
                $lesson = $lessons[$id] ?? null;
                if (!$lesson instanceof Lesson || $lesson->course !== $course->itemId) {
                    continue;
                }
                $entry = is_array($seat->progress[$id] ?? null) ? $seat->progress[$id] : array();
                $opens = Access::opensAt($seat->enrolledAt, $lesson->drip, $zone);
                if (Progress::isDone($lesson, $entry)) {
                    $state = 'done';
                    $at    = is_int($entry['done'] ?? null) ? $entry['done'] : null;
                } elseif (Access::state($opens, $lesson->preview, false, $now) === Decision::LOCKED) {
                    $state = 'locked';
                    $at    = $opens;
                } else {
                    $state = 'todo';
                    $at    = null;
                }
                $items[] = array('id' => $lesson->id, 'title' => $lesson->title, 'type' => $lesson->type, 'state' => $state, 'at' => $at, 'quiz' => self::quizOf($lesson, $entry));
            }
            $out[] = array('title' => $section['title'], 'items' => $items);
        }

        return $out;
    }

    /**
     * What a quiz row says: "Passed · 75%", "Not passed · best 50% · 2 of 3 tries" or "Not tried".
     *
     * @param array{attempts:int,score:int,passed:bool,tried:bool,limit:int,left:?int} $quiz
     * @param string                                                                   $passedOn the day of the pass, as the screen writes dates
     */
    public static function quizText(array $quiz, string $passedOn = ''): string
    {
        if ($quiz['passed']) {
            return $passedOn === ''
                ? sprintf(__('Passed · %d%%', 'lms'), $quiz['score'])
                : sprintf(__('Passed · %1$d%% · %2$s', 'lms'), $quiz['score'], $passedOn);
        }
        if (!$quiz['tried']) {
            return __('Not tried', 'lms');
        }
        if ($quiz['limit'] < 1) {
            return sprintf(_n('Not passed · best %1$d%% · %2$d try', 'Not passed · best %1$d%% · %2$d tries', $quiz['attempts'], 'lms'), $quiz['score'], $quiz['attempts']);
        }
        if ($quiz['left'] === 0) {
            return sprintf(__('Not passed · best %d%% · no tries left', 'lms'), $quiz['score']);
        }

        return sprintf(__('Not passed · best %1$d%% · %2$d of %3$d tries', 'lms'), $quiz['score'], $quiz['attempts'], $quiz['limit']);
    }

    /**
     * Whether "Allow another try" has something to give: a quiz with a limit, not passed, with a try used.
     *
     * @param array{attempts:int,passed:bool,limit:int}|null $quiz
     */
    public static function canRetry(?array $quiz): bool
    {
        return $quiz !== null && !$quiz['passed'] && $quiz['limit'] > 0 && $quiz['attempts'] > 0;
    }

    /**
     * @param array<mixed> $entry the quiz's entry in the progress map
     *
     * @return array{attempts:int,score:int,passed:bool,tried:bool,limit:int,left:?int}|null null for a lesson
     */
    private static function quizOf(Lesson $lesson, array $entry): ?array
    {
        if ($lesson->type !== Lesson::QUIZ) {
            return null;
        }
        $limit = Quiz::limit($lesson->quiz);
        $state = Progress::quiz($entry, $limit);

        return array(
            'attempts' => $state['attempts'],
            'score'    => $state['score'],
            'passed'   => $state['passed'],
            'tried'    => $state['attempts'] > 0 || $state['total'] > 0,
            'limit'    => $limit,
            'left'     => $state['left'],
        );
    }

    private static function from(): string
    {
        return ' FROM ' . DbEnrolmentStore::table() . ' e INNER JOIN ' . DB_TABLE_PREFIX . 't_user u ON u.pk_i_id = e.fk_i_user_id';
    }

    /**
     * The course and the find box as SQL. The find's own %, _ and ! are plain text.
     *
     * @return array{0:string,1:array<int,int|string>}
     */
    private static function where(int $itemId, string $find): array
    {
        $find = trim($find);
        if ($find === '') {
            return array(' WHERE e.fk_i_item_id = ?', array($itemId));
        }
        $like = '%' . str_replace(array(self::ESCAPE, '%', '_'), array(self::ESCAPE . self::ESCAPE, self::ESCAPE . '%', self::ESCAPE . '_'), $find) . '%';
        $sql  = " LIKE ? ESCAPE '" . self::ESCAPE . "'";

        return array(' WHERE e.fk_i_item_id = ? AND (u.s_name' . $sql . ' OR u.s_email' . $sql . ')', array($itemId, $like, $like));
    }

    /**
     * What each chip but All means, as SQL on the enrolment row.
     *
     * @return array{progress:string,done:string,ended:string}
     */
    private static function chips(): array
    {
        $active = "e.s_status = '" . Enrolment::ACTIVE . "'";

        return array(
            'progress' => $active . ' AND e.dt_completed IS NULL',
            'done'     => $active . ' AND e.dt_completed IS NOT NULL',
            'ended'    => "e.s_status <> '" . Enrolment::ACTIVE . "'",
        );
    }

    /**
     * @param array<string,mixed> $row an enrolment row with the user's s_name and s_email
     *
     * @return array{seat:Enrolment,name:string,email:string}
     */
    private static function row(array $row): array
    {
        return array('seat' => Enrolment::fromRow($row), 'name' => (string) ($row['s_name'] ?? ''), 'email' => (string) ($row['s_email'] ?? ''));
    }
}
