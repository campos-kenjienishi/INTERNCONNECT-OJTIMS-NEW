(function (global) {
    'use strict';

    const steps = [
        { path: '/professor/class', target: 'class', title: 'Create your OJT class', text: 'Choose Add New Class. Enter the correct program, class name, school year, semester, and schedule, then save. If a class already exists, review it instead of creating a duplicate. Students must choose you as their professor and join the correct class. Use active classes for this term; archived classes are historical records.', setup: true, dialogs: ['addRoomModal'] },
        { path: '/professor/maintain', target: 'categories', title: 'Set up file categories', text: 'Review the existing categories first. Use Add File Category only when another submission slot is needed. Give it a clear name and choose the correct Basic or Other Requirements phase. Basic requirements are the initial documents; other requirements cover later submissions. Save the category using the actual form. Do not create test or duplicate categories.', setup: true, dialogs: ['addCategoryModal', 'editCategoryModal'] },
        { path: '/professor/evaluation', target: 'template', title: 'Review your evaluation template', text: 'Check the template title, rating sections, questions, and required fields before students request evaluations. Use Add Question Block to add rating questions and Save Template to save real changes. Existing submitted evaluations keep their original template version. Do not send a test evaluation request or change questions just to finish this guide.', setup: true, dialogs: [] },
        { path: '/professor/class', target: 'enrollment', title: 'Manage enrollment and class resources', text: 'Pending requests shows students asking to join. Confirm their identity and class before approving or denying. Class students opens the roster and student records. Upload templates shares files with the class; Post announcement sends class updates. Archive class keeps historical records out of the active list. This is an explanation only—do not approve, archive, or delete anything for the guide.' },
        { path: '/professor/requirement-status', target: 'requirements', title: 'Monitor and review requirements', text: 'Choose a class to review student completion, submitted documents, and missing requirements. Open the real document before approving it. If a submission needs correction, give a clear reason when denying it. Submitted is not the same as approved. This guide does not require reviewing or changing any student submission.' },
        { path: '/professor/evaluation', target: 'evaluations', title: 'Review and release evaluation results', text: 'Students send evaluation invitations to their actual OJT supervisors. Open the class evaluation list to check request status, submitted scores, and history. Review a completed evaluation before releasing it to the student. A recorded evaluation cannot be replaced by sending another request. Do not release scores or send requests during this explanation step.' },
        { path: '/professor/completion-certificates', target: 'certificates', title: 'Check completion certificates', text: 'Review the Certificate of Completion and the student details before endorsing it. Professor endorsement forwards the certificate for final OJT coordinator validation; it is not the final approval. If corrections are needed, provide a clear reason. No certificate approval or rejection is required for this guide.' },
        { path: '/professor/home', title: 'Your professor workspace is ready', text: 'Use the dashboard to monitor students and return to the class pages for day-to-day work. Reports and analytics help you review progress; check the selected school year, semester, program, and class before printing or exporting. You can replay this walkthrough from + Tools → Professor Tutorial. Finishing the guide does not create records or complete anyone’s OJT.' }
    ];
    const lastStep = steps.length - 1;
    const freshProgress = () => ({ version: 1, status: 'new', step: 0, deferred: [] });
    const progressKey = professorId => /^\d+$/.test(String(professorId)) ? `internconnect.professor-setup.v1.${professorId}` : null;

    function normalizeProgress(value) {
        if (!value || value.version !== 1 || !['new', 'active', 'paused', 'completed'].includes(value.status)
            || !Number.isInteger(value.step) || value.step < 0 || value.step > lastStep
            || !Array.isArray(value.deferred) || value.deferred.some(step => !Number.isInteger(step) || !steps[step]?.setup)
            || (value.status === 'completed' && value.step !== lastStep)) return freshProgress();
        return { version: 1, status: value.status, step: value.step, deferred: [...new Set(value.deferred)] };
    }

    function advance(progress, skip = false) {
        const deferred = progress.deferred.filter(step => step !== progress.step);
        if (skip && steps[progress.step].setup) deferred.push(progress.step);
        return { ...progress, step: Math.min(progress.step + 1, lastStep), deferred };
    }

    function canContinue(step, saved, dirty, confirmed) {
        return !steps[step].setup || Boolean(saved && !dirty && confirmed);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { steps, freshProgress, progressKey, normalizeProgress, advance, canContinue };
        return;
    }

    function boot() {
        const root = document.getElementById('professorSetupGuide');
        if (!root || !progressKey(root.dataset.professorId) || root.dataset.initialized) return;
        root.dataset.initialized = 'true';
        const storageKey = progressKey(root.dataset.professorId);
        let storage;
        for (const type of ['localStorage', 'sessionStorage']) {
            try {
                global[type].setItem(storageKey + '.probe', '1');
                global[type].removeItem(storageKey + '.probe');
                storage = global[type];
                break;
            } catch (error) {}
        }
        let progress = freshProgress();
        try { progress = normalizeProgress(JSON.parse(storage?.getItem(storageKey))); } catch (error) {}
        const base = new URL(root.dataset.baseUrl.replace(/\/$/, '') + '/', global.location.origin);
        const stepUrl = () => new URL(steps[progress.step].path.slice(1), base);
        const onStepPage = () => global.location.pathname.replace(/\/$/, '') === stepUrl().pathname;
        const homePath = new URL('professor/home', base).pathname;
        const loginKey = root.dataset.loginKey;
        let activeLogin;
        try { activeLogin = global.sessionStorage.getItem(storageKey + '.login'); } catch (error) {}
        if (progress.status === 'active' && (!loginKey || activeLogin !== loginKey)) progress.status = 'paused';
        const layer = root.querySelector('[data-guide-layer]');
        const panel = root.querySelector('.setup-guide-panel');
        const primary = root.querySelector('[data-guide-action="next"]');
        const confirmation = root.querySelector('[data-guide-confirm]');
        const hint = root.querySelector('[data-guide-hint]');
        let mode = null;
        let target = null;
        let dirty = false;
        let previousFocus;
        let welcomePending = root.dataset.welcomeEligible === '1' && global.location.pathname === homePath;
        let welcomeConsumed = false;
        let welcomeClaiming = false;
        const visible = element => element && !element.hidden && element.getBoundingClientRect().width > 0 && element.getBoundingClientRect().height > 0 && getComputedStyle(element).visibility !== 'hidden' && !element.closest('[hidden]');
        const targetOnPage = () => document.querySelector(`[data-professor-guide="${steps[progress.step].target}"]`);
        const saved = () => targetOnPage()?.dataset.guideSaved === '1';
        const activeDialog = element => mode === 'step' && steps[progress.step].dialogs?.includes(element.id);
        const blocked = () => Array.from(document.querySelectorAll('#termsModalOverlay, #idpPasswordSetupModalOverlay, .modal.show, .swal2-container, .question-confirm-overlay')).some(element => visible(element) && !activeDialog(element));

        function save() {
            try { storage?.setItem(storageKey, JSON.stringify(progress)); } catch (error) { storage = null; }
            root.querySelector('[data-guide-storage]').hidden = Boolean(storage);
        }

        async function claimWelcome() {
            if (welcomeConsumed || welcomeClaiming) return false;
            welcomeClaiming = true;
            try {
                const response = await fetch(root.dataset.welcomeUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken }, body: '{}' });
                if (!response.ok) return false;
                const result = await response.json();
                welcomeConsumed = true;
                welcomePending = false;
                return result.show_welcome === true;
            } catch (error) { return false; }
            finally { welcomeClaiming = false; }
        }

        function rectangle(element, left, top, width, height) {
            Object.assign(element.style, { left: left + 'px', top: top + 'px', width: Math.max(0, width) + 'px', height: Math.max(0, height) + 'px' });
        }

        function position() {
            const bounds = visible(target) ? target.getBoundingClientRect() : null;
            const hasHole = bounds && bounds.bottom > 0 && bounds.top < global.innerHeight && bounds.right > 0 && bounds.left < global.innerWidth;
            const left = hasHole ? Math.max(0, bounds.left - 7) : 0;
            const top = hasHole ? Math.max(0, bounds.top - 7) : 0;
            const right = hasHole ? Math.min(global.innerWidth, bounds.right + 7) : 0;
            const bottom = hasHole ? Math.min(global.innerHeight, bounds.bottom + 7) : 0;
            rectangle(root.querySelector('[data-guide-shade="top"]'), 0, 0, global.innerWidth, hasHole ? top : global.innerHeight);
            rectangle(root.querySelector('[data-guide-shade="left"]'), 0, top, left, bottom - top);
            rectangle(root.querySelector('[data-guide-shade="right"]'), right, top, hasHole ? global.innerWidth - right : 0, bottom - top);
            rectangle(root.querySelector('[data-guide-shade="bottom"]'), 0, bottom, global.innerWidth, hasHole ? global.innerHeight - bottom : 0);
            const spotlight = root.querySelector('[data-guide-spotlight]');
            const center = root.querySelector('[data-guide-center-block]');
            spotlight.hidden = !hasHole;
            center.hidden = !hasHole || Boolean(steps[progress.step].setup && mode === 'step');
            if (hasHole) {
                rectangle(spotlight, left, top, right - left, bottom - top);
                rectangle(center, left, top, right - left, bottom - top);
            }
            panel.classList.toggle('is-centered', !hasHole);
            panel.style.removeProperty('top');
            panel.style.removeProperty('bottom');
            if (hasHole) {
                const panelHeight = panel.getBoundingClientRect().height;
                if (global.innerHeight - bottom > panelHeight + 28) panel.style.top = bottom + 14 + 'px';
                else if (top > panelHeight + 28) panel.style.top = top - panelHeight - 14 + 'px';
                else panel.style.bottom = '14px';
            }
        }

        function refresh() {
            if (welcomePending && !mode && !blocked() && !welcomeClaiming) {
                welcomePending = false;
                claimWelcome().then(show => { if (show && !mode) { progress.status = 'paused'; save(); open('invite'); } });
            }
            layer.hidden = !mode || blocked();
            if (layer.hidden) return;
            target = mode === 'step' && onStepPage() ? targetOnPage() : null;
            if (mode === 'step') {
                const dialog = Array.from(document.querySelectorAll('.modal.show')).find(activeDialog);
                if (dialog) target = dialog.querySelector('.modal-dialog');
                primary.disabled = !canContinue(progress.step, saved(), dirty, confirmation.checked);
                confirmation.disabled = !saved() || dirty;
                hint.textContent = progress.step === lastStep
                    ? progress.deferred.length ? 'Return to these skipped setup tasks: ' + progress.deferred.map(step => steps[step].title).join('; ') + '.' : 'Check your saved settings and actual student statuses before using the system for your OJT classes.'
                    : steps[progress.step].setup ? dirty ? 'You have unsaved changes. Save with the real form button, or skip this step and return later.' : saved() ? 'Review the saved setup, then tick the confirmation to continue. You can minimize these instructions while working.' : 'Create the real setup when ready, or choose Skip for now. The tutorial will not create records for you.'
                    : 'Explanation only. No approval, submission, or deletion is needed. Use Next to continue.';
            }
            hint.hidden = mode !== 'step' || !hint.textContent.trim();
            position();
        }

        function open(nextMode) {
            if (!mode) previousFocus = document.activeElement;
            mode = nextMode;
            hint.textContent = '';
            hint.hidden = true;
            confirmation.checked = false;
            panel.classList.remove('is-minimized');
            const minimize = root.querySelector('[data-guide-action="minimize"]');
            minimize.textContent = '−';
            minimize.setAttribute('aria-expanded', 'true');
            minimize.setAttribute('aria-label', 'Minimize instructions');
            const step = steps[progress.step];
            root.querySelector('#professorGuideTitle').textContent = mode === 'step' ? step.title : mode === 'resume' ? 'Continue your professor setup?' : 'Hi, I’m Bud, your OJT Buddy!';
            root.querySelector('#professorGuideDescription').textContent = mode === 'step' ? step.text : 'I’ll help you create a class, set up file categories, and review your evaluation template. Then we’ll explore enrollment, requirements, results, and completion certificates. Skip or pause anytime; replay from + Tools → Professor Tutorial.';
            root.querySelector('[data-guide-confirm-wrap]').hidden = mode !== 'step' || !step.setup;
            root.querySelector('[data-guide-action="back"]').hidden = mode !== 'step' || progress.step === 0;
            const skip = root.querySelector('[data-guide-action="skip"]');
            skip.hidden = mode === 'step' && !step.setup;
            skip.textContent = mode === 'step' ? 'Skip for now' : 'Skip tutorial';
            primary.textContent = mode === 'step' ? progress.step === lastStep ? 'Finish guide' : 'Next' : mode === 'resume' ? 'Resume guide' : progress.status === 'completed' ? 'Replay guide' : 'Start guide';
            primary.disabled = false;
            const amount = mode === 'step' ? progress.step : 0;
            root.querySelector('[data-guide-counter]').textContent = mode !== 'step' ? 'YOUR PROFESSOR WORKSPACE' : progress.step === lastStep ? 'WALKTHROUGH COMPLETE' : `STEP ${progress.step + 1} OF ${lastStep}`;
            const meter = root.querySelector('[role="progressbar"]');
            meter.setAttribute('aria-valuenow', String(amount));
            meter.querySelector('span').style.width = amount / lastStep * 100 + '%';
            root.querySelector('[data-guide-bud]').src = new URL(mode !== 'step' ? 'bud_waving.png' : progress.step === lastStep ? 'bud_celebrate.png' : 'bud_pointing.png', root.dataset.budBase).href;
            root.querySelector('[data-guide-bud-message]').textContent = mode === 'step' && step.setup ? 'Let’s prepare this together. Use real settings, not sample data.' : 'One step at a time. I’m here to help.';
            refresh();
            if (visible(target)) target.scrollIntoView({ block: 'start', behavior: 'instant' });
            refresh();
            if (!layer.hidden) panel.focus({ preventScroll: true });
        }

        function pause() {
            if (progress.status !== 'completed') progress.status = 'paused';
            mode = null;
            save();
            refresh();
            (visible(previousFocus) && previousFocus !== document.body ? previousFocus : document.getElementById('icSpeedDialTrigger'))?.focus({ preventScroll: true });
        }

        function go() {
            progress.status = 'active';
            try { global.sessionStorage.setItem(storageKey + '.login', loginKey); } catch (error) {}
            save();
            if (onStepPage()) { dirty = false; open('step'); }
            else global.location.assign(stepUrl().href);
        }

        function showManually() {
            welcomePending = false;
            claimWelcome();
            open(['new', 'completed'].includes(progress.status) ? 'invite' : 'resume');
        }

        root.addEventListener('click', event => {
            const button = event.target.closest('[data-guide-action]');
            if (!button || button.disabled) return;
            const action = button.dataset.guideAction;
            if (action === 'pause') pause();
            else if (action === 'minimize') {
                const minimized = panel.classList.toggle('is-minimized');
                button.textContent = minimized ? '+' : '−';
                button.setAttribute('aria-expanded', String(!minimized));
                button.setAttribute('aria-label', minimized ? 'Expand instructions' : 'Minimize instructions');
                refresh();
            } else if (action === 'back' && progress.step > 0) { progress.step--; go(); }
            else if (action === 'skip') {
                if (mode !== 'step') pause();
                else if (steps[progress.step].setup) { progress = advance(progress, true); go(); }
            } else if (action === 'next') {
                if (mode === 'invite') { progress = freshProgress(); go(); }
                else if (mode === 'resume') go();
                else if (canContinue(progress.step, saved(), dirty, confirmation.checked)) {
                    if (progress.step === lastStep) { progress.status = 'completed'; pause(); }
                    else { progress = advance(progress); go(); }
                }
            }
        });
        confirmation.addEventListener('change', refresh);
        for (const eventName of ['input', 'change']) document.addEventListener(eventName, event => {
            if (mode !== 'step' || !steps[progress.step].setup || root.contains(event.target)) return;
            if (event.target.matches('input[name],select[name],textarea[name]') && event.target.closest('form') && (target?.contains(event.target) || event.target.closest('.modal.show'))) {
                dirty = true;
                confirmation.checked = false;
                refresh();
            }
        });
        const allowed = element => root.contains(element) || (mode === 'step' && steps[progress.step].setup && target?.contains(element));
        for (const eventName of ['click', 'pointerdown']) global.addEventListener(eventName, event => {
            if (mode) refresh();
            if (!mode || blocked() || layer.hidden || allowed(event.target)) return;
            event.preventDefault(); event.stopImmediatePropagation();
        }, true);
        document.addEventListener('focusin', event => {
            if (mode) refresh();
            if (!mode || blocked() || layer.hidden) return;
            if (!allowed(event.target)) panel.focus({ preventScroll: true });
            else if (global.innerWidth <= 700 && target?.contains(event.target) && event.target.matches('input,select,textarea')) {
                panel.classList.add('is-minimized');
                const minimize = root.querySelector('[data-guide-action="minimize"]');
                minimize.textContent = '+'; minimize.setAttribute('aria-expanded', 'false');
                minimize.setAttribute('aria-label', 'Expand instructions'); refresh();
            }
        });
        document.addEventListener('keydown', event => {
            if (!mode || blocked() || layer.hidden) return;
            if (event.key === 'Escape') { event.preventDefault(); event.stopImmediatePropagation(); pause(); }
            else if (event.key === 'Tab') {
                const controls = Array.from(document.querySelectorAll('a[href],button,input,select,textarea,[tabindex="0"]')).filter(element => visible(element) && !element.disabled && allowed(element));
                const index = controls.indexOf(document.activeElement);
                if (controls.length && (index < 0 || (!event.shiftKey && index === controls.length - 1) || (event.shiftKey && index === 0))) {
                    event.preventDefault(); controls[event.shiftKey ? controls.length - 1 : 0].focus();
                }
            } else if (!allowed(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); }
        }, true);
        global.addEventListener('scroll', () => { if (mode && !layer.hidden) position(); }, true);
        global.addEventListener('resize', refresh);
        global.visualViewport?.addEventListener('resize', refresh);
        global.addEventListener('internconnect:open-professor-guide', showManually);
        setInterval(refresh, 400);
        save();
        const url = new URL(global.location.href);
        if (url.searchParams.get('setup-guide') === '1') {
            url.searchParams.delete('setup-guide');
            global.history.replaceState(null, '', url.pathname + url.search + url.hash);
            showManually();
        } else if (progress.status === 'active') open(onStepPage() ? 'step' : 'resume');
        else refresh();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})(typeof window !== 'undefined' ? window : globalThis);
