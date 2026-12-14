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

use mindstellar\currency\CurrencyService;
use mindstellar\database\Db;
use mindstellar\lms\Course;
use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Report;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\KvStore;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherSettings;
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

    /** The month as a name, like "December 2026". */
    public static function monthLabel(string $ym): string
    {
        return PageData::date((int) gmmktime(12, 0, 0, (int) substr($ym, 5, 2), 15, (int) substr($ym, 0, 4)), 'F Y');
    }

    /** An amount for people, like "€412.30" or "−€4.20". */
    public static function money(int $micros, string $currency): string
    {
        return CurrencyService::make()->money($micros, $currency, false, true);
    }

    /** An amount as the plain number a form takes, in the currency's decimals. */
    public static function plain(int $micros, string $currency): string
    {
        return \mindstellar\currency\Money::fromMicros($micros, CurrencyService::make()->decimals($currency));
    }

    /** The address of the user's edit page. */
    public static function userUrl(int $id): string
    {
        return osc_admin_base_url(true) . '?page=users&action=edit&id=' . $id;
    }

    /**
     * Whether the user is one the screen lists: holds the Teacher role now, or has earnings rows.
     */
    public static function listed(int $id): bool
    {
        if ($id < 1) {
            return false;
        }
        [$held, $args] = UserRoleStore::heldClause(Role::ID);

        return Db::selectOne(
            'SELECT 1 AS x FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id = ? AND (' . $held . ' OR pk_i_id IN (SELECT fk_i_teacher_id FROM ' . EarningStore::table() . '))',
            array_merge(array($id), $args)
        ) !== null;
    }

    /** The name of a user the screen lists, or null for any other id. */
    public static function name(int $id): ?string
    {
        if (!self::listed($id)) {
            return null;
        }
        $row = Db::selectOne('SELECT pk_i_id, s_name, s_username, s_email FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id = ?', array($id));

        return $row === null ? null : self::nameOf($row);
    }

    /** A user's name, else the username, else the e-mail. */
    public static function nameOf(array $row): string
    {
        foreach (array('s_name', 's_username', 's_email') as $key) {
            if (trim((string) ($row[$key] ?? '')) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '#' . (int) ($row['pk_i_id'] ?? 0);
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
        $table   = DB_TABLE_PREFIX . 't_user';
        $total   = (int) Db::scalar('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where, $args);
        $pages   = max(1, (int) ceil($total / self::PER_PAGE));
        $page    = max(1, min($page, $pages));
        $users   = $total === 0 ? array() : Db::select(
            'SELECT pk_i_id, s_name, s_username, s_email FROM ' . $table . ' WHERE ' . $where
            . ' ORDER BY COALESCE(NULLIF(s_name, \'\'), s_username), pk_i_id LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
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
                'name'     => self::nameOf($u),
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
        $owner = array();
        foreach (Db::select(
            'SELECT pk_i_id, fk_i_user_id FROM ' . DB_TABLE_PREFIX . 't_item WHERE fk_i_user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        ) as $row) {
            $owner[(int) $row['pk_i_id']] = (int) $row['fk_i_user_id'];
        }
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
