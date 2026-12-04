<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The plugin's sheets mirror in a right-to-left language: no side is named by left, right, top, bottom, width or height. */

require __DIR__ . '/lib/harness.php';

$physical = '/(?<![\w-])(?:(?:margin|padding|border)-(?:left|right|top|bottom)(?:-[a-z]+)?|border-(?:top|bottom)-(?:left|right)-radius|(?:min-|max-)?(?:width|height)|left|right|top|bottom)\s*:/';
$sided    = '/(?<![\w-])(?:text-align|float|clear)\s*:\s*(?:left|right)\b/';
$sheets   = glob(dirname(__DIR__) . '/assets/*.css') ?: array();
check('the sheets are found', count($sheets) >= 4, (string) count($sheets));
foreach ($sheets as $file) {
    // Media queries and SVG data name widths and heights of another kind.
    $rules = (string) preg_replace(array('#/\*.*?\*/#s', '/@media[^{]*/', '/url\("data:[^"]*"\)/'), '', (string) file_get_contents($file));
    preg_match_all($physical, $rules, $hits);
    pin(basename($file) . ' names no physical side or size', array(), $hits[0]);
    pin(basename($file) . ' aligns and floats by start and end', 0, preg_match($sided, $rules));
}

exit(harness_result());
