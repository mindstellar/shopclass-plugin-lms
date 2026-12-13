<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// The details of a course: title, description, what you will learn, price, category, photo, certificate. Data comes from Teacher\DetailsActions.

use mindstellar\lms\Teacher\DetailsActions;
use mindstellar\lms\Teacher\Pages;

if (!defined('ABS_PATH')) {
    exit('Direct access is not allowed.');
}

$view = Pages::$view;
if (($view['page'] ?? '') === 'closed') {
    require __DIR__ . '/closed.php';

    return;
}
if (($view['page'] ?? '') !== 'course') {
    return;
}
$f = DetailsActions::real()->form((int) $view['id'], (int) osc_logged_user_id());
if ($f === null) {
    return;
}
$review = $f['review'];
$locked = $review['waiting'];
$e   = $f['errors'];
$new = $f['id'] === 0;
$say = static fn (string $text): string => osc_esc_html($text);
$bad = static fn (string $field): string => isset($e[$field]) ? ' is-bad' : '';
$err = static function (string $field) use ($e): string {
    return isset($e[$field]) ? '<span class="lms-t-err" id="lms-t-err-' . $field . '">' . osc_esc_html($e[$field]) . '</span>' : '';
};
$share = (int) $f['share'];
?>
<div class="lms-t lms-t-details" <?php if (!$locked) { ?>data-teach-course data-share="<?php echo $share; ?>" data-code="<?php echo osc_esc_html($f['currency']); ?>" data-decimals="<?php echo (int) $f['decimals']; ?>" data-max-learn="<?php echo (int) \mindstellar\lms\Course::MAX_LEARN; ?>" data-max-learn-line="<?php echo (int) \mindstellar\lms\Course::MAX_LEARN_LINE; ?>"
     data-with="<?php echo $say(__('Planned share: %1$s (%2$d %%) of each sale, before tax.', 'lms')); ?>" data-without="<?php echo $say(__('Planned share: %d %% of each sale, before tax.', 'lms')); ?>"
     data-add="<?php echo $say(__('Add a line', 'lms')); ?>" data-remove="<?php echo $say(__('Remove', 'lms')); ?>" data-example="<?php echo $say(__('For example: Order food and ask for the bill', 'lms')); ?>"<?php } ?>>
    <nav class="lms-t-crumb" aria-label="<?php echo $say(__('Breadcrumb', 'lms')); ?>"><a href="<?php echo osc_esc_html($f['list']); ?>"><?php echo $say(__('Courses I teach', 'lms')); ?></a> <span aria-hidden="true">›</span> <span><?php echo $say($new ? __('New course', 'lms') : ($locked ? $review['label'] : __('Edit', 'lms'))); ?></span></nav>
    <div class="lms-t-head">
        <h1><?php echo $say($new || $f['title'] === '' ? __('New course', 'lms') : $f['title']); ?></h1>
        <?php require __DIR__ . '/status.php'; ?>
    </div>
    <nav class="lms-t-tabs" aria-label="<?php echo $say(__('Course', 'lms')); ?>">
        <a href="<?php echo osc_esc_html(\mindstellar\lms\Teacher\Routes::url(\mindstellar\lms\Teacher\Routes::COURSE, array('id' => $f['id']))); ?>" aria-current="page"><?php echo $say(__('Details', 'lms')); ?></a>
        <?php if ($f['outline'] !== '') { ?>
            <a href="<?php echo osc_esc_html($f['outline']); ?>"><?php echo $say(__('Lessons and quizzes', 'lms')); ?></a>
        <?php } else { ?>
            <span aria-disabled="true"><?php echo $say(__('Lessons and quizzes', 'lms')); ?></span>
        <?php } ?>
    </nav>
    <?php require __DIR__ . '/review-bar.php'; ?>
    <?php if ($e !== array()) { ?>
        <div class="lms-t-errs" role="alert">
            <b><?php echo $say(sprintf(_n('%d thing to fix', '%d things to fix', count($e), 'lms'), count($e))); ?></b>
            <ul>
                <?php foreach ($e as $field => $message) { ?>
                    <li><a href="#<?php echo $field === '' ? 'lms-t-title' : 'lms-t-f-' . osc_esc_html($field); ?>"><?php echo $say($message); ?></a></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>
    <?php if ($locked) { ?>
    <fieldset disabled class="lms-t-form lms-t-read">
    <?php } else { ?>
    <form class="lms-t-form nocsrf" method="post" action="<?php echo osc_esc_html($f['action']); ?>" enctype="multipart/form-data">
        <?php echo osc_csrf_token_form(); ?>
        <input type="hidden" name="private_copy" value="<?php echo $review['immediate'] ? 0 : 1; ?>">
        <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
    <?php } ?>
        <div class="lms-t-main">
            <div class="lms-t-field<?php echo $bad('title'); ?>">
                <label for="lms-t-f-title"><?php echo $say(__('Title', 'lms')); ?></label>
                <input id="lms-t-f-title" type="text" name="title" value="<?php echo osc_esc_html($f['title']); ?>" maxlength="200" required>
                <?php echo $err('title'); ?>
            </div>
            <div class="lms-t-field<?php echo $bad('description'); ?>">
                <?php if ($locked) { ?>
                    <b><?php echo $say(__('Description', 'lms')); ?></b>
                    <div class="lms-t-copy"><?php echo $f['description']; ?></div>
                <?php } else { ?>
                <label for="lms-t-f-description"><?php echo $say(__('Description', 'lms')); ?></label>
                <textarea id="lms-t-f-description" name="description" rows="8" data-rte placeholder="<?php echo $say(__('Say who the course is for and what they will be able to do.', 'lms')); ?>"><?php echo osc_esc_html($f['description']); ?></textarea>
                <?php echo $err('description'); ?>
                <?php } ?>
            </div>
            <div class="lms-t-field">
                <label for="lms-t-f-learn"><?php echo $say(__('What you will learn', 'lms')); ?></label>
                <span class="lms-t-hint"><?php echo $say(__('One line each. Shown as a list on the course page.', 'lms')); ?></span>
                <textarea id="lms-t-f-learn" name="learn" rows="4" data-learn><?php echo osc_esc_html($f['learn']); ?></textarea>
            </div>
        </div>
        <aside class="lms-t-side">
            <div class="lms-t-card">
                <h2><?php echo $say(__('Price', 'lms')); ?></h2>
                <div class="lms-t-field<?php echo $bad('price'); ?>">
                    <label class="lms-t-hide" for="lms-t-f-price"><?php echo $say(__('Price', 'lms')); ?></label>
                    <div class="lms-t-price"><input id="lms-t-f-price" type="text" name="price" inputmode="decimal" value="<?php echo osc_esc_html($f['price']); ?>" data-price><span class="lms-t-cur"><?php echo osc_esc_html($f['currency']); ?></span></div>
                    <?php echo $err('price'); ?>
                    <p class="lms-t-share" data-share-line><?php
                    if ($f['amount'] !== '') {
                        echo sprintf($say(__('Planned share: %1$s (%2$d %%) of each sale, before tax.', 'lms')), '<b>' . osc_esc_html($f['amount']) . '</b>', $share);
                    } else {
                        echo sprintf($say(__('Planned share: %d %% of each sale, before tax.', 'lms')), $share);
                    }
                    ?></p>
                    <?php if (!$review['immediate']) { ?><span class="lms-t-hint"><?php echo $say(__('The site may change the price when it approves the course.', 'lms')); ?></span><?php } ?>
                </div>
            </div>
            <div class="lms-t-card">
                <h2><?php echo $say(__('Category', 'lms')); ?></h2>
                <div class="lms-t-field<?php echo $bad('category'); ?>">
                    <label class="lms-t-hide" for="lms-t-f-category"><?php echo $say(__('Category', 'lms')); ?></label>
                    <select id="lms-t-f-category" name="category">
                        <option value=""><?php echo $say(__('Pick a category', 'lms')); ?></option>
                        <?php foreach ($f['categories'] as $categoryId => $name) { ?>
                            <option value="<?php echo (int) $categoryId; ?>"<?php echo (int) $categoryId === $f['category'] ? ' selected' : ''; ?>><?php echo osc_esc_html((string) $name); ?></option>
                        <?php } ?>
                    </select>
                    <?php echo $err('category'); ?>
                    <span class="lms-t-hint"><?php echo $say(__('Only the categories the site opens to teachers.', 'lms')); ?></span>
                </div>
            </div>
            <div class="lms-t-card">
                <h2><?php echo $say(__('Photo', 'lms')); ?></h2>
                <div class="lms-t-photo<?php echo $bad('photo'); ?>">
                    <?php if ($f['photo'] !== '') { ?>
                        <img src="<?php echo osc_esc_html($f['photo']); ?>" alt="" data-photo-preview>
                    <?php } else { ?>
                        <span class="lms-t-none" data-photo-none><?php echo $say(__('No photo yet', 'lms')); ?></span>
                    <?php } ?>
                    <?php if (!$locked) { ?>
                    <input id="lms-t-f-photo" type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp" data-photo>
                    <?php echo $err('photo'); ?>
                    <span class="lms-t-hint"><?php echo $say(__('JPG or PNG, at least 1280 × 720.', 'lms')); ?></span>
                    <?php } ?>
                </div>
            </div>
            <div class="lms-t-card">
                <label class="lms-t-switch" for="lms-t-f-certificate"><span><?php echo $say(__('Certificate', 'lms')); ?><small><?php echo $say(__('Students who finish get one.', 'lms')); ?></small></span><input id="lms-t-f-certificate" type="checkbox" name="certificate" value="1"<?php echo $f['certificate'] ? ' checked' : ''; ?>></label>
            </div>
        </aside>
    <?php if ($locked) { ?>
    </fieldset>
    <?php } else { ?>
        <div class="lms-t-foot">
            <?php if ($new) { ?>
                <p><?php echo $say(__('Save the draft first, then add the lessons and quizzes.', 'lms')); ?></p>
            <?php } ?>
            <?php if ($review['discard']) { ?>
                <details class="lms-t-discard">
                    <summary><?php echo $say(__('Discard changes', 'lms')); ?></summary>
                    <p><?php echo $say(__('Remove all edits since approval, including lesson changes?', 'lms')); ?></p>
                    <button class="lms-btn lms-t-danger" type="submit" form="lms-t-discard"><?php echo $say(__('Discard all changes', 'lms')); ?></button>
                </details>
            <?php } ?>
            <?php if ($new || $review['immediate']) { ?>
                <button class="lms-btn" type="submit"><?php echo $say($new ? __('Save draft', 'lms') : __('Save', 'lms')); ?></button>
            <?php } else { ?>
                <button class="lms-btn lms-btn-2" type="submit"><?php echo $say($review['published'] ? __('Save', 'lms') : __('Save draft', 'lms')); ?></button>
                <?php if ($review['publish']) { ?>
                    <button class="lms-btn" type="submit" name="publish" value="1"><?php echo $say(__('Publish changes', 'lms')); ?></button>
                <?php } else { ?>
                    <button class="lms-btn" type="submit" name="send" value="1"><?php echo $say(__('Send for review', 'lms')); ?></button>
                <?php } ?>
            <?php } ?>
        </div>
    </form>
    <?php } ?>
    <?php if ($review['discard']) { ?>
        <form method="post" id="lms-t-discard" class="nocsrf" action="<?php echo $say($review['url']); ?>">
            <?php echo osc_csrf_token_form(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $review['id']; ?>">
            <input type="hidden" name="do" value="discard">
        </form>
    <?php } ?>
</div>
