<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Text: what a teacher types comes back the same on the page and in JSON, and text saved by an older version still reads right. Uses core's own osc_esc_html(). */

require __DIR__ . '/lib/bootstrap.php';

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 2) . '/shopclass', '/');
if (!is_file($core . '/oc-includes/vendor/autoload.php')) {
    echo "SKIP  core not found (SHOPCLASS_CORE)\n";
    exit(getenv('REQUIRE_CORE') === '1' ? 1 : 0);
}
require_once $core . '/oc-includes/vendor/autoload.php';
require_once $core . '/oc-includes/osclass/helpers/hSanitize.php';

use mindstellar\lms\Text;

/** What a reader sees of printed text. Markup would fall out of it, as a browser hides a tag. */
$seen = static fn (string $stored): string => html_entity_decode(strip_tags(osc_esc_html($stored)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

harness_section('typed text');
foreach (array('<h1>Hello</h1>', '<h1>Hello<h1>', '<hello</h1>', 'a < b && c > d', '&lt;h1&gt;', '&amp;amp;', '&copy; &#39; &#x27;', '"double" and \'single\'', '"><script>alert(1)</script>', 'é 漢字 👍', "two\nlines") as $typed) {
    $stored = Text::store($typed, 300);
    pin('on the page and back: ' . json_encode($typed, JSON_UNESCAPED_UNICODE), array($typed, $typed), array($seen($stored), Text::typed($stored)));
    check('it prints no tag and leaves no quote open', strpbrk(osc_esc_html($stored), '<>"\'') === false, osc_esc_html($stored));
}

harness_section('what is taken out');
pin('white space around it', 'x y', Text::store(" \t\n x y \r\n", 300));
pin('control characters, not line breaks and tabs', "a\tb\nc", Text::store("a\tb\x00\x07\x1b\r\nc\u{0085}\x7f", 300));
check('bytes that are not UTF-8', mb_check_encoding(Text::store("ab\xC3\x28c", 300), 'UTF-8') && str_starts_with(Text::store("ab\xC3\x28c", 300), 'ab'));
pin('what is over the limit, counted as typed', str_repeat('&lt;', 5), Text::store(str_repeat('<', 9), 5));
pin('line breaks in a one-line field', 'a b <c>', Text::typed(Text::line(" a \n\t b  <c>\x00 ", 300)));

harness_section('text saved by an older version');
foreach (array('Tom &amp; Ann' => 'Tom & Ann', 'a &lt; b' => 'a < b', 'It\'s "fine"' => 'It\'s "fine"', 'Plain' => 'Plain') as $stored => $shown) {
    pin('shows and edits as ' . $shown, array($shown, $shown), array($seen($stored), Text::typed($stored)));
    pin('and saving it again changes nothing', $stored, Text::store(Text::typed($stored), 300));
}

exit(harness_result());
