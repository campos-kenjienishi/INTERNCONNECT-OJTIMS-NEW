(function () {
    'use strict';
    const pending = new WeakSet();
    const approved = new WeakMap();

    function fingerprint(form) {
        const file = form.querySelector('input[type="file"]')?.files?.[0];
        return JSON.stringify([
            form.elements.company_name.value.trim(), form.action,
            file?.name, file?.size, file?.lastModified,
        ]);
    }

    async function confirmUpload(title, text, buttonText) {
        if (!window.Swal) return window.confirm(title + '\n\n' + text);
        const result = await window.Swal.fire({
            title, text, icon: 'warning',
            showCancelButton: true,
            confirmButtonText: buttonText,
            cancelButtonText: 'Go Back & Review',
            confirmButtonColor: '#991b1b',
            focusCancel: true,
            allowOutsideClick: false,
            allowEscapeKey: false,
        });
        return result.isConfirmed;
    }

    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('form[data-moa-duplicate-check]');
        if (!form || event.defaultPrevented) return;
        const signature = fingerprint(form);
        if (approved.get(form) === signature) {
            approved.delete(form);
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (pending.has(form) || !form.reportValidity()) return;
        pending.add(form);
        const submitter = event.submitter;
        const wasDisabled = submitter?.disabled;
        const buttonHtml = submitter?.tagName === 'BUTTON' ? submitter.innerHTML : null;
        if (submitter) submitter.disabled = true;
        if (buttonHtml !== null) submitter.textContent = 'Checking existing MOAs…';
        form.setAttribute('aria-busy', 'true');
        const controller = new AbortController();
        const timeout = setTimeout(function () { controller.abort(); }, 8000);
        let proceed = false;

        try {
            const response = await fetch(form.dataset.moaDuplicateCheck, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
                body: JSON.stringify({ company_name: form.elements.company_name.value.trim() }),
            });
            if (!response.ok) throw new Error('Duplicate check unavailable');
            const result = await response.json();
            if (typeof result.possible_duplicate !== 'boolean') throw new Error('Unexpected duplicate check response');
            clearTimeout(timeout);
            proceed = !result.possible_duplicate || await confirmUpload(
                'A similar MOA may already exist',
                'The system found an MOA under the same or an equivalent company name. Please check that you are not uploading the same agreement again. Different departments may have separate MOAs. If this is a different agreement, you can still upload it.',
                'Upload Anyway'
            );
        } catch (error) {
            proceed = await confirmUpload(
                'Could not check for an existing MOA',
                'The duplicate-name check is temporarily unavailable. You can go back and review the existing MOAs, or continue uploading. Normal file validation will still run.',
                'Continue Upload'
            );
        } finally {
            clearTimeout(timeout);
            pending.delete(form);
            form.removeAttribute('aria-busy');
            if (submitter) submitter.disabled = wasDisabled;
            if (buttonHtml !== null) submitter.innerHTML = buttonHtml;
        }

        if (proceed && fingerprint(form) === signature) {
            approved.set(form, signature);
            form.requestSubmit(submitter || undefined);
        }
    }, true);
})();
