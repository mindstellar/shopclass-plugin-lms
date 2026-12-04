<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The printable certificate and the public check: who gets which page, what is written, and what the markup prints. */

require __DIR__ . '/lib/pages-kit.php';
// Test output stays buffered so the status codes the page sets still apply (PHP 8.5 refuses them once output is sent).
ob_start();

use mindstellar\lms\Certificates;
use mindstellar\lms\Course;
use mindstellar\lms\Front\CertificatePage;
use mindstellar\lms\Front\Pages;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;

function osc_page_title()
{
    return 'Site <title>';
}
function osc_settings_image_url(string $pageId, string $name, string $variant = ''): string
{
    return $GLOBALS['logoUrl'] ?? '';
}

/** Prints the view file of one of the two pages. */
function cert_render(array $view): string
{
    Pages::$view = $view;
    ob_start();
    require dirname(__DIR__) . '/views/' . ($view['page'] === 'check' ? 'certificate-check' : 'certificate') . '.php';

    return (string) ob_get_clean();
}

/** A fresh course 10 with the switch on, the limiter and the accounts under the test's hand. */
function cert_world(): MemoryEnrolments
{
    $enrol              = lms_world();
    $GLOBALS['prefs']   = array();
    $GLOBALS['logoUrl'] = '';
    $GLOBALS['limited'] = false;
    $GLOBALS['misses']  = 0;
    $GLOBALS['names']   = array(5 => 'Jordan Ellis', 6 => 'Sam Other');
    Certificates::$generator   = null;
    Certificates::$exceeded    = static fn (string $context, int $max, int $window): bool => $GLOBALS['limited'];
    Certificates::$record      = static function (string $context, int $window): void {
        $GLOBALS['misses']++;
    };
    CertificatePage::$nameOf   = static fn (int $userId): ?string => $GLOBALS['names'][$userId] ?? null;

    return $enrol;
}

$enrolledAt  = strtotime('2026-11-01 10:00:00 UTC');
$completedAt = strtotime('2026-11-12 15:30:00 UTC');
$now         = strtotime('2026-11-24 09:00:00 UTC');
$sheetUrl    = 'https://example.test/lms-learn-certificate/10';
$code        = '7f3a9c21e4b0d856';

/** Completes a seat as a mark would, with or without a code. */
$complete = static function (MemoryEnrolments $enrol, int $id, ?string $withCode = null) use ($completedAt): void {
    $enrol->rows[$id]['completedAt'] = $completedAt;
    $enrol->rows[$id]['done']        = 4;
    $enrol->rows[$id]['certCode']    = $withCode;
};

harness_section('the sheet: who gets it');
$enrol = cert_world();
$r     = CertificatePage::sheet(10, 0, false, $now);
pin('signed out: login with the sheet address as the way back', array('redirect', 'https://example.test/login?return=' . rawurlencode($sheetUrl)), array($r['kind'], $r['to'] ?? ''));

$seat = $enrol->insert(5, 10, null, $enrolledAt);
$complete($enrol, $seat->id);
Certificates::$generator = static fn (): string => 'aaaabbbbccccdddd';
$r = CertificatePage::sheet(10, 5, false, $now);
pin('the owner of a completed seat gets the view', 'view', $r['kind']);
pin('a missing code is issued on that page load', 'aaaabbbbccccdddd', $enrol->rows[$seat->id]['certCode']);
pin('and the view shows the stored code', 'aaaabbbbccccdddd', $r['view']['code'] ?? '');
Certificates::$generator = static fn (): string => '1111222233334444';
$r = CertificatePage::sheet(10, 5, false, $now);
pin('a second open keeps the code', array('aaaabbbbccccdddd', 'aaaabbbbccccdddd'), array($r['view']['code'] ?? '', $enrol->rows[$seat->id]['certCode']));
$shown = array_intersect_key($r['view'], array_flip(array('page', 'sample', 'student', 'course', 'school', 'completed', 'checkUrl', 'checkAt', 'counts', 'hasQuiz', 'mineUrl', 'logo')));
ksort($shown);
pin('the view facts', array(
    'checkAt'   => 'example.test/lms-learn-check',
    'checkUrl'  => 'https://example.test/lms-learn-check/aaaabbbbccccdddd',
    'completed' => '12 November 2026',
    'counts'    => array('lessons' => 3, 'quizzes' => 1),
    'course'    => 'Spreadsheets <i>101</i>',
    'hasQuiz'   => true,
    'logo'      => '',
    'mineUrl'   => 'https://example.test/lms-learn',
    'page'      => 'certificate',
    'sample'    => false,
    'school'    => 'Site <title>',
    'student'   => 'Jordan Ellis',
), $shown);

harness_section('the sheet: who does not');
$refused = static function (string $label, \Closure $arrange, int $user = 5, int $item = 10) use ($complete, $enrolledAt, $now): void {
    $enrol = cert_world();
    $seat  = $enrol->insert(5, 10, null, $enrolledAt);
    $complete($enrol, $seat->id);
    $arrange($enrol, $seat->id);
    Certificates::$generator = static fn (): string => 'eeeeeeeeeeeeeeee';
    $before = $enrol->rows;
    pin($label . ': not found', array('kind' => 'not_found'), CertificatePage::sheet($item, $user, false, $now));
    check($label . ': nothing written', $before === $enrol->rows, json_encode($enrol->rows));
};
$refused('another student', static function (): void {
}, 6);
$refused('another student with their own unfinished seat', static function (MemoryEnrolments $enrol) use ($enrolledAt): void {
    $enrol->insert(6, 10, null, $enrolledAt);
}, 6);
$refused('a revoked owner', static function (MemoryEnrolments $enrol, int $id): void {
    $enrol->setStatus($id, 'revoked', null);
});
$refused('a revoked owner who had a code', static function (MemoryEnrolments $enrol, int $id): void {
    $enrol->rows[$id]['certCode'] = '7f3a9c21e4b0d856';
    $enrol->setStatus($id, 'revoked', null);
});
$refused('an unfinished course', static function (MemoryEnrolments $enrol, int $id): void {
    $enrol->rows[$id]['completedAt'] = null;
});
$refused('a course with the switch off', static function (): void {
    $course = Plugin::courses()->find(10);
    $course->certificate = false;
    Plugin::courses()->save($course);
});
$refused('a course that is not there', static function (): void {
}, 5, 77);
$refused('a course whose product is gone', static function (): void {
    mindstellar\lms\Products::$finder = static fn (array $ids): array => array();
});
$refused('an owner whose account is gone', static function (): void {
    unset($GLOBALS['names'][5]);
});

harness_section('the sample');
$enrol  = cert_world();
$before = $enrol->rows;
$r      = CertificatePage::sheet(10, 0, true, $now);
pin('an admin without a seat gets the sample', array('view', true, 'Student name', CertificatePage::SAMPLE_CODE, '', '24 November 2026'), array($r['kind'], $r['view']['sample'] ?? null, $r['view']['student'] ?? '', $r['view']['code'] ?? '', $r['view']['checkUrl'] ?? 'x', $r['view']['completed'] ?? ''));
check('and nothing is written', $before === $enrol->rows && $enrol->codeReads === 0);
$html = cert_render($r['view']);
check('the sample says it is one and has no copy button', str_contains($html, 'lms-cert-sample') && !str_contains($html, 'data-lms-copy') && str_contains($html, 'data-lms-print'), $html);
$seat = $enrol->insert(7, 10, null, $enrolledAt);
$before = $enrol->rows;
$r = CertificatePage::sheet(10, 7, true, $now);
check('an admin with an unfinished seat of their own gets the sample too, nothing written', ($r['view']['sample'] ?? false) === true && $before === $enrol->rows);
$course = Plugin::courses()->find(10);
$course->certificate = false;
Plugin::courses()->save($course);
pin('no sample for a switch-off course', 'not_found', CertificatePage::sheet(10, 0, true, $now)['kind']);
pin('no sample for a missing course', 'not_found', CertificatePage::sheet(77, 0, true, $now)['kind']);

harness_section('the sheet markup');
$enrol = cert_world();
$seat  = $enrol->insert(5, 10, null, $enrolledAt);
$complete($enrol, $seat->id, $code);
$GLOBALS['names'][5] = 'Jo <b>"Ellis"';
$GLOBALS['logoUrl']  = 'https://example.test/logo.png?a=1&b="2"';
osc_set_preference('school_name', 'School <b>"A"', 'lms');
osc_set_preference('signed_by', 'Helen <b>"Marsh"', 'lms');
osc_set_preference('signer_role', 'Director <b>"here"', 'lms');
$view = CertificatePage::sheet(10, 5, false, $now)['view'];
$html = cert_render($view);
check('no raw name, title, school, signer or role', !str_contains($html, '<b>"') && !str_contains($html, '<i>101') && !str_contains($html, 'b="2"'), $html);
foreach (array(
    'the student name'   => '<div class="lms-cert-name">Jo &lt;b&gt;&quot;Ellis&quot;</div>',
    'the course title'   => '<div class="lms-cert-course">Spreadsheets &lt;i&gt;101&lt;/i&gt;</div>',
    'the school'         => 'School &lt;b&gt;&quot;A&quot;</div>',
    'the logo'           => '<img src="https://example.test/logo.png?a=1&amp;b=&quot;2&quot;" alt="">',
    'the signer, twice'  => '<span class="lms-cert-hand" aria-hidden="true">Helen &lt;b&gt;&quot;Marsh&quot;</span><b>Helen &lt;b&gt;&quot;Marsh&quot;</b>Director &lt;b&gt;&quot;here&quot;</div>',
    'the school on the seal' => 'School &lt;b&gt;&quot;A&quot; · Certified complete ·</textPath>',
    'the sentence with a quiz' => '<div class="lms-cert-for">has completed every lesson and passed every quiz of</div>',
    'the counts and the date' => '<div class="lms-cert-detail">3 lessons · 1 quiz · completed on 12 November 2026</div>',
    'where to check it'  => '<span class="lms-cert-part">example.test/lms-learn-check</span><b>' . $code . '</b>',
    'the copy button, hidden until the script runs' => 'data-lms-copy="https://example.test/lms-learn-check/' . $code . '" data-copied="Link copied" hidden>',
    'the print button, hidden too' => 'data-lms-print hidden>',
) as $label => $part) {
    check('it prints ' . $label, str_contains($html, $part), $html);
}
check('no comment reaches the page', !str_contains($html, '<!--'));
$plain = 'localhost:8030/index.php?page=custom&route=lms-learn-check&code=';
pin('an address with the code in the query string ends before the code', $plain, CertificatePage::printed('http://' . $plain . $code, $code));
pin('an address that does not end with the code is printed whole', 'example.test/c/' . $code . '/x', CertificatePage::printed('https://example.test/c/' . $code . '/x', $code));
$query = cert_render(array('checkAt' => $plain) + $view);
check('it breaks only after ? and &, and the code is printed once', str_contains($query, '<span class="lms-cert-part">localhost:8030/index.php?</span><wbr><span class="lms-cert-part">page=custom&amp;</span><wbr><span class="lms-cert-part">route=lms-learn-check&amp;</span><wbr><span class="lms-cert-part">code=</span><b>' . $code . '</b>') && substr_count($query, '>' . $code . '<') === 1, $query);
check('a short school name keeps its letter shapes on the seal', str_contains($html, 'lengthAdjust="spacing"'));
osc_set_preference('school_name', str_repeat('Long name ', 9), 'lms');
check('a long one is drawn narrower so it fits the ring', str_contains(cert_render(CertificatePage::sheet(10, 5, false, $now)['view']), 'lengthAdjust="spacingAndGlyphs"'));

osc_set_preference('show_counts', '0', 'lms');
osc_set_preference('signed_by', '', 'lms');
osc_set_preference('signer_role', 'Director', 'lms');
$GLOBALS['logoUrl'] = '';
$quiz = Plugin::lessons()->find(lms_lesson_id('Quiz one'));
$course = Plugin::courses()->find(10);
$course->sections[0]['items'] = array_values(array_diff($course->sections[0]['items'], array($quiz->id)));
Plugin::courses()->save($course);
$view = CertificatePage::sheet(10, 5, false, $now)['view'];
$html = cert_render($view);
pin('no quiz in today\'s outline', false, $view['hasQuiz']);
check('a course with no quiz gets the shorter sentence', str_contains($html, '<div class="lms-cert-for">has completed every lesson of</div>') && !str_contains($html, 'passed every quiz'), $html);
check('counts off: only the date', str_contains($html, '<div class="lms-cert-detail">completed on 12 November 2026</div>'), $html);
check('no signer: the cell stays, empty, and a role alone is not printed', str_contains($html, '<div class="lms-cert-sig is-empty"></div>') && !str_contains($html, 'lms-cert-hand') && !str_contains($html, 'Director'), $html);
check('no logo: no img', !str_contains($html, '<img'), $html);
osc_set_preference('show_counts', '1', 'lms');
check('counts on with no quiz: lessons only', str_contains(cert_render(CertificatePage::sheet(10, 5, false, $now)['view']), '<div class="lms-cert-detail">3 lessons · completed on 12 November 2026</div>'));

harness_section('the check');
$enrol = cert_world();
osc_set_preference('school_name', 'Fernhill Academy', 'lms');
$seat  = $enrol->insert(5, 10, null, $enrolledAt);
$complete($enrol, $seat->id, $code);
$before = $enrol->rows;
$r      = CertificatePage::check($code, $now);
pin('a valid code: the view', array('view', 'check', Certificates::VALID), array($r['kind'], $r['view']['page'] ?? '', $r['view']['status'] ?? ''));
$html = cert_render($r['view']);
$facts = array('<dt>Student</dt><dd>Jordan Ellis</dd>', '<dt>Course</dt><dd>Spreadsheets &lt;i&gt;101&lt;/i&gt;</dd>', '<dt>School</dt><dd>Fernhill Academy</dd>', '<dt>Completed</dt><dd>12 November 2026</dd>', '<dt>Certificate</dt><dd><code>' . $code . '</code></dd>');
$holds = static fn (string $html): array => array_values(array_filter($facts, static fn (string $fact): bool => !str_contains($html, $fact)));
pin('it holds the five facts', array(), $holds($html));
check('under the valid heading', str_contains($html, 'lms-check-status is-valid') && str_contains($html, '<h1>Valid certificate</h1>') && str_contains($html, 'Issued by Fernhill Academy and still in force.') && !str_contains($html, 'No longer valid'), $html);
pin('a valid code is never counted as a miss', 0, $GLOBALS['misses']);
check('and a check writes nothing', $before === $enrol->rows);
pin('upper case is the same code', array('view', $code), (static fn (array $r): array => array($r['kind'], $r['view']['code'] ?? ''))(CertificatePage::check(strtoupper($code), $now)));

$enrol->setStatus($seat->id, 'revoked', null);
$r    = CertificatePage::check($code, $now);
$html = cert_render($r['view'] ?? array('page' => 'check', 'status' => 'busy'));
pin('a revoked seat: the view, as revoked', array('view', Certificates::REVOKED), array($r['kind'], $r['view']['status'] ?? ''));
pin('it still holds the five facts', array(), $holds($html));
check('under the withdrawn heading', str_contains($html, 'lms-check-status is-revoked') && str_contains($html, '<h1>No longer valid</h1>') && str_contains($html, 'Fernhill Academy has withdrawn this certificate.') && !str_contains($html, 'Valid certificate') && !str_contains($html, 'still in force'), $html);
pin('a revoked code is not a miss either', 0, $GLOBALS['misses']);
$enrol->setStatus($seat->id, 'active', null);

foreach (array('an unknown code' => 'ffffffffffffffff', 'a code of the wrong shape' => 'nothex', 'an empty code' => '', 'the sample code' => CertificatePage::SAMPLE_CODE) as $label => $wrong) {
    $GLOBALS['misses'] = 0;
    pin($label . ': not found, counted once', array(array('kind' => 'not_found'), 1), array(CertificatePage::check($wrong, $now), $GLOBALS['misses']));
}
$GLOBALS['misses'] = 0;
$course = Plugin::courses()->find(10);
$course->certificate = false;
Plugin::courses()->save($course);
pin('a real code of a switch-off course reads as unknown', array('not_found', 1), array(CertificatePage::check($code, $now)['kind'], $GLOBALS['misses']));
$course->certificate = true;
Plugin::courses()->save($course);
unset($GLOBALS['names'][5]);
pin('a code whose account is gone: not found', 'not_found', CertificatePage::check($code, $now)['kind']);
$GLOBALS['names'][5] = 'Jordan Ellis';

harness_section('past the limit');
$GLOBALS['limited'] = true;
$GLOBALS['misses']  = 0;
$enrol->codeReads   = 0;
$r = CertificatePage::check($code, $now);
pin('a real code answers busy', 'busy', $r['kind']);
pin('before any lookup, and nothing more is counted', array(0, 0), array($enrol->codeReads, $GLOBALS['misses']));
pin('a wrong code answers busy too', 'busy', CertificatePage::check('ffffffffffffffff', $now)['kind']);
$html = cert_render($r['view']);
check('the busy view says to wait', str_contains($html, '<p class="lms-check-note is-busy">Too many checks from your connection. Try again in an hour.</p>'), $html);
check('and holds no name, course, school or code', !str_contains($html, 'Jordan') && !str_contains($html, 'Spreadsheets') && !str_contains($html, 'Fernhill') && !str_contains($html, $code) && !str_contains($html, '<dl'), $html);

harness_section('the init hook');
$open = static function (string $route, array $params): array {
    Routes::$current       = $route;
    Params::$params        = $params;
    Pages::$view           = null;
    $GLOBALS['enqueued']   = array();
    Pages::takeSent();
    http_response_code(200);
    try {
        Pages::prepare(strtotime('2026-11-24 09:00:00 UTC'));
        $to = '';
    } catch (Redirected $e) {
        $to = $e->getMessage();
    }

    return array('sent' => Pages::takeSent(), 'status' => http_response_code(), 'view' => Pages::$view, 'to' => $to, 'enqueued' => $GLOBALS['enqueued']);
};
$r = $open(Routes::CHECK, array('code' => $code));
pin('busy on the check route: 429 with Retry-After and the three headers', array(429, array('Cache-Control: private, no-store', 'X-Robots-Tag: noindex, nofollow', 'Referrer-Policy: no-referrer', 'Retry-After: 3600')), array($r['status'], $r['sent']));
pin('with the busy view and the certificate sheet only', array('busy', array('style:lms-certificate')), array($r['view']['status'] ?? '', $r['enqueued']));
$GLOBALS['limited'] = false;
$r = $open(Routes::CHECK, array('code' => $code));
pin('a valid check: 200, private, not indexed, no referrer', array(200, array('Cache-Control: private, no-store', 'X-Robots-Tag: noindex, nofollow', 'Referrer-Policy: no-referrer')), array($r['status'], $r['sent']));
pin('with the view of that code', array('check', $code), array($r['view']['page'] ?? '', $r['view']['code'] ?? ''));
pin('and the page title', 'Certificate check - Site <title>', Pages::title('Site <title>'));
$GLOBALS['lmsUser'] = 0;
$r = $open(Routes::CERTIFICATE, array('id' => 10));
check('the sheet route signed out: private, to login, no view', $r['sent'] === array('Cache-Control: private, no-store') && str_contains($r['to'], 'login?return=' . rawurlencode($sheetUrl)) && $r['view'] === null, json_encode($r));
$GLOBALS['lmsUser'] = 5;
$r = $open(Routes::CERTIFICATE, array('id' => 10));
pin('the sheet route for the owner: private, the view, both sheets and the script', array(array('Cache-Control: private, no-store'), 'certificate', array('style:lms-certificate', 'style:lms-front', 'script:lms-front')), array($r['sent'], $r['view']['page'] ?? '', $r['enqueued']));
pin('and the title names the course', 'Certificate · Spreadsheets <i>101</i> - Site <title>', Pages::title('Site <title>'));
Pages::$view = null;
pin('another page keeps its title', 'Site <title>', Pages::title('Site <title>'));
$GLOBALS['lmsUser'] = 0;
Routes::$current    = null;

exit(harness_result());
