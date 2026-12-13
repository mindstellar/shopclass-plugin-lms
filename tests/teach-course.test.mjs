// Runs the learn lines and the "You get" line of assets/teach-course.js. Use: node tests/teach-course.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code = readFileSync(new URL('../assets/teach-course.js', import.meta.url), 'utf8');
// No form on the page: the script only offers its helpers.
const window = {};
vm.runInNewContext(code, { window, document: { querySelector: () => null } });
const { learnLines, parsePrice, shareParts } = window.lmsTeachCourse;

const ten = Array.from({ length: 10 }, (_, i) => `Point ${i + 1}`).join('\n');
assert.equal(learnLines(ten, 8).length, 8, 'learn lines stop at 8');
assert.equal(JSON.stringify(learnLines('  one \r\n\n two\n   \n', 8)), '["one","two"]', 'lines are trimmed and empty ones dropped');
assert.equal(learnLines('x'.repeat(200), 8, 140)[0].length, 140, 'a line is cut at the server\'s width');

const withAmount = 'You get %1$s (%2$d %%) of each sale, before tax.';
const without = 'You get %d %% of each sale, before tax.';
const line = (price, share = 70) => shareParts(price, share, 'EUR', 2, withAmount, without).map((p) => p[0]).join('');
assert.equal(line(''), 'You get 70 % of each sale, before tax.', 'no price: no amount');
assert.equal(line('abc'), 'You get 70 % of each sale, before tax.', 'text: no amount');
assert.equal(line('0'), 'You get 70 % of each sale, before tax.', 'free: no amount');
assert.equal(line('35'), 'You get 24.50 EUR (70 %) of each sale, before tax.', 'the amount follows the price');
assert.equal(line('35', 50), 'You get 17.50 EUR (50 %) of each sale, before tax.', 'and the share');
assert.equal(line('100', 70), 'You get 70.00 EUR (70 %) of each sale, before tax.', 'the currency\'s decimals are kept');
assert.equal(line('12,5'), 'You get 8.75 EUR (70 %) of each sale, before tax.', 'a decimal comma is read');
assert.equal(JSON.stringify(shareParts('35', 70, 'EUR', 2, withAmount, without).map((p) => p[1])), '[false,true,false]', 'only the amount is bold');
assert.equal(parsePrice('1,234.50'), 1234.5, 'thousands separators are dropped');

console.log('PASS  teach-course.js learn lines and share line');
