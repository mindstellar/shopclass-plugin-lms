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

use mindstellar\lms\Access;
use mindstellar\lms\Certificates;

/**
 * The init hook of the student pages: asks PageData or CertificatePage what the request leads to,
 * then redirects, answers 404 or keeps the data the view files print.
 */
final class Pages
{
    /** What the view files print; null on a page that has none. */
    public static ?array $view = null;

    /** @var list<string> the headers sent, since the command line keeps none */
    private static array $sent = [];

    public static function register(): void
    {
        osc_add_hook('init', [self::class, 'prepare']);
        osc_add_filter('meta_title_filter', [self::class, 'title']);
    }

    /** The init hook: only the student routes do anything. */
    public static function prepare(?int $now = null): void
    {
        $route = Routes::current();
        if ($route === Routes::CERTIFICATE || $route === Routes::CHECK) {
            self::certificate($route, $now ?? time());

            return;
        }
        if (!in_array($route, [Routes::MINE, Routes::COURSE, Routes::LESSON], true)) {
            return;
        }
        self::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $out    = PageData::resolve($route, \Params::getParamInt('id'), $userId, Access::viewerIsAdmin(), $now ?? time(), \Params::getParamString('take') === '1');
        if ($out['kind'] === 'redirect') {
            if (($out['flash'] ?? '') !== '') {
                osc_add_flash_info_message($out['flash']);
            }
            osc_redirect_to($out['to']);

            return;
        }
        if ($out['kind'] === 'not_found') {
            self::notFound();
        }
        self::$view = $out['view'];
        if ($out['view'] !== null) {
            if ($route === Routes::LESSON) {
                // The redirect after the mark that finished the course carries finished=1.
                self::$view['finished'] = $out['view']['completed'] && \Params::getParamString('finished') === '1';
            }
            CourseBox::assets(false);
        }
    }

    /** The printable certificate and the public check of a code. */
    private static function certificate(string $route, int $now): void
    {
        self::noStore();
        if ($route === Routes::CHECK) {
            // The address holds the code: no search engine lists it and no link passes it on.
            self::send('X-Robots-Tag: noindex, nofollow');
            self::send('Referrer-Policy: no-referrer');
            $out = CertificatePage::check(\Params::getParamString('code'), $now);
        } else {
            $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
            $out    = CertificatePage::sheet(\Params::getParamInt('id'), $userId, Access::viewerIsAdmin(), $now);
        }
        if ($out['kind'] === 'redirect') {
            osc_redirect_to($out['to']);

            return;
        }
        if ($out['kind'] === 'not_found') {
            self::notFound();
        }
        if ($out['kind'] === 'busy') {
            http_response_code(429);
            self::send('Retry-After: ' . Certificates::WINDOW);
        }
        self::$view = $out['view'];
        $base       = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        osc_register_style('lms-certificate', osc_asset_url_versioned($base . 'certificate.css'));
        osc_enqueue_style('lms-certificate');
        if ($route === Routes::CERTIFICATE) {
            CourseBox::assets(false);
        }
    }

    /** The meta_title_filter filter: the browser names a saved PDF after the page title. */
    public static function title(mixed $text): mixed
    {
        $page = self::$view['page'] ?? '';
        if ($page === 'check') {
            return __('Certificate check', 'lms') . ' - ' . osc_page_title();
        }

        /* translators: %s: a course title */
        return $page === 'certificate' ? sprintf(__('Certificate · %s', 'lms'), self::$view['course']) . ' - ' . osc_page_title() : $text;
    }

    /** Marks the response private; a signed-in student's page is never kept by a cache. */
    public static function noStore(): void
    {
        self::send('Cache-Control: private, no-store');
    }

    private static function send(string $header): void
    {
        self::$sent[] = $header;
        if (!headers_sent()) {
            header($header);
        }
    }

    /**
     * The headers sent since the last call, then forgets them.
     *
     * @return list<string>
     */
    public static function takeSent(): array
    {
        [$sent, self::$sent] = [self::$sent, []];

        return $sent;
    }

    /** The theme's 404 page with the 404 status; ends the request. */
    public static function notFound(): never
    {
        \Rewrite::getInstance()->set_location('error');
        http_response_code(404);
        osc_current_web_theme_path(osc_locate_template(['404.php'], '404'));
        exit;
    }
}
