// Runs the certificate buttons of assets/lms.js against a small stand-in page. Use: node tests/lms-cert.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/lms.js', import.meta.url), 'utf8');

function button(more = {}) {
  const handlers = [];
  return {
    hidden: true, textContent: '', dataset: {},
    addEventListener(type, fn) { if (type === 'click') { handlers.push(fn); } },
    click() { handlers.forEach((fn) => fn({})); },
    ...more,
  };
}

// The toolbar as views/certificate.php prints it. `clipboard` is what the browser offers, or nothing.
function page({ clipboard, copy = true } = {}) {
  const p = { prints: 0, timers: [], network: 0, stored: 0 };
  p.print = button({ textContent: 'Print or save as PDF' });
  p.copy = copy ? button({ textContent: 'Copy check link', dataset: { lmsCopy: 'https://example.test/learn/certificate/7f3a9c21e4b0d856', copied: 'Link copied' } }) : null;
  const document = {
    querySelectorAll: (s) => ({ '[data-lms-print]': [p.print], '[data-lms-copy]': p.copy ? [p.copy] : [] })[s] ?? [],
    addEventListener() {},
  };
  const window = {
    print() { p.prints += 1; },
    navigator: clipboard ? { clipboard } : {},
    fetch() { p.network += 1; },
  };
  const storage = new Proxy({}, { get() { p.stored += 1; return () => null; } });
  vm.runInNewContext(code, {
    document, window, URL,
    setTimeout: (fn, ms) => { p.timers.push({ fn, ms }); return p.timers.length; },
    clearTimeout: (id) => { if (p.timers[id - 1]) { p.timers[id - 1].fn = null; } },
    localStorage: storage, sessionStorage: storage,
  });
  return p;
}
const tick = () => new Promise((r) => setImmediate(r));

const written = [];
let p = page({ clipboard: { writeText: (text) => { written.push(text); return Promise.resolve(); } } });
assert.equal(p.print.hidden, false, 'the print button shows once the script runs');
assert.equal(p.copy.hidden, false, 'the copy button shows when the browser has a clipboard');

p.print.click();
assert.equal(p.prints, 1, 'one press opens the print window once');

p.copy.click();
await tick();
assert.deepEqual(written, ['https://example.test/learn/certificate/7f3a9c21e4b0d856'], 'the check address goes to the clipboard');
assert.equal(p.copy.textContent, 'Link copied', 'the label says so');
assert.equal(p.timers.length, 1);
assert.equal(p.timers[0].ms, 2000, 'for two seconds');
p.timers[0].fn();
assert.equal(p.copy.textContent, 'Copy check link', 'then the label is back');

p.copy.click();
await tick();
p.copy.click();
await tick();
const live = p.timers.filter((t) => t.fn);
assert.equal(live.length, 1, 'a second press leaves one timer running');
live[0].fn();
assert.equal(p.copy.textContent, 'Copy check link', 'and it puts the first label back, not "Link copied"');
assert.equal(p.prints, 1, 'copying never prints');
assert.deepEqual([p.network, p.stored], [0, 0], 'no request and nothing stored');

p = page({ clipboard: { writeText: () => Promise.reject(new Error('denied')) } });
p.copy.click();
await tick();
assert.equal(p.copy.textContent, 'Copy check link', 'a refused copy changes nothing');
assert.equal(p.timers.length, 0);

for (const [name, clipboard] of [['no clipboard', undefined], ['a clipboard that cannot write', {}]]) {
  p = page({ clipboard });
  assert.equal(p.copy.hidden, true, name + ': the copy button stays hidden');
  assert.equal(p.print.hidden, false, name + ': the print button still shows');
  p.copy.click();
  await tick();
  assert.equal(p.copy.textContent, 'Copy check link', name + ': a press does nothing');
}

p = page({ copy: false });
assert.equal(p.print.hidden, false, 'a sample has only the print button, and it works');
p.print.click();
assert.equal(p.prints, 1);
console.log('PASS  lms.js certificate buttons');
