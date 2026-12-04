/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/* The quiz editor's question list. It posts the questions as one JSON field; the server checks them again. */
(function () {
    'use strict';

    var root = document.querySelector('[data-quiz-builder]');
    if (!root) {
        return;
    }
    var config;
    try {
        config = JSON.parse(root.getAttribute('data-config') || '{}');
    } catch (e) {
        return;
    }
    var L = config.labels || {};
    var list = root.querySelector('[data-q-list]');
    var field = root.querySelector('[data-quiz-field]');
    var addButton = root.querySelector('[data-q-add]');
    var live = root.querySelector('[data-q-live]');
    var form = root.closest('form');
    var state = Array.isArray(config.questions) ? config.questions : [];
    var uid = 0;
    var drawn = false;

    function fmt(text, n) {
        return String(text || '').replace('%d', n);
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            var value = attrs[key];
            if (value === false || value === null || value === undefined) {
                return;
            }
            if (key === 'text') {
                node.textContent = value;
            } else if (value === true) {
                node.setAttribute(key, '');
            } else {
                node.setAttribute(key, value);
            }
        });
        (children || []).forEach(function (child) {
            if (child) {
                node.appendChild(child);
            }
        });
        return node;
    }

    function icon(name) {
        return el('i', {'class': 'bi ' + name, 'aria-hidden': 'true'});
    }

    function say(text) {
        if (live) {
            live.textContent = '';
            window.setTimeout(function () {
                live.textContent = text;
            }, 30);
        }
    }

    function blankOption(text, right) {
        return {id: 0, text: text || '', right: !!right};
    }

    function setType(q, type) {
        q.type = type;
        if (type === 'bool') {
            var first = q.options[0] || blankOption();
            var second = q.options[1] || blankOption();
            var firstRight = !q.options.some(function (o) {
                return o.right;
            }) || first.right;
            first.text = L['true'] || 'True';
            second.text = L['false'] || 'False';
            first.right = firstRight;
            second.right = !firstRight;
            q.options = [first, second];
        } else if (type === 'single') {
            var seen = false;
            q.options.forEach(function (o) {
                if (o.right && seen) {
                    o.right = false;
                }
                seen = seen || o.right;
            });
            if (!seen && q.options[0]) {
                q.options[0].right = true;
            }
        }
        while (q.options.length < (config.minOptions || 2)) {
            q.options.push(blankOption());
        }
    }

    function questionCard(q, qi) {
        var uidBase = 'q' + (++uid);
        var isBool = q.type === 'bool';
        var group = 'right-' + uidBase;
        var typeSelect = el('select', {id: uidBase + '-type', 'class': 'field-select lms-q-type', 'data-q-type': true, 'data-qi': qi}, ['single', 'multi', 'bool'].map(function (t) {
            return el('option', {value: t, selected: q.type === t, text: L[t] || t});
        }));
        var options = q.options.map(function (o, oi) {
            var mark = el('input', {
                type: q.type === 'multi' ? 'checkbox' : 'radio',
                name: group,
                checked: o.right,
                'data-q-right': true, 'data-qi': qi, 'data-oi': oi
            });
            var text = el('input', {
                type: 'text', 'class': 'input-text field-text', value: o.text, maxlength: 300,
                'aria-label': fmt(L.answer, oi + 1), readonly: isBool,
                'data-q-opt-text': true, 'data-qi': qi, 'data-oi': oi
            });
            text.value = o.text;
            var remove = isBool ? el('span') : el('button', {
                type: 'button', 'class': 'lms-icon-btn is-danger', 'aria-label': fmt(L.removeAnswer, oi + 1),
                disabled: q.options.length <= (config.minOptions || 2), 'data-q-remove-opt': true, 'data-qi': qi, 'data-oi': oi
            }, [icon('bi-x-lg')]);
            return el('li', {'class': 'lms-option'}, [el('label', {'class': 'lms-right'}, [mark, document.createTextNode(L.right || 'Right')]), text, remove]);
        });
        var textarea = el('textarea', {id: uidBase + '-text', 'class': 'input-text', rows: 2, maxlength: 1000, 'data-q-text': true, 'data-qi': qi});
        textarea.value = q.text;
        var foot = [];
        if (!isBool) {
            foot.push(el('button', {
                type: 'button', 'class': 'lms-add-link', disabled: q.options.length >= (config.maxOptions || 10), 'data-q-add-opt': true, 'data-qi': qi
            }, [icon('bi-plus-lg'), document.createTextNode(L.addAnswer || 'Add answer')]));
        }
        foot.push(el('button', {type: 'button', 'class': 'btn btn-sm osc-btn-danger', style: 'margin-inline-start:auto', 'data-q-remove': true, 'data-qi': qi, text: L.removeQ || 'Remove question'}));
        return el('div', {'class': 'osc-panel osc-editor-section', 'data-q': true}, [
            el('div', {'class': 'osc-panel-head'}, [
                el('h3', {text: fmt(L.question, qi + 1)}),
                el('span', {'class': 'osc-panel-hint', text: q.type === 'multi' ? L.hintMulti : L.hintSingle})
            ]),
            el('div', {'class': 'osc-panel-body'}, [
                el('div', {'class': 'osc-field'}, [el('label', {'class': 'form-label', 'for': uidBase + '-text', text: L.questionText}), textarea]),
                el('div', {'class': 'osc-field'}, [el('label', {'class': 'form-label', 'for': uidBase + '-type', text: L.type}), typeSelect]),
                el('ul', {'class': 'lms-options'}, options),
                el('div', {'class': 'lms-q-foot'}, foot)
            ])
        ]);
    }

    function render(focus) {
        list.textContent = '';
        state.forEach(function (q, qi) {
            list.appendChild(questionCard(q, qi));
        });
        addButton.disabled = state.length >= (config.maxQuestions || 30);
        if (focus) {
            var target = list.querySelector(focus);
            if (target) {
                target.focus();
            }
        }
        if (form && drawn) {
            form.dispatchEvent(new Event('input', {bubbles: true}));
        }
        drawn = true;
    }

    function at(target) {
        var qi = parseInt(target.getAttribute('data-qi'), 10);
        var oi = parseInt(target.getAttribute('data-oi'), 10);
        return {q: state[qi], qi: qi, oi: oi, o: isNaN(oi) || !state[qi] ? null : state[qi].options[oi]};
    }

    list.addEventListener('input', function (event) {
        var t = event.target;
        var hit = at(t);
        if (!hit.q) {
            return;
        }
        if (t.hasAttribute('data-q-text')) {
            hit.q.text = t.value;
        } else if (t.hasAttribute('data-q-opt-text') && hit.o) {
            hit.o.text = t.value;
        }
    });

    list.addEventListener('change', function (event) {
        var t = event.target;
        var hit = at(t);
        if (!hit.q) {
            return;
        }
        if (t.hasAttribute('data-q-type')) {
            setType(hit.q, t.value);
            render('[data-q]:nth-child(' + (hit.qi + 1) + ') select');
        } else if (t.hasAttribute('data-q-right') && hit.o) {
            if (hit.q.type === 'multi') {
                hit.o.right = t.checked;
            } else {
                hit.q.options.forEach(function (o, i) {
                    o.right = i === hit.oi;
                });
            }
        }
    });

    list.addEventListener('click', function (event) {
        var t = event.target.closest('button');
        if (!t) {
            return;
        }
        var hit = at(t);
        if (!hit.q) {
            return;
        }
        if (t.hasAttribute('data-q-add-opt') && hit.q.options.length < (config.maxOptions || 10)) {
            hit.q.options.push(blankOption());
            render('[data-q]:nth-child(' + (hit.qi + 1) + ') .lms-option:last-child input[type=text]');
        } else if (t.hasAttribute('data-q-remove-opt') && hit.q.options.length > (config.minOptions || 2)) {
            var wasRight = hit.q.options[hit.oi].right;
            hit.q.options.splice(hit.oi, 1);
            if (wasRight && hit.q.type !== 'multi') {
                hit.q.options[0].right = true;
            }
            render('[data-q]:nth-child(' + (hit.qi + 1) + ') [data-q-text]');
        } else if (t.hasAttribute('data-q-remove')) {
            if (!window.confirm(L.confirmQ || 'Remove this question?')) {
                return;
            }
            state.splice(hit.qi, 1);
            render(state.length ? '[data-q]:nth-child(' + Math.min(hit.qi + 1, state.length) + ') [data-q-text]' : '');
            say(L.moved || '');
        }
    });

    addButton.addEventListener('click', function () {
        if (state.length >= (config.maxQuestions || 30)) {
            return;
        }
        state.push({id: 0, type: 'single', text: '', options: [blankOption('', true), blankOption()]});
        render('[data-q]:last-child [data-q-text]');
    });

    function collect() {
        return state.map(function (q) {
            return {
                id: q.id || 0,
                type: q.type,
                text: q.text,
                options: q.options.map(function (o) {
                    return {id: o.id || 0, text: o.text, right: !!o.right};
                })
            };
        });
    }

    if (form) {
        form.addEventListener('click', function (event) {
            var del = event.target.closest('[data-confirm]');
            if (del && !window.confirm(del.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
        form.addEventListener('submit', function () {
            field.value = JSON.stringify(collect());
        });
    }
    field.value = JSON.stringify(collect());
    render('');
})();
