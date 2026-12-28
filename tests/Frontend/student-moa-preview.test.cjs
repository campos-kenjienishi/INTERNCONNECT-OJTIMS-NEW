const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/student/companies.js', 'utf8');
const view = fs.readFileSync('resources/views/students/companiesup.blade.php', 'utf8');

function preview() {
    const elements = new Map();
    for (const id of ['viewIframe', 'viewModal', 'moaCompanyDetails', 'moaCompanyName', 'moaCompanyAddress', 'moaCompanyRep', 'moaCompanyNo', 'moaCompanyEmail']) {
        elements.set(id, { textContent: '', querySelector: () => null });
    }
    const window = {};
    const context = {
        window,
        document: { getElementById: id => elements.get(id) },
        bootstrap: { Modal: class { show() { elements.get('viewModal').shown = true; } } }
    };
    const start = source.indexOf('window.openPdfPreview =');
    const end = source.indexOf('window.openVoucherModal =', start);
    vm.runInNewContext(source.slice(start, end), context);
    return { elements, open: window.openPdfPreview };
}

test('MOA preview shows workplace and contact information as safe text alongside the file', () => {
    const { elements, open } = preview();
    open('/moa/7/preview', {
        companyName: 'Example & Partners', companyAddress: 'Taguig City',
        companyRep: '<img src=x onerror=alert(1)>', companyNo: '09171234567', companyEmail: 'hr@example.test'
    });
    assert.equal(elements.get('viewIframe').src, '/moa/7/preview');
    assert.equal(elements.get('moaCompanyDetails').hidden, false);
    assert.equal(elements.get('moaCompanyName').textContent, 'Example & Partners');
    assert.equal(elements.get('moaCompanyAddress').textContent, 'Taguig City');
    assert.equal(elements.get('moaCompanyRep').textContent, '<img src=x onerror=alert(1)>');
    assert.equal(elements.get('moaCompanyNo').textContent, '09171234567');
    assert.equal(elements.get('moaCompanyEmail').textContent, 'hr@example.test');
    assert.equal(elements.get('viewModal').shown, true);
});

test('switching companies clears previous values and shows missing details explicitly', () => {
    const { elements, open } = preview();
    open('/moa/1', { companyName: 'First company', companyNo: '123' });
    open('/moa/2', { companyName: 'Second company', companyAddress: '   ' });
    assert.equal(elements.get('moaCompanyName').textContent, 'Second company');
    assert.equal(elements.get('moaCompanyNo').textContent, 'Not provided');
    assert.equal(elements.get('moaCompanyAddress').textContent, 'Not provided');
    open('/moa/history');
    assert.equal(elements.get('moaCompanyDetails').hidden, true);
    assert.equal(elements.get('viewIframe').src, '/moa/history');
});

test('existing-MOA and linked-MOA preview entry points provide escaped company metadata', () => {
    for (const field of ['name', 'address', 'rep', 'no', 'email']) {
        assert.ok(view.includes(`data-company-${field}="{{ $linkableCompany->`));
        assert.ok(view.includes(`data-company-${field}="{{ $company->`));
    }
    assert.ok(source.includes('window.openPdfPreview(url, btn.dataset)'));
    assert.ok(view.includes("}}', this.dataset)"));
    assert.ok(view.includes('title="Notarized MOA document"'));
});
