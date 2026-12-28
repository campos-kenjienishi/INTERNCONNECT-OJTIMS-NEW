(function (global) {
    'use strict';

    const steps = [
        { path: '/student/ojtinfo', target: 'ojt', title: 'Tell us about your OJT when ready', text: 'No company yet? Choose Skip for now to continue the guide and browse available MOAs. You do not need to enter placeholder company details. Before you start your OJT, return here and fill in your actual company, address, department, role, schedule, and supervisor details. Save using the page’s Save / Update button. Review existing information if it is already filled in.', confirm: 'I saved and reviewed my OJT information.', interactive: true },
        { path: '/student/class', target: 'class', title: 'Choose your professor and class', text: 'Choose your confirmed OJT professor here, then review or join the correct class. If the semester has not started or you do not know your professor yet, choose “Skip for now” to continue the tutorial. Class setup is still important: your class connects you to your professor, class announcements, and class files. You must return and choose your professor once assignments are announced.', confirm: 'I checked that this is the correct class.', interactive: true },
        { path: '/student/MOA', target: 'moa', title: 'Browse or add a notarized MOA', text: 'Click Add/Browse MOA to browse available company MOAs or upload a new notarized MOA. Search for a company and choose View MOA to see its document, workplace address, contact person, contact number, and email, if provided. You can browse before deciding where to apply. Only choose Use This MOA after confirming the correct company for your OJT: confirming your selection locks it to your account. If your company is not listed, upload its actual notarized MOA and follow the PDF and validation rules. Not ready to select or upload? Skip this step for now and return later.', interactive: true },
        { path: '/student/requirements', target: 'requirements', title: 'Know where requirements go', text: 'Submit documents under the correct Basic or Other Requirements category. Follow the page’s upload rules and review your submission status. Some categories unlock only after the required MOA and basic documents are submitted. This step explains the page; you do not need to upload anything now.' },
        { path: '/student/evaluation', target: 'evaluation', title: 'Understand supervisor evaluation', text: 'When it is time for evaluation, send a request to your OJT supervisor’s correct email. They complete it through a secure link. Your professor reviews and releases the result before you can view it. Do not send a test request during this guide.' },
        { path: '/student/completion-certificate', target: 'certificate', title: 'Your Certificate of Completion', text: 'At the end of your OJT, upload the actual Certificate of Completion from your company. Professor endorsement is optional; final coordinator validation is required. Track its review status and resubmit if corrections are requested. No certificate is needed for this guide.' },
        { path: '/student/home', title: 'You know your next steps', text: 'You have finished the setup guide. Check the actual pages for saved information, pending documents, and approval status. Finishing this guide does not submit documents or complete your OJT.' },
    ];

    function freshProgress() {
        return { version: 1, status: 'new', step: 0, moaDeferred: false, classDeferred: false, ojtDeferred: false };
    }

    function normalizeProgress(value) {
        if (!value || value.version !== 1 || !['new', 'active', 'paused', 'completed'].includes(value.status)
            || !Number.isInteger(value.step) || value.step < 0 || value.step >= steps.length
            || typeof value.moaDeferred !== 'boolean' || (value.classDeferred !== undefined && typeof value.classDeferred !== 'boolean')
            || (value.ojtDeferred !== undefined && typeof value.ojtDeferred !== 'boolean')
            || (value.status === 'completed' && value.step !== 6)) {
            return freshProgress();
        }
        return { version: 1, status: value.status, step: value.step, moaDeferred: value.moaDeferred, classDeferred: value.classDeferred === true, ojtDeferred: value.ojtDeferred === true };
    }

    function readProgress(storage, key) {
        try { return normalizeProgress(JSON.parse(storage.getItem(key))); } catch (error) { return freshProgress(); }
    }

    function progressKey(studentId) {
        return /^\d+$/.test(String(studentId)) ? 'internconnect.student-setup.v1.' + studentId : null;
    }

    function canContinue(step, facts, confirmed) {
        if (step === 0) return facts.saved && !facts.dirty && confirmed;
        if (step === 1) return facts.joined && confirmed;
        if (step === 2) return facts.moa;
        return true;
    }

    function deferStep(progress) {
        if (progress.step === 0) return { ...progress, step: 1, ojtDeferred: true };
        if (progress.step === 1) return { ...progress, step: 2, classDeferred: true };
        if (progress.step === 2) return { ...progress, step: 3, moaDeferred: true };
        return progress;
    }

    function advanceStep(progress) {
        return {
            ...progress,
            step: Math.min(progress.step + 1, steps.length - 1),
            ojtDeferred: progress.step === 0 ? false : progress.ojtDeferred,
            classDeferred: progress.step === 1 ? false : progress.classDeferred,
            moaDeferred: progress.step === 2 ? false : progress.moaDeferred,
        };
    }

    function completionReminders(progress) {
        const reminders = [];
        if (progress.ojtDeferred) reminders.push('Important: you skipped OJT information. Return to the OJT Information page and save your actual company, address, department, role, schedule, and supervisor details before you start OJT. You can browse MOAs while you are still looking for a company.');
        if (progress.classDeferred) reminders.push('Important: professor/class setup is still pending. Return to the Class page once assignments are announced, choose your confirmed professor, and verify or join the correct class. This is important for reaching your professor, class announcements, and class files.');
        if (progress.moaDeferred) reminders.push('Reminder: you skipped MOA submission in the guide. Return to Notarized MOA when your document is ready.');
        return reminders.join('\n\n');
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { steps, freshProgress, normalizeProgress, readProgress, canContinue, progressKey, deferStep, advanceStep, completionReminders };
        return;
    }

    function boot() {
        const root = document.getElementById('studentSetupGuide');
        if (!root || !/^\d+$/.test(root.dataset.studentId) || root.dataset.initialized) return;
        root.dataset.initialized = 'true';
        const storageKey = progressKey(root.dataset.studentId);
        let storage = null;
        for (const type of ['localStorage', 'sessionStorage']) {
            try {
                const candidate = global[type];
                const probe = storageKey + '.probe';
                candidate.setItem(probe, '1');
                candidate.removeItem(probe);
                storage = candidate;
                break;
            } catch (error) {}
        }
        let progress = storage ? readProgress(storage, storageKey) : freshProgress();
        let mode = null;
        let dirty = false;
        let target = null;
        let interactive = false;
        let confirmed = false;
        let previousFocus = null;
        let refreshPending = false;
        const layer = root.querySelector('[data-guide-layer]');
        const panel = root.querySelector('.setup-guide-panel');
        const title = root.querySelector('#setupGuideTitle');
        const description = root.querySelector('#setupGuideDescription');
        const hint = root.querySelector('[data-guide-hint]');
        const confirmation = root.querySelector('[data-guide-confirm]');
        const confirmationWrap = root.querySelector('[data-guide-confirm-wrap]');
        const primary = root.querySelector('[data-guide-action="next"]');
        const back = root.querySelector('[data-guide-action="back"]');
        const skip = root.querySelector('[data-guide-action="skip"]');
        const minimize = root.querySelector('[data-guide-action="minimize"]');
        const spotlight = root.querySelector('[data-guide-spotlight]');
        const centerBlock = root.querySelector('[data-guide-center-block]');
        const meter = root.querySelector('[role="progressbar"]');
        const base = new URL(root.dataset.baseUrl + '/', global.location.origin);
        const pagePath = global.location.pathname.replace(/\/$/, '');
        const currentPath = () => new URL(steps[progress.step].path.replace(/^\//, ''), base).pathname;
        const onStepPage = () => pagePath === currentPath();
        const isHome = pagePath === new URL('student/home', base).pathname;
        const loginKey = root.dataset.loginKey || '';
        const activeLoginKey = storageKey + '.active-login';
        const manualRequest = new URL(global.location.href).searchParams.get('setup-guide') === '1';
        let activeLogin = null;
        try { activeLogin = global.sessionStorage.getItem(activeLoginKey); } catch (error) {}
        if (progress.status === 'active' && activeLogin !== loginKey) progress.status = 'paused';
        let introPending = root.dataset.welcomeEligible === '1' && isHome && !manualRequest;
        let welcomeConsumed = root.dataset.welcomeEligible !== '1';

        function rememberActiveLogin() {
            try { global.sessionStorage.setItem(activeLoginKey, loginKey); } catch (error) {}
        }

        async function claimWelcome() {
            if (welcomeConsumed) return false;
            welcomeConsumed = true;
            try {
                const response = await fetch(root.dataset.welcomeUrl, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: '{}',
                });
                if (!response.ok) return false;
                return (await response.json()).show_welcome === true;
            } catch (error) { return false; }
        }

        function focusTools() {
            document.getElementById('icSpeedDialTrigger')?.focus({ preventScroll: true });
        }

        function showManually() {
            introPending = false;
            claimWelcome();
            open(progress.status === 'completed' || progress.status === 'new' ? 'invite' : 'resume');
        }

        function save() {
            try { if (storage) storage.setItem(storageKey, JSON.stringify(progress)); }
            catch (error) { storage = null; }
            root.querySelector('[data-guide-storage]').hidden = Boolean(storage);
        }

        function visible(element) {
            return element && !element.hidden && element.getBoundingClientRect().width > 0
                && element.getBoundingClientRect().height > 0 && getComputedStyle(element).visibility !== 'hidden';
        }

        function blockingDialog() {
            return Array.from(document.querySelectorAll('#termsModalOverlay, #idpPasswordSetupModalOverlay, .modal.show, .swal2-container'))
                .some(element => visible(element) && !(mode === 'step' && progress.step === 2 && element.id === 'addMoaModal'));
        }

        function facts() {
            return {
                saved: document.querySelector('[data-tour-target="ojt"]')?.dataset.tourSaved === '1',
                joined: document.querySelector('[data-tour-target="class"]')?.dataset.tourJoined === '1',
                moa: document.querySelector('[data-tour-target="moa"]')?.dataset.tourSaved === '1',
                dirty,
            };
        }

        function findTarget() {
            if (mode !== 'step' || !onStepPage() || progress.step === 6) return null;
            if (progress.step === 2) {
                const dialog = document.querySelector('#addMoaModal.show .modal-dialog');
                if (visible(dialog)) return dialog;
                if (facts().moa) return document.querySelector('#moaTable')?.closest('.table-card') || document.querySelector('[data-tour-target="moa"]');
                if (!facts().moa) {
                    const button = document.querySelector('[data-bs-target="#addMoaModal"]');
                    if (visible(button) && !button.disabled) return button;
                }
            }
            return document.querySelector('[data-tour-target="' + steps[progress.step].target + '"]');
        }

        function rectangle(element, left, top, width, height) {
            Object.assign(element.style, { left: left + 'px', top: top + 'px', width: Math.max(0, width) + 'px', height: Math.max(0, height) + 'px' });
        }

        function position() {
            const width = global.innerWidth;
            const height = global.innerHeight;
            const bounds = visible(target) ? target.getBoundingClientRect() : null;
            const hasHole = bounds && bounds.bottom > 0 && bounds.top < height && bounds.right > 0 && bounds.left < width;
            const left = hasHole ? Math.max(0, bounds.left - 7) : 0;
            const top = hasHole ? Math.max(0, bounds.top - 7) : 0;
            const right = hasHole ? Math.min(width, bounds.right + 7) : 0;
            const bottom = hasHole ? Math.min(height, bounds.bottom + 7) : 0;
            rectangle(root.querySelector('[data-guide-shade="top"]'), 0, 0, width, hasHole ? top : height);
            rectangle(root.querySelector('[data-guide-shade="left"]'), 0, top, left, bottom - top);
            rectangle(root.querySelector('[data-guide-shade="right"]'), right, top, hasHole ? width - right : 0, bottom - top);
            rectangle(root.querySelector('[data-guide-shade="bottom"]'), 0, bottom, width, hasHole ? height - bottom : 0);
            spotlight.hidden = !hasHole;
            centerBlock.hidden = !hasHole || interactive;
            if (hasHole) {
                rectangle(spotlight, left, top, right - left, bottom - top);
                rectangle(centerBlock, left, top, right - left, bottom - top);
            }
            panel.classList.toggle('is-centered', !hasHole);
            panel.style.removeProperty('top');
            panel.style.removeProperty('bottom');
            if (hasHole) {
                const panelHeight = panel.getBoundingClientRect().height;
                if (height - bottom > panelHeight + 28) panel.style.top = (bottom + 14) + 'px';
                else if (top > panelHeight + 28) panel.style.top = (top - panelHeight - 14) + 'px';
                else panel.style.bottom = '14px';
            }
        }

        function refresh() {
            refreshPending = false;
            const blocked = blockingDialog();
            if (introPending && !blocked && !mode) {
                introPending = false;
                claimWelcome().then(show => {
                    if (show && !mode) {
                        progress.status = 'paused';
                        save();
                        open('invite');
                    }
                });
            }
            const tutorialButton = document.getElementById('icBtnStudentTutorial');
            if (tutorialButton) tutorialButton.title = progress.status === 'completed' ? 'Replay Student Tutorial with Bud' : 'Student Tutorial with Bud';
            if (!mode) { layer.hidden = true; return; }
            layer.hidden = blocked;
            if (blocked) return;
            target = findTarget();
            interactive = mode === 'step' && Boolean(steps[progress.step].interactive) && !(progress.step === 2 && facts().moa);
            if (mode === 'step') {
                primary.disabled = !canContinue(progress.step, facts(), confirmed) || (progress.step < 6 && !visible(target));
                let message = '';
                if (progress.step < 6 && !visible(target)) message = 'This section is not available yet. Pause and check the page prerequisites, or go back to the previous step.';
                else if (progress.step === 0 && (!facts().saved || dirty)) message = 'No company yet? Choose Skip for now and continue to browse MOAs. When you have a confirmed placement, save your actual OJT information before starting. If you edited this form, save it before choosing Next; skipping does not save your changes.';
                else if (progress.step === 1) message = facts().joined
                    ? 'Verify that this class is correct before choosing Next. If your next-semester professor is not confirmed, you can skip for now—but return to the Class page as soon as assignments are announced.'
                    : 'No confirmed professor or class yet? Choose “Skip for now.” You must come back to the Class page, choose your professor, and join the correct class once assignments are announced. Skipping only defers this tutorial step.';
                else if (progress.step === 2) message = facts().moa ? 'An MOA file is already linked to your account. Check its actual approval status on this page.' : 'Upload when ready, or choose “Skip for now.” Skipping does not waive the MOA requirement.';
                else if (progress.step >= 3 && progress.step < 6) message = 'Look around the highlighted section. Submitting anything is not required in this explanation step.';
                else if (progress.step === 6) message = completionReminders(progress);
                hint.textContent = message;
                hint.hidden = !message;
                confirmation.disabled = progress.step === 0 ? !facts().saved || dirty : progress.step === 1 ? !facts().joined : false;
            }
            position();
        }

        function scheduleRefresh() {
            if (!refreshPending) { refreshPending = true; requestAnimationFrame(refresh); }
        }

        function open(nextMode) {
            if (!mode) previousFocus = document.activeElement;
            mode = nextMode;
            panel.classList.remove('is-minimized');
            minimize.setAttribute('aria-expanded', 'true');
            minimize.setAttribute('aria-label', 'Minimize instructions');
            minimize.textContent = '−';
            confirmed = false;
            confirmation.checked = false;
            confirmationWrap.hidden = mode !== 'step' || !steps[progress.step].confirm;
            root.querySelector('[data-guide-confirm-label]').textContent = steps[progress.step].confirm || '';
            back.hidden = mode !== 'step' || progress.step === 0 || progress.step === 6;
            skip.hidden = mode === 'step' && ![0, 1, 2].includes(progress.step);
            skip.textContent = mode === 'step' ? 'Skip for now' : 'Skip tutorial';
            primary.disabled = false;
            hint.hidden = true;
            if (mode === 'step') {
                title.textContent = steps[progress.step].title;
                description.textContent = progress.step === 2 && facts().moa
                    ? 'An MOA file is already linked to your account, so you do not need to upload it again for this guide. Review the linked record and check its real approval or correction status on this page.'
                    : steps[progress.step].text;
                primary.textContent = progress.step === 6 ? 'Finish guide' : 'Next';
            } else {
                title.textContent = mode === 'resume' ? 'Let’s pick up where we left off' : progress.status === 'completed' ? 'Shall we take another look?' : 'Hi, I’m Bud, your OJT Buddy!';
                description.textContent = mode === 'resume' ? 'I can continue from your saved guide step. Your actual information and submissions stay unchanged.' : 'I’ll guide you through OJT information, your class, MOA, requirements, evaluation, and your completion certificate. You can skip this tutorial and find me again in + Tools → Student Tutorial.';
                primary.textContent = mode === 'resume' ? 'Resume guide' : progress.status === 'completed' ? 'Replay guide' : 'Start guide';
            }
            const amount = mode === 'step' ? Math.min(progress.step, 6) : 0;
            root.querySelector('[data-guide-counter]').textContent = mode === 'step' ? progress.step === 6 ? 'WALKTHROUGH COMPLETE' : 'STEP ' + (progress.step + 1) + ' OF 6' : 'YOUR GUIDED FIRST STEPS';
            meter.setAttribute('aria-valuenow', String(amount));
            meter.querySelector('span').style.width = (amount / 6 * 100) + '%';
            const pose = mode !== 'step' ? 'bud_waving.png' : progress.step === 6 ? 'bud_celebrate.png' : 'bud_pointing.png';
            root.querySelector('[data-guide-bud]').src = new URL(pose, root.dataset.budBase).href;
            root.querySelector('[data-guide-bud-message]').textContent = mode !== 'step'
                ? 'One step at a time. I’m here to help you get started.'
                : progress.step === 6 ? 'Nice work exploring! Remember to check your actual submission and approval statuses.'
                : ['Let’s start with your company and internship details.', 'Let’s make sure you’re learning with the right class.', 'Your MOA isn’t ready yet? That’s okay—we can come back later.', 'Here’s where you’ll keep track of your required documents.', 'I’ll show you how the supervisor evaluation works—no need to send anything now.', 'This is for the end of your OJT. You don’t need a certificate yet.'][progress.step];
            refresh();
            if (mode === 'step' && visible(target)) target.scrollIntoView({ block: 'start', behavior: 'instant' });
            scheduleRefresh();
            if (!layer.hidden) panel.focus({ preventScroll: true });
        }

        function pause() {
            if (progress.status !== 'completed') progress.status = 'paused';
            save();
            mode = null;
            target = null;
            refresh();
            if (visible(previousFocus) && previousFocus !== document.body) previousFocus.focus({ preventScroll: true });
            else focusTools();
        }

        function goToStep() {
            progress.status = 'active';
            rememberActiveLogin();
            save();
            if (!onStepPage()) global.location.assign(new URL(steps[progress.step].path.replace(/^\//, ''), base).href);
            else open('step');
        }

        root.addEventListener('click', event => {
            const button = event.target.closest('[data-guide-action]');
            if (!button || button.disabled) return;
            const action = button.dataset.guideAction;
            if (action === 'pause') pause();
            else if (action === 'minimize') {
                const minimized = panel.classList.toggle('is-minimized');
                minimize.setAttribute('aria-expanded', String(!minimized));
                minimize.setAttribute('aria-label', minimized ? 'Expand instructions' : 'Minimize instructions');
                minimize.textContent = minimized ? '+' : '−';
                scheduleRefresh();
            } else if (action === 'back') { progress.step--; goToStep(); }
            else if (action === 'skip') {
                if (mode !== 'step') pause();
                else if ([0, 1, 2].includes(progress.step)) { progress = deferStep(progress); goToStep(); }
            } else if (action === 'next') {
                if (mode === 'invite') { progress = freshProgress(); goToStep(); }
                else if (mode === 'resume') goToStep();
                else if (progress.step === 6) {
                    progress.status = 'completed';
                    save();
                    mode = null;
                    refresh();
                    focusTools();
                } else if (canContinue(progress.step, facts(), confirmed) && visible(target)) {
                    progress = advanceStep(progress);
                    goToStep();
                }
            }
        });

        confirmation.addEventListener('change', () => { confirmed = confirmation.checked; refresh(); });
        document.addEventListener('input', event => {
            if (event.target.closest('[data-tour-target="ojt"]')) { dirty = true; confirmed = false; confirmation.checked = false; scheduleRefresh(); }
        });
        document.addEventListener('change', event => {
            if (event.target.closest('[data-tour-target="ojt"]')) { dirty = true; confirmed = false; confirmation.checked = false; scheduleRefresh(); }
        });
        const allowed = element => root.contains(element) || (interactive && target && target.contains(element));
        for (const eventName of ['click', 'pointerdown']) {
            global.addEventListener(eventName, event => {
                if (mode && blockingDialog()) { refresh(); return; }
                if (mode && !layer.hidden && !allowed(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); }
            }, true);
        }
        document.addEventListener('focusin', event => {
            if (mode) refresh();
            if (!mode || layer.hidden) return;
            if (!allowed(event.target)) panel.focus({ preventScroll: true });
            else if (global.innerWidth <= 700 && interactive && target?.contains(event.target) && event.target.matches('input, select, textarea')) {
                panel.classList.add('is-minimized');
                minimize.setAttribute('aria-expanded', 'false');
                minimize.setAttribute('aria-label', 'Expand instructions');
                minimize.textContent = '+';
                scheduleRefresh();
            }
        });
        document.addEventListener('keydown', event => {
            if (mode && blockingDialog()) { refresh(); return; }
            if (!mode || layer.hidden) return;
            if (event.key === 'Escape') { event.preventDefault(); event.stopImmediatePropagation(); pause(); }
            else if (event.key === 'Tab') {
                const controls = Array.from(document.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]'))
                    .filter(element => visible(element) && !element.disabled && !element.closest('[disabled]') && allowed(element) && !element.closest('[hidden]'));
                const index = controls.indexOf(document.activeElement);
                if (controls.length && (index === -1 || (!event.shiftKey && index === controls.length - 1) || (event.shiftKey && index === 0))) {
                    event.preventDefault();
                    controls[event.shiftKey ? controls.length - 1 : 0].focus();
                }
            } else if (!allowed(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); }
        }, true);
        global.addEventListener('scroll', scheduleRefresh, true);
        global.addEventListener('resize', scheduleRefresh);
        global.visualViewport?.addEventListener('resize', scheduleRefresh);
        document.addEventListener('visibilitychange', scheduleRefresh);
        global.addEventListener('internconnect:open-student-guide', showManually);
        setInterval(refresh, 400);
        save();
        if (manualRequest) {
            const url = new URL(global.location.href);
            url.searchParams.delete('setup-guide');
            global.history.replaceState(null, '', url.pathname + url.search + url.hash);
            showManually();
        } else if (progress.status === 'active') open(onStepPage() ? 'step' : 'resume');
        else refresh();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})(typeof window !== 'undefined' ? window : globalThis);
