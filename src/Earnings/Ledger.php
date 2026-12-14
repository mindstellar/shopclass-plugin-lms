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

use mindstellar\billing\Document;
use mindstellar\billing\DocumentStore;
use mindstellar\billing\event\DocumentIssued;
use mindstellar\billing\event\OrderCancelled;
use mindstellar\billing\event\OrderPaid;
use mindstellar\billing\Order;
use mindstellar\billing\OrderLineStore;
use mindstellar\billing\OrderStore;
use mindstellar\boot\CoreServices;
use mindstellar\currency\CurrencyService;
use mindstellar\job\Job;
use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\DbItemStore;
use mindstellar\lms\Teacher\Role;
use mindstellar\user\role\UserRoleStore;

/**
 * Writes a sale row for each teacher course line of a paid order, and a refund row that reverses it
 * when the order is refunded, cancelled or the line is on a credit note.
 */
final class Ledger
{
    /** The job that writes an order's rows again after a failed write. */
    public const JOB = 'lms.earnings_sync';

    public function __construct(private EarningStore $store, private Rates $rates)
    {
    }

    public static function real(): self
    {
        return new self(new EarningStore(), Rates::real());
    }

    public static function register(): void
    {
        $events = CoreServices::dispatcher();
        $events->listen(OrderPaid::class, array(self::class, 'paid'));
        $events->listen(OrderCancelled::class, array(self::class, 'cancelled'));
        $events->listen(DocumentIssued::class, array(self::class, 'issued'));
        // Core has no typed refund event; a full refund fires only this hook.
        osc_add_hook('billing_order_refunded', array(self::class, 'refunded'));
        osc_add_hook('register_jobs', array(self::class, 'registerJobs'));
    }

    public static function registerJobs(): void
    {
        osc_job_register_handler(self::JOB, static function (Job $job): void {
            self::real()->sync((int) $job->get('order', 0));
        });
        osc_job_describe(self::JOB, __('Write teacher earnings for an order', 'lms'), static fn (array $payload): string => '#' . (int) ($payload['order'] ?? 0));
    }

    public static function paid(OrderPaid $event): void
    {
        self::guard('paid', $event->orderId(), static fn () => self::real()->onPaid($event->orderId()));
    }

    public static function cancelled(OrderCancelled $event): void
    {
        self::guard('cancelled', $event->orderId(), static fn () => self::real()->reverseOrder($event->orderId()));
    }

    public static function refunded(mixed $orderId): void
    {
        self::guard('refunded', (int) $orderId, static fn () => self::real()->reverseOrder((int) $orderId));
    }

    public static function issued(DocumentIssued $event): void
    {
        if ($event->type() !== Document::CREDIT_NOTE) {
            return;
        }
        self::guard('credit note', $event->orderId(), static function () use ($event): void {
            $note = $event->document();
            if ($note !== null) {
                self::real()->onCreditNote($note);
            }
        });
    }

    /**
     * One sale row per course line whose owner holds the Teacher role now. Returns the rows written.
     */
    public function onPaid(int $orderId): int
    {
        $order = $orderId > 0 ? OrderStore::find($orderId) : null;
        if ($order === null || !$order->isPaid()) {
            return 0;
        }
        $lines   = OrderLineStore::ofOrder($orderId);
        $courses = array();
        foreach ($lines as $line) {
            if ($line['kind'] === OrderLineStore::KIND_ITEM && (int) ($line['item_id'] ?? 0) > 0) {
                $courses[(int) $line['id']] = (int) $line['item_id'];
            }
        }
        $owners   = self::teachersOf(array_values(array_unique($courses)));
        $courses  = array_filter($courses, static fn (int $item): bool => isset($owners[$item]));
        $written  = 0;
        if ($courses !== array()) {
            $rates    = $this->rates->forTeachers(array_values($owners));
            $currency = $order->getCurrency() !== '' ? strtoupper($order->getCurrency()) : CurrencyService::siteCode();
            $decimals = CurrencyService::make()->decimals($currency);
            $date     = $order->getPaidDate() ?? date('Y-m-d H:i:s');
            foreach ($courses as $lineId => $item) {
                $teacher = $owners[$item];
                $rate    = $rates[$teacher] ?? 0;
                $gross   = Share::gross($lines, $lineId, $decimals);
                $written += (int) $this->store->add(array(
                    'teacher'  => $teacher,
                    'kind'     => EarningStore::SALE,
                    'order'    => $orderId,
                    'line'     => $lineId,
                    'item'     => $item,
                    'gross'    => $gross,
                    'rate'     => $rate,
                    'net'      => Share::net($gross, $rate, $decimals),
                    'currency' => $currency,
                    'date'     => $date,
                ));
            }
        }
        // A refund that ran before these rows existed found nothing to reverse.
        $now = OrderStore::find($orderId);
        if ($now === null || !$now->isPaid()) {
            $this->reverseOrder($orderId);
        }

        return $written;
    }

    /**
     * Bring an order's rows up to date from its state now: sales when it is paid, every sale reversed when it is
     * refunded or cancelled, and a refund for each line a credit note names. Returns the rows written.
     */
    public function sync(int $orderId): int
    {
        $order = $orderId > 0 ? OrderStore::find($orderId) : null;
        if ($order === null) {
            return 0;
        }
        $written = $this->onPaid($orderId);
        if (in_array($order->getStatus(), array(Order::STATUS_REFUNDED, Order::STATUS_CANCELLED), true)) {
            $written += $this->reverseOrder($orderId);
        }
        foreach (DocumentStore::forOrder($orderId) as $document) {
            $written += $this->onCreditNote($document);
        }

        return $written;
    }

    /** A refund row for every sale row of the order. Returns the rows written. */
    public function reverseOrder(int $orderId): int
    {
        return $this->reverse($orderId > 0 ? $this->store->salesOfOrder($orderId) : array());
    }

    /** A refund row for each course line a credit note names. A note by amount only names none. */
    public function onCreditNote(Document $note): int
    {
        if (!$note->isCreditNote()) {
            return 0;
        }
        $lineIds = array();
        foreach ((array) ($note->data['lines'] ?? array()) as $line) {
            if (is_array($line) && ($line['kind'] ?? '') === OrderLineStore::KIND_ITEM && (int) ($line['line_id'] ?? 0) > 0 && (int) ($line['qty'] ?? 0) >= 1) {
                $lineIds[] = (int) $line['line_id'];
            }
        }
        $sales = array_filter($this->store->salesOfLines($lineIds), static fn (array $sale): bool => $sale['order'] === $note->orderId);

        return $this->reverse(array_values($sales));
    }

    /**
     * @param list<array<string,mixed>> $sales stored sale rows; the refund copies them, whoever owns the course now
     */
    private function reverse(array $sales): int
    {
        $written = 0;
        $date    = date('Y-m-d H:i:s');
        foreach ($sales as $sale) {
            $written += (int) $this->store->add(array(
                'teacher'  => $sale['teacher'],
                'kind'     => EarningStore::REFUND,
                'order'    => $sale['order'],
                'line'     => $sale['line'],
                'item'     => $sale['item'],
                'gross'    => -$sale['gross'],
                'rate'     => $sale['rate'],
                'net'      => -$sale['net'],
                'currency' => $sale['currency'],
                'date'     => $date,
            ));
        }

        return $written;
    }

    /**
     * The owner of each course among these listings, when that owner holds the Teacher role.
     *
     * @param list<int> $items
     *
     * @return array<int,int> item id => teacher id
     */
    private static function teachersOf(array $items): array
    {
        if ($items === array()) {
            return array();
        }
        $found  = Plugin::store()->getMany(Course::GROUP, array_map('strval', $items));
        $items  = array_values(array_filter($items, static fn (int $id): bool => isset($found[(string) $id])));
        if ($items === array()) {
            return array();
        }
        $owners = array();
        foreach ((new DbItemStore())->facts($items) as $id => $facts) {
            if ($facts['owner'] > 0) {
                $owners[$id] = $facts['owner'];
            }
        }
        $held = (new UserRoleStore())->heldByUsers(array_values(array_unique($owners)));

        return array_filter($owners, static fn (int $user): bool => in_array(Role::ID, $held[$user] ?? array(), true));
    }

    private static function guard(string $what, int $orderId, \Closure $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('LMS earnings: order ' . $orderId . ' ' . $what . ': ' . $e->getMessage());
            self::retry($orderId);
        }
    }

    /** Queue the order so the job queue writes its rows again; the unique (kind, line) key makes a rerun safe. */
    private static function retry(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }
        try {
            osc_job_enqueue(self::JOB, array('order' => $orderId), array('unique_key' => 'order-' . $orderId));
        } catch (\Throwable $e) {
            error_log('LMS earnings: order ' . $orderId . ' could not be queued: ' . $e->getMessage());
        }
    }
}
