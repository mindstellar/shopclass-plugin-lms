<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Plugin::uninstall and the delete_item hook. */

namespace mindstellar\database {
    /** Records the SQL uninstall sends. */
    final class Db
    {
        /** @var string[] */
        public static array $sql = array();

        public static function execute(string $sql, array $params = array()): int
        {
            self::$sql[] = $sql;

            return 0;
        }
    }
}

namespace mindstellar\migration {
    /** Records which plugin ledger was cleared. */
    final class MigrationRunner
    {
        /** @var string[] */
        public static array $forgotten = array();

        private function __construct(private string $scope)
        {
        }

        public static function forPlugin(string $folder): self
        {
            return new self($folder);
        }

        public function forget(): void
        {
            self::$forgotten[] = $this->scope;
        }
    }
}

namespace {
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/MemoryEnrolments.php';

define('DB_TABLE_PREFIX', 'oc_');

use mindstellar\database\Db;
use mindstellar\migration\MigrationRunner;
use mindstellar\lms\Courses;
use mindstellar\lms\Lessons;
use mindstellar\lms\Plugin;

$store   = fresh();
$enrol   = new MemoryEnrolments();
Plugin::$enrolmentStore = $enrol;
$courses = new Courses($store);
$lessons = new Lessons($store);

$courses->create(3);
$lessons->create(3, 'lesson', 'A');
foreach (array('school_name', 'logo', 'signed_by', 'signer_role', 'show_counts', 'check_limit', 'account_menu', 'schema') as $name) {
    osc_set_preference($name, 'x', 'lms');
}
osc_set_preference('keep', 'y', 'other');
$store->set('lms_demo', 'courses', array(3));
$store->set('other_plugin', 'keep', 1);
check('rows exist first', count($store->rows['lms_course'] ?? array()) === 1 && count($store->rows['lms_lesson'] ?? array()) === 1 && $store->counter > 0);

harness_section('delete_item');
$c4 = $courses->create(4);
$l  = $lessons->create(4, 'lesson', 'B');
$c4->sections = array(array('id' => 1, 'title' => 'S', 'items' => array($l->id)));
$courses->save($c4);
$enrol->insert(7, 4, 12, 1760000000);
$enrol->insert(7, 3, null, 1760000000);
Plugin::onItemDeleted('4');
pin('the course and its lesson are removed', array(null, null), array($courses->find(4), $lessons->find($l->id)));
pin('and its enrolments', array(null, 3), array($enrol->find(7, 4), $enrol->find(7, 3)?->itemId));
pin('another course stays', true, $courses->find(3) !== null);
Plugin::onItemDeleted(999);
check('a product that is no course is quiet', true);

harness_section('uninstall');
Plugin::uninstall();
pin('lms_course is empty', array(), $store->rows['lms_course'] ?? array());
pin('lms_lesson is empty', array(), $store->rows['lms_lesson'] ?? array());
pin('lms_meta is empty', array(), $store->rows['lms_meta'] ?? array());
pin('the demo seed\'s list is gone', array(), $store->rows['lms_demo'] ?? array());
pin('another plugin\'s group stays', 1, $store->get('other_plugin', 'keep'));
pin('no lms preferences stay', array(), $GLOBALS['prefs']['lms'] ?? array());
pin('another section is untouched', 'y', osc_get_preference('keep', 'other'));
pin('the enrolment and earning tables are dropped', array('DROP TABLE IF EXISTS oc_t_lms_enrolment', 'DROP TABLE IF EXISTS oc_t_lms_earning'), Db::$sql);
pin('the plugin\'s migration ledger is cleared', array('lms'), MigrationRunner::$forgotten);

exit(harness_result());
}
