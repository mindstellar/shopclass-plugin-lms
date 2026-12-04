/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-lms-expand]').forEach(function (button) {
        var box = button.closest('.lms-syllabus');
        if (!box) {
            return;
        }
        var sections = box.querySelectorAll('details');
        var sync = function () {
            var all = Array.prototype.every.call(sections, function (d) { return d.open; });
            button.textContent = all ? button.dataset.open : button.dataset.closed;
        };
        button.hidden = false;
        sync();
        button.addEventListener('click', function () {
            var open = !Array.prototype.every.call(sections, function (d) { return d.open; });
            sections.forEach(function (d) { d.open = open; });
            sync();
        });
        sections.forEach(function (d) { d.addEventListener('toggle', sync); });
    });

    document.querySelectorAll('[data-lms-learn]').forEach(function (page) {
        var toggle = page.querySelector('.lms-rail-toggle');
        var close = page.querySelector('.lms-rail-close');
        var backdrop = page.querySelector('.lms-rail-backdrop');
        var rail = page.querySelector('.lms-rail');
        if (!toggle || !rail) {
            return;
        }
        page.classList.add('lms-js');
        toggle.hidden = false;
        var set = function (open) {
            if (open) {
                page.dataset.rail = 'open';
            } else {
                delete page.dataset.rail;
            }
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (backdrop) {
                backdrop.hidden = !open;
            }
            (open ? close : toggle).focus();
        };
        toggle.addEventListener('click', function () { set(page.dataset.rail !== 'open'); });
        if (close) {
            close.addEventListener('click', function () { set(false); });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function () { set(false); });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && page.dataset.rail === 'open') {
                set(false);
            }
        });
    });

    document.querySelectorAll('[data-lms-learn]').forEach(function (page) {
        var forms = page.querySelectorAll('form.lms-done-form');
        var busy = false;
        var show = function (d) {
            forms.forEach(function (form) {
                var button = form.querySelector('.lms-done-btn');
                var label = form.querySelector('.lms-done-label');
                form.elements.done.value = d.done ? '0' : '1';
                if (button) {
                    button.setAttribute('aria-pressed', d.done ? 'true' : 'false');
                }
                if (label) {
                    label.textContent = d.done ? form.dataset.done : form.dataset.todo;
                }
            });
            var tick = page.querySelector('.lms-current .lms-st');
            if (tick && forms[0]) {
                tick.classList.toggle('is-done', d.done);
                tick.classList.toggle('is-todo', !d.done);
                tick.setAttribute('aria-label', d.done ? forms[0].dataset.done : forms[0].dataset.tickTodo);
            }
            page.querySelectorAll('[data-lms-count]').forEach(function (el) { el.textContent = d.count; });
            page.querySelectorAll('[data-lms-bar]').forEach(function (bar) {
                bar.setAttribute('aria-valuenow', d.percent);
                if (bar.firstElementChild) {
                    bar.firstElementChild.style.width = d.percent + '%';
                }
            });
            page.querySelectorAll('[data-lms-section="' + d.section.no + '"] [data-lms-n]').forEach(function (el) { el.textContent = d.section.count; });
            page.querySelectorAll('[data-lms-completed]').forEach(function (el) { el.hidden = !(d.done && d.finished); });
        };
        forms.forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (!window.fetch || !window.FormData) {
                    return;
                }
                e.preventDefault();
                if (busy) {
                    return;
                }
                busy = true;
                fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) {
                        if (!r.ok) {
                            throw new Error('refused');
                        }
                        return r.json();
                    })
                    .then(function (d) {
                        if (!d || d.ok !== true || !d.section) {
                            throw new Error('refused');
                        }
                        show(d);
                        busy = false;
                    })
                    .catch(function () { form.submit(); });
            });
        });
    });

    document.querySelectorAll('[data-lms-quiz]').forEach(function (quiz) {
        var form = quiz.querySelector('form.lms-quiz-form');
        if (!form) {
            return;
        }
        var questions = Array.prototype.slice.call(form.querySelectorAll('.lms-question'));
        var steps = form.querySelector('.lms-qsteps');
        var back = form.querySelector('[data-lms-q-back]');
        var next = form.querySelector('[data-lms-q-next]');
        var submit = form.querySelector('.lms-quiz-submit');
        var left = form.querySelector('.lms-quiz-left');
        if (!questions.length || !steps || !back || !next || !submit) {
            return;
        }
        var at = 0;
        var sent = false;
        var inputs = function (q) { return Array.prototype.slice.call(q.querySelectorAll('input')); };
        var answered = function (q) { return inputs(q).some(function (i) { return i.checked; }); };
        var marks = questions.map(function () { return steps.appendChild(document.createElement('i')); });
        var sync = function () {
            var last = at === questions.length - 1;
            var open = questions.filter(function (q) { return !answered(q); }).length;
            marks.forEach(function (mark, i) {
                mark.className = i === at ? 'is-now' : (answered(questions[i]) ? 'is-done' : '');
            });
            next.disabled = !answered(questions[at]);
            submit.disabled = sent || !last || open > 0;
            if (left) {
                left.textContent = open ? (form.dataset.left || '').replace('%d', open) : (form.dataset.all || '');
            }
        };
        var show = function (i, focus) {
            at = i;
            questions.forEach(function (q, n) { q.hidden = n !== at; });
            back.disabled = at === 0;
            next.hidden = at === questions.length - 1;
            submit.hidden = !next.hidden;
            sync();
            var legend = questions[at].querySelector('legend');
            if (focus && legend) {
                legend.setAttribute('tabindex', '-1');
                legend.focus();
            }
        };
        steps.hidden = false;
        back.hidden = false;
        show(0, false);
        form.addEventListener('change', sync);
        back.addEventListener('click', function () {
            if (at > 0) {
                show(at - 1, true);
            }
        });
        next.addEventListener('click', function () {
            if (at < questions.length - 1 && answered(questions[at])) {
                show(at + 1, true);
            }
        });
        // Enter in a choice submits the form from any step, so an early submit goes to the first open question.
        // Once sent, Submit stays off: a second click would hand in the same answers again.
        form.addEventListener('submit', function (e) {
            var open = questions.findIndex(function (q) { return !answered(q); });
            if (sent || open !== -1) {
                e.preventDefault();
                if (!sent) {
                    show(open, true);
                }
                return;
            }
            sent = true;
            submit.disabled = true;
        });
        quiz.addEventListener('keydown', function (e) {
            var t = e.target || {};
            var typing = t.isContentEditable || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT'
                || (t.tagName === 'INPUT' && t.type !== 'radio' && t.type !== 'checkbox');
            if (typing || e.ctrlKey || e.metaKey || e.altKey || !/^[a-j]$/i.test(e.key || '')) {
                return;
            }
            var input = inputs(questions[at])[e.key.toUpperCase().charCodeAt(0) - 65];
            if (input && !input.disabled) {
                e.preventDefault();
                input.focus();
                input.click();
            }
        });
    });

    document.querySelectorAll('[data-lms-print]').forEach(function (button) {
        button.hidden = false;
        button.addEventListener('click', function () { window.print(); });
    });

    document.querySelectorAll('[data-lms-copy]').forEach(function (button) {
        var clipboard = window.navigator && window.navigator.clipboard;
        if (!clipboard || !clipboard.writeText) {
            return;
        }
        var label = button.textContent;
        var timer = 0;
        button.hidden = false;
        button.addEventListener('click', function () {
            clipboard.writeText(button.dataset.lmsCopy).then(function () {
                button.textContent = button.dataset.copied;
                clearTimeout(timer);
                timer = setTimeout(function () { button.textContent = label; }, 2000);
            }).catch(function () {});
        });
    });

    var embeds = ['https://www.youtube-nocookie.com/embed/', 'https://player.vimeo.com/video/'];
    document.querySelectorAll('[data-lms-player]').forEach(function (player) {
        var play = player.querySelector('.lms-play');
        var frame = player.querySelector('.lms-player-frame');
        var src = player.dataset.embed || '';
        if (!play || !frame || !embeds.some(function (base) { return src.indexOf(base) === 0; })) {
            return;
        }
        play.addEventListener('click', function () {
            var url = new URL(src);
            url.searchParams.set('autoplay', '1');
            var iframe = document.createElement('iframe');
            iframe.src = url.toString();
            iframe.title = player.dataset.title || '';
            iframe.allow = 'autoplay; fullscreen; picture-in-picture';
            iframe.referrerPolicy = 'strict-origin-when-cross-origin';
            iframe.allowFullscreen = true;
            frame.replaceChildren(iframe);
            iframe.focus();
        });
    });
})();
