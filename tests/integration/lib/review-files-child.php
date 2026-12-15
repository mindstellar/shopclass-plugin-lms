<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** screen-child.php with Digital Goods' classes loaded, so the review screen can name course files. Same arguments. */

require_once __DIR__ . '/boot.php';
$dgDir = rtrim(getenv('DIGITAL_GOODS') ?: dirname(__DIR__, 4) . '/shopclass-plugin-digital-goods', '/');
spl_autoload_register(static function (string $class) use ($dgDir): void {
    if (strncmp($class, 'mindstellar\\digitalgoods\\', 25) === 0 && is_file($file = $dgDir . '/src/' . str_replace('\\', '/', substr($class, 25)) . '.php')) {
        require_once ABS_PATH . 'oc-includes/osclass/helpers/hDatabase.php';
        require $file;
    }
});
require __DIR__ . '/screen-child.php';
