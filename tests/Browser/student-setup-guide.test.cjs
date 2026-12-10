const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const context = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/student/setup-tour.js'), 'utf8'), context);
const guide = context.module.exports;

test('six workflow pages lead to the dashboard without external destinations', () => {
    assert.equal(guide.steps.length, 7);
    assert.equal(guide.steps[0].path, '/student/ojtinfo');
    assert.equal(guide.steps[6].path, '/student/home');
    assert.ok(guide.steps.every(step => step.path.startsWith('/student/')));
});

test('invalid, stale, missing and corrupt progress resets safely', () => {
    for (const value of [null, {}, { version: 2 }, { version: 1, status: 'active', step: -1, moaDeferred: false }, { version: 1, status: 'completed', step: 0, moaDeferred: false }]) {
        assert.equal(guide.normalizeProgress(value).status, 'new');
    }
    assert.equal(guide.readProgress({ getItem: () => '{broken' }, 'test').step, 0);
    assert.equal(guide.readProgress({ getItem: () => { throw Error('blocked'); } }, 'test').status, 'new');
});

test('only tutorial metadata is retained, never student form values', () => {
    const progress = guide.normalizeProgress({ version: 1, status: 'active', step: 2, moaDeferred: true, companyName: 'Private company', email: 'private@example.test' });
    assert.equal(Object.keys(progress).sort().join(','), 'moaDeferred,status,step,version');
    assert.equal(progress.moaDeferred, true);
});

test('different students cannot inherit one another’s browser progress', () => {
    assert.notEqual(guide.progressKey(42), guide.progressKey(43));
    assert.equal(guide.progressKey('invalid'), null);
});

test('OJT progression requires saved server data, review, and no unsaved edits', () => {
    assert.equal(guide.canContinue(0, { saved: false, dirty: false }, true), false);
    assert.equal(guide.canContinue(0, { saved: true, dirty: true }, true), false);
    assert.equal(guide.canContinue(0, { saved: true, dirty: false }, false), false);
    assert.equal(guide.canContinue(0, { saved: true, dirty: false }, true), true);
});

test('class confirmation requires a joined class and explicit acknowledgement', () => {
    assert.equal(guide.canContinue(1, { joined: false }, true), false);
    assert.equal(guide.canContinue(1, { joined: true }, false), false);
    assert.equal(guide.canContinue(1, { joined: true }, true), true);
});

test('MOA needs a saved record for normal continuation; later steps explain only', () => {
    assert.equal(guide.canContinue(2, { moa: false }, true), false);
    assert.equal(guide.canContinue(2, { moa: true }, false), true);
    for (const step of [3, 4, 5, 6]) assert.equal(guide.canContinue(step, {}, false), true);
    assert.ok(guide.steps.slice(3, 6).every(step => !step.interactive));
});
