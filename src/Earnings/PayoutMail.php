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

namespace mindstellar\lms\Earnings;

use mindstellar\lms\Teacher\Routes;
use mindstellar\mail\CoreEmails;
use mindstellar\mail\Mailer;

/**
 * The "You were paid" e-mail to a teacher.
 */
final class PayoutMail
{
    /** @param array<string,mixed> $row the payout row as EarningStore reads it */
    public static function send(array $row, string $to): bool
    {
        // Core keeps no language per user, so the mail goes in the site's language.
        $locale = (string) osc_language();

        return (bool) \Translation::inLocale($locale, static function () use ($row, $to, $locale): bool {
            $lines = array(
                sprintf(__('Amount: %s', 'lms'), Report::money(-$row['net'], $row['currency'])),
                sprintf(__('Date: %s', 'lms'), substr($row['date'], 0, 10)),
            );
            if (($row['note'] ?? '') !== '') {
                $lines[] = sprintf(__('Reference: %s', 'lms'), $row['note']);
            }
            $body = '<p>' . osc_esc_html(__('The site paid you for your courses.', 'lms')) . '</p><p>'
                . implode('<br>', array_map(static fn (string $l): string => osc_esc_html($l), $lines)) . '</p>'
                . '<p><a href="' . osc_esc_html(Routes::url(Routes::EARNINGS)) . '">' . osc_esc_html(__('See your earnings', 'lms')) . '</a></p>';

            return Mailer::send(array(
                'from'    => CoreEmails::fromAddress(),
                'to'      => $to,
                'subject' => __('You were paid', 'lms'),
                'locale'  => $locale,
                'body'    => $body,
            ));
        });
    }
}
