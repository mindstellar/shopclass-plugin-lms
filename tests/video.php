<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Video links: the six known shapes are kept; anything else is refused. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Video;

harness_section('kept');
$yt = array('provider' => 'youtube', 'id' => 'dQw4w9WgXcQ');
foreach (array(
    'https://youtu.be/dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ?t=42',
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtube.com/watch?v=dQw4w9WgXcQ&list=PL1',
    'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://www.youtube.com/embed/dQw4w9WgXcQ',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    '  https://youtu.be/dQw4w9WgXcQ  ',
    'youtu.be/dQw4w9WgXcQ',
) as $url) {
    pin('youtube: ' . $url, $yt, Video::parse($url));
}
$vm = array('provider' => 'vimeo', 'id' => '123456789');
foreach (array('https://vimeo.com/123456789', 'https://www.vimeo.com/123456789', 'https://player.vimeo.com/video/123456789', 'vimeo.com/123456789') as $url) {
    pin('vimeo: ' . $url, $vm, Video::parse($url));
}
$unlisted = array('provider' => 'vimeo', 'id' => '123456789', 'hash' => 'abcdef1234');
foreach (array('https://vimeo.com/123456789/abcdef1234', 'https://vimeo.com/123456789/abcdef1234?share=copy', 'https://player.vimeo.com/video/123456789?h=abcdef1234', 'https://player.vimeo.com/video/123456789?h=abcdef1234&badge=0&autopause=0') as $url) {
    pin('unlisted vimeo: ' . $url, $unlisted, Video::parse($url));
}
pin('the editor link reads back to the same record', $unlisted, Video::parse(Video::link($unlisted)));
pin('...and without a hash', $vm, Video::parse(Video::link($vm)));

harness_section('refused');
foreach (array(
    'other host'               => 'https://example.com/watch?v=dQw4w9WgXcQ',
    'lookalike suffix'         => 'https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ',
    'lookalike prefix'         => 'https://evilyoutube.com/watch?v=dQw4w9WgXcQ',
    'userinfo trick'           => 'https://youtube.com@evil.test/watch?v=dQw4w9WgXcQ',
    'user before a real host'  => 'https://evil@youtube.com/watch?v=dQw4w9WgXcQ',
    'user and password'        => 'https://user:pw@youtu.be/dQw4w9WgXcQ',
    'a port'                   => 'https://youtu.be:8080/dQw4w9WgXcQ',
    'backslash trick'          => 'https://evil.test\\@youtube.com/watch?v=dQw4w9WgXcQ',
    'javascript'               => 'javascript:alert(1)',
    'javascript with host'     => 'javascript://youtube.com/%0aalert(1)',
    'data'                     => 'data:text/html;base64,PHNjcmlwdD4=',
    'ftp'                      => 'ftp://youtube.com/watch?v=dQw4w9WgXcQ',
    'id too short'             => 'https://youtu.be/abc',
    'id too long'              => 'https://youtu.be/' . str_repeat('a', 21),
    'id with bad characters'   => 'https://youtu.be/abc"onload=1',
    'watch without v'          => 'https://www.youtube.com/watch',
    'v as an array'            => 'https://www.youtube.com/watch?v[]=dQw4w9WgXcQ',
    'channel page'             => 'https://www.youtube.com/@someone',
    'vimeo id not digits'      => 'https://vimeo.com/abcdefghij',
    'vimeo hash not hex'       => 'https://vimeo.com/123456789/settings',
    'vimeo h not hex'          => 'https://player.vimeo.com/video/123456789?h=x%22onload',
    'vimeo three segments'     => 'https://vimeo.com/123456789/abcdef1234/extra',
    'raw iframe'               => '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>',
    'text around the link'     => 'watch https://youtu.be/dQw4w9WgXcQ now',
    'empty'                    => '',
) as $label => $url) {
    pin('refused: ' . $label, null, Video::parse($url));
}

harness_section('embed url');
pin('youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', Video::embedUrl($yt));
pin('vimeo', 'https://player.vimeo.com/video/123456789?dnt=1', Video::embedUrl($vm));
pin('unlisted vimeo keeps its hash', 'https://player.vimeo.com/video/123456789?h=abcdef1234&dnt=1', Video::embedUrl($unlisted));
pin('a damaged hash gives nothing', '', Video::embedUrl(array('provider' => 'vimeo', 'id' => '123456789', 'hash' => '"><x')));
pin('a hash on a youtube record gives nothing', '', Video::embedUrl($yt + array('hash' => 'abcdef1234')));
pin('a damaged record gives nothing', '', Video::embedUrl(array('provider' => 'youtube', 'id' => '"><script>')));
pin('an unknown provider gives nothing', '', Video::embedUrl(array('provider' => 'evil', 'id' => 'dQw4w9WgXcQ')));

exit(harness_result());
