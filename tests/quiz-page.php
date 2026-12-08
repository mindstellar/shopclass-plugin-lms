<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Every quiz page, printed and searched: nothing in it tells a right option from a wrong one. */

require __DIR__ . '/lib/pages-kit.php';

use mindstellar\lms\Course;
use mindstellar\lms\Front\PageData;
use mindstellar\lms\Front\Routes;
use mindstellar\lms\Plugin;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

$enrolledAt = strtotime('2026-11-18 10:00:00 UTC');
$now        = strtotime('2026-11-20 12:00:00 UTC');
$options    = array(111, 112, 113, 121, 122, 123);
$questions  = array('QTEXT-ONE', 'QTEXT-TWO', 'QTEXT-THREE');

/** A fresh course with a student (user 5) and the three-question quiz. */
$world = static function (array $set = array()) use ($enrolledAt): int {
    lms_world();
    Plugin::$enrolmentStore->insert(5, 10, null, $enrolledAt);

    return lms_real_quiz($set);
};
$view = static fn (int $quizId, int $user = 5, bool $admin = false, bool $take = false): array => PageData::resolve(Routes::LESSON, $quizId, $user, $admin, $now, $take)['view'];
$try  = static fn (int $quizId, int $right): string => Plugin::enrolments()->attempt(5, 10, $quizId, lms_answers($right), Quiz::rev(Plugin::lessons()->find($quizId)->quiz))['kind'];

/** The .lms-choice blocks of a page by option id, each with its own id, text and letter blanked. */
$choices = static function (string $html): array {
    $out = array();
    preg_match_all('~<div class="lms-choice">.*?</label></div>~s', $html, $found);
    foreach ($found[0] as $block) {
        if (preg_match('~value="(\d+)"~', $block, $m) !== 1) {
            continue;
        }
        $plain = preg_replace(
            array('~lms-o' . $m[1] . '\b~', '~value="' . $m[1] . '"~', '~<span class="lms-key">[A-J]</span>~', '~<span class="lms-choice-text">[^<]*</span>~'),
            array('lms-oN', 'value="N"', '<span class="lms-key">?</span>', '<span class="lms-choice-text">?</span>'),
            $block
        );
        $out[(int) $m[1]] = $plain;
    }

    return $out;
};

/** Stores the quiz again with every right flag turned over; the try already stored stays as it is. */
$flip = static function (int $quizId): void {
    $stored = Plugin::lessons()->find($quizId);
    foreach ($stored->quiz['questions'] as &$question) {
        foreach ($question['options'] as &$option) {
            $option['right'] = !$option['right'];
        }
    }
    unset($question, $option);
    Plugin::lessons()->save($stored);
};

/** Draws the page before and after the flip: a page that told right from wrong in any way would change. */
$same = static function (string $label, int $quizId, \Closure $draw) use ($flip): void {
    $print  = static fn (array $view): array => array(lms_render($view), json_encode($view['quiz']));
    $before = $print($draw());
    $flip($quizId);
    $after = $print($draw());
    pin($label . ': the page is the same whichever options are right', $before[0], $after[0]);
    pin($label . ': so is the quiz data behind it', $before[1], $after[1]);
};

/** What every page must hold back, whatever its mode. */
$clean = static function (string $label, array $view, string $html): void {
    check($label . ': no script block and no comment', stripos($html, '<script') === false && !str_contains($html, '<!--'), $html);
    check($label . ': no JSON in the page', !str_contains($html, '{"') && !str_contains($html, '[{'), $html);
    $json = (string) json_encode($view['quiz']['paper'] ?? array());
    check($label . ': the questions in the view carry no right flag', !str_contains($json, 'right'), $json);
};

harness_section('a question about code');
$quizId  = $world(array('reveal' => true));
$coded   = Plugin::lessons()->find($quizId);
$answers = array('<h1>Hello</h1>', '<h1>Hello<h1>', '<hello</h1>');
$coded->title                      = Text::store('The <h1> quiz', 200);
$coded->quiz['intro']              = Text::store('Think of <p>.', 200);
$coded->quiz['questions'][0]['text'] = Text::store('What is <h1>?', 200);
foreach ($answers as $i => $answer) {
    $coded->quiz['questions'][0]['options'][$i]['text'] = Text::store($answer, 200);
}
Plugin::lessons()->save($coded);
$html = lms_render($view($quizId));
$seen = static fn (string $class, string $html): array => preg_match_all('~<(\w+) class="' . $class . '">([^<]*)</\1>~', $html, $m) > 0 ? array_map(static fn (string $t): string => html_entity_decode($t, ENT_QUOTES | ENT_HTML5), $m[2]) : array();
pin('the student reads the answers as typed', $answers, array_slice($seen('lms-choice-text', $html), 0, 3));
pin('and the question and the note', array('What is <h1>?', 'Think of <p>.'), array($seen('lms-q-text', $html)[0] ?? null, $seen('lms-quiz-intro', $html)[0] ?? null));
check('nothing of it is markup', !str_contains($html, '<h1>Hello') && !str_contains($html, '<hello') && str_contains($html, '<h1>The &lt;h1&gt; quiz</h1>'), $html);
$try($quizId, 1);
check('nor on the result page', str_contains(lms_render($view($quizId)), '<span>What is &lt;h1&gt;?</span>'), lms_render($view($quizId)));

harness_section('taking the quiz');
foreach (array('in stored order' => false, 'shuffled' => true) as $order => $shuffle) {
    $quizId = $world(array('shuffle' => $shuffle));
    $v      = $view($quizId);
    $html   = lms_render($v);
    $label  = 'take, ' . $order;
    pin($label . ': the page is the questions', 'take', $v['quiz']['mode']);
    $clean($label, $v, $html);
    check($label . ': the word right is nowhere', stripos($html, 'right') === false, $html);
    foreach ($options as $id) {
        pin($label . ': option ' . $id . ' is printed once', 1, substr_count($html, 'OPT-' . $id));
    }
    foreach ($questions as $text) {
        pin($label . ': ' . $text . ' is printed once', 1, substr_count($html, $text));
    }
    check($label . ': no option id is printed outside its own row', preg_match('~\b1[123][123]\b~', (string) preg_replace('~<div class="lms-choice">.*?</label></div>~s', '', $html)) === 0, $html);
    $blocks = $choices($html);
    pin($label . ': every option has its block', array(111, 112, 113, 121, 122, 123, 131, 132), (static function (array $ids): array {
        sort($ids);

        return $ids;
    })(array_keys($blocks)));
    pin($label . ': the options of the one-answer question differ in id, text and letter only', 1, count(array_unique(array($blocks[111], $blocks[112], $blocks[113]))));
    pin($label . ': so do those of the several-answers question', 1, count(array_unique(array($blocks[121], $blocks[122], $blocks[123]))));
    pin($label . ': and true and false', 1, count(array_unique(array($blocks[131], $blocks[132]))));
    preg_match_all('~<fieldset class="lms-question" data-lms-q="(\d+)" data-type="([a-z]+)">(.*?)</fieldset>~s', $html, $sets, PREG_SET_ORDER);
    pin($label . ': the questions keep their order and say their kind', array(array('101', 'single'), array('102', 'multi'), array('103', 'bool')), array_map(static fn (array $s): array => array($s[1], $s[2]), $sets));
    foreach ($sets as $set) {
        preg_match_all('~<span class="lms-key">([A-J])</span>~', $set[3], $keys);
        pin($label . ': question ' . $set[1] . ' letters its rows from A down', array_slice(array('A', 'B', 'C'), 0, count($keys[1])), $keys[1]);
    }
    preg_match_all('~\sdata-[a-z-]+~', $html, $data);
    pin($label . ': the only data attributes are the script\'s hooks and texts', array(), array_values(array_diff(array_unique(array_map('trim', $data[0])), array(
        'data-lms-learn', 'data-lms-bar', 'data-lms-count', 'data-lms-section', 'data-lms-n', 'data-lms-quiz', 'data-left', 'data-all',
        'data-lms-q', 'data-type', 'data-lms-q-back', 'data-lms-q-next',
    ))));
    if (!$shuffle) {
        $same($label, $quizId, static fn (): array => $view($quizId));
    }
}

harness_section('the order of a shuffled quiz');
$quizId = $world(array('shuffle' => true));
$orders = array();
for ($i = 0; $i < 40; $i++) {
    preg_match_all('~name="a\[101\]\[\]" id="lms-o(\d+)"~', lms_render($view($quizId)), $m);
    $orders[implode(',', $m[1])] = true;
    preg_match_all('~name="a\[103\]\[\]" id="lms-o(\d+)"~', lms_render($view($quizId)), $bool);
    $orders['bool:' . implode(',', $bool[1])] = true;
}
check('options move between page loads', count(array_filter(array_keys($orders), static fn (string $k): bool => !str_starts_with($k, 'bool:'))) > 1, implode(' | ', array_keys($orders)));
check('true and false stay put', isset($orders['bool:131,132']) && !isset($orders['bool:132,131']));

harness_section('pages with no question');
$quizId = $world();
$v      = $view($quizId, 0, true);
$html   = lms_render($v);
pin('admin preview: the mode', 'admin', $v['quiz']['mode']);
$clean('admin preview', $v, $html);
check('admin preview: the word right is nowhere', stripos($html, 'right') === false, $html);
$blocks = $choices($html);
pin('admin preview: every option once, all alike', array(8, 1, 1, 1), array(count($blocks), count(array_unique(array($blocks[111], $blocks[112], $blocks[113]))), count(array_unique(array($blocks[121], $blocks[122], $blocks[123]))), count(array_unique(array($blocks[131], $blocks[132])))));

$same('admin preview', $quizId, static fn (): array => $view($quizId, 0, true));

$stored          = Plugin::lessons()->find($quizId);
$stored->preview = true;
Plugin::lessons()->save($stored);
foreach (array('enrol, signed out' => 0, 'enrol, signed in' => 6) as $label => $user) {
    $v    = $view($quizId, $user);
    $html = lms_render($v);
    pin($label . ': the mode', 'enrol', $v['quiz']['mode']);
    $clean($label, $v, $html);
    check($label . ': no question, option or form', !str_contains($html, 'QTEXT') && !str_contains($html, 'OPT-') && !str_contains($html, 'lms-question') && !str_contains($html, '<form') && stripos($html, 'right') === false, $html);
    check($label . ': the view holds no question either', !str_contains((string) json_encode($v), 'QTEXT') && !str_contains((string) json_encode($v), 'OPT-'));
    $same($label, $quizId, static fn (): array => $view($quizId, $user));
}

$quizId = $world(array('questions' => array()));
$v      = $view($quizId);
$html   = lms_render($v);
pin('draft: the mode', 'draft', $v['quiz']['mode']);
$clean('draft', $v, $html);
check('draft: no form and no question', !str_contains($html, '<form') && !str_contains($html, 'lms-question'));

harness_section('results');
/** Every result state with the list of answers on and off: [settings, tries, verdict]. */
$states = array(
    'pass'                 => array(array('pass' => 60), array(2), 'pass'),
    'pass, all right'      => array(array('pass' => 100), array(3), 'pass'),
    'fail'                 => array(array('attempts' => 3), array(1), 'fail'),
    'fail, nothing right'  => array(array(), array(0), 'fail'),
    'no attempts left'     => array(array('attempts' => 2), array(2, 1), 'none'),
);
foreach (array('answers shown' => true, 'answers hidden' => false) as $mode => $reveal) {
    foreach ($states as $name => [$set, $tries, $verdict]) {
        $label  = $name . ', ' . $mode;
        $quizId = $world($set + array('reveal' => $reveal));
        foreach ($tries as $right) {
            $try($quizId, $right);
        }
        $v    = $view($quizId);
        $html = lms_render($v);
        pin($label . ': the page is the result', array('result', $verdict), array($v['quiz']['mode'], $v['quiz']['result']['verdict']));
        $clean($label, $v, $html);
        check($label . ': no option text, option id or input', !str_contains($html, 'OPT-') && preg_match('~\b1[123][123]\b~', $html) === 0 && !str_contains($html, '<input') && !str_contains($html, '<form'), $html);
        $json = (string) json_encode($v['quiz']);
        check($label . ': the view holds no option and no question id', !str_contains($json, 'OPT-') && !str_contains($json, 'options') && preg_match('~\b1[0-3][1-3]\b~', $json) === 0, $json);
        if (!$reveal) {
            check($label . ': no list of answers and no question text', !str_contains($html, 'lms-answers') && !str_contains($html, 'QTEXT') && $v['quiz']['result']['answers'] === array(), $html);
            $same($label, $quizId, static fn (): array => $view($quizId));
            continue;
        }
        $last = end($tries);
        preg_match_all('~<li class="(is-right|is-wrong)"><span class="lms-st (?:is-done|is-wrong)" aria-hidden="true"></span><span>([^<]*)</span><small>([^<]*)</small></li>~', $html, $rows, PREG_SET_ORDER);
        $want = array();
        foreach ($questions as $i => $text) {
            $want[] = $i < $last ? array('is-right', $text, 'Right') : array('is-wrong', $text, 'Not right');
        }
        pin($label . ': each question of the last try, right or not right, and no more', $want, array_map(static fn (array $r): array => array($r[1], $r[2], $r[3]), $rows));
        pin($label . ': the list is all the section holds', count($questions), substr_count(substr($html, (int) strpos($html, 'lms-answers')), '<li'));
        check($label . ': it says right answers are not shown', str_contains($html, 'Right answers are not shown'));
        $same($label, $quizId, static fn (): array => $view($quizId));
    }
}

harness_section('the pass that finishes the course');
foreach (array('certificates on' => true, 'certificates off' => false) as $label => $switch) {
    $quizId = $world();
    $typing = Plugin::lessons()->find(lms_lesson_id('Typing data'));
    $typing->drip = 0;
    Plugin::lessons()->save($typing);
    $stored = Plugin::courses()->find(10);
    Plugin::courses()->save(new Course(10, $switch, $stored->sections));
    foreach (array('Welcome <b>all</b>', 'Typing data', 'Formulas') as $title) {
        Plugin::enrolments()->mark(5, 10, lms_lesson_id($title), true);
    }
    pin($label . ': not completed before the quiz', null, Plugin::$enrolmentStore->find(5, 10)->completedAt);
    $before = lms_render($view($quizId));
    check($label . ': the questions page has no note and no certificate link', !str_contains($before, 'lms-completed') && !str_contains($before, 'certificate'), $before);
    $try($quizId, 3);
    check($label . ': the pass completes the course', Plugin::$enrolmentStore->find(5, 10)->completedAt !== null);
    $v    = array('finished' => true) + $view($quizId);
    $html = lms_render($v);
    $note = preg_match('~<p class="lms-completed" role="status">.*?</p>~s', $html, $m) === 1 ? $m[0] : '';
    if ($switch) {
        pin($label . ': the note links the certificate, not My courses', '<p class="lms-completed" role="status">You have completed this course. <a href="https://example.test/lms-learn-certificate/10">See your certificate</a></p>', $note);
    } else {
        pin($label . ': the note links My courses', '<p class="lms-completed" role="status">You have completed this course. <a href="https://example.test/lms-learn">My courses</a></p>', $note);
        check($label . ': no certificate address anywhere', !str_contains($html, 'certificate') && $v['certificateUrl'] === '');
    }
    check($label . ': a later visit without the finishing redirect has no note', !str_contains(lms_render($view($quizId)), 'lms-completed'));
    $clean($label, $v, $html);
    check($label . ': no option text, option id or input', !str_contains($html, 'OPT-') && preg_match('~\b1[123][123]\b~', $html) === 0 && !str_contains($html, '<input') && !str_contains($html, '<form'), $html);
    $same($label, $quizId, static fn (): array => array('finished' => true) + $view($quizId));
}

harness_section('a failed result shows the newest try');
$quizId = $world();
$try($quizId, 2);
$try($quizId, 1);
$html = lms_render($view($quizId));
check('the newest try, not the best one', str_contains($html, 'You got 1 of 3 right (33%).') && str_contains($html, '<dd>1 of 3 · 33%</dd>') && str_contains($html, 'style="width:33%"'), $html);

harness_section('a quiz that changed after the try');
$quizId = $world(array('attempts' => 3));
$try($quizId, 1);
$stored = Plugin::lessons()->find($quizId);
array_pop($stored->quiz['questions']);
Plugin::lessons()->save($stored);
$html = lms_render($view($quizId));
check('a question that left the quiz is not listed', str_contains($html, 'QTEXT-ONE') && str_contains($html, 'QTEXT-TWO') && !str_contains($html, 'QTEXT-THREE'), $html);
$stored->quiz['questions'][] = array('id' => 104, 'type' => 'bool', 'text' => 'QTEXT-NEW', 'options' => array(array('id' => 141, 'text' => 'True', 'right' => true), array('id' => 142, 'text' => 'False', 'right' => false)));
$stored->quiz['questions'][] = array('id' => 105, 'type' => 'bool', 'text' => 'QTEXT-NEWER', 'options' => array(array('id' => 151, 'text' => 'True', 'right' => true), array('id' => 152, 'text' => 'False', 'right' => false)));
Plugin::lessons()->save($stored);
$html = lms_render($view($quizId));
check('a quiz that gained questions lists none, as they were never answered', !str_contains($html, 'lms-answers') && !str_contains($html, 'QTEXT'), $html);

harness_section('a question replaced after the try');
$quizId = $world(array('attempts' => 3));
$try($quizId, 2);
$stored = Plugin::lessons()->find($quizId);
$stored->quiz['questions'][2] = array('id' => 106, 'type' => 'bool', 'text' => 'QTEXT-SWAPPED', 'options' => array(array('id' => 161, 'text' => 'True', 'right' => true), array('id' => 162, 'text' => 'False', 'right' => false)));
Plugin::lessons()->save($stored);
$html = lms_render($view($quizId));
check('a question the try never saw is not marked, and the list is left out', !str_contains($html, 'lms-answers') && !str_contains($html, 'QTEXT'), $html);

exit(harness_result());
