<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One side of the quiz row lock test: one Enrolments::attempt() on its own database connection.
 * Prints "<kind>:<attempts stored>" or "error:<class>:<code>".
 *
 * Usage: php attempt-child.php <database> <user id> <course item id> <quiz id> <rev> <answers as JSON> [tries the form was drawn with]
 */

require_once __DIR__ . '/boot.php';

[, $database, $userId, $itemId, $quizId, $rev, $answers] = $argv;
$used = isset($argv[7]) ? (int) $argv[7] : null;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();

use mindstellar\database\Db;
use mindstellar\lms\Plugin;

Db::execute('SET SESSION innodb_lock_wait_timeout = 20');
try {
    $out = Plugin::enrolments()->attempt((int) $userId, (int) $itemId, (int) $quizId, (array) json_decode($answers, true), $rev, $used);
    echo $out['kind'] . ':' . (isset($out['seat']) ? (int) ($out['seat']->progress[(int) $quizId]['attempts'] ?? 0) : '-');
} catch (Throwable $e) {
    echo 'error:' . get_class($e) . ':' . $e->getCode();
}
