<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** The teacher's students service: what it refuses before it reads, and the find box's SQL. No database. */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\lms\Course;
use mindstellar\lms\Plugin;
use mindstellar\lms\Teacher\Students;
use mindstellar\lms\Teacher\TeacherPolicy;

$store = fresh();
Plugin::courses()->save(new Course(10, false, array(), '', array(), Course::DRAFT));
$owners = array(10 => 7);
$items  = new MemoryItems();
$items->owners = &$owners;
$service = new Students(new TeacherPolicy($store, $items, static fn (): bool => true), Plugin::lessons());

harness_section('a course that is not the teacher\'s');
pin('page answers null before any query', null, $service->page(8, 10, '', 1));
pin('page for an id that does not exist', null, $service->page(7, 99, '', 1));
pin('one for a teacher with no course', null, $service->one(8, 5));
pin('recent for a teacher with no course', array(), $service->recent(8));
pin('courses for a teacher with no course', array(), $service->courses(8));
pin('user id 0 has no courses', array(), $service->courses(0));

harness_section('the find box');
[$sql, $args] = Students::where(10, '  ');
pin('an empty find filters on the course only', array(' WHERE e.fk_i_item_id = ?', array(10)), array($sql, $args));
[$sql, $args] = Students::where(10, ' 5%_!x ');
pin('wildcards and the escape sign are plain text', array(10, '%5!%!_!!x%'), $args);
check('the find reads the display name only', !str_contains($sql, 'email') && str_contains($sql, 'u.s_name') && str_contains($sql, 'u.s_username'), $sql);

exit(harness_result());
