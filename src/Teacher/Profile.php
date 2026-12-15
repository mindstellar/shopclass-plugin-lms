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
use mindstellar\lms\EditResult;
use mindstellar\lms\Front\TeacherPage;
use mindstellar\lms\Plugin;
use mindstellar\lms\Store;
use mindstellar\lms\Text;
use mindstellar\user\UserStore;

/**
 * What a teacher shows about themselves: a headline kept here, a photo and an About text kept on the account.
 * Texts come back in their stored form, so osc_esc_html() prints them as typed; Text::typed() gives them back for JSON.
 */
final class Profile
{
    public const GROUP = 'lms_teacher';

    public const MAX_HEADLINE = 120;

    public const MAX_ABOUT = 3000;

    /** The most live courses the public page lists. */
    public const MAX_COURSES = 48;

    /**
     * @param \Closure(int[]):array<int,array{name:string,username:string,live:bool}> $users    accounts by id
     * @param \Closure(int[]):array<int,array<string,string>>                         $infos    About texts by user id, then locale
     * @param \Closure(int):array<int,array<string,mixed>>                            $listings the public listings of one seller, as core's API shapes them
     */
    public function __construct(
        private Store $store,
        private TeacherPolicy $policy,
        private \Closure $users,
        private \Closure $infos,
        private \Closure $listings
    ) {
    }

    /** The profile that reads core and the site's database. */
    public static function real(): self
    {
        $policy = TeacherPolicy::real();

        return new self(
            Plugin::store(),
            $policy,
            self::accounts(...),
            static function (array $ids): array {
                $out = array();
                foreach (Db::select(
                    'SELECT fk_i_user_id, fk_c_locale_code, s_info FROM ' . DB_TABLE_PREFIX . 't_user_description WHERE fk_i_user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                    $ids
                ) as $row) {
                    $out[(int) $row['fk_i_user_id']][(string) $row['fk_c_locale_code']] = (string) $row['s_info'];
                }

                return $out;
            },
            static function (int $userId): array {
                $out = array();
                // The site sets the page size, so ask for pages and follow them.
                for ($number = 1; function_exists('osc_api_get') && $number <= self::MAX_COURSES && count($out) < self::MAX_COURSES; $number++) {
                    $res = osc_api_get('listings', array('user' => $userId, 'page' => $number, 'include' => 'rating'));
                    if (($res['status'] ?? 0) !== 200 || !is_array($res['body']['data'] ?? null)) {
                        break;
                    }
                    $out = array_merge($out, array_values($res['body']['data']));
                    if (empty($res['body']['links']['next'])) {
                        break;
                    }
                }

                return array_slice($out, 0, self::MAX_COURSES);
            }
        );
    }

    /**
     * The accounts a teacher page or byline names, by id. live is false for a disabled or inactive user.
     *
     * @param int[] $ids
     *
     * @return array<int,array{name:string,username:string,live:bool}>
     */
    public static function accounts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === array()) {
            return array();
        }
        $out = array();
        foreach (Db::select(
            'SELECT pk_i_id, s_name, s_username, b_enabled, b_active FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        ) as $row) {
            $out[(int) $row['pk_i_id']] = array('name' => UserStore::displayName($row), 'username' => (string) $row['s_username'], 'live' => UserStore::isLive($row));
        }

        return $out;
    }

    public function headline(int $userId): string
    {
        return $userId < 1 ? '' : $this->stored(is_array($row = $this->store->get(self::GROUP, (string) $userId)) ? $row : array());
    }

    /**
     * The headlines of these users in one read; a user with none is left out.
     *
     * @param int[] $ids
     *
     * @return array<int,string>
     */
    public function headlines(array $ids): array
    {
        $ids = $this->ids($ids);
        $out = array();
        foreach ($this->store->getMany(self::GROUP, array_map('strval', $ids)) as $key => $row) {
            $line = $this->stored(is_array($row) ? $row : array());
            if ($line !== '') {
                $out[(int) $key] = $line;
            }
        }

        return $out;
    }

    /** Saves the headline as plain text; an empty one removes it. Only a user who holds the role may have one. */
    public function saveHeadline(int $userId, string $text): EditResult
    {
        if (!$this->policy->isTeacher($userId)) {
            return EditResult::fail(EditResult::NOT_FOUND, '');
        }
        $line = Text::line($text, self::MAX_HEADLINE);
        $row  = $this->row($userId);
        unset($row['headline']);
        if ($line !== '') {
            $row['headline'] = $line;
        }
        $this->write($userId, $row);

        return EditResult::ok(EditResult::SAVED, __('Your teacher page is saved.', 'lms'), 0);
    }

    /** The teacher's own share in whole percent, or null when the site rate applies. */
    public function rate(int $userId): ?int
    {
        return $userId < 1 ? null : self::rateOf($this->row($userId));
    }

    /**
     * Own rates of these users in one read; a user on the site rate is left out.
     *
     * @param int[] $ids
     *
     * @return array<int,int>
     */
    public function rates(array $ids): array
    {
        $out = array();
        foreach ($this->store->getMany(self::GROUP, array_map('strval', $this->ids($ids))) as $key => $row) {
            $rate = self::rateOf(is_array($row) ? $row : array());
            if ($rate !== null) {
                $out[(int) $key] = $rate;
            }
        }

        return $out;
    }

    /** Saves an own share of 0 to 100, or null to go back to the site rate. Other kept keys stay. */
    public function setRate(int $userId, ?int $percent): void
    {
        if ($userId < 1) {
            return;
        }
        $row = $this->row($userId);
        unset($row['rate']);
        if ($percent !== null) {
            $row['rate'] = max(0, min(100, $percent));
        }
        $this->write($userId, $row);
    }

    /** Removes what is kept for a user who leaves. */
    public function forget(int $userId): void
    {
        if ($userId > 0) {
            $this->store->delete(self::GROUP, (string) $userId);
        }
    }

    /** The public page of the user, or '' when it would answer 404. */
    public function url(int $userId): string
    {
        $user = ($this->users)(array($userId))[$userId] ?? null;
        if ($user === null || !$user['live'] || !$this->shows($userId)) {
            return '';
        }

        return TeacherPage::url($user['username']);
    }

    /** Whether the user holds the role now or still owns a live course made as a teacher. */
    public function shows(int $userId): bool
    {
        return $this->policy->isTeacher($userId) || $this->courses($userId) !== array();
    }

    /**
     * The user's live courses made as a teacher. Only what core's listings show to anyone is read, so a draft, a course
     * waiting for review and a disabled one never appear.
     *
     * @return list<array<string,mixed>>
     */
    public function courses(int $userId): array
    {
        $mine = array_filter($this->policy->coursesOf($userId), static fn ($course): bool => $course->state !== '');
        $out  = array();
        foreach (($this->listings)($userId) as $listing) {
            $id = (int) ($listing['id'] ?? 0);
            if (isset($mine[$id]) && ($listing['ext'][Plugin::PAGE]['course']['is_course'] ?? false) === true) {
                $out[] = $listing;
            }
        }

        return $out;
    }

    /**
     * The About text of each user in the given locale, else the site's, else any: plain text, in its stored form.
     *
     * @param int[] $ids
     *
     * @return array<int,string>
     */
    public function about(array $ids, string $locale): array
    {
        $ids = $this->ids($ids);
        if ($ids === array()) {
            return array();
        }
        $site = function_exists('osc_language') ? (string) osc_language() : '';
        $out  = array();
        foreach (($this->infos)($ids) as $id => $byLocale) {
            $found = '';
            foreach (array_merge(array($locale, $site), array_keys($byLocale)) as $code) {
                $text = self::plain((string) ($byLocale[$code] ?? ''));
                if ($text !== '') {
                    $found = $text;
                    break;
                }
            }
            if ($found !== '') {
                $out[(int) $id] = $found;
            }
        }

        return $out;
    }

    /** The account facts the page needs, or null for an unknown id. @return array{name:string,username:string,live:bool}|null */
    public function user(int $userId): ?array
    {
        return $userId < 1 ? null : (($this->users)(array($userId))[$userId] ?? null);
    }

    /** Text with its tags gone and its paragraph breaks kept, in the stored form. */
    private static function plain(string $html): string
    {
        $text = (string) preg_replace('~<(script|style)\b.*?</\1>~is', '', $html);
        $text = (string) preg_replace('~</p>|<br\s*/?>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Text::store((string) preg_replace("/\n{3,}/", "\n\n", $text), self::MAX_ABOUT);
    }

    /** @return array<string,mixed> */
    private function row(int $userId): array
    {
        $row = $this->store->get(self::GROUP, (string) $userId);

        return is_array($row) ? $row : array();
    }

    /** @param array<string,mixed> $row */
    private function write(int $userId, array $row): void
    {
        if ($row === array()) {
            $this->store->delete(self::GROUP, (string) $userId);
        } else {
            $this->store->set(self::GROUP, (string) $userId, $row);
        }
    }

    /** @param array<string,mixed> $row */
    private static function rateOf(array $row): ?int
    {
        $rate = $row['rate'] ?? null;

        return is_int($rate) && $rate >= 0 && $rate <= 100 ? $rate : null;
    }

    /** @param array<string,mixed> $row */
    private function stored(array $row): string
    {
        return is_string($row['headline'] ?? null) ? Text::line(Text::typed($row['headline']), self::MAX_HEADLINE) : '';
    }

    /**
     * @param array<mixed> $ids
     *
     * @return int[]
     */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}
