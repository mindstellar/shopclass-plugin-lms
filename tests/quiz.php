<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Quiz::clean(): what a posted quiz must hold to be saved, and what it keeps. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Quiz;
use mindstellar\lms\Text;

$counter = 100;
$next    = static function () use (&$counter): int {
    return ++$counter;
};
$opts  = static function (array $texts, array $right): array {
    $out = array();
    foreach ($texts as $i => $t) {
        $out[] = array('text' => $t, 'right' => in_array($i, $right, true));
    }

    return $out;
};
$q     = static fn (string $type, array $options, string $text = 'What?'): array => array('type' => $type, 'text' => $text, 'options' => $options);
$clean = static function (array $questions, array $over = array(), ?array $old = null) use ($next): array {
    return Quiz::clean($over + array('intro' => '', 'pass' => '70', 'attempts' => '0', 'shuffle' => '', 'reveal' => '1', 'questions' => $questions), $old, $next);
};

harness_section('valid questions of each type');
$r = $clean(array(
    $q('single', $opts(array('a', 'b', 'c'), array(1))),
    $q('multi', $opts(array('a', 'b', 'c'), array(0, 2))),
    $q('bool', $opts(array('True', 'False'), array(0))),
));
pin('single, multi and bool pass', array(), $r['errors']);
pin('three questions kept', 3, count($r['quiz']['questions']));
pin('the settings', array(70, 0, false, true), array($r['quiz']['pass'], $r['quiz']['attempts'], $r['quiz']['shuffle'], $r['quiz']['reveal']));
pin('the right marks', array(false, true, false), array_column($r['quiz']['questions'][0]['options'], 'right'));
pin('every question and answer got an id, none twice', true, (static function () use ($r): bool {
    $ids = array();
    foreach ($r['quiz']['questions'] as $qq) {
        $ids[] = $qq['id'];
        foreach ($qq['options'] as $o) {
            $ids[] = $o['id'];
        }
    }

    return count($ids) === count(array_unique($ids)) && min($ids) > 100;
})());
pin('no questions is a draft', array(array(), array()), (static function () use ($clean): array {
    $r = $clean(array());

    return array($r['errors'], $r['quiz']['questions']);
})());

harness_section('refused');
$bad = array(
    'single with no right answer'    => array($q('single', $opts(array('a', 'b'), array()))),
    'single with two right answers'  => array($q('single', $opts(array('a', 'b', 'c'), array(0, 1)))),
    'multi with no right answer'     => array($q('multi', $opts(array('a', 'b'), array()))),
    'bool with three options'        => array($q('bool', $opts(array('True', 'False', 'Maybe'), array(0)))),
    'bool with two right answers'    => array($q('bool', $opts(array('True', 'False'), array(0, 1)))),
    'one option only'                => array($q('single', $opts(array('a'), array(0)))),
    'eleven options'                 => array($q('single', $opts(range(1, 11), array(0)))),
    'thirty-one questions'           => array_fill(0, 31, $q('single', $opts(array('a', 'b'), array(0)))),
    'an unknown type'                => array($q('essay', $opts(array('a', 'b'), array(0)))),
    'a question with no text'        => array($q('single', $opts(array('a', 'b'), array(0)), "  \n\x00 ")),
    'an empty answer'                => array($q('single', $opts(array('a', ''), array(0)))),
);
foreach ($bad as $label => $questions) {
    $r = $clean($questions);
    check($label, $r['quiz'] === null && $r['errors'] !== array(), json_encode($r['errors']));
}
foreach (array('pass 0' => array('pass' => '0'), 'pass 101' => array('pass' => '101'), 'pass text' => array('pass' => 'high'), 'attempts 51' => array('attempts' => '51'), 'attempts -1' => array('attempts' => '-1')) as $label => $over) {
    $r = $clean(array(), $over);
    check('refused: ' . $label, $r['quiz'] === null && $r['errors'] !== array());
}
check('thirty questions are fine', $clean(array_fill(0, 30, $q('single', $opts(array('a', 'b'), array(0)))))['errors'] === array());
check('ten options are fine', $clean(array($q('multi', $opts(range(1, 10), array(0)))))['errors'] === array());

harness_section('defaults and clamps');
$r = $clean(array(), array('pass' => '', 'attempts' => ''));
pin('an empty pass mark is 70 and attempts 0', array(70, 0), array($r['quiz']['pass'], $r['quiz']['attempts']));
pin('1 and 100 and 50 are allowed', array(array(), array()), array($clean(array(), array('pass' => '1', 'attempts' => '50'))['errors'], $clean(array(), array('pass' => '100'))['errors']));

harness_section('ids and keys');
$old = array('questions' => array(array('id' => 7, 'type' => 'single', 'text' => 'x', 'options' => array(array('id' => 8, 'text' => 'a', 'right' => true), array('id' => 9, 'text' => 'b', 'right' => false)))));
$r   = $clean(array(array('id' => 7, 'type' => 'single', 'text' => 'Kept', 'options' => array(
    array('id' => 8, 'text' => 'a', 'right' => true), array('id' => 9, 'text' => 'b', 'right' => false), array('text' => 'new', 'right' => false),
))), array(), $old);
pin('no errors', array(), $r['errors']);
pin('the question id is kept', 7, $r['quiz']['questions'][0]['id']);
pin('answer ids are kept, a new one is issued', array(8, 9), array_slice(array_column($r['quiz']['questions'][0]['options'], 'id'), 0, 2));
check('the new answer has a fresh id', $r['quiz']['questions'][0]['options'][2]['id'] > 100);
$r = $clean(array(array('id' => 7, 'type' => 'single', 'text' => 'a', 'options' => array(array('id' => 7, 'text' => 'a', 'right' => true), array('id' => 8, 'text' => 'b', 'right' => false)))), array(), $old);
check('an id used twice is issued again', $r['quiz']['questions'][0]['options'][0]['id'] > 100 && $r['quiz']['questions'][0]['id'] === 7);
$r = $clean(array(array('id' => 55, 'type' => 'single', 'text' => 'a', 'options' => array(array('id' => 56, 'text' => 'a', 'right' => true), array('text' => 'b', 'right' => false)))), array(), $old);
check('an id the quiz never had is replaced', $r['quiz']['questions'][0]['id'] > 100);
$r = $clean(array(array('type' => 'single', 'text' => 'a', 'evil' => '<script>', 'options' => array(array('text' => 'a', 'right' => true, 'x' => 1), array('text' => 'b', 'right' => false)))), array('extra' => 'y'));
pin('unknown keys are dropped', array('id', 'options', 'text', 'type'), (static function () use ($r): array {
    $k = array_keys($r['quiz']['questions'][0]);
    sort($k);

    return $k;
})());
pin('quiz keys', array('attempts', 'intro', 'pass', 'questions', 'reveal', 'shuffle', 'version'), (static function () use ($r): array {
    $k = array_keys($r['quiz']);
    sort($k);

    return $k;
})());
pin('answer keys', array('id', 'right', 'text'), (static function () use ($r): array {
    $k = array_keys($r['quiz']['questions'][0]['options'][0]);
    sort($k);

    return $k;
})());
$first = $clean(array($q('single', $opts(array('a', 'b'), array(0)))));
pin('a new quiz is version 1', 1, $first['quiz']['version'] ?? null);
pin('every save of it bumps the version', 2, $clean(array($q('single', $opts(array('a', 'b'), array(0)))), array(), $first['quiz'])['quiz']['version'] ?? null);
pin('a stored version that is not a number starts again at 1', 1, $clean(array($q('single', $opts(array('a', 'b'), array(0)))), array(), array('version' => 'x'))['quiz']['version'] ?? null);

harness_section('a question about code');
$answers = array('<h1>Hello</h1>', '<h1>Hello<h1>', '<hello</h1>', '&lt;h1&gt; & "more"');
$r       = $clean(array($q('single', $opts($answers, array(0)), 'How to write a <h1> in html?')), array('intro' => "Read <p> first.\r\nThen answer."));
pin('every answer is accepted', array(), $r['errors']);
$paper = $r['quiz'] === null ? array() : Quiz::paper($r['quiz']);
pin('and kept as typed', $answers, array_map(array(Text::class, 'typed'), array_column($paper[0]['options'] ?? array(), 'text')));
pin('so are the question and the note', array('How to write a <h1> in html?', "Read <p> first.\nThen answer."), array(Text::typed($paper[0]['text'] ?? ''), Text::typed($r['quiz']['intro'] ?? '')));
$r = $clean(array($q('single', $opts(array(str_repeat('<', 400), 'b'), array(0)), str_repeat('&', 1200))), array('intro' => str_repeat('>', 1200)));
pin('the length limits count typed characters', array(300, 1000, 1000), array(mb_strlen(Text::typed($r['quiz']['questions'][0]['options'][0]['text'])), mb_strlen(Text::typed($r['quiz']['questions'][0]['text'])), mb_strlen(Text::typed($r['quiz']['intro']))));

exit(harness_result());
