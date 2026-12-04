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
 * Video links: YouTube and Vimeo only. A link becomes a provider and an id, never markup.
 */
final class Video
{
    private const YOUTUBE_HOSTS = array('youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com');

    private const VIMEO_HOSTS = array('vimeo.com', 'www.vimeo.com', 'player.vimeo.com');

    private const YOUTUBE_ID = '/^[A-Za-z0-9_-]{6,20}$/';

    private const VIMEO_ID = '/^[0-9]{5,20}$/';

    /**
     * @return array{provider:string,id:string}|null null when the text is not a link to a video we embed
     */
    public static function parse(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 300 || preg_match('/[^\x21-\x7e]/', $url) || strpos($url, '\\') !== false) {
            return null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
                return null;
            }
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || !isset($parts['host'])) {
            return null;
        }
        $host = strtolower($parts['host']);
        $path = rtrim($parts['path'] ?? '', '/');
        $segs = $path === '' ? array() : explode('/', ltrim($path, '/'));
        $id   = null;
        if ($host === 'youtu.be' && count($segs) === 1) {
            $id = $segs[0];
        } elseif (in_array($host, self::YOUTUBE_HOSTS, true)) {
            if ($segs === array('watch')) {
                parse_str($parts['query'] ?? '', $query);
                $id = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (count($segs) === 2 && in_array($segs[0], array('embed', 'shorts'), true)) {
                $id = $segs[1];
            }
        }
        if ($id !== null) {
            return preg_match(self::YOUTUBE_ID, $id) ? array('provider' => 'youtube', 'id' => $id) : null;
        }
        if (in_array($host, self::VIMEO_HOSTS, true)) {
            $id = $host === 'player.vimeo.com'
                ? (count($segs) === 2 && $segs[0] === 'video' ? $segs[1] : null)
                : (count($segs) === 1 ? $segs[0] : null);
            if ($id !== null && preg_match(self::VIMEO_ID, $id)) {
                return array('provider' => 'vimeo', 'id' => $id);
            }
        }

        return null;
    }

    /**
     * Whether a stored video record has a known provider and a clean id.
     */
    public static function valid(mixed $video): bool
    {
        return is_array($video) && is_string($video['provider'] ?? null) && is_string($video['id'] ?? null)
            && preg_match($video['provider'] === 'vimeo' ? self::VIMEO_ID : self::YOUTUBE_ID, $video['id']) === 1
            && in_array($video['provider'], array('youtube', 'vimeo'), true);
    }

    /**
     * The address for an iframe, or '' when the record is damaged.
     *
     * @param array<mixed> $video
     */
    public static function embedUrl(array $video): string
    {
        if (!self::valid($video)) {
            return '';
        }

        return $video['provider'] === 'vimeo'
            ? 'https://player.vimeo.com/video/' . $video['id'] . '?dnt=1'
            : 'https://www.youtube-nocookie.com/embed/' . $video['id'];
    }
}
