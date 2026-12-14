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
use mindstellar\lms\Course;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Report;
use mindstellar\lms\KvStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\DbItemStore;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherSettings;
use mindstellar\lms\Text;
use mindstellar\user\role\UserRoleStore;

/**
 * What the Teachers screen reads: the people who hold the Teacher role or have earnings rows, one page at a time,
 * with their courses, students, month, balance and rate. Every column is one query for the whole page.
 */
final class Teachers
{
    public const PER_PAGE = 20;

    /** The escape sign of the find box's LIKE. */
    private const ESCAPE = '!';

    /**
     * The screen's address; an argument left empty is left out.
     *
     * @param array<string,int|string> $args
     */
    public static function url(array $args = array()): string
    {
        $args = array_filter($args, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== '0');

        return osc_route_admin_url(Screens::TEACHERS) . ($args === array() ? '' : '&' . http_build_query($args));
    }

    /** The address of the user's edit page. */
    public static function userUrl(int $id): string
    {
        return osc_admin_base_url(true) . '?page=users&action=edit&id=' . $id;
    }

    /**
     * The name of a user the screen lists: one who holds the Teacher role now or has earnings rows, or a deleted
     * user whose rows stay. Null for any other id.
     */
    public static function name(int $id): ?string
    {
        if ($id < 1) {
            return null;
        }
        [$held, $args] = UserRoleStore::heldClause(Role::ID);
        $row = Db::selectOne(
            'SELECT pk_i_id, s_name, s_username, ' . $held . ' AS held FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id = ?',
            array_merge($args, array($id))
        );
        if (($row === null || (int) $row['held'] !== 1) && !(new EarningStore())->hasRows($id)) {
            return null;
        }

        return $row === null ? self::gone($id) : self::nameOf($row);
    }

    /** A user's name, else the username. */
    public static function nameOf(array $row): string
    {
        $name = Text::userName($row);

        return $name !== '' ? $name : '#' . (int) ($row['pk_i_id'] ?? 0);
    }

    /** What the screen calls a deleted user whose earnings rows stay. */
    public static function gone(int $id): string
    {
        return sprintf(__('Deleted user #%d', 'lms'), $id);
    }

    /**
     * One page of teachers, by name, with the numbers of the picked month.
     *
     * @return array{month:string,months:list<string>,rows:list<array<string,mixed>>,total:int,page:int,pages:int,site:int}
     */
    public static function view(string $ym, string $find, int $page, ?Report $report = null): array
    {
        $report ??= Report::real();
        $ym      = $report->pick($ym);
        $site    = (new TeacherSettings())->share();
        [$where, $args] = self::where($find);
        $list    = 'SELECT pk_i_id, s_name, s_username, s_email, 0 AS gone FROM ' . DB_TABLE_PREFIX . 't_user WHERE ' . $where;
        if (trim($find) === '') {
            $list .= ' UNION ALL SELECT DISTINCT e.fk_i_teacher_id, \'\', \'\', \'\', 1 FROM ' . EarningStore::table() . ' e'
                . ' LEFT JOIN ' . DB_TABLE_PREFIX . 't_user u ON u.pk_i_id = e.fk_i_teacher_id WHERE u.pk_i_id IS NULL';
        }
        $total   = (int) Db::scalar('SELECT COUNT(*) FROM (' . $list . ') t', $args);
        $pages   = max(1, (int) ceil($total / self::PER_PAGE));
        $page    = max(1, min($page, $pages));
        $users   = $total === 0 ? array() : Db::select(
            'SELECT * FROM (' . $list . ') t ORDER BY gone, ' . Text::userNameSql() . ', pk_i_id LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $args
        );
        $ids     = array_map(static fn (array $u): int => (int) $u['pk_i_id'], $users);

        [$courses, $students] = self::reach($ids);
        $own      = $ids === array() ? array() : Profile::real()->rates($ids);
        $balances = $report->balances($ids);
        [$from, $to] = Report::span($ym);
        $month    = array();
        foreach ($ids === array() ? array() : (new EarningStore())->monthTotals($ids, $from, $to) as $r) {
            if ($r['kind'] === EarningStore::PAYOUT) {
                continue;
            }
            $m = $month[$r['teacher']][$r['currency']] ?? array('count' => 0, 'gross' => 0);
            $month[$r['teacher']][$r['currency']] = array(
                'count' => $m['count'] + ($r['kind'] === EarningStore::SALE ? $r['count'] : 0),
                'gross' => $m['gross'] + $r['gross'],
            );
        }

        $rows = array();
        foreach ($users as $u) {
            $id     = (int) $u['pk_i_id'];
            $rows[] = array(
                'id'       => $id,
                'name'     => (int) $u['gone'] === 1 ? self::gone($id) : self::nameOf($u),
                'gone'     => (int) $u['gone'] === 1,
                'email'    => (string) $u['s_email'],
                'courses'  => $courses[$id] ?? 0,
                'students' => $students[$id] ?? 0,
                'month'    => $month[$id] ?? array(),
                'balance'  => $balances[$id] ?? array(),
                'rate'     => $own[$id] ?? $site,
                'custom'   => isset($own[$id]),
            );
        }

        return array('month' => $ym, 'months' => $report->months(), 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'site' => $site);
    }

    /**
     * The teachers' own courses and the students in them: three queries however many teachers.
     *
     * @param list<int> $ids
     *
     * @return array{0:array<int,int>,1:array<int,int>} courses and active students, by teacher
     */
    private static function reach(array $ids): array
    {
        if ($ids === array()) {
            return array(array(), array());
        }
        $owner    = (new DbItemStore())->ownedBy($ids);
        $courses  = array();
        $students = array();
        if ($owner === array()) {
            return array($courses, $students);
        }
        $made = (new KvStore())->getMany(Course::GROUP, array_keys($owner));
        $mine = array_values(array_filter(array_keys($owner), static fn (int $item): bool => isset($made[(string) $item])));
        foreach ($mine as $item) {
            $courses[$owner[$item]] = ($courses[$owner[$item]] ?? 0) + 1;
        }
        foreach (Plugin::enrolmentStore()->countActive($mine) as $item => $n) {
            $students[$owner[(int) $item]] = ($students[$owner[(int) $item]] ?? 0) + $n;
        }

        return array($courses, $students);
    }

    /**
     * The users the screen lists, and the find box, as SQL on the user table. The find's own %, _ and ! are plain text.
     *
     * @return array{0:string,1:list<int|string>}
     */
    private static function where(string $find): array
    {
        [$held, $args] = UserRoleStore::heldClause(Role::ID);
        $sql = '(' . $held . ' OR pk_i_id IN (SELECT fk_i_teacher_id FROM ' . EarningStore::table() . '))';
        $find = trim($find);
        if ($find !== '') {
            $like = '%' . str_replace(array(self::ESCAPE, '%', '_'), array(self::ESCAPE . self::ESCAPE, self::ESCAPE . '%', self::ESCAPE . '_'), $find) . '%';
            $at   = " LIKE ? ESCAPE '" . self::ESCAPE . "'";
            $sql .= ' AND (s_name' . $at . ' OR s_username' . $at . ' OR s_email' . $at . ')';
            $args = array_merge($args, array($like, $like, $like));
        }

        return array($sql, $args);
    }
}
