<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Access::lesson() for every kind of visitor, stray lesson ids, hidden products and the drip clock. */

require __DIR__ . '/lib/access-fixture.php';

use mindstellar\lms\Access;
use mindstellar\lms\Decision;
use mindstellar\lms\Plugin;

$f   = lms_access_fixture();
$a   = $f['access'];
$ids = $f['ids'];
$u   = $f['users'];
$st  = static fn (int $user, string $lesson, bool $admin = false, ?int $now = null): string => $a->decide($user, $ids[$lesson], $admin, $now)->state;

harness_section('who reads an open lesson');
pin('active student', Decision::OPEN, $st($u['student'], 'open'));
pin('signed out', Decision::SIGN_IN, $st(0, 'open'));
pin('stranger', Decision::NOT_ENROLLED, $st($u['stranger'], 'open'));
pin('student of another course', Decision::NOT_ENROLLED, $st($u['otherStudent'], 'open'));
pin('revoked student', Decision::NOT_ENROLLED, $st($u['revoked'], 'open'));
pin('admin, signed out of the front', Decision::ADMIN, $st(0, 'open', true));
pin('admin who is also a stranger', Decision::ADMIN, $st($u['stranger'], 'open', true));
pin('the same rules for a quiz', array(Decision::OPEN, Decision::NOT_ENROLLED), array($st($u['student'], 'quiz'), $st($u['stranger'], 'quiz')));

harness_section('preview lessons');
pin('signed out', Decision::PREVIEW, $st(0, 'preview'));
pin('stranger', Decision::PREVIEW, $st($u['stranger'], 'preview'));
pin('revoked student', Decision::PREVIEW, $st($u['revoked'], 'preview'));
pin('a student whose drip day has come gets it open', Decision::OPEN, $st($u['student'], 'preview', false, $f['enrolledAt'] + 40 * 86400));
pin('a student before its drip day still gets the preview', Decision::PREVIEW, $st($u['student'], 'preview', false, $f['enrolledAt']));

harness_section('not found');
foreach (array('orphan' => 'a lesson in no outline', 'stray' => 'a lesson listed in another course\'s outline', 'noCourse' => 'a lesson whose course is gone') as $key => $label) {
    pin($label . ': student', Decision::NOT_FOUND, $st($u['student'], $key));
    pin($label . ': admin', Decision::NOT_FOUND, $st(0, $key, true));
}
pin('a lesson that does not exist', Decision::NOT_FOUND, $a->decide($u['student'], 987654)->state);
pin('id 0', Decision::NOT_FOUND, $a->decide($u['student'], 0)->state);
pin('hidden product: its student', Decision::NOT_FOUND, $st($u['hiddenStudent'], 'hidden'));
pin('hidden product: a preview lesson for a visitor', Decision::NOT_FOUND, $st(0, 'hidden'));
pin('hidden product: the admin still previews it', Decision::ADMIN, $st(0, 'hidden', true));
$products = &$f['products'];
unset($products[14]);
pin('product deleted: its student', Decision::NOT_FOUND, $st($u['otherStudent'], 'other'));
pin('product deleted: the admin', Decision::NOT_FOUND, $st(0, 'other', true));
check('a not-found answer carries no lesson', $a->decide($u['student'], $ids['orphan'])->lesson === null);

harness_section('drip, site midnight in Kolkata');
$opens = (new DateTimeImmutable('2026-03-18 00:00:00', $f['zone']))->getTimestamp();
pin('opens at', gmmktime(18, 30, 0, 3, 17, 2026), $opens);
$early = $a->decide($u['student'], $ids['drip'], false, $opens - 1);
pin('one second before: locked', Decision::LOCKED, $early->state);
pin('with the open time', $opens, $early->opensAt);
pin('at midnight: open', Decision::OPEN, $st($u['student'], 'drip', false, $opens));
pin('drip 0 opens at the enrol second', Decision::OPEN, $st($u['student'], 'open', false, $f['enrolledAt']));
pin('the admin reads a locked lesson', Decision::ADMIN, $st(0, 'drip', true, $opens - 1));
pin('a revoked student is "not enrolled", not "locked"', Decision::NOT_ENROLLED, $st($u['revoked'], 'drip', false, $opens - 1));

harness_section('drip in New York, across a UTC date line');
$ny  = new Access(Plugin::courses(), Plugin::lessons(), Plugin::enrolments(), null, new DateTimeZone('America/New_York'));
$f['enrol']->rows = array();
// 2026-03-10 02:00 UTC is 2026-03-09 22:00 in New York.
$f['enrol']->insert(7, 10, 1, gmmktime(2, 0, 0, 3, 10, 2026));
$d = $ny->decide(7, $ids['drip'], false, gmmktime(2, 0, 0, 3, 10, 2026));
pin('drip 7 opens at 2026-03-16 00:00 New York time', gmmktime(4, 0, 0, 3, 16, 2026), $d->opensAt);
pin('Access::opensAt() gives the same', $d->opensAt, Access::opensAt(gmmktime(2, 0, 0, 3, 10, 2026), 7, new DateTimeZone('America/New_York')));
pin('drip 0 is the enrol time itself', 1000, Access::opensAt(1000, 0, new DateTimeZone('America/New_York')));
pin('a bad site zone falls back to UTC', gmmktime(0, 0, 0, 3, 17, 2026), Access::opensAt(gmmktime(20, 0, 0, 3, 10, 2026), 7, Access::zone('Not/AZone')));

harness_section('files: Access::download()');
$f   = lms_access_fixture();
$a   = $f['access'];
$now = $f['enrolledAt'] + 86400;
pin('student, the course as a whole', true, $a->download($u['student'], 10, null, $now));
pin('student, a file on an open lesson', true, $a->download($u['student'], 10, 501, $now));
pin('student, a file only on a locked lesson, and on another course\'s lesson listed here', false, $a->download($u['student'], 10, 502, $now));
pin('student, the same file after its drip day', true, $a->download($u['student'], 10, 502, $f['enrolledAt'] + 8 * 86400));
pin('student, a file ticked on a locked and an open lesson', true, $a->download($u['student'], 10, 505, $now));
pin('student, a file ticked on no lesson', true, $a->download($u['student'], 10, 504, $now));
pin('student, a file on a locked preview lesson', false, $a->download($u['student'], 10, 503, $now));
pin('signed out', false, $a->download(0, 10, 501, $now));
pin('stranger', false, $a->download($u['stranger'], 10, 504, $now));
pin('student of another course', false, $a->download($u['otherStudent'], 10, 504, $now));
pin('revoked student', false, $a->download($u['revoked'], 10, null, $now));
pin('hidden product', false, $a->download($u['hiddenStudent'], 13, null, $now));
pin('not a course', false, $a->download($u['student'], 20, null, $now));

harness_section('files: pending uploads and the course owner');
$f     = lms_access_fixture();
$owner = 30;
$a     = new Access(Plugin::courses(), Plugin::lessons(), Plugin::enrolments(), null, $f['zone'], static fn (int $user, int $item): bool => $user === $owner && in_array($item, array(10, 13), true));
$now   = $f['enrolledAt'] + 86400;
Plugin::store()->set(\mindstellar\lms\DraftStore::GROUP, 'f10', array('added' => array(504, 501), 'removed' => array()));
pin('student, a pending file on no lesson is refused', false, $a->download($u['student'], 10, 504, $now));
pin('student, a pending file ticked on an open lesson is refused', false, $a->download($u['student'], 10, 501, $now));
pin('student, a file that is not pending still opens', true, $a->download($u['student'], 10, 505, $now));
pin('owner, a pending file', true, $a->download($owner, 10, 504, $now));
pin('owner, a file on a locked lesson, with no seat', true, $a->download($owner, 10, 502, $now));
pin('owner, the course as a whole', true, $a->download($owner, 10, null, $now));
pin('owner, a hidden product', true, $a->download($owner, 13, null, $now));
pin('owner of another course, a pending file', false, $a->download($owner, 14, 504, $now));
pin('stranger, a pending file', false, $a->download($u['stranger'], 10, 504, $now));
pin('signed out is never the owner', false, (new Access(Plugin::courses(), Plugin::lessons(), Plugin::enrolments(), null, $f['zone'], static fn (): bool => true))->download(0, 10, 504, $now));
Plugin::store()->delete(\mindstellar\lms\DraftStore::GROUP, 'f10');
pin('student, the same file once the upload is approved', true, $a->download($u['student'], 10, 504, $now));

harness_section('the static door');
Plugin::$enrolmentStore = $f['enrol'];
Access::$owner          = static fn (int $user, int $item): bool => false;
$GLOBALS['prefs']['osclass']['timezone'] = 'Asia/Kolkata';
if (!function_exists('osc_timezone')) {
    function osc_timezone()
    {
        return $GLOBALS['prefs']['osclass']['timezone'] ?? '';
    }
}
$opens = (new DateTimeImmutable('2026-03-18 00:00:00', new DateTimeZone('Asia/Kolkata')))->getTimestamp();
pin('Access::lesson() reads the site zone', array(Decision::LOCKED, Decision::OPEN), array(
    Access::lesson($u['student'], $ids['drip'], false, $opens - 1)->state,
    Access::lesson($u['student'], $ids['drip'], false, $opens)->state,
));
pin('Access::file() reads the same', array(false, true), array(
    Access::file($u['student'], 10, 502, $opens - 1),
    Access::file($u['student'], 10, 502, $opens),
));

exit(harness_result());
