// Runs the Mark done part of assets/lms.js against a small stand-in page. Use: node tests/lms.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/lms.js', import.meta.url), 'utf8');

function el(more = {}) {
  const classes = new Set(more.classes || []);
  return {
    attrs: {}, dataset: {}, style: {}, hidden: false, textContent: '',
    setAttribute(k, v) { this.attrs[k] = String(v); },
    classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)), has: (c) => classes.has(c) },
    ...more,
  };
}

// One lesson page with two Mark done forms, as the title bar and the phone bar print them.
function page(answer) {
  const form = () => {
    const f = el({ action: '/complete', dataset: { done: 'Done', todo: 'Mark done', tickTodo: 'Not done' }, elements: { done: { value: '1' } }, submitted: 0 });
    f.button = el();
    f.label = el({ textContent: 'Mark done' });
    f.querySelector = (s) => ({ '.lms-done-btn': f.button, '.lms-done-label': f.label })[s] ?? null;
    f.addEventListener = (type, fn) => { f.onsubmit = fn; };
    f.submit = () => { f.submitted += 1; };
    return f;
  };
  const p = {
    forms: [form(), form()],
    tick: el({ classes: ['lms-st', 'is-todo'] }),
    counts: [el({ textContent: '0' }), el({ textContent: '0' })],
    bar: el({ firstElementChild: el() }),
    sections: { 1: el({ textContent: '0' }), 2: el({ textContent: '0' }) },
    note: el({ hidden: true }),
    posts: [],
  };
  p.root = {
    querySelector: (s) => (s === '.lms-current .lms-st' ? p.tick : null),
    querySelectorAll: (s) => {
      const m = s.match(/^\[data-lms-section="(\d+)"\] \[data-lms-n\]$/);
      if (m) {
        return p.sections[m[1]] ? [p.sections[m[1]]] : [];
      }
      return { 'form.lms-done-form': p.forms, '[data-lms-count]': p.counts, '[data-lms-bar]': [p.bar], '[data-lms-completed]': [p.note] }[s] ?? [];
    },
  };
  const document = { querySelectorAll: (s) => (s === '[data-lms-learn]' ? [p.root] : []), addEventListener() {} };
  const fetch = (url, opt) => { p.posts.push([url, opt.method, opt.headers.Accept]); return answer(); };
  vm.runInNewContext(code, { document, window: { fetch, FormData: class {} }, fetch, FormData: class {}, URL });
  p.send = async (i = 0) => {
    let stopped = false;
    p.forms[i].onsubmit({ preventDefault() { stopped = true; } });
    await new Promise((r) => setTimeout(r, 5));
    return stopped;
  };
  return p;
}
const ok = (data) => () => Promise.resolve({ ok: true, json: () => Promise.resolve(data) });
const marked = { ok: true, done: true, count: 3, total: 4, percent: 75, completed: false, finished: false, section: { no: 2, count: 1, total: 2 } };

let p = page(ok(marked));
assert.equal(await p.send(), true, 'the script takes the submit over');
assert.deepEqual(p.posts, [['/complete', 'POST', 'application/json']], 'one post that asks for JSON');
for (const f of p.forms) {
  assert.equal(f.elements.done.value, '0', 'the next press un-marks');
  assert.equal(f.button.attrs['aria-pressed'], 'true');
  assert.equal(f.label.textContent, 'Done');
  assert.equal(f.submitted, 0, 'no page load');
}
assert.ok(p.tick.classList.has('is-done') && !p.tick.classList.has('is-todo'), 'the rail tick is done');
assert.equal(p.tick.attrs['aria-label'], 'Done');
assert.deepEqual(p.counts.map((c) => c.textContent), [3, 3], 'every count moves');
assert.equal(p.bar.attrs['aria-valuenow'], '75');
assert.equal(p.bar.firstElementChild.style.width, '75%');
assert.deepEqual([p.sections[1].textContent, p.sections[2].textContent], ['0', 1], 'only the lesson\'s section count moves');
assert.equal(p.note.hidden, true, 'no Completed note while lessons are left');

p = page(ok({ ...marked, done: false, count: 2, percent: 50, section: { no: 2, count: 0, total: 2 } }));
p.tick.classList.toggle('is-done', true);
await p.send(1);
assert.equal(p.forms[0].elements.done.value, '1', 'after an un-mark the next press marks');
assert.equal(p.forms[0].button.attrs['aria-pressed'], 'false');
assert.equal(p.forms[0].label.textContent, 'Mark done');
assert.ok(p.tick.classList.has('is-todo') && !p.tick.classList.has('is-done'));
assert.equal(p.tick.attrs['aria-label'], 'Not done');

p = page(ok({ ...marked, count: 4, percent: 100, completed: true, finished: true }));
await p.send();
assert.equal(p.note.hidden, false, 'the mark that finishes the course shows the note');

p = page(ok({ ...marked, done: false, completed: true, finished: false }));
p.note.hidden = false;
await p.send();
assert.equal(p.note.hidden, true, 'un-marking on a completed course hides it');

for (const [name, answer] of [
  ['a refusal', () => Promise.resolve({ ok: false, json: () => Promise.resolve({}) })],
  ['an answer that is not JSON', () => Promise.resolve({ ok: true, json: () => Promise.reject(new Error('bad')) })],
  ['an answer without ok', ok({ done: true })],
  ['an answer without its section', ok({ ok: true, done: true })],
  ['a network failure', () => Promise.reject(new Error('offline'))],
]) {
  p = page(answer);
  await p.send();
  assert.equal(p.forms[0].submitted, 1, name + ' falls back to a normal submit');
  assert.equal(p.forms[0].elements.done.value, '1', name + ' changes nothing on the page');
}
console.log('PASS  lms.js Mark done');
