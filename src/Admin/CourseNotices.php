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

use mindstellar\admin\review\event\ReviewKindsCollecting;
use mindstellar\admin\review\ReviewKind;
use mindstellar\admin\review\ReviewMail;
use mindstellar\database\Db;
use mindstellar\listing\ListingStore;
use mindstellar\lms\CourseReview;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Routes;
use mindstellar\mail\CoreEmails;
use mindstellar\mail\Mailer;
use mindstellar\model\KeyValue;
use mindstellar\user\UserStore;

/** The review queue and the mail sent after a course change commits. */
final class CourseNotices
{
    private const KIND = 'lms.course';
    private const LIST_PATH = '?page=plugins&action=renderplugin&route=' . Screens::COURSES;

    public static function register(): void
    {
        osc_add_hook('admin_review_kinds', array(self::class, 'collect'));
    }

    public static function collect(ReviewKindsCollecting $event): void
    {
        $event->add(new ReviewKind(
            id: self::KIND,
            text: static fn (int $n): string => sprintf(_n('%d course waits for approval', '%d courses wait for approval', $n, 'lms'), $n),
            link: self::LIST_PATH . '&tab=waiting',
            menu: 'plugins',
            submenu: Screens::COURSES,
            page: 'plugins',
            source: __('LMS', 'lms'),
            type: ReviewKind::WARNING,
            count: self::count(...),
            mailPref: array(Plugin::PAGE, 'notify_review_courses'),
            mailLabel: static fn (): string => __('Course approval', 'lms')
        ));
    }

    public static function count(): int
    {
        $row = Db::selectOne('SELECT COUNT(*) AS n FROM ' . DB_TABLE_PREFIX . KeyValue::TABLE . ' WHERE s_group = ?', array(CourseReview::GROUP));

        return (int) $row['n'];
    }

    public static function changed(): void
    {
        if (function_exists('osc_review_changed')) {
            osc_review_changed(self::KIND);
        }
    }

    public static function submitted(int $id, int $teacher, string $submittedAt = ''): void
    {
        try {
            // Core deduplicates a subject for a day. A resubmission is a new subject.
            $subject = crc32($id . ':' . $submittedAt);
            osc_review_changed(self::KIND, $subject, sprintf(
                __('%1$s by %2$s is ready for review.', 'lms'),
                self::title($id),
                UserStore::displayNames(array($teacher))[$teacher] ?? ''
            ));
        } catch (\Throwable $e) {
            self::changed();
            error_log('LMS course submission mail: ' . $e->getMessage());
        }
    }

    public static function edited(int $id, int $teacher): void
    {
        // Core mails once per subject per day. Keep edits separate from submissions for the same course.
        ReviewMail::getInstance()->notifyGeneric(self::KIND, -$id, static fn (): array => array(
            'path' => self::LIST_PATH,
            'text' => sprintf(__('Course edited: %1$s by %2$s.', 'lms'), self::title($id), UserStore::displayNames(array($teacher))[$teacher] ?? ''),
        ));
    }

    public static function decided(int $id, int $teacher, bool $approved, string $note, string $locale = ''): void
    {
        self::changed();
        try {
            $item = ListingStore::find($id, ['fk_i_user_id']);
            if ((int) ($item['fk_i_user_id'] ?? 0) !== $teacher) {
                return;
            }
            $row = UserStore::find($teacher);
            if (!$row || !UserStore::isLive($row) || empty($row['s_email'])) {
                return;
            }
            if ($locale === '' || !in_array($locale, array_column(osc_get_locales(), 'pk_c_code'), true)) {
                $locale = (string) osc_language();
            }
            \Translation::inLocale($locale, static function () use ($id, $row, $note, $approved, $locale): void {
                $subject = $approved ? __('Your course was approved', 'lms') : __('Your course needs changes', 'lms');
                $line = $approved
                    ? sprintf(__('Your course “%s” is now live.', 'lms'), self::title($id))
                    : sprintf(__('Update “%s” and send it for review again. Refused edits need approval even when other edits go live immediately.', 'lms'), self::title($id));
                $body = '<p>' . osc_esc_html($line) . '</p>';
                if (!$approved) {
                    $body .= '<blockquote>' . nl2br(osc_esc_html($note)) . '</blockquote>';
                }
                $url = $approved ? osc_item_url_ns($id, $locale) : Routes::url(Routes::COURSE, array('id' => $id));
                Mailer::send(array(
                    'from'    => CoreEmails::fromAddress(),
                    'to'      => $row['s_email'],
                    'subject' => $subject,
                    'locale'  => $locale,
                    'body'    => $body . '<p><a href="' . osc_esc_html($url) . '">' . osc_esc_html(__('Open course', 'lms')) . '</a></p>',
                ));
            });
        } catch (\Throwable $e) {
            error_log('LMS course decision mail: ' . $e->getMessage());
        }
    }

    private static function title(int $id): string
    {
        return ListingStore::titles(array($id))[$id] ?? sprintf(__('Course %d', 'lms'), $id);
    }
}
