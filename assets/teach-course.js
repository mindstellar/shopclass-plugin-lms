/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// The teacher's course details form: learn lines as rows, the "You get" line, the photo preview and a small rich-text bar.
// With no script the form still saves: learn lines stay one textarea line each and the description stays a plain box.
(function () {
    'use strict';

    // The lines of the learn box: trimmed, cut at width characters, empty ones dropped, at most max. The server decides what is saved.
    function learnLines(text, max, width) {
        return String(text || '').split(/\r\n|\r|\n/).map(function (line) { return Array.from(line.trim()).slice(0, width || 140).join('').trim(); })
            .filter(function (line) { return line !== ''; }).slice(0, max);
    }

    // A typed price as a number, or null. A lone comma is a decimal comma.
    function parsePrice(text) {
        var t = String(text || '').replace(/\s/g, '');
        if (t === '') { return null; }
        var comma = t.lastIndexOf(','), dot = t.lastIndexOf('.');
        if (comma > -1 && dot > -1) {
            var point = Math.max(comma, dot);
            t = t.slice(0, point).replace(/[.,]/g, '') + '.' + t.slice(point + 1);
        } else if (comma > -1) {
            t = t.replace(',', '.');
        }
        return /^\d*\.?\d+$/.test(t) || /^\d+\.$/.test(t) ? parseFloat(t) : null;
    }

    // The "You get" line as [text, bold] parts: with the amount once a price above 0 is typed, else without.
    function shareParts(price, share, code, decimals, withAmount, without) {
        var value = parsePrice(price);
        if (value === null || value <= 0) {
            return [[String(without).replace(/%d/, share).replace(/%%/g, '%'), false]];
        }
        var shown = (Math.round(value * share / 100 * Math.pow(10, decimals)) / Math.pow(10, decimals)).toFixed(decimals) + ' ' + code;
        var text = String(withAmount).replace(/%2\$d/, share).replace(/%%/g, '%');
        var at = text.indexOf('%1$s');
        return [[text.slice(0, at), false], [shown, true], [text.slice(at + 4), false]];
    }

    if (typeof window !== 'undefined') { window.lmsTeachCourse = { learnLines: learnLines, parsePrice: parsePrice, shareParts: shareParts }; }

    var root = typeof document !== 'undefined' ? document.querySelector('[data-teach-course]') : null;
    if (!root) { return; }
    var data = root.dataset;
    var max = parseInt(data.maxLearn, 10) || 8;
    var width = parseInt(data.maxLearnLine, 10) || 140;

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (text) { node.textContent = text; }
        return node;
    }

    // Learn lines.
    var learn = root.querySelector('[data-learn]');
    if (learn) {
        var box = el('div', { 'class': 'lms-t-learn' });
        var add = el('button', { type: 'button', 'class': 'lms-t-add' }, data.add);
        var sync = function () {
            var values = Array.prototype.map.call(box.querySelectorAll('input'), function (i) { return i.value; });
            learn.value = learnLines(values.join('\n'), max, width).join('\n');
            add.hidden = box.querySelectorAll('input').length >= max;
        };
        var addRow = function (value) {
            var row = el('div', { 'class': 'lms-t-learn-row' });
            var input = el('input', { type: 'text', maxlength: String(width), placeholder: data.example });
            input.value = value;
            var x = el('button', { type: 'button', 'class': 'lms-t-x', 'aria-label': data.remove }, '×');
            input.addEventListener('input', sync);
            x.addEventListener('click', function () { row.remove(); sync(); });
            row.appendChild(input);
            row.appendChild(x);
            box.appendChild(row);
            sync();
            return input;
        };
        var lines = learnLines(learn.value, max, width);
        (lines.length ? lines : ['']).forEach(addRow);
        add.addEventListener('click', function () { addRow('').focus(); });
        box.appendChild(add);
        learn.hidden = true;
        learn.parentNode.insertBefore(box, learn.nextSibling);
        sync();
    }

    // The "You get" line follows the price.
    var price = root.querySelector('[data-price]');
    var line = root.querySelector('[data-share-line]');
    if (price && line) {
        var draw = function () {
            var parts = shareParts(price.value, parseInt(data.share, 10), data.code, parseInt(data.decimals, 10), data['with'], data.without);
            line.textContent = '';
            parts.forEach(function (p) { line.appendChild(p[1] ? el('b', {}, p[0]) : document.createTextNode(p[0])); });
        };
        price.addEventListener('input', draw);
    }

    // The photo preview.
    var photo = root.querySelector('[data-photo]');
    if (photo && window.URL && URL.createObjectURL) {
        photo.addEventListener('change', function () {
            var file = photo.files && photo.files[0];
            if (!file) { return; }
            var img = root.querySelector('[data-photo-preview]');
            if (!img) {
                img = el('img', { alt: '', 'data-photo-preview': '' });
                var none = root.querySelector('[data-photo-none]');
                if (none) { none.parentNode.replaceChild(img, none); } else { photo.parentNode.insertBefore(img, photo); }
            }
            img.src = URL.createObjectURL(file);
        });
    }

    // The lesson files card: dropped files join the file input, and the chosen names show before saving.
    var drop = root.querySelector('[data-drop]');
    var pick = drop ? drop.querySelector('[data-drop-input]') : null;
    var picked = root.querySelector('[data-drop-list]');
    if (drop && pick && picked) {
        drop.classList.add('is-ready');
        var showPicked = function () {
            picked.textContent = '';
            Array.prototype.forEach.call(pick.files || [], function (file) { picked.appendChild(el('li', {}, file.name)); });
            picked.hidden = !picked.children.length;
        };
        pick.addEventListener('change', showPicked);
        ['dragenter', 'dragover'].forEach(function (type) {
            drop.addEventListener(type, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
        });
        drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
        drop.addEventListener('drop', function (e) {
            e.preventDefault();
            drop.classList.remove('is-over');
            if (!e.dataTransfer || typeof DataTransfer !== 'function') { return; }
            var all = new DataTransfer();
            Array.prototype.forEach.call(pick.files || [], function (file) { all.items.add(file); });
            Array.prototype.forEach.call(e.dataTransfer.files || [], function (file) { all.items.add(file); });
            pick.files = all.files;
            showPicked();
        });
    }

    // The rich-text bar: bold, italic, heading, lists and a link. The server cleans what is posted.
    var area = root.querySelector('[data-rte]');
    if (area && document.execCommand) {
        var wrap = el('div', { 'class': 'lms-t-rte' });
        var bar = el('div', { 'class': 'lms-t-rte-bar', role: 'toolbar' });
        var body = el('div', { 'class': 'lms-t-rte-body', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'data-placeholder': area.getAttribute('placeholder') || '', 'aria-labelledby': 'lms-t-f-description-label' });
        var label = area.id ? document.querySelector('label[for="' + area.id + '"]') : null;
        if (label) { label.id = 'lms-t-f-description-label'; }
        body.innerHTML = area.value;
        var put = function () { area.value = body.innerHTML; };
        [['B', 'bold'], ['I', 'italic'], ['H2', 'formatBlock', 'h2'], ['•', 'insertUnorderedList'], ['1.', 'insertOrderedList'], ['Link', 'createLink']].forEach(function (b) {
            var button = el('button', { type: 'button' }, b[0]);
            button.addEventListener('mousedown', function (e) { e.preventDefault(); });
            button.addEventListener('click', function () {
                var arg = b[2];
                if (b[1] === 'createLink') {
                    arg = window.prompt('https://');
                    if (!arg) { return; }
                }
                document.execCommand(b[1], false, arg);
                put();
            });
            bar.appendChild(button);
        });
        body.addEventListener('input', put);
        wrap.appendChild(bar);
        wrap.appendChild(body);
        area.hidden = true;
        area.parentNode.insertBefore(wrap, area.nextSibling);
        if (area.form) { area.form.addEventListener('submit', put); }
    }
}());
