<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The second side of the row lock test: one Enrolments::mark() on its own database connection.
 * Prints "marked:<i_done>", "refused" or "error:<class>:<code>".
 *
 * Usage: php mark-child.php <database> <user id> <course item id> <lesson id> <1|0>
 */

require_once __DIR__ . '/boot.php';

[, $database, $userId, $itemId, $lessonId, $done] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();

use mindstellar\database\Db;
use mindstellar\lms\Plugin;

Db::execute('SET SESSION innodb_lock_wait_timeout = 20');
try {
    $seat = Plugin::enrolments()->mark((int) $userId, (int) $itemId, (int) $lessonId, $done === '1');
    echo $seat === null ? 'refused' : 'marked:' . $seat->done;
} catch (Throwable $e) {
    echo 'error:' . get_class($e) . ':' . $e->getCode();
}
