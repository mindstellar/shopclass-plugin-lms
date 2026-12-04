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

namespace mindstellar\lms\Front;

/**
 * The progress bar, its "8 of 24 done" label and a row's tick, in the one shape every page prints.
 */
final class ProgressBar
{
    /** The mark a lesson row starts with: locked, done or not done. */
    public static function tick(bool $locked, bool $done): string
    {
        [$class, $label] = match (true) {
            $locked => array('is-locked', __('Locked', 'lms')),
            $done   => array('is-done', __('Done', 'lms')),
            default => array('is-todo', __('Not done', 'lms')),
        };

        return '<i class="lms-st ' . $class . '" role="img" aria-label="' . osc_esc_html($label) . '"></i>';
    }

    /** The bar. With $live it carries data-lms-bar, which the page script moves after a mark. */
    public static function bar(int $percent, bool $live = false): string
    {
        $percent = max(0, min(100, $percent));

        return '<div class="lms-progress" role="progressbar" aria-valuenow="' . $percent . '" aria-valuemin="0" aria-valuemax="100" aria-label="'
            . osc_esc_html(__('Course progress', 'lms')) . '"' . ($live ? ' data-lms-bar' : '') . '><i style="width:' . $percent . '%"></i></div>';
    }

    /**
     * "8 of 24 done" as safe HTML. $wrap is a tag with its attributes ("b data-lms-count") put
     * around the first number, for the page script to rewrite.
     */
    public static function label(int $done, int $total, string $wrap = ''): string
    {
        /* translators: 1: lessons done, 2: lessons in the course or section */
        return self::counts(__('%1$s of %2$d done', 'lms'), $done, $total, $wrap);
    }

    /** "8 of 24": the label for a narrow top bar. */
    public static function short(int $done, int $total, string $wrap = ''): string
    {
        /* translators: 1: lessons done, 2: lessons in the course */
        return self::counts(__('%1$s of %2$d', 'lms'), $done, $total, $wrap);
    }

    private static function counts(string $text, int $done, int $total, string $wrap): string
    {
        $total = max(0, $total);
        $done  = (string) max(0, min($done, $total));
        if ($wrap !== '') {
            $done = '<' . $wrap . '>' . $done . '</' . strtok($wrap, ' ') . '>';
        }

        return sprintf(osc_esc_html($text), $done, $total);
    }
}
