<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Certificate codes, the status of a seat's certificate and the check limit, on a memory store. */

require __DIR__ . '/lib/front.php';

use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Courses;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;

$store   = fresh();
$enrol   = new MemoryEnrolments();
Plugin::$enrolmentStore = $enrol;
$courses = new Courses($store);
$on      = new Course(10, false, true);
$off     = new Course(11, false, false);
$courses->save($on);
$courses->save($off);
$code = '0123456789abcdef';
$seat = static fn (string $status, ?int $completedAt, ?string $certCode, int $item = 10): Enrolment => new Enrolment(1, 7, $item, null, $status, 1760000000, $completedAt, $certCode);

harness_section('a new code');
$first = Certificates::newCode();
check('16 lower-case hex characters', preg_match('/^[0-9a-f]{16}$/', $first) === 1, $first);
check('and another one each call', count(array_unique(array($first, Certificates::newCode(), Certificates::newCode()))) === 3);

harness_section('status');
pin('active, completed, with a code, switch on', Certificates::VALID, Certificates::status($seat(Enrolment::ACTIVE, 1770000000, $code), $on));
pin('the same seat revoked', Certificates::REVOKED, Certificates::status($seat(Enrolment::REVOKED, 1770000000, $code), $on));
pin('not completed', Certificates::NONE, Certificates::status($seat(Enrolment::ACTIVE, null, $code), $on));
pin('no code', Certificates::NONE, Certificates::status($seat(Enrolment::ACTIVE, 1770000000, null), $on));
pin('switch off', Certificates::NONE, Certificates::status($seat(Enrolment::ACTIVE, 1770000000, $code, 11), $off));
pin('revoked with the switch off', Certificates::NONE, Certificates::status($seat(Enrolment::REVOKED, 1770000000, $code, 11), $off));
pin('course gone', Certificates::NONE, Certificates::status($seat(Enrolment::ACTIVE, 1770000000, $code), null));
pin('a seat of another course than the one given', Certificates::NONE, Certificates::status($seat(Enrolment::ACTIVE, 1770000000, $code, 11), $on));
pin('no row', Certificates::NONE, Certificates::status(null, $on));

harness_section('available');
pin('completed and active, no code yet', true, Certificates::available($seat(Enrolment::ACTIVE, 1770000000, null), $on));
pin('with a code', true, Certificates::available($seat(Enrolment::ACTIVE, 1770000000, $code), $on));
pin('revoked', false, Certificates::available($seat(Enrolment::REVOKED, 1770000000, $code), $on));
pin('unfinished', false, Certificates::available($seat(Enrolment::ACTIVE, null, null), $on));
pin('switch off', false, Certificates::available($seat(Enrolment::ACTIVE, 1770000000, $code, 11), $off));
pin('course gone', false, Certificates::available($seat(Enrolment::ACTIVE, 1770000000, $code), null));
pin('no row', false, Certificates::available(null, $on));

harness_section('issue');
$a = $enrol->insert(7, 10, null, 1760000000);
$enrol->rows[$a->id]['completedAt'] = 1770000000;
$enrol->rows[$a->id]['done']        = 3;
$enrol->rows[$a->id]['progress']    = array(5 => array('done' => 1770000000));
$issued = Certificates::issue($enrol->get($a->id));
check('a completed row gets a code', preg_match('/^[0-9a-f]{16}$/', (string) $issued?->certCode) === 1, (string) $issued?->certCode);
pin('it is stored', $issued?->certCode, $enrol->get($a->id)->certCode);
pin('progress, count and date are as they were', array(array(5 => array('done' => 1770000000)), 3, 1770000000), array($enrol->get($a->id)->progress, $enrol->get($a->id)->done, $enrol->get($a->id)->completedAt));
pin('the second call answers the same code', $issued?->certCode, Certificates::issue($enrol->get($a->id))?->certCode);
pin('also when asked with the row as read before the first call', $issued?->certCode, Certificates::issue($a)?->certCode);
pin('and the row still has it', $issued?->certCode, $enrol->get($a->id)->certCode);
$b      = $enrol->insert(8, 10, null, 1760000000);
$before = $enrol->rows;
pin('an unfinished row answers null', null, Certificates::issue($b));
pin('and nothing is written', $before, $enrol->rows);
pin('a row that is gone answers null', null, Certificates::issue(new Enrolment(987, 7, 10, null, Enrolment::ACTIVE, 1760000000, 1770000000)));
$c = $enrol->insert(9, 10, null, 1760000000);
$enrol->rows[$c->id]['completedAt'] = 1770000000;
$enrol->setStatus($c->id, Enrolment::REVOKED, null);
check('a revoked completed row still gets its code', preg_match('/^[0-9a-f]{16}$/', (string) Certificates::issue($enrol->get($c->id))?->certCode) === 1);

harness_section('find');
$real  = (string) $enrol->get($a->id)->certCode;
$found = Certificates::find($real);
pin('a real code', array(Certificates::VALID, $a->id, 10), array($found['status'], $found['seat']?->id, $found['course']?->itemId));
$upper = Certificates::find(strtoupper($real));
pin('upper case is the same code', array(Certificates::VALID, $a->id), array($upper['status'], $upper['seat']?->id));
pin('a revoked seat', array(Certificates::REVOKED, $c->id), (static fn (array $f): array => array($f['status'], $f['seat']?->id))(Certificates::find((string) $enrol->get($c->id)->certCode)));
$none = array('status' => Certificates::NONE, 'seat' => null, 'course' => null);
$enrol->codeReads = 0;
pin('an empty code', $none, Certificates::find(''));
pin('15 characters', $none, Certificates::find(substr($real, 0, 15)));
pin('17 characters', $none, Certificates::find($real . '0'));
pin('a letter that is not hex', $none, Certificates::find('g' . substr($real, 1)));
pin('a code with a space around it', $none, Certificates::find(' ' . substr($real, 1)));
pin('a wrong shape is never looked up', 0, $enrol->codeReads);
pin('a code nobody has', $none, Certificates::find('ffffffffffffffff'));
pin('is looked up once', 1, $enrol->codeReads);
$on->certificate = false;
$courses->save($on);
pin('switch off: the code answers nothing', $none, Certificates::find($real));
$on->certificate = true;
$courses->save($on);
pin('switch on again: valid, same seat', array(Certificates::VALID, $a->id), (static fn (array $f): array => array($f['status'], $f['seat']?->id))(Certificates::find($real)));
$courses->remove(10);
pin('course gone: nothing', $none, Certificates::find($real));

harness_section('addresses');
pin('the sheet has the course id and no code', 'https://example.test/' . Routes::CERTIFICATE . '/10', Certificates::sheetUrl(10));
pin('the check link has the code', 'https://example.test/' . Routes::CHECK . '/' . $code, Certificates::checkUrl($code));
foreach (array(Routes::CERTIFICATE, Routes::CHECK) as $route) {
    Routes::$current = $route;
    pin('current() knows ' . $route, $route, Routes::current());
}
Routes::$current = null;

harness_section('the check limit');
$calls = array();
Certificates::$exceeded = static function (string $context, int $max, int $window) use (&$calls): bool {
    $calls[] = array('exceeded', $context, $max, $window);

    return $max === 5;
};
Certificates::$record = static function (string $context, int $window) use (&$calls): void {
    $calls[] = array('record', $context, $window);
};
pin('unset: asks with 30 an hour', array(false, array(array('exceeded', 'lms_cert_check', 30, 3600))), array(Certificates::limited(), $calls));
$calls = array();
Certificates::miss();
pin('a miss is recorded for the hour', array(array('record', 'lms_cert_check', 3600)), $calls);
$calls = array();
osc_set_preference('check_limit', '5', Plugin::PAGE);
pin('the stored limit is the one asked with, and its answer comes back', array(true, array(array('exceeded', 'lms_cert_check', 5, 3600))), array(Certificates::limited(), $calls));
$calls = array();
osc_set_preference('check_limit', '0', Plugin::PAGE);
pin('0: never limited', false, Certificates::limited());
Certificates::miss();
pin('and the limiter is never called', array(), $calls);
osc_set_preference('check_limit', '-4', Plugin::PAGE);
pin('a negative number is no limit too', array(false, array()), array(Certificates::limited(), $calls));
osc_set_preference('check_limit', 'many', Plugin::PAGE);
Certificates::limited();
pin('a value that is no number falls back to 30', 30, $calls[0][2] ?? null);

exit(harness_result());
