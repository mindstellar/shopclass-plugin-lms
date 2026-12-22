/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/* The lesson editor: a live check of the video link and the delete confirmation. The server checks the link again on save. */
(function () {
    'use strict';

    var input = document.querySelector('[data-video-input]');
    var card = document.querySelector('[data-video-card]');
    var error = document.querySelector('[data-video-error]');
    var form = input ? input.closest('form') : document.querySelector('form');

    var YT_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];
    var VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    function parse(text) {
        text = String(text || '').trim();
        if (!text || text.length > 300 || /[^\x21-\x7e]/.test(text) || text.indexOf('\\') !== -1) {
            return null;
        }
        if (!/^https?:\/\//i.test(text)) {
            if (/^[a-z][a-z0-9+.-]*:/i.test(text)) {
                return null;
            }
            text = 'https://' + text;
        }
        var url;
        try {
            url = new URL(text);
        } catch (e) {
            return null;
        }
        if (url.username || url.password || url.port) {
            return null;
        }
        var host = url.hostname.toLowerCase();
        var segs = url.pathname.replace(/\/+$/, '').split('/').filter(Boolean);
        var id = null;
        if (host === 'youtu.be' && segs.length === 1) {
            id = segs[0];
        } else if (YT_HOSTS.indexOf(host) !== -1) {
            if (segs.length === 1 && segs[0] === 'watch') {
                id = url.searchParams.get('v');
            } else if (segs.length === 2 && (segs[0] === 'embed' || segs[0] === 'shorts')) {
                id = segs[1];
            }
        }
        if (id !== null) {
            return /^[A-Za-z0-9_-]{6,20}$/.test(id) ? {provider: 'YouTube', id: id, host: 'youtube-nocookie.com'} : null;
        }
        if (VIMEO_HOSTS.indexOf(host) !== -1) {
            var hs = url.searchParams.getAll('h');
            var hash = hs.length ? hs[hs.length - 1] : '';
            if (host === 'player.vimeo.com') {
                id = segs.length === 2 && segs[0] === 'video' ? segs[1] : null;
            } else {
                id = segs.length === 1 || segs.length === 2 ? segs[0] : null;
                if (segs.length === 2) {
                    hash = segs[1];
                }
            }
            if (id !== null && /^[0-9]{5,20}$/.test(id) && (hash === '' || /^[0-9a-f]{6,32}$/i.test(hash))) {
                return {provider: 'Vimeo', id: id, hash: hash, host: 'player.vimeo.com'};
            }
        }
        return null;
    }

    function show() {
        var text = input.value.trim();
        var video = parse(text);
        var bad = text !== '' && video === null;
        input.setAttribute('aria-invalid', bad ? 'true' : 'false');
        if (error) {
            error.hidden = !bad;
        }
        if (!card) {
            return;
        }
        var frame = card.querySelector('.lms-video-frame');
        card.classList.toggle('is-empty', video === null);
        card.querySelector('[data-video-provider]').textContent = video ? video.provider : '';
        card.querySelector('[data-video-id]').textContent = video
            ? (card.getAttribute('data-text-from') || '').replace('%s', video.id).replace('%s', video.host)
            : '';
        frame.textContent = '';
        if (video && card.hasAttribute('data-video-play')) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = card.getAttribute('data-video-play');
            button.addEventListener('click', function () {
                var player = document.createElement('iframe');
                player.title = button.textContent;
                player.allowFullscreen = true;
                player.allow = 'autoplay';
                player.src = video.provider === 'YouTube'
                    ? 'https://www.youtube-nocookie.com/embed/' + video.id + '?autoplay=1'
                    : 'https://player.vimeo.com/video/' + video.id + '?' + (video.hash ? 'h=' + video.hash + '&' : '') + 'dnt=1&autoplay=1';
                frame.replaceChildren(player);
                player.focus();
            });
            frame.appendChild(button);
        } else if (video) {
            var play = document.createElement('i');
            play.className = 'bi bi-play-fill';
            play.setAttribute('aria-hidden', 'true');
            frame.appendChild(play);
        } else {
            frame.textContent = card.getAttribute('data-text-empty') || '';
        }
    }

    if (input) {
        input.addEventListener('input', show);
        input.addEventListener('change', show);
        show();
    }

    if (form) {
        form.addEventListener('click', function (event) {
            var del = event.target.closest('[data-confirm]');
            if (del && !window.confirm(del.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    }
})();
