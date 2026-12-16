<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The teacher profile, the headline post and the public page with stand-in account, About and listing reads. */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\EditResult;
use mindstellar\lms\Front\TeacherPage;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Profile;
use mindstellar\lms\Teacher\ProfileActions;
use mindstellar\lms\Teacher\TeacherPolicy;

const ANA   = 7;
const TOM   = 8;
const PLAIN = 9;
const GONE  = 10;
const FORM  = 11;

function osc_has_user_avatar($id)
{
    return (int) $id === ANA;
}
function osc_user_avatar_url($id, $variant = 'thumbnail')
{
    return 'https://example.test/avatar/' . $id . '/' . $variant;
}

$store = fresh();
$owners = array();
$add    = static function (int $id, int $owner, string $state) use (&$owners): void {
    Plugin::courses()->save(new Course($id, false, array(), '', array(), $state));
    $owners[$id] = $owner;
};
$add(20, ANA, Course::LIVE);
$add(21, ANA, Course::LIVE);
$add(22, ANA, '');
$add(30, TOM, Course::LIVE);
$add(40, FORM, Course::LIVE);
$add(50, PLAIN, '');
$items         = new MemoryItems();
$items->owners = &$owners;
$teachers      = array(ANA, TOM);
$policy        = new TeacherPolicy($store, $items, static function (int $user) use (&$teachers): bool {
    return in_array($user, $teachers, true);
});

$accounts = array(
    ANA   => array('name' => 'Ana López', 'username' => 'ana', 'live' => true),
    TOM   => array('name' => 'Tomás', 'username' => 'tom', 'live' => false),
    PLAIN => array('name' => 'Pat', 'username' => 'pat', 'live' => true),
    FORM  => array('name' => 'Fran', 'username' => 'fran', 'live' => true),
);
$infos = array(ANA => array('en_US' => '<p>I teach <b>Spanish</b> &amp; more.</p><p>Second<br>line</p><script>alert(1)</script>', 'es_ES' => 'Hola'), FORM => array('es_ES' => 'Solo español'));
$field = static fn (array $over = array()): array => $over + array('is_course' => true, 'lessons' => 20, 'quizzes' => 2, 'seconds' => 21600, 'free' => false, 'students' => 100);
$all   = array(
    ANA  => array(
        array('id' => 20, 'title' => 'Spanish <i>A1</i>', 'url' => 'https://example.test/p/20', 'photos' => array(array('preview' => 'https://example.test/i/20.jpg')), 'price' => array('formatted' => '€39.00'), 'rating' => array('average' => 4.8, 'count' => 200), 'ext' => array('lms' => array('course' => $field()))),
        array('id' => 21, 'title' => 'Free one', 'url' => 'https://example.test/p/21', 'photos' => array(), 'rating' => array('average' => 4.0, 'count' => 100), 'ext' => array('lms' => array('course' => $field(array('free' => true, 'students' => 84))))),
        array('id' => 22, 'title' => 'ADMIN MADE COURSE', 'url' => 'https://example.test/p/22', 'ext' => array('lms' => array('course' => $field()))),
        array('id' => 23, 'title' => 'NOT A COURSE', 'url' => 'https://example.test/p/23', 'ext' => array('lms' => array('course' => array('is_course' => false)))),
    ),
    TOM  => array(array('id' => 30, 'title' => 'Tom course', 'url' => 'u', 'ext' => array('lms' => array('course' => $field())))),
    FORM => array(array('id' => 40, 'title' => 'Former course', 'url' => 'https://example.test/p/40', 'ext' => array('lms' => array('course' => $field(array('students' => 0)))))),
    PLAIN => array(array('id' => 50, 'title' => 'PLAIN ADMIN', 'url' => 'u', 'ext' => array('lms' => array('course' => $field())))),
);
$reads = array('users' => 0, 'infos' => 0);
$profile = new Profile(
    $store,
    $policy,
    static function (array $ids) use (&$accounts, &$reads): array {
        $reads['users']++;

        return array_intersect_key($accounts, array_flip($ids));
    },
    static function (array $ids) use (&$infos, &$reads): array {
        $reads['infos']++;

        return array_intersect_key($infos, array_flip($ids));
    },
    static function (int $userId) use (&$all): array {
        return $all[$userId] ?? array();
    }
);
$ids  = array('ana' => ANA, 'tom' => TOM, 'pat' => PLAIN, 'fran' => FORM);
$page = new TeacherPage($profile, static fn (string $name): int => $ids[$name] ?? 0);

harness_section('headline');
$r = $profile->saveHeadline(ANA, "  Spanish teacher \n · eleven <b>years</b>  ");
pin('a teacher saves', array(true, EditResult::SAVED), array($r->ok, $r->code));
pin('on one line and as text, so it prints as typed', 'Spanish teacher · eleven &lt;b&gt;years&lt;/b&gt;', $profile->headline(ANA));
pin('what is kept holds no tag', array('headline' => 'Spanish teacher · eleven &lt;b&gt;years&lt;/b&gt;'), json_decode($store->rows[Profile::GROUP][(string) ANA], true));
$profile->saveHeadline(ANA, str_repeat('é', 200));
pin('cut at 120 characters', 120, mb_strlen(Plugin::store()->get(Profile::GROUP, (string) ANA)['headline'], 'UTF-8'));
$profile->saveHeadline(ANA, 'Spanish teacher');
$bad = $profile->saveHeadline(PLAIN, 'Sneaky');
pin('a user without the role is refused', array(false, EditResult::NOT_FOUND, ''), array($bad->ok, $bad->code, $profile->headline(PLAIN)));
pin('and nothing is stored for them', false, isset($store->rows[Profile::GROUP][(string) PLAIN]));
$profile->saveHeadline(TOM, 'Data person');
$store->reads['getMany'] = 0;
pin('headlines of many in one read', array(array(ANA => 'Spanish teacher', TOM => 'Data person'), 1), array($profile->headlines(array(ANA, TOM, PLAIN, 0, ANA)), $store->reads['getMany']));
$profile->saveHeadline(TOM, '   ');
pin('an empty headline removes the row', array('', false), array($profile->headline(TOM), isset($store->rows[Profile::GROUP][(string) TOM])));
$profile->forget(TOM);
pin('forget on a user with none is quiet', '', $profile->headline(TOM));

harness_section('the headline post');
$csrfBefore = $GLOBALS['csrf'];
$actions    = new ProfileActions($profile, static function (): void {
    osc_csrf_check();
});
pin('a GET changes nothing and checks no token', array('redirect', $csrfBefore), array($actions->submit('GET', ANA, 'x')['kind'], $GLOBALS['csrf']));
pin('the headline is still the old one', 'Spanish teacher', $profile->headline(ANA));
$out = $actions->submit('POST', ANA, 'Mine');
pin('a POST checks the token, saves and goes home', array('redirect', $csrfBefore + 1, 'https://example.test/lms-teach', 'Mine'), array($out['kind'], $GLOBALS['csrf'], $out['to'], $profile->headline(ANA)));
pin('another teacher is untouched', '', $profile->headline(TOM));
pin('a visitor goes to sign in', true, str_contains($actions->submit('POST', 0, 'x')['to'], 'login?return='));
pin('a user without the role gets 404 and stores nothing', array('not_found', ''), array($actions->submit('POST', PLAIN, 'x')['kind'], $profile->headline(PLAIN)));

harness_section('About text');
$about = $profile->about(array(ANA, FORM, PLAIN), 'en_US');
pin('plain text, breaks kept', "I teach Spanish &amp; more.\nSecond\nline", $about[ANA] ?? null);
pin('another locale when the wanted one is missing', 'Solo español', $about[FORM] ?? null);
pin('a user with none is left out', false, isset($about[PLAIN]));
pin('the wanted locale wins', 'Hola', $profile->about(array(ANA), 'es_ES')[ANA] ?? null);
$reads['infos'] = 0;
$profile->about(array(ANA, FORM, 5), 'en_US');
pin('one read for the page', 1, $reads['infos']);

harness_section('the public page');
pin('an unknown username is 404', null, $page->resolve('nobody'));
pin('an empty username is 404', null, $page->resolve(''));
pin('a disabled account is 404', null, $page->resolve('tom'));
pin('a plain user whose only course is admin made is 404', null, $page->resolve('pat'));
$view = $page->resolve('ana');
pin('a teacher shows', array('teacher', 'Ana López', 'AL'), array($view['page'], $view['name'], $view['initials']));
pin('only the live teacher courses, no admin-made and no other product', array(20, 21), array_column($view['courses'], 'id'));
pin('the card', array('Spanish &lt;i&gt;A1&lt;/i&gt;', '€39.00', '4.8', 200, '20 lessons · 2 quizzes · 6 h', 'https://example.test/i/20.jpg'), array($view['courses'][0]['title'], $view['courses'][0]['price'], $view['courses'][0]['rating'], $view['courses'][0]['votes'], $view['courses'][0]['meta'], $view['courses'][0]['image']));
pin('a free course says Free and has no photo or rating line when none', array('Free', '', 4.0 > 0 ? '4.0' : ''), array($view['courses'][1]['price'], $view['courses'][1]['image'], $view['courses'][1]['rating']));
pin('the counts: courses, enrolments and the vote-weighted rating', array(array('Courses', '2'), array('Enrolments', '184'), array('Rating', '4.5')), array_map(static fn (array $c): array => array($c['label'], $c['value']), $view['counts']));
pin('the photo, the headline and the About', array('https://example.test/avatar/7/normal', 'Mine', true), array($view['photo'], $view['headline'], str_starts_with($view['about'], 'I teach Spanish')));
osc_set_preference('show_students', '0', Plugin::PAGE);
pin('the student count hides when the setting is off', array('Courses', 'Rating'), array_column($page->resolve('ana')['counts'], 'label'));
osc_set_preference('show_students', '1', Plugin::PAGE);
$noPhoto = $page->resolve('fran');
pin('the role taken away but a live course left: still shown, no photo, initials, no students line', array('F', '', array('Courses', 'Rating'), '—'), array($noPhoto['initials'], $noPhoto['photo'], array_column($noPhoto['counts'], 'label'), $noPhoto['counts'][1]['value']));
$teachers[] = PLAIN;
$all[PLAIN] = array();
pin('a teacher with no live course shows an empty list', array(true, array()), array($page->resolve('pat') !== null, $page->resolve('pat')['courses']));
$teachers = array(ANA, TOM);

harness_section('the page address');
pin('a shown teacher has one', 'https://example.test/lms-teacher-page/ana', $profile->url(ANA));
pin('a disabled account has none', '', $profile->url(TOM));
pin('a user with nothing to show has none', '', $profile->url(PLAIN));
pin('an unknown id has none', '', $profile->url(404));

harness_section('the page markup');
TeacherPage::$view = $view;
ob_start();
require dirname(__DIR__) . '/views/teacher.php';
$html = (string) ob_get_clean();
check('name, headline, About and both courses print', str_contains($html, '<h1>Ana López</h1>') && str_contains($html, 'Mine') && str_contains($html, 'I teach Spanish &amp; more.<br') && str_contains($html, 'Free one') && str_contains($html, 'Spanish &lt;i&gt;A1&lt;/i&gt;'));
check('a draft, a waiting course or an admin course never reaches the HTML', !str_contains($html, 'ADMIN MADE') && !str_contains($html, 'NOT A COURSE') && !str_contains($html, '<script') && !str_contains($html, '<i>'));
check('no card nests a link', substr_count($html, '<a ') === 2 && substr_count($html, '</a>') === 2);
TeacherPage::$view = $page->resolve('fran');
ob_start();
require dirname(__DIR__) . '/views/teacher.php';
$html = (string) ob_get_clean();
check('initials stand in for a missing photo', str_contains($html, 'lms-tp-initials') && !str_contains($html, '<img class="lms-tp-photo"'));
$all[FORM] = array();
$teachers[] = FORM;
TeacherPage::$view = $page->resolve('fran');
ob_start();
require dirname(__DIR__) . '/views/teacher.php';
check('no live course prints one quiet line', str_contains((string) ob_get_clean(), 'Fran has no live course yet.'));

exit(harness_result());
