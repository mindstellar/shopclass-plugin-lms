// LMS course builder, shared by the admin and the teacher pages: reorder of sections and lessons by drag (when the admin sortable exists), keyboard or up/down buttons, and the outline field the form posts.
(function () {
    'use strict';

    var root = document.querySelector('[data-sort-root]');
    var field = document.querySelector('[data-outline-field]');
    if (!root || !field) { return; }
    var form = field.form;
    var status = document.querySelector('[data-sort-status]');

    function all(selector, scope) { return Array.prototype.slice.call((scope || root).querySelectorAll(selector)); }
    function sections() { return all('[data-sort-section]'); }
    function itemsOf(section) { return all('[data-sort-item]', section); }

    function fmt(template, args) {
        var n = 0;
        return String(template || '')
            .replace(/%(\d+)\$[sd]/g, function (m, i) { return args[i - 1]; })
            .replace(/%[sd]/g, function () { return args[n++]; });
    }

    function say(text) { if (status) { status.textContent = text; } }

    var counts = {};
    try { counts = JSON.parse(root.dataset.msgCounts || '{}'); } catch (e) { counts = {}; }
    function counted(kind, n) { return (counts[kind] && counts[kind][n]) || String(n); }

    function tally(section) {
        var items = itemsOf(section);
        var quizzes = items.filter(function (li) { return li.hasAttribute('data-quiz'); }).length;
        var lessons = items.length - quizzes;
        var text = counted('lesson', lessons);
        if (quizzes > 0) { text += ' · ' + counted('quiz', quizzes); }
        return text;
    }

    function nameOf(section) { return section.querySelector('[data-section-name]').value.trim(); }
    function sectionLabel(section, index) { return nameOf(section) || (index + 1).toString(); }
    function titleOf(item) { return item.querySelector('[data-title]').textContent.trim(); }

    function refresh() {
        sections().forEach(function (section) {
            section.querySelector('[data-section-count]').textContent = tally(section);
            section.querySelector('[data-section-remove]').disabled = itemsOf(section).length > 0;
        });
        var outline = sections().map(function (section) {
            return {
                id: parseInt(section.dataset.section, 10),
                title: section.querySelector('[data-section-name]').value,
                items: itemsOf(section).map(function (li) { return parseInt(li.dataset.id, 10); })
            };
        });
        field.value = JSON.stringify(outline);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function announce(item, section) {
        var list = itemsOf(section);
        say(fmt(root.dataset.msgSection, [titleOf(item), sectionLabel(section, sections().indexOf(section)), list.indexOf(item) + 1, list.length]));
    }

    function flash(el) {
        el.classList.add('is-moved');
        setTimeout(function () { el.classList.remove('is-moved'); }, 1200);
    }

    // Keyboard: arrows on a focused handle move its row; past the end of a section the row crosses into the next one.
    function moveItem(handle, dir) {
        var item = handle.closest('[data-sort-item]');
        var section = item.closest('[data-sort-section]');
        var list = section.querySelector('[data-sort-list]');
        var sibling = dir < 0 ? item.previousElementSibling : item.nextElementSibling;
        if (sibling) {
            list.insertBefore(item, dir < 0 ? sibling : sibling.nextElementSibling);
        } else {
            var all_ = sections();
            var next = all_[all_.indexOf(section) + dir];
            if (!next) { return; }
            var target = next.querySelector('[data-sort-list]');
            target.insertBefore(item, dir < 0 ? null : target.firstElementChild);
            section = next;
        }
        refresh();
        handle.focus();
        flash(item);
        announce(item, section);
    }

    function moveSection(handle, dir) {
        var section = handle.closest('[data-sort-section]');
        var sibling = dir < 0 ? section.previousElementSibling : section.nextElementSibling;
        if (!sibling || !sibling.hasAttribute('data-sort-section')) { return; }
        root.insertBefore(section, dir < 0 ? sibling : sibling.nextElementSibling);
        refresh();
        handle.focus();
        var list = sections();
        say(fmt(root.dataset.msgMoved, [sectionLabel(section, list.indexOf(section)), list.indexOf(section) + 1, list.length]));
    }

    root.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.matches('[data-section-name]')) {
            e.preventDefault();
            return;
        }
        if ((e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || e.altKey || e.ctrlKey || e.metaKey) { return; }
        var dir = e.key === 'ArrowUp' ? -1 : 1;
        if (e.target.matches('[data-sort-handle]')) {
            e.preventDefault();
            moveItem(e.target, dir);
        } else if (e.target.matches('[data-sort-section-handle]')) {
            e.preventDefault();
            moveSection(e.target, dir);
        }
    });

    root.addEventListener('input', function (e) {
        if (e.target.matches('[data-section-name]')) { refresh(); }
    });

    // The one delete dialog learns which row it is for before the admin's own script opens it.
    function aimDelete(opener) {
        var dialog = document.querySelector(opener.getAttribute('data-osc-dialog-open'));
        var item = opener.closest('[data-sort-item]');
        if (!dialog || !item) { return; }
        dialog.querySelector('input[name="lesson"]').value = item.dataset.id;
        dialog.querySelector('.osc-dialog-text').textContent = fmt(dialog.dataset.msg, [titleOf(item)]);
    }

    function confirmed(target) {
        var guarded = target.closest('[data-confirm]');
        return !guarded || typeof window.confirm !== 'function' || window.confirm(guarded.getAttribute('data-confirm'));
    }

    root.addEventListener('click', function (e) {
        var mover = e.target.closest('[data-move]');
        if (mover) {
            e.preventDefault();
            moveItem(mover, mover.getAttribute('data-move') === 'up' ? -1 : 1);
            return;
        }
        var sectionMover = e.target.closest('[data-move-section]');
        if (sectionMover) {
            e.preventDefault();
            moveSection(sectionMover, sectionMover.getAttribute('data-move-section') === 'up' ? -1 : 1);
            return;
        }
        if (!confirmed(e.target)) {
            e.preventDefault();
            return;
        }
        var opener = e.target.closest('[data-entry-delete]');
        if (opener) {
            aimDelete(opener);
            return;
        }
        var button = e.target.closest('[data-section-remove]');
        if (!button || button.disabled) { return; }
        var section = button.closest('[data-sort-section]');
        if (itemsOf(section).length > 0) { return; }
        var next = section.nextElementSibling && section.nextElementSibling.hasAttribute('data-sort-section')
            ? section.nextElementSibling : section.previousElementSibling;
        section.remove();
        refresh();
        var focus = next && next.hasAttribute('data-sort-section') ? next.querySelector('[data-section-name]') : null;
        if (focus) { focus.focus(); }
    });

    // Pointer and touch: the shared admin sortable, one group so rows cross between sections.
    function dragged(evt) {
        var item = evt.item;
        var section = item.closest('[data-sort-section]');
        refresh();
        if (item.hasAttribute('data-sort-item')) { announce(item, section); }
    }

    if (window.osc && typeof window.osc.sortable === 'function') {
        window.osc.sortable(root, { handle: '[data-sort-section-handle]', draggable: '[data-sort-section]', onEnd: dragged });
        all('[data-sort-list]').forEach(function (list) {
            window.osc.sortable(list, { group: 'lms-items', handle: '[data-sort-handle]', draggable: '[data-sort-item]', onEnd: dragged });
        });
    }

    // Enter in the title of a new lesson or quiz adds a lesson, as the first button beside it does.
    if (form) {
        form.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || !e.target.matches('[data-new-title]')) { return; }
            e.preventDefault();
            var add = e.target.closest('[data-sort-section]').querySelector('[data-add-entry]');
            if (add) { add.click(); }
        });
        form.addEventListener('submit', refresh);
    }
})();
