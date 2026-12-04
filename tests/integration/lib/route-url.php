<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Stands in for core's front route address, which the admin screen harness does not load. */
if (!function_exists('osc_route_url')) {
    function osc_route_url($id, $args = array())
    {
        return 'https://example.test/index.php?page=custom&route=' . $id . ($args === array() ? '' : '&' . http_build_query($args));
    }
}
