const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const vm = require('node:vm');

const context = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync('public/js/professor/setup-tour.js', 'utf8'), context);
const guide = context.module.exports;

test('professor setup comes first and later steps explain student supervision without mutations', () => {
    assert.deepEqual(Array.from(guide.steps.slice(0, 3), step => step.target), ['class', 'categories', 'template']);
    assert.ok(guide.steps.slice(0, 3).every(step => step.setup));
    assert.ok(guide.steps.slice(3).every(step => !step.setup));
    assert.ok(guide.steps.every(step => step.path.startsWith('/professor/')));
    assert.equal(guide.steps.at(-1).path, '/professor/home');
    assert.ok(guide.steps.find(step => step.target === 'evaluations').text.includes('releasing'));
    assert.ok(guide.steps.find(step => step.target === 'certificates').text.includes('final OJT coordinator validation'));
});

test('setup continuation needs actual saved state and review while explanation steps do not', () => {
    for (const index of [0, 1, 2]) {
        assert.equal(guide.canContinue(index, false, false, true), false);
        assert.equal(guide.canContinue(index, true, true, true), false);
        assert.equal(guide.canContinue(index, true, false, false), false);
        assert.equal(guide.canContinue(index, true, false, true), true);
    }
    assert.equal(guide.canContinue(4, false, true, false), true);
});

test('skipping records reminders, revisiting clears the relevant reminder, and progress is metadata only', () => {
    let progress = guide.advance(guide.freshProgress(), true);
    assert.deepEqual(Array.from(progress.deferred), [0]);
    progress = guide.advance(progress, true);
    assert.deepEqual(Array.from(progress.deferred), [0, 1]);
    progress = guide.advance({ ...progress, step: 0 });
    assert.deepEqual(Array.from(progress.deferred), [1]);
    assert.deepEqual(Object.keys(progress), ['version', 'status', 'step', 'deferred']);
    assert.notEqual(guide.progressKey(42), guide.progressKey(43));
    assert.equal(guide.progressKey('bad'), null);
    for (const value of [null, {}, { version: 1, status: 'active', step: 99, deferred: [] }, { version: 1, status: 'completed', step: 0, deferred: [] }, { version: 1, status: 'active', step: 1, deferred: [6] }]) {
        assert.equal(guide.normalizeProgress(value).status, 'new');
    }
});
