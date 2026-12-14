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

use mindstellar\lms\Front\Pages as FrontPages;

/**
 * The post of the headline form on the Teaching home. It always saves the signed-in teacher's own headline.
 */
final class ProfileActions
{
    /** @param \Closure():void $csrf core's token check */
    public function __construct(private Profile $profile, private \Closure $csrf)
    {
    }

    public static function real(): self
    {
        return new self(Profile::real(), static fn () => osc_csrf_check());
    }

    public static function register(): void
    {
        osc_add_hook(Routes::PROFILE_SAVE, array(self::class, 'handle'));
    }

    /** The learn/teach/profile/save route. */
    public static function handle(): void
    {
        FrontPages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $out    = self::real()->submit(strtoupper((string) \Params::getServerParam('REQUEST_METHOD')), $userId, \Params::getParamString('headline', false, false, false));
        if ($out['kind'] === 'not_found') {
            FrontPages::notFound();
        }
        if (($out['flash'] ?? '') !== '') {
            osc_add_flash_ok_message($out['flash']);
        }
        osc_redirect_to($out['to']);
    }

    /**
     * What a post of the headline form leads to. Anyone who is not a teacher gets not_found.
     *
     * @return array{kind:string,to?:string,flash?:string} kind is "redirect" or "not_found"
     */
    public function submit(string $method, int $userId, string $headline): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => Routes::url(Routes::HOME));
        }
        ($this->csrf)();
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url(Routes::url(Routes::HOME)));
        }
        $result = $this->profile->saveHeadline($userId, $headline);
        if (!$result->ok) {
            return array('kind' => 'not_found');
        }

        return array('kind' => 'redirect', 'to' => Routes::url(Routes::HOME), 'flash' => $result->message);
    }
}
