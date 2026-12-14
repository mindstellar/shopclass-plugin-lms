<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * One side of the certificate code lock test: one Certificates::issue() on its own database connection.
 * Prints "code:<code>", "none" or "error:<class>:<code>".
 *
 * Usage: php issue-child.php <database> <enrolment id>
 */

require_once __DIR__ . '/boot.php';

[, $database, $id] = $argv;
$database = scratchdb_name($database);
$admin = scratchdb_bootstrap($database);
$admin->select_db($database);
lms_env();

use mindstellar\database\Db;
use mindstellar\lms\Certificates;
use mindstellar\lms\DbEnrolmentStore;

Db::execute('SET SESSION innodb_lock_wait_timeout = 20');
try {
    // The row is read before the lock, as the certificate page reads it.
    $seat = (new DbEnrolmentStore())->get((int) $id);
    $row  = $seat === null ? null : Certificates::issue($seat);
    echo $row === null ? 'none' : 'code:' . $row->certCode;
} catch (Throwable $e) {
    echo 'error:' . get_class($e) . ':' . $e->getCode();
}
