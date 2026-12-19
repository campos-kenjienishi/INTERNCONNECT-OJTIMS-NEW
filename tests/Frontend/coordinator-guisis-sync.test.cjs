const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/coordinator/guisis-sync.js', 'utf8');

function batch(overrides = {}) {
    return {
        success: true, through_id: 4, next_after_id: 2, has_more: false,
        summary: { total_students: 2, processed: 2, profiles_updated: 1, profiles_unchanged: 1, profiles_failed: 0, fields_updated: 2, profiles_with_skipped_fields: 0, details: [] },
        ...overrides,
    };
}

function setup(responses = [batch()]) {
    let ready;
    let click;
    let reloads = 0;
    const dialogs = { confirmations: [], loading: [], results: [], errors: [] };
    const requests = [];
    const button = { innerHTML: 'Sync GuiSIS', disabled: false, textContent: '', addEventListener(name, handler) { click = handler; } };
    const progress = { textContent: '' };
    const originalUnload = () => 'Existing handler';
    const helper = {
        confirm: async options => { dialogs.confirmations.push(options); return { isConfirmed: true }; },
        loading: options => dialogs.loading.push(options),
        success: async options => { dialogs.results.push(options); return { isConfirmed: true }; },
        error: async options => { dialogs.errors.push(options); },
    };
    const context = {
        window: {
            SyncAlert: helper, studentsConfig: { syncUsersGuisisUrl: '/coordinator/sync-users-guisis', csrfToken: 'csrf' },
            onbeforeunload: originalUnload,
            Swal: { getHtmlContainer: () => ({ querySelector: () => progress }) },
        },
        document: {
            addEventListener(name, callback) { ready = callback; }, getElementById: () => button,
            createElement() {
                return { textContent: '', get innerHTML() { return this.textContent.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;'); } };
            },
        },
        location: { reload() { reloads++; } }, AbortController, setTimeout, clearTimeout,
        fetch: async (url, options) => {
            requests.push({ url, options });
            const next = responses.shift();
            if (next instanceof Error) throw next;
            return { ok: true, json: async () => next };
        },
    };
    vm.runInNewContext(source, context);
    ready();
    return { button, progress, helper, context, dialogs, requests, originalUnload, click: () => click(), get reloads() { return reloads; } };
}

test('batches show progress and one accurate final summary, then refresh on confirmation', async () => {
    const page = setup([
        batch({ has_more: true }),
        batch({ next_after_id: 4, summary: { total_students: 3, processed: 1, profiles_updated: 0, profiles_unchanged: 0, profiles_failed: 1, fields_updated: 0, profiles_with_skipped_fields: 0, details: [] } }),
    ]);
    await page.click();
    assert.equal(page.requests.length, 2);
    assert.deepEqual(JSON.parse(page.requests[0].options.body), { after_id: 0, through_id: null });
    assert.deepEqual(JSON.parse(page.requests[1].options.body), { after_id: 2, through_id: 4 });
    assert.equal(page.requests[0].options.headers['X-CSRF-TOKEN'], 'csrf');
    assert.equal(page.dialogs.loading.length, 1);
    assert.equal(page.dialogs.results.length, 1);
    assert.match(page.dialogs.results[0].subtitle, /3 profiles checked: 1 updated, 1 unchanged, and 1 could not be synced/);
    assert.match(page.dialogs.results[0].title, /Review Needed/);
    assert.equal(page.reloads, 1);
    assert.equal(page.button.disabled, false);
    assert.equal(page.context.window.onbeforeunload, page.originalUnload);
});

test('canceling confirmation performs no requests', async () => {
    const page = setup();
    page.helper.confirm = async () => ({ isConfirmed: false });
    await page.click();
    assert.equal(page.requests.length, 0);
    assert.equal(page.dialogs.loading.length, 0);
    assert.equal(page.reloads, 0);
});

test('interrupted batches report partial progress without retrying or refreshing', async () => {
    const page = setup([batch({ has_more: true }), new Error('Network error')]);
    await page.click();
    assert.equal(page.requests.length, 2);
    assert.equal(page.dialogs.results.length, 0);
    assert.match(page.dialogs.errors[0].message, /2 profiles were checked/);
    assert.match(page.dialogs.errors[0].message, /Completed changes remain saved/);
    assert.equal(page.reloads, 0);
    assert.equal(page.button.disabled, false);
    assert.equal(page.context.window.onbeforeunload, page.originalUnload);
});

test('result notes are escaped and dismissal does not trigger refresh', async () => {
    const page = setup([batch({ summary: { total_students: 1, processed: 1, profiles_updated: 0, profiles_unchanged: 1, profiles_failed: 0, fields_updated: 0, profiles_with_skipped_fields: 1, details: [{ label: '<b>Student</b>', value: '<script>bad</script>' }] } })]);
    page.helper.success = async options => { page.dialogs.results.push(options); return { isConfirmed: false }; };
    await page.click();
    assert.equal(page.dialogs.results[0].syncedDetails[0].label, '&lt;b&gt;Student&lt;/b&gt;');
    assert.equal(page.dialogs.results[0].syncedDetails[0].value, '&lt;script&gt;bad&lt;/script&gt;');
    assert.equal(page.reloads, 0);
});

test('repeat clicks do not start concurrent sync runs', async () => {
    const page = setup();
    let finishConfirmation;
    page.helper.confirm = () => new Promise(resolve => { finishConfirmation = resolve; });
    const first = page.click();
    await page.click();
    finishConfirmation({ isConfirmed: true });
    await first;
    assert.equal(page.requests.length, 1);
    assert.equal(page.dialogs.results.length, 1);
});

test('a non-advancing cursor stops instead of repeating a batch forever', async () => {
    const page = setup([batch({ has_more: true, next_after_id: 0 })]);
    await page.click();
    assert.equal(page.requests.length, 1);
    assert.equal(page.dialogs.results.length, 0);
    assert.equal(page.dialogs.errors.length, 1);
});
