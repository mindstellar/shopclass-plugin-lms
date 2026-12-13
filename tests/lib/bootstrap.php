<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Loads the plugin's classes with no core, no database and no network. */

namespace {
    require_once __DIR__ . '/harness.php';

    date_default_timezone_set('UTC');
    ini_set('display_errors', '1');

    spl_autoload_register(static function (string $class): void {
        $prefix = 'mindstellar\\lms\\';
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            require __DIR__ . '/../../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        }
    });

    require_once __DIR__ . '/MemoryStore.php';
    require_once __DIR__ . '/MemoryItems.php';

    if (!function_exists('__')) {
        function __($text, $domain = '')
        {
            return $text;
        }
    }

    $GLOBALS['prefs'] = array();
    function osc_get_preference($name, $section = 'osclass')
    {
        return $GLOBALS['prefs'][$section][$name] ?? '';
    }
    function osc_set_preference($name, $value, $section = 'osclass')
    {
        $GLOBALS['prefs'][$section][$name] = $value;
    }
    function osc_delete_preference($name, $section = 'osclass')
    {
        unset($GLOBALS['prefs'][$section][$name]);
    }

    /** Put a fresh in-memory store into the plugin. */
    function fresh(): MemoryStore
    {
        $store = new MemoryStore();
        \mindstellar\lms\Plugin::reset();
        \mindstellar\lms\Plugin::$store = $store;

        return $store;
    }
}
