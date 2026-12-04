<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

/**
 * Builds the Fernhill Academy demo on a shop site, or removes it. Command line only; the plugin never loads this file.
 *
 *   php tools/seed-demo.php --yes [--password=<pw>] [--photos=<dir>] [--home] [--core=<path>] [--url=<site address>]
 *   php tools/seed-demo.php --clear --yes
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$opts = array('yes' => false, 'clear' => false, 'home' => false, 'password' => null, 'photos' => null, 'core' => null, 'url' => null);
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(yes|clear|home)$/', $arg, $m) === 1) {
        $opts[$m[1]] = true;
    } elseif (preg_match('/^--(password|photos|core|url)=(.+)$/s', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } else {
        fwrite(STDERR, "Unknown option: $arg\n");
        exit(2);
    }
}
if (!$opts['yes']) {
    fwrite(STDERR, "Nothing was changed.\n"
        . "  php tools/seed-demo.php --yes            build the demo (12 courses, 10 students, reviews, home page)\n"
        . "  php tools/seed-demo.php --clear --yes    remove it and put back what it changed\n"
        . "Options: --password=<pw> for the demo students, --photos=<dir>, --home to write the Campus home page under another theme,\n"
        . "         --core=<path to Shopclass>, --url=<site address> when the site has no fixed address.\n");
    exit(1);
}

// The plugin's place under oc-content/plugins/, by the path the script was called with and by its real path.
$called = $argv[0][0] === '/' ? $argv[0] : getcwd() . '/' . $argv[0];
$core   = null;
foreach (array_filter(array($opts['core'], dirname($called, 5), dirname(__DIR__, 4))) as $guess) {
    if (is_file(rtrim((string) $guess, '/') . '/oc-load.php')) {
        $core = rtrim((string) $guess, '/');
        break;
    }
}
if ($core === null) {
    fwrite(STDERR, "Shopclass was not found. Pass --core=<path to the folder that holds oc-load.php>.\n");
    exit(2);
}
if ($opts['url'] !== null) {
    putenv('OSC_CLI_URL=' . $opts['url']);
}
chdir($core);
require $core . '/oc-load.php';
require __DIR__ . '/demo/Seed.php';

$opts['log'] = static function (string $line): void {
    fwrite(STDOUT, '  ' . $line . "\n");
};
$seed = new \mindstellar\lms\demo\Seed(__DIR__ . '/demo');
$out  = $opts['clear'] ? $seed->clear($opts) : $seed->run($opts);

foreach ($out['notes'] as $note) {
    fwrite(STDOUT, 'Note: ' . $note . "\n");
}
if (!$out['ok']) {
    fwrite(STDERR, $out['error'] . "\n");
    exit(1);
}
$table = static function (array $counts): void {
    foreach ($counts as $what => $n) {
        fwrite(STDOUT, sprintf("  %-18s %d\n", $what, $n));
    }
};
if ($opts['clear']) {
    fwrite(STDOUT, "The demo is removed.\n");
    $table($out['removed']);
    exit(0);
}
fwrite(STDOUT, "Fernhill Academy (demo) is ready.\n");
$table($out['counts']);
fwrite(STDOUT, "Demo students, all with the password " . $out['password'] . "\n");
foreach ($out['logins'] as $login) {
    fwrite(STDOUT, sprintf("  %-28s %-26s %d %s\n", $login['email'], $login['name'], $login['courses'], $login['courses'] === 1 ? 'course' : 'courses'));
}
