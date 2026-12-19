const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/components/moa-duplicate-check.js', 'utf8');

function setup(duplicate = true, confirmed = false) {
    const dialogs = [];
    const requests = [];
    let uploads = 0;
    let listener;
    const submitter = { disabled: false };
    const form = {
        action: '/companyCreate', dataset: { moaDuplicateCheck: '/moa/duplicate-check' },
        elements: { company_name: { value: 'Acme Corporation' } },
        file: { name: 'test.pdf', size: 12000, lastModified: 1 },
        reportValidity: () => true, setAttribute() {}, removeAttribute() {},
        closest: () => form,
        querySelector(selector) { return selector.includes('file') ? { files: [this.file] } : { value: 'csrf' }; },
        requestSubmit(button) {
            assert.equal(button.disabled, false);
            const event = eventFor(form, button);
            listener(event);
            if (!event.defaultPrevented) uploads++;
        },
    };
    const context = {
        WeakSet, WeakMap, AbortController, setTimeout, clearTimeout,
        document: { addEventListener(name, callback) { listener = callback; } },
        window: { Swal: { fire: async options => { dialogs.push(options); return { isConfirmed: confirmed }; } } },
        fetch: async (url, options) => {
            requests.push({ url, options });
            return { ok: true, json: async () => ({ possible_duplicate: duplicate }) };
        },
    };
    vm.runInNewContext(source, context);
    function eventFor(target = form, button = submitter) {
        return { target, submitter: button, defaultPrevented: false,
            preventDefault() { this.defaultPrevented = true; }, stopImmediatePropagation() { this.stopped = true; } };
    }
    return { form, submitter, dialogs, requests, context, eventFor,
        submit: event => listener(event || eventFor()), get uploads() { return uploads; } };
}

test('duplicate warning pauses upload and cancellation preserves the selected file', async () => {
    const page = setup(true, false);
    const file = page.form.file;
    const event = page.eventFor();
    await page.submit(event);
    assert.equal(event.defaultPrevented, true);
    assert.equal(event.stopped, true);
    assert.equal(page.uploads, 0);
    assert.equal(page.form.file, file);
    assert.equal(page.submitter.disabled, false);
    assert.equal(page.dialogs[0].confirmButtonText, 'Upload Anyway');
    assert.match(page.dialogs[0].text, /Different departments/);
});

test('confirmation resumes the normal upload exactly once without uploading the file to preflight', async () => {
    const page = setup(true, true);
    await page.submit();
    assert.equal(page.uploads, 1);
    assert.equal(page.requests.length, 1);
    assert.equal(page.requests[0].options.body, JSON.stringify({ company_name: 'Acme Corporation' }));
    assert.equal(page.requests[0].options.headers['X-CSRF-TOKEN'], 'csrf');
});

test('an unmatched company proceeds without a warning', async () => {
    const page = setup(false);
    await page.submit();
    assert.equal(page.uploads, 1);
    assert.equal(page.dialogs.length, 0);
});

test('a failed preflight remains advisory and can still be explicitly overridden', async () => {
    const page = setup();
    page.context.fetch = async () => { throw new Error('Offline'); };
    page.context.window.Swal.fire = async options => { page.dialogs.push(options); return { isConfirmed: true }; };
    await page.submit();
    assert.match(page.dialogs[0].title, /Could not check/);
    assert.equal(page.uploads, 1);
});

test('changing the company or file during confirmation does not submit stale approval', async () => {
    const page = setup(true, true);
    page.context.window.Swal.fire = async () => {
        page.form.elements.company_name.value = 'A different company';
        return { isConfirmed: true };
    };
    await page.submit();
    assert.equal(page.uploads, 0);
});

test('repeated clicks while checking create only one request and one upload', async () => {
    const page = setup(true, true);
    let finish;
    page.context.fetch = () => new Promise(resolve => { finish = resolve; });
    const first = page.submit();
    await page.submit();
    finish({ ok: true, json: async () => ({ possible_duplicate: true }) });
    await first;
    assert.equal(page.uploads, 1);
    assert.equal(page.dialogs.length, 1);
});
