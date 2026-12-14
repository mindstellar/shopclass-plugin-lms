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

use mindstellar\lms\Plugin;

/**
 * Editing, earnings and categories for teacher-owned courses.
 */
final class TeacherSettings
{
    public const DEFAULT_SHARE = 70;

    /** @var callable|null returns the site's enabled category tree, as Category::toTree() does */
    private $tree;

    /** @param callable|null $tree replaces core's category tree in tests */
    public function __construct(?callable $tree = null)
    {
        $this->tree = $tree;
    }

    public function immediate(): bool
    {
        return osc_get_preference('teacher_live_edits', Plugin::PAGE) === 'live';
    }

    /** The teacher's share in percent. A stored value out of range reads as the default. */
    public function share(): int
    {
        $stored = trim((string) osc_get_preference('teacher_share_percent', Plugin::PAGE));

        return self::shareError($stored) === null && $stored !== '' ? (int) $stored : self::DEFAULT_SHARE;
    }

    /**
     * The categories a teacher may pick, id => name, in tree order. A ticked category that is
     * disabled or gone is left out; nothing ticked offers every enabled one. $keep is a draft's own
     * category, offered while it is enabled even when it is no longer ticked.
     *
     * @return array<int,string>
     */
    public function categories(int $keep = 0): array
    {
        $all    = $this->everyCategory();
        $ticked = self::ticked();
        if ($ticked === array()) {
            return $all;
        }

        return array_intersect_key($all, array_flip(array_merge($ticked, array($keep))));
    }

    public function allows(int $categoryId, int $keep = 0): bool
    {
        return isset($this->categories($keep)[$categoryId]);
    }

    /**
     * Every enabled category, id => name, for the settings page.
     *
     * @return array<int,string>
     */
    public function everyCategory(): array
    {
        return $this->flatten((array) ($this->tree === null ? \Category::getInstance()->toTree() : ($this->tree)()));
    }

    /**
     * How deep each enabled category sits, id => 0 for a top category, for indenting the settings list.
     *
     * @return array<int,int>
     */
    public function depths(): array
    {
        $out  = array();
        $walk = static function (array $nodes, int $depth) use (&$walk, &$out): void {
            foreach ($nodes as $node) {
                $out[(int) $node['pk_i_id']] = $depth;
                if (!empty($node['categories']) && is_array($node['categories'])) {
                    $walk($node['categories'], $depth + 1);
                }
            }
        };
        $walk((array) ($this->tree === null ? \Category::getInstance()->toTree() : ($this->tree)()), 0);

        return $out;
    }

    /**
     * The ticked ids as saved, whether or not they are still enabled.
     *
     * @return int[]
     */
    public static function ticked(): array
    {
        return self::ids((string) osc_get_preference('teacher_category_ids', Plugin::PAGE));
    }

    /** The error for a typed share, or null when it is a whole number from 0 to 100 (or empty: the default applies). */
    public static function shareError(string $typed): ?string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}$/', $typed) !== 1 || (int) $typed > 100) {
            return __('Enter a number from 0 to 100.', 'lms');
        }

        return null;
    }

    /**
     * What the saved list becomes: the posted ids that are enabled categories, as "5,9".
     *
     * @param array<int|string,mixed> $posted
     * @param int[]                   $valid
     */
    public static function listFrom(array $posted, array $valid): string
    {
        $keep = array();
        foreach ($posted as $one) {
            if (is_scalar($one) && preg_match('/^\d+$/', (string) $one) === 1 && in_array((int) $one, $valid, true)) {
                $keep[(int) $one] = true;
            }
        }
        ksort($keep);

        return implode(',', array_keys($keep));
    }

    /** @return int[] */
    private static function ids(string $csv): array
    {
        $ids = array();
        foreach (explode(',', $csv) as $one) {
            if (preg_match('/^\d+$/', trim($one)) === 1 && (int) $one > 0) {
                $ids[(int) $one] = (int) $one;
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     *
     * @return array<int,string>
     */
    private function flatten(array $nodes): array
    {
        $out = array();
        foreach ($nodes as $node) {
            $out[(int) $node['pk_i_id']] = (string) ($node['s_name'] ?? '');
            if (!empty($node['categories']) && is_array($node['categories'])) {
                $out += $this->flatten($node['categories']);
            }
        }

        return $out;
    }
}
