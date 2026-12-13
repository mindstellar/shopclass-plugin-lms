<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The post of the course details form with stand-in role and owner lookups: the token, who is let in, what is kept
 * for the form after a refusal, and that no other teacher's, live or admin-made course is reached.
 * Saves that reach core run in tests/integration/teach-course.php.
 */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\CourseDetails;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\DetailsActions;
use mindstellar\lms\Teacher\Pages;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;

const TESS = 7;
const TARA = 8;
const MO   = 9;

$store = fresh();
Plugin::courses()->save(new Course(10, false, array(), '', array('Bread'), Course::DRAFT));
Plugin::courses()->save(new Course(11, false, array(), '', array(), Course::LIVE));
Plugin::courses()->save(new Course(12));
Plugin::courses()->save(new Course(20, false, array(), '', array(), Course::DRAFT));
$owners = array(10 => TESS, 11 => TESS, 12 => TESS, 20 => TARA);
$policy = new TeacherPolicy(
    $store,
    static fn (int $user): bool => in_array($user, array(TESS, TARA), true),
    static fn (int $item): ?int => $owners[$item] ?? null,
    static fn (int $user): array => array_keys(array_filter($owners, static fn (int $owner): bool => $owner === $user))
);
Pages::$policy            = $policy;
DetailsActions::$details  = new CourseDetails(Plugin::courses(), $policy, new TeacherSettings(static fn (): array => array(array('pk_i_id' => 3, 's_name' => 'Languages'))));
$tokens                   = 0;
DetailsActions::$csrf     = static function () use (&$tokens): void {
    $tokens++;
};
$post = static fn (array $extra = array()): array => $extra + array('id' => '10', 'title' => 'Bread at home', 'description' => '<p>Hi</p>', 'category' => '3', 'price' => '', 'learn' => '', 'certificate' => '1');
$rows = static fn (): array => $store->rows;

harness_section('a post that is not a POST');
$before = $rows();
$r      = DetailsActions::submit('GET', TESS, $post(array('title' => 'Changed')));
pin('goes to the list and checks no token', array('redirect', 'https://example.test/lms-teach-courses', 0), array($r['kind'], $r['to'], $tokens));
pin('and changes nothing', $before, $rows());

harness_section('the token');
$tokens = 0;
DetailsActions::submit('POST', MO, $post());
pin('a POST checks the token before anything else', 1, $tokens);
DetailsActions::$csrf = static function (): void {
    throw new RuntimeException('refused');
};
try {
    DetailsActions::submit('POST', TESS, $post(array('learn' => 'Changed')));
    check('a refused token stops the post', false);
} catch (RuntimeException $e) {
    check('a refused token stops the post', true);
}
pin('and nothing is saved', $before, $rows());
DetailsActions::$csrf = static function () use (&$tokens): void {
    $tokens++;
};

harness_section('who is let in');
$r = DetailsActions::submit('POST', 0, $post());
check('signed out goes to sign in', $r['kind'] === 'redirect' && str_contains($r['to'], 'login?return='), json_encode($r));
pin('a member gets 404', 'not_found', DetailsActions::submit('POST', MO, $post())['kind']);
pin('a member posting a new course gets 404', 'not_found', DetailsActions::submit('POST', MO, $post(array('id' => '0')))['kind']);
$labels = array('another teacher\'s draft' => '20', 'an own live course' => '11', 'an admin-made course' => '12');
foreach ($labels as $label => $id) {
    $r = DetailsActions::submit('POST', TESS, $post(array('id' => $id, 'title' => 'Taken over', 'learn' => 'Mine')));
    pin($label . ' gets 404', 'not_found', $r['kind']);
}
pin('a course that is not there gets 404', 'not_found', DetailsActions::submit('POST', TESS, $post(array('id' => '999')))['kind']);
pin('no row changed', $before, $rows());
$r = DetailsActions::submit('POST', TARA, $post(array('id' => '10')));
pin('the other teacher cannot post to this draft either', 'not_found', $r['kind']);

harness_section('a refused form comes back with what was typed');
$r = DetailsActions::submit('POST', TESS, $post(array('id' => '0', 'title' => '  ', 'description' => '<b>Typed</b>', 'category' => '4', 'price' => '', 'learn' => "One\nTwo", 'certificate' => '')));
pin('it goes back to the new form', 'redirect', $r['kind']);
check('at the details route', str_contains((string) ($r['to'] ?? ''), 'lms-teach-course'), json_encode($r));
pin('with the typed values', array('id' => 0, 'values' => array('title' => '  ', 'description' => '<b>Typed</b>', 'category' => 4, 'price' => '', 'learn' => "One\nTwo", 'certificate' => false)), array('id' => $r['keep']['id'] ?? null, 'values' => $r['keep']['values'] ?? null));
pin('and the fields that were wrong', array('title', 'category'), array_keys($r['keep']['errors'] ?? array()));
check('with no flash line of success', !isset($r['flash']), json_encode($r));
$r = DetailsActions::submit('POST', TESS, $post(array('id' => '10', 'title' => '')));
pin('an edit with no title keeps the course id', array(10, array('title')), array($r['keep']['id'] ?? null, array_keys($r['keep']['errors'] ?? array())));
pin('and still changed nothing', $before, $rows());

exit(harness_result());
