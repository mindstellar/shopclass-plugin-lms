// Runs the quiz stepper of assets/lms.js against a small stand-in page. Use: node tests/lms-quiz.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/lms.js', import.meta.url), 'utf8');

function node(tagName, more = {}) {
  const handlers = {};
  return {
    tagName, attrs: {}, dataset: {}, hidden: false, disabled: false, className: '', textContent: '', children: [], focused: 0,
    setAttribute(k, v) { this.attrs[k] = String(v); },
    addEventListener(type, fn) { (handlers[type] ??= []).push(fn); },
    fire(type, e = {}) { (handlers[type] || []).forEach((fn) => fn(e)); },
    appendChild(child) { this.children.push(child); return child; },
    focus() { this.focused += 1; },
    ...more,
  };
}

// A quiz form as views/quiz.php prints it: each entry of `types` is one question with `options` choices.
function page(types, options = 3) {
  const p = { keys: [], pageKeys: 0, fetched: 0 };
  p.form = node('FORM', { dataset: { left: '%d still to answer', all: 'All answered' } });
  p.steps = node('DIV', { hidden: true });
  p.back = node('BUTTON', { hidden: true });
  p.next = node('BUTTON', { hidden: true });
  p.submit = node('BUTTON');
  p.left = node('SPAN');
  p.questions = types.map((type) => {
    const q = node('FIELDSET', { legend: node('LEGEND') });
    q.inputs = Array.from({ length: options }, () => {
      const input = node('INPUT', { type: type === 'multi' ? 'checkbox' : 'radio', checked: false });
      // A click ticks as a browser does: a radio clears its group, a checkbox flips, then the form hears a change.
      input.click = () => {
        if (input.type === 'radio') {
          q.inputs.forEach((other) => { other.checked = other === input; });
        } else {
          input.checked = !input.checked;
        }
        p.form.fire('change');
      };
      return input;
    });
    q.querySelectorAll = (s) => (s === 'input' ? q.inputs : []);
    q.querySelector = (s) => (s === 'legend' ? q.legend : null);
    return q;
  });
  p.form.querySelectorAll = (s) => (s === '.lms-question' ? p.questions : []);
  p.form.querySelector = (s) => ({ '.lms-qsteps': p.steps, '[data-lms-q-back]': p.back, '[data-lms-q-next]': p.next, '.lms-quiz-submit': p.submit, '.lms-quiz-left': p.left })[s] ?? null;
  p.quiz = {
    querySelector: (s) => (s === 'form.lms-quiz-form' ? p.form : null),
    addEventListener: (type, fn) => { if (type === 'keydown') { p.keys.push(fn); } },
  };
  const document = {
    querySelectorAll: (s) => (s === '[data-lms-quiz]' && types.length ? [p.quiz] : []),
    createElement: (tag) => node(tag.toUpperCase()),
    addEventListener: (type) => { if (type === 'keydown') { p.pageKeys += 1; } },
  };
  const fetch = () => { p.fetched += 1; return Promise.reject(new Error('no network')); };
  vm.runInNewContext(code, { document, window: { fetch }, fetch, URL });
  p.shown = () => p.questions.map((q, i) => (q.hidden ? null : i)).filter((i) => i !== null);
  p.marks = () => p.steps.children.map((m) => m.className);
  p.key = (key, more = {}) => {
    const e = { key, target: { tagName: 'LABEL' }, stopped: false, preventDefault() { this.stopped = true; }, ...more };
    p.keys.forEach((fn) => fn(e));
    return e.stopped;
  };
  p.send = () => {
    let stopped = false;
    p.form.fire('submit', { preventDefault() { stopped = true; } });
    return stopped;
  };
  return p;
}

let p = page(['single', 'multi', 'bool']);
const [q1, q2, q3] = p.questions;
assert.deepEqual(p.shown(), [0], 'only the first question shows at start');
assert.equal(p.steps.hidden, false, 'the step marks show');
assert.deepEqual(p.marks(), ['is-now', '', ''], 'one mark per question, the first is now');
assert.deepEqual([p.back.hidden, p.back.disabled], [false, true], 'Back shows and is off on the first question');
assert.deepEqual([p.next.hidden, p.next.disabled], [false, true], 'Next shows and is off until an option is ticked');
assert.deepEqual([p.submit.hidden, p.submit.disabled], [true, true], 'Submit waits for the last step');
assert.equal(p.left.textContent, '3 still to answer');
assert.equal(q1.legend.focused, 0, 'focus is not moved on load');

p.next.fire('click');
assert.deepEqual(p.shown(), [0], 'Next does nothing without an answer');

q1.inputs[2].click();
assert.equal(p.next.disabled, false, 'a tick turns Next on');
assert.equal(p.left.textContent, '2 still to answer');

p.next.fire('click');
assert.deepEqual(p.shown(), [1], 'Next shows the second question alone');
assert.deepEqual(p.marks(), ['is-done', 'is-now', ''], 'step marks follow');
assert.equal(p.back.disabled, false);
assert.equal(p.next.disabled, true, 'Next is off again on an open question');
assert.equal(q2.legend.focused, 1, 'focus moves to the shown legend');
assert.equal(q2.legend.attrs.tabindex, '-1');

p.back.fire('click');
assert.deepEqual(p.shown(), [0], 'Back returns');
assert.deepEqual(q1.inputs.map((i) => i.checked), [false, false, true], 'with the tick kept');
assert.deepEqual(p.marks(), ['is-now', '', ''], 'the open second question is not marked done');
assert.equal(q1.legend.focused, 1);
assert.equal(p.next.disabled, false);
p.back.fire('click');
assert.deepEqual(p.shown(), [0], 'Back stops at the first question');

p.next.fire('click');
assert.equal(p.key('b'), true, 'a letter key is taken');
assert.deepEqual(q2.inputs.map((i) => i.checked), [false, true, false], 'key B ticks the second option');
assert.equal(p.next.disabled, false);
p.key('C');
assert.deepEqual(q2.inputs.map((i) => i.checked), [false, true, true], 'a capital letter works and a multiple question keeps both');
p.key('b');
assert.deepEqual(q2.inputs.map((i) => i.checked), [false, false, true], 'the same key un-ticks a checkbox');
assert.equal(p.key('d'), false, 'a letter past the last option does nothing');
assert.equal(p.key('a', { ctrlKey: true }), false, 'a held modifier is left alone');
assert.equal(p.key('a', { metaKey: true }), false);
assert.equal(p.key('a', { altKey: true }), false);
assert.equal(p.key('a', { target: { tagName: 'INPUT', type: 'text' } }), false, 'typing in a text field is left alone');
assert.equal(p.key('a', { target: { tagName: 'TEXTAREA' } }), false);
assert.equal(p.key('a', { target: { tagName: 'SELECT' } }), false);
assert.equal(p.key('a', { target: { isContentEditable: true } }), false);
q2.inputs[0].disabled = true;
assert.equal(p.key('a'), false, 'a key does not tick a disabled option');
q2.inputs[0].disabled = false;
assert.equal(p.key('Enter'), false, 'other keys are left alone');
assert.deepEqual(q2.inputs.map((i) => i.checked), [false, false, true]);
assert.deepEqual(q1.inputs.map((i) => i.checked), [false, false, true], 'keys only reach the shown question');

p.next.fire('click');
assert.deepEqual(p.shown(), [2]);
assert.deepEqual(p.marks(), ['is-done', 'is-done', 'is-now']);
assert.deepEqual([p.next.hidden, p.submit.hidden], [true, false], 'the last step hides Next and shows Submit');
assert.equal(p.submit.disabled, true, 'Submit is off while a question is open');
assert.equal(p.left.textContent, '1 still to answer');
assert.equal(p.send(), true, 'a submit with an open question is held back');

p.key('a');
assert.deepEqual(q3.inputs.map((i) => i.checked), [true, false, false]);
p.key('b');
assert.deepEqual(q3.inputs.map((i) => i.checked), [false, true, false], 'a radio keeps one tick');
assert.equal(p.left.textContent, 'All answered');
assert.equal(p.submit.disabled, false);
assert.equal(p.send(), false, 'with every question answered the form posts as it is');

p.back.fire('click');
assert.deepEqual([p.next.hidden, p.submit.hidden], [false, true], 'Back from the last step brings Next back');
q2.inputs[2].click();
assert.equal(p.next.disabled, true, 'un-ticking the only answer turns Next off');
assert.equal(p.left.textContent, '1 still to answer');
assert.equal(p.send(), true, 'Enter on an earlier step does not post an open quiz');
assert.deepEqual(p.shown(), [1], 'and shows the first open question');
assert.equal(p.fetched, 0, 'the stepper never fetches');
assert.equal(p.pageKeys, 0, 'letter keys are heard inside the quiz only, not page-wide');

p = page(['single']);
assert.deepEqual([p.next.hidden, p.submit.hidden, p.back.disabled], [true, false, true], 'a one-question quiz starts on Submit');

p = page(['single']);
p.questions[0].inputs[0].click();
assert.equal(p.send(), false, 'the first submit posts');
assert.equal(p.submit.disabled, true, 'and turns Submit off, so a second click sends nothing');
p.questions[0].inputs[1].click();
assert.equal(p.submit.disabled, true, 'a change after it does not turn Submit back on');
assert.equal(p.send(), true, 'a second submit is held back');

p = page([]);
assert.deepEqual(p.keys.length, 0, 'with no quiz on the page the script does nothing');

console.log('PASS  lms.js quiz stepper');
