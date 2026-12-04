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

use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Syllabus;
use mindstellar\user\UserStore;

/**
 * What the printable certificate and the public check lead to, and the data their view files print.
 */
final class CertificatePage
{
    /** The code a sample shows; no seat can hold it. */
    public const SAMPLE_CODE = '0000000000000000';

    /** @var (\Closure(int): ?string)|null replaces the account lookup in tests */
    public static ?\Closure $nameOf = null;

    /**
     * The certificate of the signed-in student, or a sample for an admin with no such seat.
     *
     * @return array{kind:string,to?:string,view?:array<string,mixed>} kind is view, redirect or not_found
     */
    public static function sheet(int $itemId, int $userId, bool $admin, int $now): array
    {
        if ($userId < 1 && !$admin) {
            return array('kind' => 'redirect', 'to' => (string) osc_user_login_url(Certificates::sheetUrl($itemId)));
        }
        $course = $itemId > 0 ? Plugin::courses()->find($itemId) : null;
        $title  = $course === null ? null : (Products::find($itemId)['title'] ?? null);
        if ($course === null || $title === null) {
            return array('kind' => 'not_found');
        }
        $seat = $userId > 0 ? Plugin::enrolments()->active($userId, $itemId) : null;
        if (Certificates::available($seat, $course)) {
            $name = self::name($userId);
            if ($name === null) {
                return array('kind' => 'not_found');
            }
            if ($seat->certCode === null) {
                $seat = Certificates::issue($seat);
            }
            if ($seat === null || $seat->certCode === null || $seat->completedAt === null) {
                return array('kind' => 'not_found');
            }

            return array('kind' => 'view', 'view' => self::sheetView($course, $title, $name, $seat->certCode, $seat->completedAt, false));
        }
        if ($admin && $course->certificate) {
            return array('kind' => 'view', 'view' => self::sheetView($course, $title, __('Student name', 'lms'), self::SAMPLE_CODE, $now, true));
        }

        return array('kind' => 'not_found');
    }

    /**
     * What a certificate code says to anyone who has it. Only wrong codes count against the limit.
     *
     * @return array{kind:string,view?:array<string,mixed>} kind is view, not_found or busy
     */
    public static function check(string $code, int $now): array
    {
        if (Certificates::limited()) {
            return array('kind' => 'busy', 'view' => array('page' => 'check', 'status' => 'busy'));
        }
        $found = Certificates::find($code);
        if ($found['status'] === Certificates::NONE || $found['seat'] === null) {
            Certificates::miss();

            return array('kind' => 'not_found');
        }
        $seat  = $found['seat'];
        $title = Products::find($seat->itemId)['title'] ?? null;
        $name  = self::name($seat->userId);
        if ($title === null || $name === null || $seat->certCode === null || $seat->completedAt === null) {
            return array('kind' => 'not_found');
        }

        return array('kind' => 'view', 'view' => array('page' => 'check', 'status' => $found['status']) + self::facts($title, $name, $seat->certCode, $seat->completedAt));
    }

    /** @return array<string,mixed> */
    private static function sheetView(Course $course, string $title, string $name, string $code, int $completedAt, bool $sample): array
    {
        $totals = Syllabus::of($course, Plugin::lessons()->many($course->lessonIds()))['totals'];
        // An unticked box is stored as 0; nothing stored is the default, on.
        $counts = (string) osc_get_preference('show_counts', Plugin::PAGE);

        return array(
            'page'       => 'certificate',
            'sample'     => $sample,
            'signedBy'   => trim((string) osc_get_preference('signed_by', Plugin::PAGE)),
            'signerRole' => trim((string) osc_get_preference('signer_role', Plugin::PAGE)),
            'counts'     => $counts === '0' ? null : array('lessons' => $totals['lessons'], 'quizzes' => $totals['quizzes']),
            'hasQuiz'    => $totals['quizzes'] > 0,
            'mineUrl'    => Routes::url(Routes::MINE),
            'checkAt'    => self::printed(Certificates::checkUrl($code), $code),
        ) + self::facts($title, $name, $code, $completedAt, $sample);
    }

    /** The check address as the sheet prints it: no scheme and no code, which gets a line of its own. */
    public static function printed(string $url, string $code): string
    {
        $address = (string) preg_replace('~^[a-z]+://~i', '', $url);
        if (str_ends_with($address, '/' . $code)) {
            return substr($address, 0, -strlen($code) - 1);
        }

        return str_ends_with($address, '=' . $code) ? substr($address, 0, -strlen($code)) : $address;
    }

    /**
     * The facts both pages print. A sample has no check link.
     *
     * @return array{school:string,logo:string,student:string,course:string,completed:string,code:string,checkUrl:string}
     */
    private static function facts(string $title, string $name, string $code, int $completedAt, bool $sample = false): array
    {
        $school = trim((string) osc_get_preference('school_name', Plugin::PAGE));

        return array(
            'school'    => $school !== '' ? $school : (string) osc_page_title(),
            'logo'      => (string) osc_settings_image_url(Plugin::PAGE, 'logo'),
            'student'   => $name,
            'course'    => $title,
            'completed' => PageData::date($completedAt, 'j F Y'),
            'code'      => $code,
            'checkUrl'  => $sample ? '' : Certificates::checkUrl($code),
        );
    }

    /** The account's name as it is now; null when the account is gone. */
    private static function name(int $userId): ?string
    {
        if (self::$nameOf !== null) {
            return (self::$nameOf)($userId);
        }
        $user = UserStore::find($userId);

        return $user === null ? null : UserStore::displayName($user);
    }
}
