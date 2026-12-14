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

use mindstellar\currency\CurrencyService;
use mindstellar\currency\Money;
use mindstellar\database\Db;
use mindstellar\lms\Teacher\Routes;
use mindstellar\mail\CoreEmails;
use mindstellar\mail\Mailer;
use mindstellar\user\UserStore;

/**
 * Payouts the admin made by hand: recorded against the balance, removed when typed wrong, and told to the teacher.
 */
final class Payouts
{
    private const EARNINGS_ROUTE = 'lms-teach-earnings';

    public function __construct(private EarningStore $store)
    {
    }

    public static function real(): self
    {
        return new self(new EarningStore());
    }

    /**
     * Record a payout of at most what is owed in that currency. Amount in the currency's decimals, date Y-m-d.
     *
     * @return array{ok:bool,error:?string,row:?int}
     */
    public function record(int $teacher, string $amount, string $currency, string $date, string $note): array
    {
        $currency = strtoupper(trim($currency));
        if ($teacher < 1 || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return self::refused(__('Choose a currency the teacher is owed in.', 'lms'));
        }
        $decimals = CurrencyService::make()->decimals($currency);
        $typed    = trim($amount);
        $micros   = $typed === '' ? null : Money::parse($typed, $decimals);
        if ($micros === null || preg_match('/[eExX]/', $typed) === 1) {
            return self::refused(__('Enter the amount as a number.', 'lms'));
        }
        if ($micros !== Money::parse($typed)) {
            return self::refused(sprintf(_n('Use at most %d decimal.', 'Use at most %d decimals.', $decimals, 'lms'), $decimals));
        }
        if ($micros <= 0) {
            return self::refused(__('Enter an amount above zero.', 'lms'));
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($date));
        if ($day === false || $day->format('Y-m-d') !== trim($date)) {
            return self::refused(__('Enter the date as YYYY-MM-DD.', 'lms'));
        }
        if ($day->format('Y-m-d') > date('Y-m-d')) {
            return self::refused(__('The date cannot be in the future.', 'lms'));
        }
        $note = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $note));
        $note = mb_substr($note, 0, 190, 'UTF-8');

        $wait = \defined('OSC_LOCK_WAIT') ? (int) \constant('OSC_LOCK_WAIT') : 5;

        return Db::withNamedLock(
            Db::lockName('lms_payout_', (string) $teacher),
            $wait,
            function () use ($teacher, $micros, $currency, $decimals, $day, $note): array {
                $owed = $this->store->balance($teacher);
                if (!isset($owed[$currency]) || $owed[$currency] <= 0) {
                    return self::refused(__('Nothing is owed in this currency.', 'lms'));
                }
                if ($micros > $owed[$currency]) {
                    return self::refused(sprintf(__('At most %s is owed.', 'lms'), Money::format($owed[$currency], $currency, $decimals)));
                }
                $this->store->add(array(
                    'teacher'  => $teacher,
                    'kind'     => EarningStore::PAYOUT,
                    'net'      => -$micros,
                    'currency' => $currency,
                    'date'     => $day->format('Y-m-d') . ' 00:00:00',
                    'note'     => $note === '' ? null : $note,
                ));

                return array('ok' => true, 'error' => null, 'row' => (int) Db::scalar('SELECT LAST_INSERT_ID()'));
            },
            static fn (): array => self::refused(__('Another payout for this teacher is being saved. Try again.', 'lms'))
        );
    }

    /** Remove one payout row; a sale or refund row is never removed. No mail goes out. */
    public function remove(int $rowId, int $adminId = 0): bool
    {
        $row = $rowId > 0 ? $this->store->find($rowId) : null;
        if ($row === null || $row['kind'] !== EarningStore::PAYOUT || !$this->store->removePayout($rowId)) {
            return false;
        }
        \Log::getInstance()->insertLog(
            'lms',
            'remove payout',
            $rowId,
            sprintf('teacher %d, %s, %s', $row['teacher'], Money::format(-$row['net'], $row['currency']), substr($row['date'], 0, 10)),
            'admin',
            $adminId
        );

        return true;
    }

    /** Tell the teacher about a recorded payout. False when the mail could not go; the failure is logged. */
    public function mailPaid(int $rowId): bool
    {
        try {
            $row = $rowId > 0 ? $this->store->find($rowId) : null;
            if ($row === null || $row['kind'] !== EarningStore::PAYOUT) {
                return false;
            }
            $user = UserStore::find($row['teacher']);
            if (!$user || !UserStore::isLive($user) || empty($user['s_email'])) {
                return false;
            }
            // Core keeps no language per user, so the mail goes in the site's language.
            $locale = (string) osc_language();

            return (bool) \Translation::inLocale($locale, static function () use ($row, $user, $locale): bool {
                $money = CurrencyService::make()->money(-$row['net'], $row['currency'], false, true);
                $lines = array(
                    sprintf(__('Amount: %s', 'lms'), $money),
                    sprintf(__('Date: %s', 'lms'), substr($row['date'], 0, 10)),
                );
                if (($row['note'] ?? '') !== '') {
                    $lines[] = sprintf(__('Reference: %s', 'lms'), $row['note']);
                }
                $body = '<p>' . osc_esc_html(__('The site paid you for your courses.', 'lms')) . '</p><p>'
                    . implode('<br>', array_map(static fn (string $l): string => osc_esc_html($l), $lines)) . '</p>'
                    . '<p><a href="' . osc_esc_html(Routes::url(self::EARNINGS_ROUTE)) . '">' . osc_esc_html(__('See your earnings', 'lms')) . '</a></p>';

                return Mailer::send(array(
                    'from'    => CoreEmails::fromAddress(),
                    'to'      => $user['s_email'],
                    'subject' => __('You were paid', 'lms'),
                    'locale'  => $locale,
                    'body'    => $body,
                ));
            });
        } catch (\Throwable $e) {
            error_log('LMS payout mail: ' . $e->getMessage());

            return false;
        }
    }

    /** @return array{ok:bool,error:?string,row:?int} */
    private static function refused(string $error): array
    {
        return array('ok' => false, 'error' => $error, 'row' => null);
    }
}
