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
 * Plain text an admin types: titles, questions, answers, names. It is stored with &, < and > as entities,
 * so osc_esc_html(), which keeps entities, prints it as typed. Anything but HTML needs typed().
 */
final class Text
{
    /** Typed text in its stored form: trimmed, no control characters, cut at $max typed characters. Line breaks stay. */
    public static function store(string $typed, int $max): string
    {
        $text = str_replace(array("\r\n", "\r"), "\n", mb_scrub($typed, 'UTF-8'));
        $text = trim((string) preg_replace('/[^\P{Cc}\n\t]/u', '', $text));

        return htmlspecialchars(rtrim(mb_substr($text, 0, $max, 'UTF-8')), ENT_NOQUOTES, 'UTF-8');
    }

    /** The same on one line: every run of white space is one space. */
    public static function line(string $typed, int $max): string
    {
        return self::store((string) preg_replace('/\s+/u', ' ', mb_scrub($typed, 'UTF-8')), $max);
    }

    /** Stored text as it was typed, for JSON, the API and comparing. */
    public static function typed(string $stored): string
    {
        return html_entity_decode($stored, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * A user's shown name: the name, else the username.
     *
     * @param array<string,mixed> $row a user row with s_name and s_username
     */
    public static function userName(array $row): string
    {
        $name = trim((string) ($row['s_name'] ?? ''));

        return $name !== '' ? $name : trim((string) ($row['s_username'] ?? ''));
    }

    /** The same rule in SQL, for sorting and finding. $alias is the user table's alias with its dot, or empty. */
    public static function userNameSql(string $alias = ''): string
    {
        return "COALESCE(NULLIF({$alias}s_name, ''), {$alias}s_username)";
    }

    /** The first letters of a name's first two words, in capitals. */
    public static function initials(string $name): string
    {
        $out = '';
        foreach (array_slice(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: array(), 0, 2) as $word) {
            $out .= mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8');
        }

        return $out;
    }
}
