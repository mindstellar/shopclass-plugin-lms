<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * What the lesson files card needs in a teach-child.php process: Digital Goods' classes unless LMS_NO_DG is 1, its files
 * kept under LMS_DG_ROOT, the posted files from LMS_FILES (a $_FILES array as JSON) and the refused form from LMS_KEPT.
 * Prints the form the request left behind as a line starting "LMS_KEPT".
 */

if (getenv('LMS_NO_DG') !== '1') {
    $dgDir = rtrim(getenv('DIGITAL_GOODS') ?: dirname(__DIR__, 4) . '/shopclass-plugin-digital-goods', '/');
    spl_autoload_register(static function (string $class) use ($dgDir): void {
        if (strncmp($class, 'mindstellar\\digitalgoods\\', 25) === 0 && is_file($file = $dgDir . '/src/' . str_replace('\\', '/', substr($class, 25)) . '.php')) {
            require $file;
        }
    });
    require_once ABS_PATH . 'oc-includes/osclass/helpers/hDatabase.php';
    define('DG_PRIVATE_PATH', (string) getenv('LMS_DG_ROOT'));
    // The test's files were not sent by PHP, so the upload check accepts any file that is there.
    define('DG_TESTING', true);
    \mindstellar\digitalgoods\Uploads::$uploadedCheck = static fn (string $path): bool => is_file($path);
}
if (is_string($posted = getenv('LMS_FILES')) && $posted !== '') {
    $_FILES = (array) json_decode($posted, true);
}
if (is_string($kept = getenv('LMS_KEPT')) && $kept !== '') {
    Session::getInstance()->_set('lms_teach_content', json_decode($kept, true));
}
register_shutdown_function(static function (): void {
    register_shutdown_function(static function (): void {
        echo 'LMS_KEPT ' . json_encode(Session::getInstance()->_get('lms_teach_content')) . "\n";
    });
});
