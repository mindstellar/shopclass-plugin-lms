// Runs assets/outline.js against a small stand-in page: up/down buttons and keyboard moves write the outline field the server reads. Use: node tests/outline.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/outline.js', import.meta.url), 'utf8');

const camel = (name) => name.slice(5).replace(/-([a-z])/g, (m, c) => c.toUpperCase());

class El {
  constructor(attrs = {}, children = []) {
    this.attrs = { ...attrs };
    this.parent = null;
    this.children = [];
    this.handlers = {};
    this.value = attrs.value ?? '';
    this.textContent = attrs.text ?? '';
    this.disabled = 'disabled' in attrs;
    this.focused = 0;
    this.dataset = {};
    for (const [k, v] of Object.entries(attrs)) { if (k.startsWith('data-')) { this.dataset[camel(k)] = String(v); } }
    this.classList = { add() {}, remove() {} };
    children.forEach((c) => this.append(c));
  }
  append(c) { c.parent = this; this.children.push(c); }
  get form() { return this.formEl; }
  hasAttribute(n) { return n in this.attrs; }
  getAttribute(n) { return n in this.attrs ? String(this.attrs[n]) : null; }
  matches(sel) { const m = /^\[([a-z-]+)\]$/.exec(sel); return !!m && m[1] in this.attrs; }
  closest(sel) { for (let e = this; e; e = e.parent) { if (e.matches(sel)) { return e; } } return null; }
  all() { return this.children.flatMap((c) => [c, ...c.all()]); }
  querySelectorAll(sel) { return this.all().filter((e) => e.matches(sel)); }
  querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
  get firstElementChild() { return this.children[0] ?? null; }
  sibling(n) { const i = this.parent.children.indexOf(this) + n; return this.parent.children[i] ?? null; }
  get previousElementSibling() { return this.sibling(-1); }
  get nextElementSibling() { return this.sibling(1); }
  remove() { this.parent.children.splice(this.parent.children.indexOf(this), 1); this.parent = null; }
  insertBefore(node, ref) {
    if (node.parent) { node.parent.children.splice(node.parent.children.indexOf(node), 1); }
    node.parent = this;
    const i = ref ? this.children.indexOf(ref) : this.children.length;
    this.children.splice(i, 0, node);
  }
  addEventListener(type, fn) { (this.handlers[type] ||= []).push(fn); }
  dispatchEvent() {}
  focus() { this.focused++; }
  click() { fire(this, 'click'); }
}

function fire(target, type, props = {}) {
  const event = { type, target, prevented: false, preventDefault() { this.prevented = true; }, ...props };
  for (let e = target; e; e = e.parent) { (e.handlers[type] || []).forEach((fn) => fn(event)); }
  return event;
}

// Two sections: lessons 1 and 2, then the quiz 3. Each row has its move buttons, as views/teach/outline.php draws them.
function page(window = {}) {
  const row = (id, title, quiz = false) => {
    const up = new El({ 'data-move': 'up' });
    const down = new El({ 'data-move': 'down' });
    const del = new El({ 'data-confirm': 'Remove "' + title + '"?' });
    const grip = new El({ 'data-sort-handle': '' });
    const li = new El({ 'data-sort-item': '', 'data-id': id, ...(quiz ? { 'data-quiz': '1' } : {}) }, [grip, new El({ 'data-title': '', text: title }), up, down, del]);
    return { li, up, down, del, grip };
  };
  const section = (id, name, rows) => {
    const up = new El({ 'data-move-section': 'up' });
    const down = new El({ 'data-move-section': 'down' });
    const remove = new El({ 'data-section-remove': '' });
    const el = new El({ 'data-sort-section': '', 'data-section': id }, [
      new El({ 'data-section-name': '', value: name }), new El({ 'data-section-count': '' }), up, down, remove,
      new El({ 'data-sort-list': '' }, rows.map((r) => r.li)),
    ]);
    return { el, up, down, remove };
  };
  const r1 = row(1, 'One'); const r2 = row(2, 'Two'); const r3 = row(3, 'Quiz', true);
  const s1 = section(10, 'First', [r1, r2]); const s2 = section(20, 'Second', [r3]);
  const root = new El({ 'data-sort-root': '', 'data-msg-counts': JSON.stringify({ lesson: ['0 lessons', '1 lesson', '2 lessons', '3 lessons'], quiz: ['0 quizzes', '1 quiz', '2 quizzes'] }), 'data-msg-section': '%1$s moved to %2$s, position %3$d of %4$d.', 'data-msg-moved': '%1$s moved to position %2$d of %3$d.' }, [s1.el, s2.el]);
  const field = new El({ 'data-outline-field': '' });
  const status = new El({ 'data-sort-status': '' });
  const form = new El({}, [field, root, status]);
  field.formEl = form;
  const document = { querySelector: (sel) => form.querySelector(sel) };
  const run = { prompts: [], answer: true };
  vm.runInNewContext(code, {
    document,
    window: { confirm: (m) => { run.prompts.push(m); return run.answer; }, ...window },
    Event: class {},
    setTimeout: () => 0,
  });
  const outline = () => JSON.parse(field.value);

  return { r1, r2, r3, s1, s2, root, form, field, status, outline, run };
}

let p = page();
p.r2.down.click();
assert.deepEqual(p.outline().map((s) => s.items), [[1], [2, 3]], 'a row moved down past the end of its section lands first in the next one');
assert.equal(p.status.textContent, 'Two moved to Second, position 1 of 2.', 'and the change is said');

p = page();
p.r2.up.click();
assert.deepEqual(p.outline().map((s) => s.items), [[2, 1], [3]], 'the up button moves a row up');
p.r2.up.click();
assert.deepEqual(p.outline().map((s) => s.items), [[2, 1], [3]], 'the first row of the first section stays');

p = page();
p.s2.up.click();
assert.deepEqual(p.outline().map((s) => s.id), [20, 10], 'the section up button moves the section');
p.s2.down.click();
assert.deepEqual(p.outline().map((s) => s.id), [10, 20], 'and the down button moves it back');

p = page();
const key = fire(p.r1.grip, 'keydown', { key: 'ArrowDown' });
assert.deepEqual(p.outline().map((s) => s.items), [[2, 1], [3]], 'the arrow keys on a row\'s handle move it');
assert.equal(key.prevented, true, 'and keep the page from scrolling');

p = page();
p.s1.el.querySelector('[data-section-name]').value = 'Renamed';
fire(p.s1.el.querySelector('[data-section-name]'), 'input');
assert.equal(p.outline()[0].title, 'Renamed', 'a renamed section is in the field');
assert.equal(p.s1.el.querySelector('[data-section-count]').textContent, '2 lessons', 'the count line follows');
assert.equal(p.s2.el.querySelector('[data-section-count]').textContent, '0 lessons · 1 quiz', 'with quizzes counted apart');
assert.equal(p.s2.remove.disabled, true, 'a section with rows cannot be removed');

p = page();
p.form.handlers.submit?.forEach((fn) => fn({}));
assert.deepEqual(p.outline(), [{ id: 10, title: 'First', items: [1, 2] }, { id: 20, title: 'Second', items: [3] }], 'a submit writes the order the server reads');

p = page();
p.run.answer = false;
let click = fire(p.r1.del, 'click');
assert.equal(click.prevented, true, 'a refused confirm stops the remove');
assert.deepEqual(p.run.prompts, ['Remove "One"?'], 'the question is the button\'s own');
p.run.answer = true;
click = fire(p.r1.del, 'click');
assert.equal(click.prevented, false, 'an accepted confirm lets the post go');

p = page();
fire(p.r2.grip ?? p.r1.grip, 'keydown', { key: 'ArrowDown', altKey: true });
assert.equal(p.field.value, '', 'with no osc.sortable nothing throws, and a key with a modifier is left alone');

const calls = [];
p = page({ osc: { sortable: (el, opts) => calls.push(opts.draggable) } });
assert.deepEqual(calls, ['[data-sort-section]', '[data-sort-item]', '[data-sort-item]'], 'with osc.sortable the root and each list are made sortable');

console.log('PASS  outline.js up/down buttons, keyboard moves and confirm');
