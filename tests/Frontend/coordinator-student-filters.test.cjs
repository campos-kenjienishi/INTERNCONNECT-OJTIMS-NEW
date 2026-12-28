const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('student filters auto-apply and badge follows filtered totals rather than page size', () => {
    const handlers = new Map();
    const searches = new Map();
    let filteredCount = 81;
    let badge = '';
    let draws = 0;
    let submissions = 0;
    const table = {
        on(event, callback) { handlers.set(`table:${event}`, callback); },
        rows(options) {
            assert.equal(options.search, 'applied');
            return { count: () => filteredCount };
        },
        column(index) {
            return { search(value) {
                searches.set(index, value);
                return { draw() { draws++; handlers.get('table:draw')(); } };
            } };
        }
    };
    const document = { getElementById() { return null; } };
    function jquery(target) {
        return {
            ready(callback) { callback(); },
            DataTable() { return table; },
            on(event, selector, callback) { handlers.set(`${target}:${event}`, callback || selector); },
            val() { return target.value; },
            text(value) { if (target === '#filtered-student-count') badge = value; }
        };
    }
    vm.runInNewContext(fs.readFileSync('public/js/coordinator/students.js', 'utf8'), { document, $: jquery });
    assert.equal(badge, '81 students');
    handlers.get('#ojt-status-filter:change').call({ form: { requestSubmit() { submissions++; } } });
    assert.equal(submissions, 1);
    filteredCount = 12;
    handlers.get('#courseFilter:change').call({ value: 'BSIT' });
    assert.equal(searches.get(1), 'BSIT');
    assert.equal(badge, '12 students');
    filteredCount = 1;
    handlers.get('#schoolYearFilter:change').call({ value: '2026-2027' });
    assert.equal(searches.get(7), '2026-2027');
    assert.equal(badge, '1 student');
    filteredCount = 0;
    handlers.get('table:draw')();
    assert.equal(badge, '0 students');
    assert.equal(draws, 2);
});
