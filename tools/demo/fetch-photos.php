<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

/**
 * Downloads the demo photos listed in photos.json from Pexels into photos/ and writes CREDITS.md.
 * Needs network and a Pexels API key in PEXELS_API_KEY or ~/.config/pexels/api_key. Command line only.
 *
 *   php tools/demo/fetch-photos.php [--force]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$force = in_array('--force', array_slice($argv, 1), true);
$key   = trim((string) getenv('PEXELS_API_KEY'));
$home  = (string) getenv('HOME');
if ($key === '' && $home !== '' && is_readable($home . '/.config/pexels/api_key')) {
    $key = trim((string) file_get_contents($home . '/.config/pexels/api_key'));
}
if ($key === '') {
    fwrite(STDERR, "No Pexels key. Set PEXELS_API_KEY or put the key in ~/.config/pexels/api_key.\n");
    exit(2);
}
$list = json_decode((string) file_get_contents(__DIR__ . '/photos.json'), true);
if (!is_array($list) || $list === array()) {
    fwrite(STDERR, "photos.json could not be read.\n");
    exit(2);
}
$dir = __DIR__ . '/photos/';
if (!is_dir($dir) && !mkdir($dir, 0755)) {
    fwrite(STDERR, "The folder $dir could not be made.\n");
    exit(1);
}

/** One GET; the body, or null when the answer is not a 200. */
$get = static function (string $url, array $headers = array()): ?string {
    $context = stream_context_create(array('http' => array(
        'method'          => 'GET',
        'header'          => implode("\r\n", array_merge(array('User-Agent: demo-photo-fetch'), $headers)),
        'timeout'         => 30,
        'follow_location' => 1,
        'ignore_errors'   => true,
    )));
    $body = @file_get_contents($url, false, $context);
    $line = $http_response_header[0] ?? '';
    foreach ($http_response_header ?? array() as $header) {
        // After a redirect the last status line is the one that counts.
        if (strncmp($header, 'HTTP/', 5) === 0) {
            $line = $header;
        }
    }

    return $body !== false && preg_match('#^HTTP/\S+ 200#', $line) === 1 ? $body : null;
};

$credits = array();
$failed  = 0;
foreach ($list as $photo) {
    $file = basename((string) ($photo['file'] ?? ''));
    $id   = (int) ($photo['pexels'] ?? 0);
    if (preg_match('/^[a-z0-9-]+\.jpg$/', $file) !== 1 || $id < 1) {
        fwrite(STDERR, "Skipped an entry of photos.json that has no file name or Pexels number.\n");
        $failed++;
        continue;
    }
    $info = json_decode((string) $get('https://api.pexels.com/v1/photos/' . $id, array('Authorization: ' . $key)), true);
    if (!is_array($info) || !isset($info['src']['original'])) {
        fwrite(STDERR, "$file: Pexels did not answer for photo $id.\n");
        $failed++;
        continue;
    }
    $credits[] = array($file, (string) ($photo['for'] ?? ''), $id, (string) ($info['photographer'] ?? ''), (string) ($info['url'] ?? ''));
    if (is_file($dir . $file) && !$force) {
        fwrite(STDOUT, "$file: kept\n");
        continue;
    }
    $query = http_build_query(array('auto' => 'compress', 'cs' => 'tinysrgb', 'fit' => 'crop', 'w' => (int) $photo['width'], 'h' => (int) $photo['height']));
    $jpeg  = $get($info['src']['original'] . '?' . $query);
    if ($jpeg === null || strncmp($jpeg, "\xFF\xD8", 2) !== 0 || file_put_contents($dir . $file, $jpeg) === false) {
        fwrite(STDERR, "$file: the download failed.\n");
        $failed++;
        continue;
    }
    fwrite(STDOUT, sprintf("%s: %d KB\n", $file, (int) round(strlen($jpeg) / 1024)));
}

if ($failed === 0) {
    $cell = static fn (string $text): string => str_replace(array('|', "\n"), array('\\|', ' '), $text);
    $md   = "# Demo credits\n\n"
        . "The demo school, its teachers, students and reviews are made up. The people in the photos are not the teachers.\n\n"
        . "## Photos\n\n"
        . "From [Pexels](https://www.pexels.com/license/), free to use. They are not in this repository: `fetch-photos.php` downloads them.\n\n"
        . "| File | Used for | Photo | By |\n|---|---|---|---|\n";
    foreach ($credits as [$file, $for, $id, $by, $url]) {
        $md .= '| `' . $file . '` | ' . $cell($for) . ' | [Pexels ' . $id . '](' . $url . ') | ' . $cell($by) . " |\n";
    }
    $md .= "\n## Videos\n\n"
        . "Open films by the Blender Foundation, embedded from YouTube. Each stands in for a lesson recording, and the lesson says so.\n\n"
        . "| Film | Credit | Licence | Source |\n|---|---|---|---|\n";
    foreach (require __DIR__ . '/videos.php' as $video) {
        $md .= '| [' . $cell($video['title']) . '](' . $video['url'] . ') | ' . $cell($video['credit']) . ' | ' . $video['licence'] . ' | ' . $video['source'] . " |\n";
    }
    file_put_contents(__DIR__ . '/CREDITS.md', $md);
    fwrite(STDOUT, count($credits) . " photos are in $dir and CREDITS.md is written.\n");
    exit(0);
}
fwrite(STDERR, "$failed of " . count($list) . " photos failed. CREDITS.md was left as it was.\n");
exit(1);
