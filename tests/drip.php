<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The drip clock at its edge: site midnight in a zone that is not UTC, across a clock change, for the page and the file. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/MemoryEnrolments.php';

use mindstellar\lms\Access;
use mindstellar\lms\Decision;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;

const DRIP_FILE = 601;
const OPEN_FILE = 602;

/**
 * A course with a lesson open at once (drip 0) and one with drip 3, each with a file of its own, and one student.
 *
 * @return array{access:Access,now:int,drip:int,first:int}
 */
function drip_case(string $zone, string $enrolledLocal): array
{
    fresh();
    $enrol                  = new MemoryEnrolments();
    Plugin::$enrolmentStore = $enrol;
    Products::$finder       = static fn (array $ids): array => array_intersect_key(
        array(10 => array('title' => 'Course', 'price' => 100, 'currency' => 'USD', 'live' => true, 'url' => 'u', 'image' => '')),
        array_flip($ids)
    );
    $lessons      = Plugin::lessons();
    $first        = $lessons->create(10, 'lesson', 'Day one');
    $first->files = array(OPEN_FILE);
    $lessons->save($first);
    $drip        = $lessons->create(10, 'lesson', 'Day three');
    $drip->drip  = 3;
    $drip->files = array(DRIP_FILE);
    $lessons->save($drip);
    $course           = Plugin::courses()->create(10);
    $course->sections = array(array('id' => 1, 'title' => 'One', 'items' => array($first->id, $drip->id)));
    Plugin::courses()->save($course);

    $tz  = Access::zone($zone);
    $now = (new DateTimeImmutable($enrolledLocal, $tz))->getTimestamp();
    $enrol->insert(7, 10, null, $now);

    return array(
        'access' => new Access(Plugin::courses(), $lessons, Plugin::enrolments(), static fn (): int => $now, $tz),
        'now'    => $now,
        'drip'   => $drip->id,
        'first'  => $first->id,
    );
}

/** Pin the edge: locked and no file one second before $opens, open with the file at $opens. */
function drip_edge(string $label, array $c, int $opens): void
{
    $before = $c['access']->decide(7, $c['drip'], false, $opens - 1);
    pin($label . ': locked one second before', Decision::LOCKED, $before->state);
    pin($label . ': and says when it opens', $opens, $before->opensAt);
    pin($label . ': the file is refused one second before', false, $c['access']->download(7, 10, DRIP_FILE, $opens - 1));
    pin($label . ': open at local midnight', Decision::OPEN, $c['access']->decide(7, $c['drip'], false, $opens)->state);
    pin($label . ': the file opens with it', true, $c['access']->download(7, 10, DRIP_FILE, $opens));
}

harness_section('Asia/Kolkata, enrolled 23:59 local');
$c = drip_case('Asia/Kolkata', '2026-06-10 23:59:00');
drip_edge('Kolkata', $c, gmmktime(18, 30, 0, 6, 12, 2026));
pin('that is two days and a minute after enrolling, not 72 hours', 2 * 86400 + 60, gmmktime(18, 30, 0, 6, 12, 2026) - $c['now']);
pin('drip 0 is open at once', Decision::OPEN, $c['access']->decide(7, $c['first'], false, $c['now'])->state);
pin('and its file too', true, $c['access']->download(7, 10, OPEN_FILE, $c['now']));
pin('a stranger gets no file on the open day', false, $c['access']->download(8, 10, DRIP_FILE, gmmktime(18, 30, 0, 6, 12, 2026)));

harness_section('Europe/Berlin, clocks go forward inside the wait');
// 2026-03-29 02:00 becomes 03:00 in Berlin, so the wait from 27 March 23:59 to 30 March 00:00 is an hour short.
$c     = drip_case('Europe/Berlin', '2026-03-27 23:59:00');
$opens = gmmktime(22, 0, 0, 3, 29, 2026);
pin('local midnight of 30 March is 22:00 UTC the day before', '2026-03-30 00:00:00', (new DateTimeImmutable('@' . $opens))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i:s'));
drip_edge('Berlin spring', $c, $opens);
pin('the wait is 47 hours and a minute', 47 * 3600 + 60, $opens - $c['now']);

harness_section('Europe/Berlin, clocks go back inside the wait');
$c     = drip_case('Europe/Berlin', '2026-10-23 23:59:00');
$opens = gmmktime(23, 0, 0, 10, 25, 2026);
drip_edge('Berlin autumn', $c, $opens);
pin('the wait is 49 hours and a minute', 49 * 3600 + 60, $opens - $c['now']);

harness_section('zone names');
pin('an unknown zone name counts as UTC', 'UTC', Access::zone('Mars/Olympus')->getName());
pin('an empty one too', 'UTC', Access::zone('')->getName());
$c = drip_case('Mars/Olympus', '2026-06-10 23:59:00');
drip_edge('unknown zone', $c, gmmktime(0, 0, 0, 6, 13, 2026));

exit(harness_result());
