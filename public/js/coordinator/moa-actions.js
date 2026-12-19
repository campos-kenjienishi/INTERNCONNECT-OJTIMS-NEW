document.addEventListener('DOMContentLoaded', function () {
    const actionsElement = document.getElementById('moaActionsModal');
    const dialog = document.getElementById('moaActionsDialog');
    const menu = document.getElementById('moaActionsMenu');
    const content = document.getElementById('moaActionsContent');
    const form = document.getElementById('moaUnlinkForm');
    if (!actionsElement || !dialog || !menu || !content || !form) return;

    const actionsModal = bootstrap.Modal.getOrCreateInstance(actionsElement);
    let source = null;
    let actionsOpening = false;
    let afterClose = null;

    function showMenu() {
        form.hidden = true;
        menu.hidden = false;
        dialog.classList.remove('modal-lg');
        document.getElementById('moaActionsTitle').textContent = 'MOA Actions';
        actionsModal.handleUpdate();
    }

    actionsElement.addEventListener('shown.bs.modal', function () {
        actionsOpening = false;
        if (afterClose) actionsModal.hide();
    });

    actionsElement.addEventListener('hidden.bs.modal', function () {
        if (source && content.firstElementChild) source.appendChild(content.firstElementChild);
        source = null;
        showMenu();
        const nextAction = afterClose;
        afterClose = null;
        if (nextAction) nextAction();
    });

    function afterActionsClose(callback) {
        if (afterClose) return;
        afterClose = callback;
        if (!actionsOpening) actionsModal.hide();
    }

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('.btn-moa-actions');
        if (trigger) {
            source = document.getElementById('moa-actions-source-' + trigger.dataset.companyId);
            if (!source?.firstElementChild) return;
            showMenu();
            const actions = source.firstElementChild;
            actions.querySelectorAll('.btn-action-icon').forEach(function (button) {
                if (button.querySelector('.moa-action-label')) return;
                const label = document.createElement('span');
                label.className = 'moa-action-label';
                label.textContent = button.getAttribute('aria-label') || button.title;
                button.appendChild(label);
            });
            content.replaceChildren(actions);
            document.getElementById('moaActionsCompany').textContent = trigger.dataset.companyName;
            actionsOpening = true;
            actionsModal.show();
            return;
        }

    });

    function openUnlink(unlink) {
        try {
            const parsed = JSON.parse(unlink.dataset.linkedStudents || '[]');
            const students = Array.isArray(parsed) ? parsed : Object.values(parsed);
            form.reset();
            form.action = unlink.dataset.unlinkUrl;
            document.getElementById('moaUnlinkCompany').textContent = unlink.dataset.companyName;
            const list = document.getElementById('moaUnlinkStudents');
            list.replaceChildren();
            students.forEach(function (student) {
                const row = document.createElement('label');
                row.className = 'moa-unlink-student';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.name = 'student_ids[]';
                checkbox.value = student.id;
                const details = document.createElement('span');
                const name = document.createElement('strong');
                name.textContent = student.name || 'Student';
                const metadata = document.createElement('small');
                metadata.textContent = (student.number || 'No student number') + ' · School year: ' + student.year;
                details.append(name, metadata);
                row.append(checkbox, details);
                list.appendChild(row);
            });
            const hasStudents = students.length > 0;
            document.getElementById('moaUnlinkEmpty').hidden = hasStudents;
            document.getElementById('moaUnlinkSelection').hidden = !hasStudents;
            document.getElementById('moaUnlinkSubmit').hidden = !hasStudents;
            updateSelection();
            menu.hidden = true;
            form.hidden = false;
            dialog.classList.add('modal-lg');
            document.getElementById('moaActionsTitle').textContent = 'Unlink Students';
            actionsModal.handleUpdate();
        } catch (error) {
            let warning = document.getElementById('moaUnlinkError');
            if (!warning) {
                warning = document.createElement('p');
                warning.id = 'moaUnlinkError';
                warning.className = 'alert alert-danger';
                warning.setAttribute('role', 'alert');
                menu.prepend(warning);
            }
            warning.textContent = 'Could not load the linked students. Please refresh this page and try again.';
        }
    }

    function updateSelection() {
        const count = form.querySelectorAll('input[name="student_ids[]"]:checked').length;
        document.getElementById('moaUnlinkCount').textContent = count + ' student(s) selected';
        const confirmed = form.querySelector('input[name="confirm_unlink"]');
        const submit = document.getElementById('moaUnlinkSubmit');
        submit.disabled = count === 0 || !confirmed?.checked;
        submit.textContent = count ? 'Unlink ' + count + (count === 1 ? ' Student' : ' Students') : 'Unlink Selected Students';
        document.getElementById('moaUnlinkHint').textContent = count === 0
            ? 'Choose at least one student, then tick the confirmation box.'
            : !confirmed?.checked ? 'Tick the confirmation box to enable unlinking.'
                : 'Ready to unlink the selected students. No documents will be deleted.';
    }

    form.addEventListener('change', updateSelection);
    document.getElementById('moaUnlinkBack').addEventListener('click', showMenu);
    form.addEventListener('submit', function () {
        document.getElementById('moaUnlinkSubmit').disabled = true;
    });

    actionsElement.addEventListener('click', function (event) {
        const action = event.target.closest('.btn-action-icon');
        if (!action || action.disabled) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (action.classList.contains('btn-unlink-students')) {
            openUnlink(action);
            return;
        }
        afterActionsClose(function () { action.click(); });
    }, true);
});
