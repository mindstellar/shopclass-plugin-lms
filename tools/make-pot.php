<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Writes languages/lms.pot from every literal __('…', 'lms'), _e('…', 'lms') and _n('…', '…', $n, 'lms').
 * Usage: php tools/make-pot.php
 */

$root  = dirname(__DIR__);
$files = array('index.php', 'settings.php');
foreach (array('admin', 'views') as $dir) {
    foreach (glob($root . '/' . $dir . '/*.php') ?: array() as $dirFile) {
        $files[] = $dir . '/' . basename($dirFile);
    }
}
$it    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->getExtension() === 'php') {
        $files[] = substr($file->getPathname(), strlen($root) + 1);
    }
}
sort($files);

$strings = array();
$plurals = array();
$lit     = '\'((?:\\\\.|[^\'\\\\])*)\'';
$pattern = '/\b(?:__|_e)\(\s*' . $lit . '\s*,\s*\'lms\'\s*\)/';
$plural  = '/\b_n\(\s*' . $lit . '\s*,\s*' . $lit . '\s*,[^,]+,\s*\'lms\'\s*\)/';
$unquote = static fn (string $raw): string => str_replace(array("\\'", '\\\\'), array("'", '\\'), $raw);
foreach ($files as $file) {
    foreach (file($root . '/' . $file) as $n => $line) {
        if (preg_match_all($pattern, $line, $m)) {
            foreach ($m[1] as $raw) {
                $strings[$unquote($raw)][] = $file . ':' . ($n + 1);
            }
        }
        if (preg_match_all($plural, $line, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $plurals[$unquote($hit[1])]['many']   = $unquote($hit[2]);
                $plurals[$unquote($hit[1])]['refs'][] = $file . ':' . ($n + 1);
            }
        }
    }
}

preg_match('/^Version:\s*(\S+)/m', (string) file_get_contents($root . '/index.php'), $v);
$esc = static fn (string $s): string => addcslashes($s, "\"\\\n");
$out = "msgid \"\"\nmsgstr \"\"\n"
    . '"Project-Id-Version: LMS ' . ($v[1] ?? '') . "\\n\"\n"
    . "\"Report-Msgid-Bugs-To: https://github.com/mindstellar/shopclass-plugin-lms/issues\\n\"\n"
    . "\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
    . "\"Content-Transfer-Encoding: 8bit\\n\"\n\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n\"Language: \\n\"\n";
// A msgid may appear once, so a string also used with _n() goes in the plural entry.
foreach (array_intersect_key($strings, $plurals) as $text => $refs) {
    $plurals[$text]['refs'] = array_merge($plurals[$text]['refs'], $refs);
    unset($strings[$text]);
}
ksort($strings);
foreach ($strings as $text => $refs) {
    $out .= "\n#: " . implode("\n#: ", array_unique($refs)) . "\nmsgid \"" . $esc($text) . "\"\nmsgstr \"\"\n";
}
ksort($plurals);
foreach ($plurals as $text => $p) {
    $out .= "\n#: " . implode("\n#: ", array_unique($p['refs'])) . "\nmsgid \"" . $esc($text) . "\"\nmsgid_plural \"" . $esc($p['many']) . "\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n";
}
file_put_contents($root . '/languages/lms.pot', $out);
echo (count($strings) + count($plurals)) . " strings\n";
