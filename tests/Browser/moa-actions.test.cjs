const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function setup(deferredTransition = false) {
    const elements = new Map();
    function element(id = '') {
        const node = {
            id, children: [], listeners: {}, dataset: {}, checked: false,
            classList: { add() {}, remove() {}, contains() { return false; } },
            setAttribute() {},
            prepend(child) { this.children.unshift(child); },
            addEventListener(name, callback, options) {
                (this.listeners[name] ||= []).push({ callback, once: options?.once });
            },
            dispatch(name, event = {}) {
                for (const listener of [...(this.listeners[name] || [])]) {
                    if (listener.once) this.listeners[name] = this.listeners[name].filter(item => item !== listener);
                    listener.callback(event);
                }
            },
            appendChild(child) {
                if (child.parent) child.parent.children = child.parent.children.filter(item => item !== child);
                this.children.push(child);
                child.parent = this;
            },
            append(...children) { children.forEach(child => this.appendChild(child)); },
            replaceChildren(...children) {
                this.children.forEach(child => { child.parent = null; });
                this.children = [];
                this.append(...children);
            },
            get firstElementChild() { return this.children[0]; },
            querySelector() { return null; },
            querySelectorAll() { return []; },
            closest() { return null; },
        };
        if (id) elements.set(id, node);
        return node;
    }
    const document = element();
    document.getElementById = id => elements.get(id);
    document.createElement = () => element();
    for (const id of ['moaActionsModal', 'moaActionsDialog', 'moaActionsMenu', 'moaActionsTitle', 'moaUnlinkBack', 'moaActionsContent', 'moaUnlinkForm', 'moaActionsCompany', 'moaUnlinkCompany', 'moaUnlinkStudents', 'moaUnlinkCount', 'moaUnlinkSubmit', 'moaUnlinkEmpty', 'moaUnlinkSelection', 'moaUnlinkHint', 'moa-actions-source-20']) element(id);
    const form = elements.get('moaUnlinkForm');
    form.elements = { confirm_unlink: { checked: false } };
    form.querySelector = () => form.elements.confirm_unlink;
    form.reset = () => { form.elements.confirm_unlink.checked = false; };
    form.querySelectorAll = () => elements.get('moaUnlinkStudents').children.map(row => row.children[0]).filter(input => input.checked);
    const modals = new Map();
    const bootstrap = { Modal: { getOrCreateInstance(node) {
        const modal = {
            shown: false, opening: false,
            handleUpdate() {},
            show() {
                this.shown = true;
                this.opening = deferredTransition;
                if (!this.opening) node.dispatch('shown.bs.modal');
            },
            finishOpening() { this.opening = false; node.dispatch('shown.bs.modal'); },
            hide() {
                if (this.opening) return;
                this.shown = false;
                node.dispatch('hidden.bs.modal');
            },
        };
        modals.set(node.id, modal);
        return modal;
    } } };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/coordinator/moa-actions.js'), 'utf8'), { document, bootstrap });
    document.dispatch('DOMContentLoaded');
    return { elements, element, document, modals, form };
}

function openActions(page) {
    const actions = page.element();
    page.elements.get('moa-actions-source-20').appendChild(actions);
    const trigger = { dataset: { companyId: '20', companyName: 'Partner' } };
    page.document.dispatch('click', { target: { closest: selector => selector === '.btn-moa-actions' ? trigger : null } });
    return actions;
}

test('actions move into the modal and return to their original container on close', () => {
    const page = setup();
    const actions = openActions(page);
    assert.equal(page.elements.get('moaActionsContent').firstElementChild, actions);
    assert.equal(page.modals.get('moaActionsModal').shown, true);
    page.modals.get('moaActionsModal').hide();
    assert.equal(page.elements.get('moa-actions-source-20').firstElementChild, actions);
});

test('unlink requires selected students and confirmation and renders names as text', () => {
    const page = setup();
    openActions(page);
    const unlink = { classList: { contains: () => true }, dataset: {
        companyName: 'Partner', unlinkUrl: '/company/20/unlink-students',
        linkedStudents: JSON.stringify([{ id: 10, name: '<script>not markup</script>', number: 'TEST-10', year: '2026–2027' }]),
    } };
    page.elements.get('moaActionsModal').dispatch('click', { target: { closest: () => unlink }, preventDefault() {}, stopImmediatePropagation() {} });
    assert.equal(page.modals.get('moaActionsModal').shown, true);
    assert.equal(page.form.hidden, false);
    assert.equal(page.form.action, '/company/20/unlink-students');
    const row = page.elements.get('moaUnlinkStudents').children[0];
    assert.equal(row.children[1].children[0].textContent, '<script>not markup</script>');
    assert.match(row.children[1].children[1].textContent, /2026–2027/);
    const submit = page.elements.get('moaUnlinkSubmit');
    assert.equal(submit.disabled, true);
    row.children[0].checked = true;
    page.form.dispatch('change');
    assert.equal(submit.disabled, true);
    page.form.elements.confirm_unlink.checked = true;
    page.form.dispatch('change');
    assert.equal(submit.disabled, false);
    page.form.dispatch('submit');
    assert.equal(submit.disabled, true);
});

test('existing actions run only after the actions modal closes', () => {
    const page = setup();
    openActions(page);
    let clicks = 0;
    const action = { classList: { contains: () => false }, click() {
        assert.equal(page.modals.get('moaActionsModal').shown, false);
        clicks++;
    } };
    const event = { target: { closest: () => action }, preventDefault() {}, stopImmediatePropagation() {} };
    page.elements.get('moaActionsModal').dispatch('click', event);
    assert.equal(clicks, 1);
});

test('a quick unlink click opens the picker inside the same modal without waiting for a transition', () => {
    const page = setup(true);
    const actions = openActions(page);
    const unlink = { classList: { contains: () => true }, dataset: {
        companyName: 'Partner', unlinkUrl: '/company/20/unlink-students', linkedStudents: '[]',
    } };
    page.elements.get('moaActionsModal').dispatch('click', { target: { closest: () => unlink }, preventDefault() {}, stopImmediatePropagation() {} });
    assert.equal(page.modals.get('moaActionsModal').shown, true);
    assert.equal(page.form.hidden, false);
    page.modals.get('moaActionsModal').finishOpening();
    assert.equal(page.modals.get('moaActionsModal').shown, true);
    assert.equal(page.form.hidden, false);
    assert.equal(page.elements.get('moaActionsContent').firstElementChild, actions);
});

test('quick repeated action clicks execute only once after the opening transition', () => {
    const page = setup(true);
    openActions(page);
    let clicks = 0;
    const action = { classList: { contains: () => false }, click() { clicks++; } };
    const event = { target: { closest: () => action }, preventDefault() {}, stopImmediatePropagation() {} };
    page.elements.get('moaActionsModal').dispatch('click', event);
    page.elements.get('moaActionsModal').dispatch('click', event);
    assert.equal(clicks, 0);
    page.modals.get('moaActionsModal').finishOpening();
    assert.equal(clicks, 1);
});

test('back to actions hides the picker without closing the modal', () => {
    const page = setup();
    openActions(page);
    page.elements.get('moaActionsMenu').hidden = true;
    page.form.hidden = false;
    page.elements.get('moaUnlinkBack').dispatch('click');
    assert.equal(page.form.hidden, true);
    assert.equal(page.elements.get('moaActionsMenu').hidden, false);
    assert.equal(page.modals.get('moaActionsModal').shown, true);
});

test('invalid student data shows an error instead of silently doing nothing', () => {
    const page = setup();
    openActions(page);
    const action = { classList: { contains: () => true }, dataset: { linkedStudents: 'broken json' } };
    page.elements.get('moaActionsModal').dispatch('click', {
        target: { closest: () => action }, preventDefault() {}, stopImmediatePropagation() {},
    });
    assert.match(page.elements.get('moaActionsMenu').children[0].textContent, /Could not load the linked students/);
    assert.equal(page.modals.get('moaActionsModal').shown, true);
});

test('a company without linked students opens an explanatory empty state', () => {
    const page = setup();
    openActions(page);
    const action = { classList: { contains: () => true }, dataset: {
        companyName: 'Voucher-only Company', unlinkUrl: '/company/20/unlink-students', linkedStudents: '[]',
    } };
    page.elements.get('moaActionsModal').dispatch('click', {
        target: { closest: () => action }, preventDefault() {}, stopImmediatePropagation() {},
    });
    assert.equal(page.form.hidden, false);
    assert.equal(page.elements.get('moaUnlinkEmpty').hidden, false);
    assert.equal(page.elements.get('moaUnlinkSelection').hidden, true);
    assert.equal(page.elements.get('moaUnlinkSubmit').hidden, true);
    assert.equal(page.elements.get('moaUnlinkSubmit').disabled, true);
    page.elements.get('moaUnlinkBack').dispatch('click');
    assert.equal(page.elements.get('moaActionsMenu').hidden, false);
});
