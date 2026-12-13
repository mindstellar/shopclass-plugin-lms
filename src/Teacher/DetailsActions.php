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

use mindstellar\currency\Money;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\Editor;
use mindstellar\lms\EditResult;
use mindstellar\lms\Front\Pages as FrontPages;

/**
 * The post of the course details form and what the form shows. It reads the request and hands it to CourseDetails;
 * every rule about who may change which course lives there.
 */
final class DetailsActions
{
    /** The session key that carries the typed values and errors of a refused form back to its page. */
    private const KEPT = 'lms_teach_form';

    /** Replaces core's CSRF check in tests: fn(): void. */
    public static ?\Closure $csrf = null;

    /** Replaces the service in tests. */
    public static ?CourseDetails $details = null;

    /** Replaces is_uploaded_file() in tests: fn(string $path): bool. */
    public static ?\Closure $uploaded = null;

    public static function register(): void
    {
        osc_add_hook(Routes::COURSE_SAVE, array(self::class, 'handle'));
        osc_add_hook('init', array(self::class, 'script'));
    }

    /** The init hook: the details page loads its script and its styles. */
    public static function script(): void
    {
        if (Routes::current() !== Routes::COURSE) {
            return;
        }
        $base = osc_plugin_url(dirname(__DIR__, 2) . '/index.php') . 'assets/';
        osc_register_script('lms-teach-course', osc_asset_url_versioned($base . 'teach-course.js'));
        osc_enqueue_script('lms-teach-course');
        osc_register_style('lms-teach-details', osc_asset_url_versioned($base . 'teach-details.css'));
        osc_enqueue_style('lms-teach-details');
    }

    /** The teach/course/save route: saves the form, then goes to the details page. */
    public static function handle(): void
    {
        FrontPages::noStore();
        $userId = osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
        $post   = array();
        foreach (array('id', 'title', 'category', 'price', 'learn', 'certificate') as $key) {
            $post[$key] = \Params::getParamString($key, false, false, false);
        }
        $post['description'] = \Params::getParamString('description', false, false, false);
        $out                 = self::submit(strtoupper((string) \Params::getServerParam('REQUEST_METHOD')), $userId, $post, \Params::getFiles('photo'));
        if ($out['kind'] === 'not_found') {
            FrontPages::notFound();
        }
        if (isset($out['keep'])) {
            \Session::getInstance()->_set(self::KEPT, $out['keep']);
        }
        if (($out['flash'] ?? '') !== '') {
            osc_add_flash_ok_message($out['flash']);
        }
        if (($out['warn'] ?? '') !== '') {
            osc_add_flash_warning_message($out['warn']);
        }
        osc_redirect_to($out['to']);
    }

    /**
     * What a post of the details form leads to. Only a teacher gets past the role check, and the service
     * answers not_found for any course that is not the teacher's own draft.
     *
     * @param array<string,string> $post the posted fields, untrusted
     * @param array<string,mixed>  $file the photo in the $_FILES shape
     *
     * @return array{kind:string,to?:string,flash?:string,warn?:string,keep?:array<string,mixed>} kind is "redirect" or "not_found"
     */
    public static function submit(string $method, int $userId, array $post, array $file = array()): array
    {
        if ($method !== 'POST') {
            return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSES));
        }
        self::$csrf !== null ? (self::$csrf)() : osc_csrf_check();
        if ($userId < 1) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url(Routes::url(Routes::COURSES)));
        }
        if (!Pages::policy()->isTeacher($userId)) {
            return array('kind' => 'not_found');
        }
        $id                   = max(0, (int) ($post['id'] ?? 0));
        [$photo, $photoError] = self::photo($file);
        $in                   = array(
            'title'       => (string) ($post['title'] ?? ''),
            'description' => (string) ($post['description'] ?? ''),
            'category'    => (int) ($post['category'] ?? 0),
            'price'       => (string) ($post['price'] ?? ''),
            'learn'       => (string) ($post['learn'] ?? ''),
            'certificate' => ($post['certificate'] ?? '') === '1',
            'photo'       => $photo,
        );
        $details = self::$details ?? CourseDetails::real();
        $by      = Editor::teacher($userId);
        try {
            $result = $id > 0 ? $details->save($by, $id, $in) : $details->create($by, $in);
        } finally {
            if ($photo !== null) {
                @unlink($photo);
            }
        }
        if ($result->code === EditResult::NOT_FOUND) {
            return array('kind' => 'not_found');
        }
        if (!$result->ok) {
            $errors = $result->errors !== array() ? $result->errors : array('' => $result->message);
            if ($photoError !== '') {
                $errors['photo'] ??= $photoError;
            }

            return array('kind' => 'redirect', 'to' => Routes::url(Routes::COURSE, array('id' => $id)), 'keep' => array(
                'id'     => $id,
                'values' => array_diff_key($in, array('photo' => 1)),
                'errors' => $errors,
            ));
        }

        return array(
            'kind'  => 'redirect',
            'to'    => Routes::url(Routes::COURSE, array('id' => $result->courseId)),
            'flash' => $result->message,
            'warn'  => (string) ($result->errors['photo'] ?? $photoError),
        );
    }

    /**
     * What the details page shows for a course (0 is a new one), or null when the teacher may not open it. Values the
     * teacher typed in a refused form win over the stored ones and are shown once.
     *
     * @return array<string,mixed>|null
     */
    public static function form(int $id, int $userId): ?array
    {
        $kept = self::kept($id);
        if ($id > 0) {
            $stored = (self::$details ?? CourseDetails::real())->read(Editor::teacher($userId), $id);
            if ($stored === null) {
                return null;
            }
        } else {
            $stored = array(
                'title' => '', 'description' => '', 'category' => 0, 'price' => '', 'learn' => '', 'certificate' => true,
                'state' => '', 'photo' => '', 'currency' => (string) osc_currency(), 'share' => (new TeacherSettings())->share(),
            );
        }
        $values = array_intersect_key((array) ($kept['values'] ?? array()), $stored) + $stored;
        $code   = (string) $stored['currency'];

        return array(
            'id'          => $id,
            'title'       => (string) $values['title'],
            'description' => (string) osc_sanitize_html((string) $values['description']),
            'category'    => (int) $values['category'],
            'price'       => self::plainPrice((string) $values['price']),
            'learn'       => (string) $values['learn'],
            'certificate' => (bool) $values['certificate'],
            'photo'       => (string) $stored['photo'],
            'currency'    => $code,
            'decimals'    => Money::decimals($code === '' ? null : $code),
            'share'       => (int) $stored['share'],
            'amount'      => self::amount((string) $values['price'], (int) $stored['share'], $code),
            'categories'  => (new TeacherSettings())->categories(),
            'errors'      => (array) ($kept['errors'] ?? array()),
            'action'      => Routes::url(Routes::COURSE_SAVE),
            'outline'     => $id > 0 ? Routes::url(Routes::OUTLINE, array('id' => $id)) : '',
            'list'        => Routes::url(Routes::COURSES),
        );
    }

    /** The stash of the last refused form for this course, taken out of the session. */
    private static function kept(int $id): array
    {
        $session = \Session::getInstance();
        $kept    = $session->_get(self::KEPT);
        if ($kept === '' || $kept === null) {
            return array();
        }
        $session->_drop(self::KEPT);

        return is_array($kept) && (int) ($kept['id'] ?? -1) === $id ? $kept : array();
    }

    /** A stored price as typed: "35.00" is shown as 35. */
    private static function plainPrice(string $price): string
    {
        return str_contains($price, '.') ? rtrim(rtrim($price, '0'), '.') : $price;
    }

    /** What the teacher earns from a price, ready to print, or '' with no usable price. */
    private static function amount(string $price, int $share, string $code): string
    {
        $micros = trim($price) === '' ? null : Money::parse($price);
        if ($micros === null || $micros <= 0) {
            return '';
        }

        return Money::format((int) round($micros * $share / 100), $code, Money::decimals($code === '' ? null : $code));
    }

    /**
     * The uploaded photo's path, or '' with a reason when the upload failed. Core checks its type and size later.
     *
     * @param array<string,mixed> $file
     *
     * @return array{0:?string,1:string}
     */
    private static function photo(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($file === array() || $error === UPLOAD_ERR_NO_FILE) {
            return array(null, '');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return array(null, _m('One of the files you tried to upload exceeds the maximum size'));
        }
        $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $ok   = $error === UPLOAD_ERR_OK && $path !== '' && (self::$uploaded !== null ? (self::$uploaded)($path) : is_uploaded_file($path));
        // Core reads the type from the file's name, and PHP's temporary name has none, so the photo is copied under the typed one.
        $ext  = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)));
        $copy = $ok ? sys_get_temp_dir() . '/lms-photo-' . bin2hex(random_bytes(8)) . ($ext !== '' ? '.' . substr($ext, 0, 5) : '') : '';
        if ($ok && @copy($path, $copy)) {
            return array($copy, '');
        }

        return array(null, __('The photo could not be uploaded. Try again.', 'lms'));
    }
}
