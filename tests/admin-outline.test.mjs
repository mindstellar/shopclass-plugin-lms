// Runs the row delete of assets/admin-outline.js against a small stand-in builder. Use: node tests/admin-outline.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/admin-outline.js', import.meta.url), 'utf8');

// One row of the outline with its delete button, and the one dialog every row shares.
function builder() {
  const lesson = { value: '' };
  const text = { textContent: '' };
  const dialog = {
    dataset: { msg: '"%s" is deleted for every student.' },
    querySelector: (s) => ({ 'input[name="lesson"]': lesson, '.osc-dialog-text': text })[s] ?? null,
  };
  const item = { dataset: { id: '42' }, querySelector: (s) => (s === '[data-title]' ? { textContent: '  Formulas & sums ' } : null) };
  const opener = {
    getAttribute: (name) => (name === 'data-osc-dialog-open' ? '#lms-delete-entry' : null),
    closest: (s) => (s === '[data-sort-item]' ? item : null),
  };
  const handlers = {};
  const root = {
    dataset: {},
    addEventListener: (type, fn) => { handlers[type] = fn; },
    querySelectorAll: () => [],
  };
  const field = { form: { addEventListener() {} }, value: '', dispatchEvent() {} };
  const document = {
    querySelector: (s) => ({ '[data-sort-root]': root, '[data-outline-field]': field, '#lms-delete-entry': dialog })[s] ?? null,
    querySelectorAll: () => [],
    addEventListener() {},
  };
  vm.runInNewContext(code, { document, window: {}, Event: class {}, setTimeout });
  return { click: (target) => handlers.click({ target }), opener, lesson, text };
}

const b = builder();
b.click({ closest: (s) => (s === '[data-entry-delete]' ? b.opener : null) });
assert.equal(b.lesson.value, '42', 'the dialog posts the id of the row whose button was pressed');
assert.equal(b.text.textContent, '"Formulas & sums" is deleted for every student.', 'and names that row');

const other = builder();
other.click({ closest: () => null });
assert.equal(other.lesson.value, '', 'a click elsewhere leaves the dialog alone');

console.log('PASS  admin-outline.js row delete');
