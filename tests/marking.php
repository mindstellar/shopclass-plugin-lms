<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Marking a quiz: which answers count, the score and the pass check, and what a browser may see. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Quiz;

$option = static fn (int $id, bool $right, string $text = ''): array => array('id' => $id, 'text' => $text !== '' ? $text : 'o' . $id, 'right' => $right);
$quiz   = array(
    'intro'     => 'Read each one twice.',
    'pass'      => 70,
    'attempts'  => 3,
    'shuffle'   => false,
    'reveal'    => true,
    'questions' => array(
        array('id' => 1, 'type' => 'single', 'text' => 'One of three', 'options' => array($option(11, false), $option(12, true), $option(13, false))),
        array('id' => 2, 'type' => 'multi', 'text' => 'Two of three', 'options' => array($option(21, true), $option(22, false), $option(23, true))),
        array('id' => 3, 'type' => 'bool', 'text' => 'True or false', 'options' => array($option(31, true, 'True'), $option(32, false, 'False'))),
    ),
);
/** Whether question $id was marked right for these answers. */
$right = static fn (int $id, array $answers): bool => !in_array($id, Quiz::mark($quiz, $answers)['wrong'], true);

harness_section('one question at a time');
$table = array(
    'single: the right one'                          => array(1, array(1 => array(12)), true),
    'single: a wrong one'                            => array(1, array(1 => array(11)), false),
    'single: two options posted'                     => array(1, array(1 => array(12, 13)), false),
    'single: none posted'                            => array(1, array(1 => array()), false),
    'single: no key at all'                          => array(1, array(), false),
    'multi: exactly the right set'                   => array(2, array(2 => array(23, 21)), true),
    'multi: one missing'                             => array(2, array(2 => array(21)), false),
    'multi: one extra'                               => array(2, array(2 => array(21, 22, 23)), false),
    'multi: none'                                    => array(2, array(2 => array()), false),
    'true or false: the right one'                   => array(3, array(3 => array(31)), true),
    'true or false: the wrong one'                   => array(3, array(3 => array(32)), false),
    'true or false: both'                            => array(3, array(3 => array(31, 32)), false),
    'an option of another question alone'            => array(1, array(1 => array(21)), false),
    'an option of another question beside the right' => array(1, array(1 => array(21, 12)), true),
    'the same right id twice counts once'            => array(1, array(1 => array(12, 12)), true),
    'multi: a repeated id does not fill the set'     => array(2, array(2 => array(21, 21)), false),
    'a text id counts'                               => array(1, array(1 => array('12')), true),
    'a text id with a tail does not'                 => array(1, array(1 => array('12x')), false),
    'nor one with a sign or a space'                 => array(1, array(1 => array('+12', ' 12')), false),
    'an array where an id belongs does not'          => array(1, array(1 => array(array(12))), false),
    'a negative does not'                            => array(1, array(1 => array(-12)), false),
    'a float or a bool does not'                     => array(1, array(1 => array(12.0, true)), false),
    'a bare value in place of the list does not'     => array(1, array(1 => 12), false),
    'junk beside the right id is dropped'            => array(1, array(1 => array('x', null, 12, -1)), true),
    'a text question key is the same question'       => array(1, array('1' => array(12)), true),
);
foreach ($table as $label => [$id, $answers, $want]) {
    pin($label, $want, $right($id, $answers));
}

harness_section('the whole result');
$all = array(1 => array(12), 2 => array(21, 23), 3 => array(31));
pin('all right', array('right' => 3, 'total' => 3, 'score' => 100, 'passed' => true, 'wrong' => array()), Quiz::mark($quiz, $all));
pin('nothing posted', array('right' => 0, 'total' => 3, 'score' => 0, 'passed' => false, 'wrong' => array(1, 2, 3)), Quiz::mark($quiz, array()));
pin('two of three is 66 and fails 70', array('right' => 2, 'total' => 3, 'score' => 66, 'passed' => false, 'wrong' => array(2)), Quiz::mark($quiz, array(2 => array(21)) + $all));
pin('an unknown question key is ignored', Quiz::mark($quiz, $all), Quiz::mark($quiz, $all + array(99 => array(12), 12 => array(12), 'x' => array(31))));
pin('an option id used as a question key marks nothing', 0, Quiz::mark($quiz, array(12 => array(12), 21 => array(21, 23)))['right']);

$many = static function (int $count, int $pass) use ($option): array {
    $questions = array();
    for ($i = 1; $i <= $count; $i++) {
        $questions[] = array('id' => $i * 10, 'type' => 'single', 'text' => 'Q' . $i, 'options' => array($option($i * 10 + 1, true), $option($i * 10 + 2, false)));
    }

    return array('pass' => $pass, 'attempts' => 0, 'shuffle' => false, 'reveal' => false, 'intro' => '', 'questions' => $questions);
};
$first = static function (int $n): array {
    $answers = array();
    for ($i = 1; $i <= $n; $i++) {
        $answers[$i * 10] = array($i * 10 + 1);
    }

    return $answers;
};
$five = Quiz::mark($many(8, 63), $first(5));
pin('5 of 8 shows 62 and fails a pass mark of 63', array(5, 8, 62, false), array($five['right'], $five['total'], $five['score'], $five['passed']));
pin('5 of 8 passes a pass mark of 62', true, Quiz::mark($many(8, 62), $first(5))['passed']);
$seven = Quiz::mark($many(10, 70), $first(7));
pin('7 of 10 passes 70', array(70, true), array($seven['score'], $seven['passed']));
pin('6 of 10 does not', false, Quiz::mark($many(10, 70), $first(6))['passed']);
pin('a quiz with no questions is never passed', array('right' => 0, 'total' => 0, 'score' => 0, 'passed' => false, 'wrong' => array()), Quiz::mark($many(0, 1), array()));
pin('a quiz with no stored pass mark uses the default', array(false, true), array(Quiz::mark(array('questions' => $many(10, 0)['questions']), $first(6))['passed'], Quiz::mark(array('questions' => $many(10, 0)['questions']), $first(7))['passed']));

harness_section('the paper');
$paper = Quiz::paper($quiz);
pin('questions in the stored order', array(1, 2, 3), array_column($paper, 'id'));
pin('one row, key by key', array('id' => 1, 'type' => 'single', 'text' => 'One of three', 'options' => array(
    array('id' => 11, 'text' => 'o11'),
    array('id' => 12, 'text' => 'o12'),
    array('id' => 13, 'text' => 'o13'),
)), $paper[0]);
$keys = array();
array_walk_recursive($paper, static function ($value, $key) use (&$keys): void {
    $keys[(string) $key] = true;
});
ksort($keys);
pin('only id, type and text at any depth', array('id', 'text', 'type'), array_keys($keys));
$marked = $quiz;
$marked['questions'][0]['secret'] = 'x';
$marked['questions'][0]['options'][1]['note'] = 'the right one';
check('a stray key on a stored question or option is not copied', !str_contains((string) json_encode(Quiz::paper($marked)), 'right') && !str_contains((string) json_encode(Quiz::paper($marked)), 'secret'));
pin('the paper is the same whichever option is right', json_encode($paper), json_encode(Quiz::paper((static function (array $q): array {
    foreach ($q['questions'] as $i => $question) {
        foreach ($question['options'] as $j => $o) {
            $q['questions'][$i]['options'][$j]['right'] = !$o['right'];
        }
    }

    return $q;
})($quiz))));

$reverse = static fn (array $options): array => array_reverse($options);
pin('shuffle off: the closure is not used', $paper, Quiz::paper($quiz, $reverse));
$mixed = Quiz::paper(array('shuffle' => true) + $quiz, $reverse);
pin('shuffle on: the question order stays', array(1, 2, 3), array_column($mixed, 'id'));
pin('single options move', array(13, 12, 11), array_column($mixed[0]['options'], 'id'));
pin('multiple options move', array(23, 22, 21), array_column($mixed[1]['options'], 'id'));
pin('true or false keeps its order', array(31, 32), array_column($mixed[2]['options'], 'id'));
$seen = array();
for ($i = 0; $i < 40; $i++) {
    $ids = array_column(Quiz::paper(array('shuffle' => true) + $quiz)[0]['options'], 'id');
    $seen[implode(',', $ids)] = true;
    sort($ids);
    if ($ids !== array(11, 12, 13)) {
        $seen['broken'] = true;
    }
}
check('the default shuffle gives more than one order and loses no option', count($seen) > 1 && !isset($seen['broken']));

harness_section('rev and ready');
$rev    = Quiz::rev($quiz);
$change = static function (callable $fn) use ($quiz): string {
    $copy = $quiz;
    $fn($copy);

    return Quiz::rev($copy);
};
check('12 hex characters', preg_match('/^[0-9a-f]{12}$/', $rev) === 1, $rev);
pin('the same quiz gives the same rev', $rev, Quiz::rev($quiz));
pin('a question text does not change it', $rev, $change(static function (array &$q): void {
    $q['questions'][0]['text'] = 'Reworded';
}));
pin('nor an option text', $rev, $change(static function (array &$q): void {
    $q['questions'][0]['options'][0]['text'] = 'Reworded';
}));
pin('nor which option is right', $rev, $change(static function (array &$q): void {
    $q['questions'][0]['options'][0]['right'] = true;
    $q['questions'][0]['options'][1]['right'] = false;
}));
pin('nor the settings', $rev, $change(static function (array &$q): void {
    $q['pass'] = 10;
    $q['intro'] = '';
    $q['shuffle'] = true;
}));
check('a question added changes it', $rev !== $change(static function (array &$q) use ($option): void {
    $q['questions'][] = array('id' => 4, 'type' => 'bool', 'text' => 'New', 'options' => array($option(41, true), $option(42, false)));
}));
check('a question removed changes it', $rev !== $change(static function (array &$q): void {
    array_pop($q['questions']);
}));
check('an option added changes it', $rev !== $change(static function (array &$q) use ($option): void {
    $q['questions'][0]['options'][] = $option(14, false);
}));
check('an option removed changes it', $rev !== $change(static function (array &$q): void {
    array_pop($q['questions'][1]['options']);
}));
check('a changed answer type changes it', $rev !== $change(static function (array &$q): void {
    $q['questions'][0]['type'] = 'multi';
}));
check('questions in another order change it', $rev !== $change(static function (array &$q): void {
    $q['questions'] = array_reverse($q['questions']);
}));
check('a new version changes it, so a form open during a save of the key is not marked', $rev !== $change(static function (array &$q): void {
    $q['version'] = 2;
}));
pin('ready with questions', true, Quiz::ready($quiz));
pin('not ready with none', false, Quiz::ready(Quiz::blank()));
pin('not ready with no quiz', false, Quiz::ready(null));
pin('not ready when questions is not a list', false, Quiz::ready(array('questions' => 'x')));

exit(harness_result());
