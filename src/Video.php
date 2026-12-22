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

    private const VIMEO_HASH = '/^[0-9a-f]{6,32}$/i';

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
            // An unlisted video carries a hash: vimeo.com/<id>/<hash> or player.vimeo.com/video/<id>?h=<hash>.
            parse_str($parts['query'] ?? '', $query);
            $hash = is_string($query['h'] ?? null) ? $query['h'] : '';
            if ($host === 'player.vimeo.com') {
                $id = count($segs) === 2 && $segs[0] === 'video' ? $segs[1] : null;
            } else {
                $id = in_array(count($segs), array(1, 2), true) ? $segs[0] : null;
                if (count($segs) === 2) {
                    $hash = $segs[1];
                }
            }
            if ($id === null || !preg_match(self::VIMEO_ID, $id)) {
                return null;
            }
            if ($hash === '') {
                return array('provider' => 'vimeo', 'id' => $id);
            }

            return preg_match(self::VIMEO_HASH, $hash) ? array('provider' => 'vimeo', 'id' => $id, 'hash' => $hash) : null;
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
            && in_array($video['provider'], array('youtube', 'vimeo'), true)
            && (!isset($video['hash']) || ($video['provider'] === 'vimeo' && is_string($video['hash']) && preg_match(self::VIMEO_HASH, $video['hash']) === 1));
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

        if ($video['provider'] === 'youtube') {
            return 'https://www.youtube-nocookie.com/embed/' . $video['id'];
        }

        return 'https://player.vimeo.com/video/' . $video['id'] . '?' . (isset($video['hash']) ? 'h=' . $video['hash'] . '&' : '') . 'dnt=1';
    }

    /**
     * The link an editor sees for a stored record, which parse() reads back to the same record.
     *
     * @param array{provider:string,id:string,hash?:string} $video
     */
    public static function link(array $video): string
    {
        if ($video['provider'] === 'youtube') {
            return 'https://www.youtube.com/watch?v=' . $video['id'];
        }

        return 'https://vimeo.com/' . $video['id'] . (isset($video['hash']) ? '/' . $video['hash'] : '');
    }
}
