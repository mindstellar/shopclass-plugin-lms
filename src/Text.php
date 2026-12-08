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
}
