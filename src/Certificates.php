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

use mindstellar\database\DbException;
use mindstellar\lms\Front\Routes;
use mindstellar\security\ActionThrottle;

/**
 * The certificate of a completed seat: its code, whether it stands, its two addresses and the limit on checks.
 */
final class Certificates
{
    public const VALID = 'valid';

    public const REVOKED = 'revoked';

    public const NONE = 'none';

    /** The counter of wrong checks, per address. */
    public const THROTTLE = 'lms_cert_check';

    /** Checks an address may get wrong in an hour when the setting is not saved. */
    public const DEFAULT_LIMIT = 30;

    /** Seconds the limit counts over. */
    public const WINDOW = 3600;

    /** How often a code that another row already holds is drawn again. */
    private const TRIES = 3;

    /** @var (\Closure(): string)|null replaces the random code in tests */
    public static ?\Closure $generator = null;

    /** @var (\Closure(string, int, int): bool)|null replaces core's throttle read in tests */
    public static ?\Closure $exceeded = null;

    /** @var (\Closure(string, int): void)|null replaces core's throttle count in tests */
    public static ?\Closure $record = null;

    public static function newCode(): string
    {
        return self::$generator !== null ? (self::$generator)() : bin2hex(random_bytes(8));
    }

    /**
     * Give a completed seat its code under the row lock; a seat that has one keeps it. Null when the
     * row is gone or not completed.
     */
    public static function issue(Enrolment $seat): ?Enrolment
    {
        for ($try = 1; ; $try++) {
            $code = self::newCode();
            try {
                $row = Plugin::enrolmentStore()->locked($seat->id, static function (Enrolment $row) use ($code): ?array {
                    if ($row->completedAt === null || $row->certCode !== null) {
                        return null;
                    }

                    return array('progress' => $row->progress, 'done' => $row->done, 'completedAt' => $row->completedAt, 'certCode' => $code);
                });

                return $row !== null && $row->completedAt !== null ? $row : null;
            } catch (DbException $e) {
                // Another seat holds this code: draw a new one.
                if ((int) $e->getCode() !== DbEnrolmentStore::DUPLICATE || $try >= self::TRIES) {
                    throw $e;
                }
            }
        }
    }

    /** valid, revoked (the seat was taken away) or none. */
    public static function status(?Enrolment $seat, ?Course $course): string
    {
        if ($seat === null || $course === null || !$course->certificate || $course->itemId !== $seat->itemId
            || $seat->completedAt === null || $seat->certCode === null
        ) {
            return self::NONE;
        }

        return $seat->isActive() ? self::VALID : self::REVOKED;
    }

    /**
     * The certificate behind a code someone typed or followed. A code of the wrong shape is not looked up.
     *
     * @return array{status:string,seat:?Enrolment,course:?Course} seat and course are null when the status is none
     */
    public static function find(string $code): array
    {
        $code = strtolower($code);
        $seat = preg_match('/^[0-9a-f]{16}\z/', $code) === 1 ? Plugin::enrolmentStore()->byCode($code) : null;
        if ($seat !== null) {
            $course = Plugin::courses()->find($seat->itemId);
            $status = self::status($seat, $course);
            if ($status !== self::NONE) {
                return array('status' => $status, 'seat' => $seat, 'course' => $course);
            }
        }

        return array('status' => self::NONE, 'seat' => null, 'course' => null);
    }

    /** May this seat's student open the certificate; the code is issued on that page when it is missing. */
    public static function available(?Enrolment $seat, ?Course $course): bool
    {
        return $seat !== null && $course !== null && $course->certificate && $course->itemId === $seat->itemId
            && $seat->isActive() && $seat->completedAt !== null;
    }

    /** The certificate address of a seat whose student may open it, else ''. */
    public static function urlFor(?Enrolment $seat, ?Course $course): string
    {
        return $seat !== null && self::available($seat, $course) ? self::sheetUrl($seat->itemId) : '';
    }

    /** The printable certificate of a course, for the signed-in student. */
    public static function sheetUrl(int $itemId): string
    {
        return Routes::url(Routes::CERTIFICATE, array('id' => $itemId));
    }

    /** The public address that says whether the certificate stands. */
    public static function checkUrl(string $code): string
    {
        return Routes::url(Routes::CHECK, array('code' => $code));
    }

    /** Has this address used up its wrong checks for the hour. */
    public static function limited(): bool
    {
        $max = self::limit();
        if ($max < 1) {
            return false;
        }

        return self::$exceeded !== null
            ? (self::$exceeded)(self::THROTTLE, $max, self::WINDOW)
            : (bool) ActionThrottle::exceeded(self::THROTTLE, $max, self::WINDOW);
    }

    /** Count one wrong check for this address. */
    public static function miss(): void
    {
        if (self::limit() < 1) {
            return;
        }
        if (self::$record !== null) {
            (self::$record)(self::THROTTLE, self::WINDOW);

            return;
        }
        ActionThrottle::record(self::THROTTLE, self::WINDOW);
    }

    /** The check_limit setting; 0 is no limit. */
    private static function limit(): int
    {
        $stored = osc_get_preference('check_limit', Plugin::PAGE);

        return is_numeric($stored) ? max(0, (int) $stored) : self::DEFAULT_LIMIT;
    }
}
