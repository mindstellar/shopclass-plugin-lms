<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Stand-ins for the request, the flash messages and the redirect the student pages reach. */

require_once __DIR__ . '/front.php';
require_once __DIR__ . '/harness.php';

/** The request reader: values are set by the test. */
class Params
{
    /** @var array<string,mixed> */
    public static array $params = array();

    /** @var array<string,string> */
    public static array $server = array();

    public static function getParamInt($name, $default = 0)
    {
        return (int) (self::$params[$name] ?? $default);
    }

    public static function getParamString($name)
    {
        return (string) (self::$params[$name] ?? '');
    }

    public static function getParamArray($name)
    {
        return is_array(self::$params[$name] ?? null) ? self::$params[$name] : array();
    }

    public static function getServerParam($name)
    {
        return self::$server[$name] ?? '';
    }
}

final class Redirected extends RuntimeException
{
}

$GLOBALS['flashes'] = array();
$GLOBALS['hooks']   = array();
$GLOBALS['csrf']    = 0;

function osc_base_url()
{
    return 'https://example.test/';
}
function osc_contact_url()
{
    return 'https://example.test/contact';
}
function osc_redirect_to($url, $code = null)
{
    throw new Redirected((string) $url);
}
function osc_csrf_check()
{
    $GLOBALS['csrf']++;
}
function osc_csrf_token_form()
{
    return '<input type="hidden" name="CSRFToken" value="FORMTOKEN">';
}
function osc_add_flash_ok_message($msg)
{
    $GLOBALS['flashes'][] = 'ok:' . $msg;
}
function osc_add_flash_error_message($msg)
{
    $GLOBALS['flashes'][] = 'error:' . $msg;
}
function osc_add_flash_info_message($msg)
{
    $GLOBALS['flashes'][] = 'info:' . $msg;
}
function osc_add_hook($name, $fn)
{
    $GLOBALS['added'][$name] = $fn;
}
function osc_run_hook($name)
{
    $GLOBALS['hooks'][] = $name;
}
function osc_is_admin_user_logged_in()
{
    return !empty($GLOBALS['lmsAdmin']);
}
function osc_is_moderator()
{
    return false;
}

/** The lesson of course 10 with this title. */
function lms_lesson_id(string $title): int
{
    foreach (\mindstellar\lms\Plugin::lessons()->many(\mindstellar\lms\Plugin::courses()->find(10)->lessonIds()) as $lesson) {
        if ($lesson->title === $title) {
            return $lesson->id;
        }
    }

    return 0;
}

/**
 * Gives the quiz of course 10 three questions: one answer (101), several (102) and true or false (103).
 * $set replaces its settings. Returns the quiz's lesson id.
 */
function lms_real_quiz(array $set = array()): int
{
    $quiz       = \mindstellar\lms\Plugin::lessons()->find(lms_lesson_id('Quiz one'));
    $option     = static fn (int $id, bool $right, string $text = ''): array => array('id' => $id, 'text' => $text !== '' ? $text : 'OPT-' . $id, 'right' => $right);
    $quiz->quiz = $set + array('intro' => '', 'pass' => 70, 'attempts' => 0, 'shuffle' => false, 'reveal' => true, 'questions' => array(
        array('id' => 101, 'type' => 'single', 'text' => 'QTEXT-ONE', 'options' => array($option(111, true), $option(112, false), $option(113, false))),
        array('id' => 102, 'type' => 'multi', 'text' => 'QTEXT-TWO', 'options' => array($option(121, true), $option(122, true), $option(123, false))),
        array('id' => 103, 'type' => 'bool', 'text' => 'QTEXT-THREE', 'options' => array($option(131, false, 'True'), $option(132, true, 'False'))),
    ));
    \mindstellar\lms\Plugin::lessons()->save($quiz);

    return $quiz->id;
}

/** The post of lms_real_quiz() with the first $right questions answered right and the rest wrong. */
function lms_answers(int $right): array
{
    return array(
        101 => array($right >= 1 ? '111' : '112'),
        102 => $right >= 2 ? array('121', '122') : array('121'),
        103 => array($right >= 3 ? '132' : '131'),
    );
}

/** Digital Goods with two files on course 10: id 7 and id 8. */
function lms_files(): void
{
    \mindstellar\lms\Files::$on     = true;
    \mindstellar\lms\Files::$finder = static fn (int $itemId): array => $itemId === 10 ? array(
        array('pk_i_id' => 7, 'fk_i_item_id' => 10, 's_name' => 'notes.pdf', 'i_size' => 2048, 's_token' => 'TOKENSEVEN'),
        array('pk_i_id' => 8, 'fk_i_item_id' => 10, 's_name' => 'sheet.xlsx', 'i_size' => 4096, 's_token' => 'TOKENEIGHT'),
    ) : array();
}

$GLOBALS['enqueued'] = array();
function osc_plugin_url($file)
{
    return 'https://example.test/oc-content/plugins/lms/';
}
function osc_asset_url_versioned($url)
{
    return $url;
}
function osc_register_style($id, $url)
{
}
function osc_enqueue_style($id)
{
    $GLOBALS['enqueued'][] = 'style:' . $id;
}
function osc_register_script($id, $url)
{
}
function osc_enqueue_script($id)
{
    $GLOBALS['enqueued'][] = 'script:' . $id;
}

/** Prints a page's view file with $view as its data. */
function lms_render(array $view): string
{
    mindstellar\lms\Front\Pages::$view = $view;
    ob_start();
    require dirname(__DIR__, 2) . '/views/' . ($view['page'] === 'course' ? 'course' : 'lesson') . '.php';

    return (string) ob_get_clean();
}
