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

namespace mindstellar\lms\Admin;

use mindstellar\lms\Earnings\EarningStore;
use mindstellar\lms\Earnings\Payouts;
use mindstellar\lms\Earnings\Rates;
use Params;

/**
 * The posts of the Teachers screen: set a rate, record a payout, remove a payout.
 */
final class TeacherActions
{
    public const DOS = array('set-rate', 'record-payout', 'remove-payout');

    /** Read the post, run it, say what happened and go back to the list as it was. */
    public static function handle(string $do): void
    {
        $result = self::run($do, array(
            'teacher'  => Params::getParamInt('teacher'),
            'rate'     => Params::getParamString('rate_value'),
            'amount'   => Params::getParamString('amount'),
            'currency' => Params::getParamString('currency'),
            'date'     => Params::getParamString('paid_on'),
            'note'     => Params::getParamString('reference', false, true, false),
            'row'      => Params::getParamInt('row'),
            'admin'    => (int) osc_logged_admin_id(),
        ));
        if ($result === null) {
            return;
        }
        if ($result['ok']) {
            osc_add_flash_ok_message($result['message'], 'admin');
        } else {
            osc_add_flash_error_message(osc_esc_html($result['message']), 'admin');
        }
        $back = array(
            'month' => Params::getParamString('month'),
            'q'     => trim(Params::getParamString('q', false, true, false)),
            'iPage' => Params::getParamInt('iPage', 1) > 1 ? Params::getParamInt('iPage', 1) : '',
        );
        if ($do === 'remove-payout') {
            $back = array('teacher' => Params::getParamInt('teacher'), 'month' => $back['month']);
        } elseif (!$result['ok'] && $result['open'] !== '') {
            $back[$result['open']] = Params::getParamInt('teacher');
        }
        osc_redirect_to(Teachers::url($back));
    }

    /**
     * @param array{teacher:int,rate:string,amount:string,currency:string,date:string,note:string,row:int,admin:int} $in
     *
     * @return array{ok:bool,message:string,open:string}|null null for an action that is not ours; open names the form to show again
     */
    public static function run(string $do, array $in): ?array
    {
        if (!in_array($do, self::DOS, true)) {
            return null;
        }
        $name = Teachers::name($in['teacher']);
        if ($name === null) {
            return self::say(false, __('That teacher does not exist. Nothing was changed.', 'lms'));
        }

        return match ($do) {
            'set-rate'      => self::rate($in['teacher'], $name, $in['rate']),
            'record-payout' => self::pay($in, $name),
            default         => self::remove($in),
        };
    }

    /** @return array{ok:bool,message:string,open:string} */
    private static function rate(int $teacher, string $name, string $typed): array
    {
        $error = Rates::real()->set($teacher, $typed);
        if ($error !== null) {
            return self::say(false, $error, 'rate');
        }
        $typed = trim($typed);

        return self::say(true, $typed === ''
            ? sprintf(__('%s is on the site rate again.', 'lms'), osc_esc_html($name))
            : sprintf(__('Rate for %1$s set to %2$d %%. It counts for sales from now on.', 'lms'), osc_esc_html($name), (int) $typed));
    }

    /**
     * @param array{teacher:int,amount:string,currency:string,date:string,note:string} $in
     *
     * @return array{ok:bool,message:string,open:string}
     */
    private static function pay(array $in, string $name): array
    {
        $payouts = Payouts::real();
        $r       = $payouts->record($in['teacher'], $in['amount'], $in['currency'], $in['date'], $in['note']);
        if (!$r['ok'] || $r['row'] === null) {
            return self::say(false, (string) $r['error'], 'pay');
        }
        $row   = (new EarningStore())->find($r['row']);
        $money = $row === null ? '' : Teachers::money(-$row['net'], $row['currency']);
        $told  = $payouts->mailPaid($r['row'])
            ? __('They were told by e-mail.', 'lms')
            : __('The e-mail to them could not be sent.', 'lms');

        return self::say(true, sprintf(__('Payout of %1$s to %2$s recorded. %3$s', 'lms'), osc_esc_html($money), osc_esc_html($name), $told));
    }

    /**
     * @param array{teacher:int,row:int,admin:int} $in
     *
     * @return array{ok:bool,message:string,open:string}
     */
    private static function remove(array $in): array
    {
        $row = (new EarningStore())->find($in['row']);
        if ($row === null || $row['kind'] !== EarningStore::PAYOUT || $row['teacher'] !== $in['teacher']) {
            return self::say(false, __('That payout does not exist. Nothing was changed.', 'lms'));
        }
        if (!Payouts::real()->remove($in['row'], $in['admin'])) {
            return self::say(false, __('That payout could not be removed.', 'lms'));
        }

        return self::say(true, __('Payout removed. The balance went back up. The teacher was not told.', 'lms'));
    }

    /** @return array{ok:bool,message:string,open:string} */
    private static function say(bool $ok, string $message, string $open = ''): array
    {
        return array('ok' => $ok, 'message' => $message, 'open' => $open);
    }
}
