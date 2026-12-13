<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One request to a teacher route in a child process (lib/teach-child.php), with the extras of the details form:
 * a photo upload and the values a refused form left for the page.
 */

/**
 * @param array<string,mixed> $fields
 * @param array<string,mixed> $upload a $_FILES entry
 * @param array<string,mixed> $kept   what the last refused form left in the session
 *
 * @return array{status:int,location:string,flash:list<string>,sent:list<string>,statements:int,body:string,error:mixed,kept:mixed}
 */
function teachc(int $user, string $route, string $id = '', string $method = 'GET', bool $token = true, array $fields = array(), array $upload = array(), array $kept = array(), string $uploads = ''): array
{
    global $database, $lmsPlugins;
    $env = 'LMS_CHILD_SETUP=' . escapeshellarg(__DIR__ . '/teach-course-setup.php')
        . ' LMS_UPLOAD=' . escapeshellarg($upload === array() ? '' : (string) json_encode($upload))
        . ' LMS_KEPT=' . escapeshellarg($kept === array() ? '' : (string) json_encode($kept))
        . ' LMS_UPLOADS=' . escapeshellarg($uploads);
    $cmd = $env . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/teach-child.php') . ' ' . escapeshellarg($database) . ' ' . escapeshellarg($lmsPlugins)
        . ' ' . $user . ' ' . $method . ' ' . escapeshellarg($route) . ' ' . escapeshellarg($id) . ' ' . ($token ? '1' : '0')
        . ' ' . escapeshellarg((string) json_encode($fields)) . ' ' . escapeshellarg('{}') . ' 2>/dev/null';
    $out = (string) shell_exec($cmd);
    $r   = array('status' => -1, 'location' => '', 'flash' => array(), 'sent' => array(), 'statements' => -1, 'body' => $out, 'error' => null, 'kept' => null);
    if (preg_match('/^LMS_RESULT (.*)$/m', $out, $m) === 1 && is_array($decoded = json_decode($m[1], true))) {
        $r = $decoded + $r;
    }
    if (preg_match('/^LMS_KEPT (.*)$/m', $out, $m) === 1) {
        $r['kept'] = json_decode($m[1], true);
    }

    return $r;
}
