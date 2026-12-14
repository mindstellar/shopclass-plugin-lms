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
 * Rebuilds a course's sections from a posted outline. Only lessons the course already holds can be placed.
 * Everything else the course keeps (state, teacher, points) is copied as it is.
 */
final class Outline
{
    /**
     * @param array<mixed> $posted [{id, title, items:[lesson ids]}, ...], titles as typed
     *
     * @throws \InvalidArgumentException when the post has too many sections or entries, or is not shaped as a list of sections
     */
    public static function apply(Course $course, array $posted, ?Store $store = null): Course
    {
        if (count($posted) > Course::MAX_SECTIONS) {
            throw new \InvalidArgumentException('A course has at most ' . Course::MAX_SECTIONS . ' sections.');
        }
        $entries = 0;
        foreach ($posted as $section) {
            if (!is_array($section) || !is_array($section['items'] ?? array())) {
                throw new \InvalidArgumentException('The outline is not a list of sections.');
            }
            $entries += count($section['items'] ?? array());
        }
        if ($entries > Course::MAX_ITEMS) {
            throw new \InvalidArgumentException('A course has at most ' . Course::MAX_ITEMS . ' lessons and quizzes.');
        }

        $held     = array_flip($course->lessonIds());
        $knownIds = array_flip(array_column($course->sections, 'id'));
        $placed   = array();
        $used     = array();
        $out      = array();
        foreach ($posted as $section) {
            $id = is_int($section['id'] ?? null) ? $section['id'] : 0;
            if ($id < 1 || !isset($knownIds[$id]) || isset($used[$id])) {
                $id = self::newId($store);
            }
            $used[$id] = true;
            $items     = array();
            foreach ($section['items'] ?? array() as $item) {
                $item = is_int($item) ? $item : (is_string($item) && ctype_digit($item) ? (int) $item : 0);
                if ($item > 0 && isset($held[$item]) && !isset($placed[$item])) {
                    $placed[$item] = true;
                    $items[]       = $item;
                }
            }
            $out[] = array('id' => $id, 'title' => self::title($section['title'] ?? ''), 'items' => $items);
        }

        $left = array_values(array_filter($course->lessonIds(), static fn (int $id): bool => !isset($placed[$id])));
        if ($left !== array()) {
            if ($out === array()) {
                $out[] = array('id' => self::newId($store), 'title' => '', 'items' => array());
            }
            $last                = count($out) - 1;
            $out[$last]['items'] = array_merge($out[$last]['items'], $left);
        }

        $next           = clone $course;
        $next->sections = $out;

        return $next;
    }

    private static function newId(?Store $store): int
    {
        return ($store ?? Plugin::store())->nextId();
    }

    private static function title(mixed $title): string
    {
        return is_string($title) ? Text::line($title, Course::MAX_TITLE) : '';
    }
}
