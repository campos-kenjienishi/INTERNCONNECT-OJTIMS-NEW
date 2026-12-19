const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function createPage() {
    const elements = new Map();
    function element(id, value = '') {
        const classes = new Set();
        const result = {
            id, value, checked: false, disabled: false, valid: true,
            tagName: 'INPUT', textContent: '', dataset: {}, listeners: {},
            classList: {
                toggle(name, enabled) { enabled ? classes.add(name) : classes.delete(name); },
                contains(name) { return classes.has(name); },
            },
            addEventListener(name, handler) { this.listeners[name] = handler; },
            checkValidity() { return this.valid; },
            reportValidity() { this.reported = true; return id === 'confirm-information' ? this.checked : this.valid; },
            focus() { this.focused = true; },
        };
        elements.set(id, result);
        return result;
    }
    for (let step = 1; step <= 3; step++) {
        for (const prefix of ['step', 'dot', 'label']) element(prefix + step);
        if (step < 3) element('line' + step);
    }
    elements.get('step1').classList.toggle('active', true);
    const form = element('onboardForm');
    const fields = {};
    for (const [name, value] of Object.entries({
        studentNum: '2023-00001-TG-0', course: 'Secondary Education major in English',
        semester: '2nd Sem', academic_year_start: '2026', academic_year_end: '2027', year_and_section: '4-1',
    })) fields[name] = element(name, value);
    fields.course.tagName = 'SELECT';
    form.elements = { namedItem: name => fields[name] };
    for (const [name, value] of Object.entries({ 'first-name': 'Alex', 'middle-name': '', 'last-name': 'Student', email: 'alex@example.test' })) {
        element('onboarding-' + name, value);
    }
    element('confirm-information');
    element('complete-registration');
    element('review-title');
    element('review-personal');
    element('review-academic');
    element('review-progress');
    const summaries = ['first-name', 'middle-name', 'last-name', 'email', 'studentNum', 'course', 'semester', 'academic-year', 'year_and_section'].map(name => {
        const summary = element('review-' + name);
        summary.dataset.review = name;
        return summary;
    });
    const document = {
        body: {}, documentElement: {},
        getElementById: id => elements.get(id),
        querySelectorAll: selector => selector === '[data-review]' ? summaries : Object.values(fields).filter(field => field.id !== 'academic_year_end'),
    };
    let ready;
    const jquery = target => ({
        ready(handler) { ready = handler; },
        on(name, handler) { if (target === '#academic_year_start') name.split(' ').forEach(event => { fields.academic_year_start.listeners[event] = handler; }); },
        val(value) { elements.get(target.slice(1)).value = value; return this; },
        trigger() { return this; },
        select2() { return this; },
    });
    jquery.fn = {};
    const context = { document, window: { scrollTo() {} }, $: jquery };
    vm.createContext(context);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../../public/js/pages/onboarding.js'), 'utf8'), context);
    ready();
    return {
        context, elements, fields,
        submit() {
            const event = { prevented: false, preventDefault() { this.prevented = true; } };
            form.listeners.submit(event);
            return event;
        },
    };
}

test('review shows every field safely and highlights the selected full program', () => {
    const page = createPage();
    page.fields.course.value = '<img src=x onerror=alert(1)>';
    page.context.goToReview();
    assert.equal(page.elements.get('review-course').textContent, '<img src=x onerror=alert(1)>');
    assert.equal(page.elements.get('review-middle-name').textContent, 'Not provided');
    assert.equal(page.elements.get('review-academic-year').textContent, '2026 – 2027');
    assert.equal(page.elements.get('review-email').textContent, 'alex@example.test');
    assert.equal(page.elements.get('review-studentNum').textContent, '2023-00001-TG-0');
    assert.equal(page.elements.get('step3').classList.contains('active'), true);
    assert.equal(page.elements.get('review-title').focused, true);
});

test('Enter before review cannot submit registration', () => {
    const page = createPage();
    assert.equal(page.submit().prevented, true);
    assert.equal(page.elements.get('step3').classList.contains('active'), true);
    assert.equal(page.elements.get('complete-registration').disabled, false);
});

test('registration requires confirmation, then disables duplicate button clicks', () => {
    const page = createPage();
    page.context.goToReview();
    page.context.showReviewPage(2);
    assert.equal(page.submit().prevented, true);
    page.elements.get('confirm-information').checked = true;
    assert.equal(page.submit().prevented, false);
    assert.equal(page.elements.get('complete-registration').disabled, true);
});

test('editing preserves selections, refreshes review and requires reconfirmation', () => {
    const page = createPage();
    page.context.goToReview();
    page.elements.get('confirm-information').checked = true;
    page.context.goToStep2();
    assert.equal(page.elements.get('confirm-information').checked, false);
    assert.equal(page.fields.semester.value, '2nd Sem');
    page.fields.course.value = 'Secondary Education major in Mathematics';
    page.context.goToReview();
    assert.equal(page.elements.get('review-course').textContent, 'Secondary Education major in Mathematics');
    assert.equal(page.elements.get('confirm-information').checked, false);
    assert.equal(page.elements.get('dot2').classList.contains('done'), true);
});

test('invalid required fields block review and registration', () => {
    const page = createPage();
    page.fields.course.valid = false;
    page.context.goToReview();
    assert.equal(page.elements.get('step2').classList.contains('active'), true);
    assert.equal(page.fields.course.reported, true);
    assert.equal(page.submit().prevented, true);
    assert.equal(page.elements.get('complete-registration').disabled, false);
});

test('students can correct the suggested year and semester without Select2', () => {
    const page = createPage();
    page.fields.academic_year_start.value = '2027';
    page.fields.semester.value = '1st Sem';
    page.fields.academic_year_start.listeners.input();
    page.context.goToReview();
    assert.equal(page.elements.get('review-academic-year').textContent, '2027 – 2028');
    assert.equal(page.elements.get('review-semester').textContent, '1st Sem');
});

test('maintenance school-year editor updates its ending year and handles empty input', () => {
    const start = { value: '2026', addEventListener(name, handler) { this[name] = handler; } };
    const end = { value: '' };
    const document = { readyState: 'complete', getElementById: id => id === 'current-period-start' ? start : end };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/coordinator/academic-settings.js'), 'utf8'), { document });
    assert.equal(end.value, '2027');
    start.value = '2027';
    start.input();
    assert.equal(end.value, '2028');
    start.value = '';
    start.input();
    assert.equal(end.value, '');
});

test('review has two separate pages and Enter on the first cannot register', () => {
    const page = createPage();
    page.context.goToReview();
    assert.equal(page.elements.get('review-personal').hidden, false);
    assert.equal(page.elements.get('review-academic').hidden, true);
    assert.equal(page.submit().prevented, true);
    assert.equal(page.elements.get('review-personal').hidden, true);
    assert.equal(page.elements.get('review-academic').hidden, false);
    assert.equal(page.elements.get('review-progress').textContent, 'Review page 2 of 2 — Academic information');
    page.elements.get('confirm-information').checked = true;
    page.context.showReviewPage(1);
    assert.equal(page.elements.get('confirm-information').checked, false);
    assert.equal(page.elements.get('review-course').textContent, page.fields.course.value);
});
