const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const context = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/student/setup-tour.js'), 'utf8'), context);
const guide = context.module.exports;

test('MOA guide explains browsing, company contacts, selection lock and deferral', () => {
    const step = guide.steps.find(step => step.target === 'moa');
    for (const phrase of ['Add/Browse MOA', 'View MOA', 'workplace address', 'contact person', 'Use This MOA', 'locks it to your account', 'Skip this step for now']) {
        assert.ok(step.text.includes(phrase));
    }
    const page = fs.readFileSync(path.join(__dirname, '../../resources/views/students/companiesup.blade.php'), 'utf8');
    assert.ok(page.includes('Add/Browse MOA'));
    assert.ok(!page.includes('Add Notarized MOA'));
});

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
    assert.equal(Object.keys(progress).sort().join(','), 'classDeferred,moaDeferred,ojtDeferred,status,step,version');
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

test('existing saved progress is retained when the new class-deferral flag is absent', () => {
    const progress = guide.normalizeProgress({ version: 1, status: 'paused', step: 4, moaDeferred: true });
    assert.equal(progress.status, 'paused');
    assert.equal(progress.step, 4);
    assert.equal(progress.moaDeferred, true);
    assert.equal(progress.classDeferred, false);
});

test('class setup can be deferred without claiming a joined or confirmed class', () => {
    const original = { ...guide.freshProgress(), status: 'active', step: 1 };
    const deferred = guide.deferStep(original);
    assert.equal(deferred.step, 2);
    assert.equal(deferred.classDeferred, true);
    assert.equal(original.step, 1);
    assert.equal(guide.canContinue(1, { joined: false }, false), false);
    assert.ok(guide.steps[1].text.includes('Skip for now'));
    assert.ok(guide.steps[1].text.includes('must return'));
});

test('class and MOA deferrals survive saving and both appear in final reminders', () => {
    const deferred = guide.deferStep(guide.deferStep({ ...guide.freshProgress(), status: 'active', step: 1 }));
    const restored = guide.readProgress({ getItem: () => JSON.stringify(deferred) }, 'test');
    assert.equal(restored.step, 3);
    assert.equal(restored.classDeferred, true);
    assert.equal(restored.moaDeferred, true);
    const reminders = guide.completionReminders(restored);
    assert.ok(reminders.includes('Return to the Class page'));
    assert.ok(reminders.includes('once assignments are announced'));
    assert.ok(reminders.includes('skipped MOA'));
});

test('reviewing the class later clears only the class reminder', () => {
    const reviewed = guide.advanceStep({ ...guide.freshProgress(), status: 'active', step: 1, classDeferred: true, moaDeferred: true });
    assert.equal(reviewed.classDeferred, false);
    assert.equal(reviewed.moaDeferred, true);
    assert.ok(!guide.completionReminders(reviewed).includes('Class page'));
    assert.ok(guide.completionReminders(reviewed).includes('skipped MOA'));
    const moaReviewed = guide.advanceStep(reviewed);
    assert.equal(moaReviewed.moaDeferred, false);
    assert.equal(guide.completionReminders(moaReviewed), '');
});

test('OJT information can be deferred for browsing without saving placeholder information', () => {
    const progress = { ...guide.freshProgress(), status: 'active' };
    const deferred = guide.deferStep(progress);
    assert.equal(deferred.step, 1);
    assert.equal(deferred.ojtDeferred, true);
    assert.equal(progress.step, 0);
    assert.ok(guide.steps[0].text.includes('Skip for now'));
    assert.ok(guide.steps[0].text.includes('Before you start your OJT'));
    assert.ok(guide.completionReminders(deferred).includes('before you start OJT'));
    assert.equal(guide.canContinue(0, { saved: false, dirty: false }, false), false);
});

test('all three early setup steps can be deferred and remembered without losing older progress', () => {
    const older = guide.normalizeProgress({ version: 1, status: 'paused', step: 4, moaDeferred: true });
    assert.equal(older.step, 4);
    assert.equal(older.ojtDeferred, false);
    const skipped = guide.deferStep(guide.deferStep(guide.deferStep({ ...guide.freshProgress(), status: 'active' })));
    const restored = guide.readProgress({ getItem: () => JSON.stringify(skipped) }, 'test');
    assert.equal(restored.step, 3);
    assert.equal(restored.ojtDeferred, true);
    assert.equal(restored.classDeferred, true);
    assert.equal(restored.moaDeferred, true);
    const reminders = guide.completionReminders(restored);
    assert.ok(reminders.includes('OJT Information'));
    assert.ok(reminders.includes('Class page'));
    assert.ok(reminders.includes('skipped MOA'));
    const reviewed = guide.advanceStep({ ...restored, step: 0 });
    assert.equal(reviewed.ojtDeferred, false);
    assert.equal(reviewed.classDeferred, true);
    assert.equal(reviewed.moaDeferred, true);
});
