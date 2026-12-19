document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('btnSyncGuisis');
    if (!button) return;
    let running = false;

    function escapeText(value) {
        const element = document.createElement('span');
        element.textContent = String(value ?? '');
        return element.innerHTML;
    }

    button.addEventListener('click', async function () {
        if (running) return;
        running = true;
        const helper = window.SyncAlert;
        const original = button.innerHTML;
        const beforeUnload = window.onbeforeunload;
        const totals = { processed: 0, profiles_updated: 0, profiles_unchanged: 0, profiles_failed: 0, fields_updated: 0, profiles_with_skipped_fields: 0 };
        const details = [];
        let totalStudents = 0;
        let confirmed = false;
        try {
            const confirmation = await helper.confirm({
                system: 'guisis', title: 'Sync Student Profiles from GuiSIS?',
                subtitle: 'Uses the same verified profile sync as the student Account Information page.',
                bullets: [
                    'Matches by verified student number; no name-only matching or UUID changes',
                    'Checks official programs and updates personal details, birthdates, addresses, and year/section',
                    'Applies the current school year and semester from Maintenance; class membership and history are kept',
                ],
                note: 'Students are processed in small batches. Completed changes are saved even if a later batch is interrupted.',
                confirmBtnText: 'Yes, Sync Student Profiles',
            });
            if (!confirmation.isConfirmed) return;
            button.disabled = true;
            window.onbeforeunload = function () { return 'Student profile sync is still running.'; };
            helper.loading({ system: 'guisis', title: 'Syncing Student Profiles...', subtitle: 'Checking verified profiles in small batches...', cautionText: 'Please keep this tab open until the summary appears.' });
            let afterId = 0;
            let throughId = null;
            let hasMore = true;
            while (hasMore) {
                const controller = new AbortController();
                const timer = setTimeout(function () { controller.abort(); }, 60000);
                let result;
                try {
                    const response = await fetch(window.studentsConfig.syncUsersGuisisUrl, {
                        method: 'POST', credentials: 'same-origin', signal: controller.signal,
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.studentsConfig.csrfToken },
                        body: JSON.stringify({ after_id: afterId, through_id: throughId }),
                    });
                    if (!response.ok) throw new Error('The sync request could not complete.');
                    result = await response.json();
                    if (!result.success || !result.summary || typeof result.has_more !== 'boolean'
                        || (result.has_more && result.next_after_id <= afterId)) throw new Error('Unexpected sync response.');
                } finally {
                    clearTimeout(timer);
                }
                for (const key of Object.keys(totals)) totals[key] += Number(result.summary[key] || 0);
                totalStudents = Number(result.summary.total_students || 0);
                for (const detail of result.summary.details || []) {
                    if (details.length < 50) details.push({ label: escapeText(detail.label), value: escapeText(detail.value) });
                }
                afterId = result.next_after_id;
                throughId = result.through_id;
                hasMore = result.has_more;
                button.textContent = 'Syncing ' + totals.processed + ' / ' + totalStudents;
                const subtitle = window.Swal?.getHtmlContainer()?.querySelector('.sync-modal-subtitle');
                if (subtitle) subtitle.textContent = totals.processed + ' of ' + totalStudents + ' profiles checked. ' + totals.profiles_updated + ' updated; ' + totals.profiles_failed + ' could not be synced.';
            }
            window.onbeforeunload = beforeUnload;
            const outcome = await helper.success({
                system: 'guisis',
                title: totals.profiles_failed || totals.profiles_with_skipped_fields ? 'Sync Finished — Review Needed' : 'Student Profile Sync Complete',
                subtitle: totals.processed + ' profiles checked: ' + totals.profiles_updated + ' updated, ' + totals.profiles_unchanged + ' unchanged, and ' + totals.profiles_failed + ' could not be synced.',
                stats: [
                    { label: 'Profiles Checked', value: totals.processed, colorClass: 'text-primary', iconType: 'primary', icon: 'fa-users' },
                    { label: 'Profiles Updated', value: totals.profiles_updated, colorClass: 'text-success', iconType: 'success', icon: 'fa-check-circle' },
                    { label: 'Unchanged', value: totals.profiles_unchanged, colorClass: 'text-secondary', iconType: 'neutral', icon: 'fa-minus-circle' },
                    { label: 'Could Not Sync', value: totals.profiles_failed, colorClass: 'text-warning', iconType: 'warning', icon: 'fa-exclamation-triangle' },
                ],
                syncedDetails: details, detailsTitle: 'Skipped Fields & Profiles — Up to 50 Notes', detailsCountLabel: 'review notes',
                confirmBtnText: 'Done & Refresh',
            });
            confirmed = outcome.isConfirmed;
        } catch (error) {
            window.onbeforeunload = beforeUnload;
            await helper.error({
                title: 'Student Profile Sync Interrupted',
                message: totals.processed + ' profiles were checked before the interruption. Completed changes remain saved. Refresh the list to review the latest status, then retry if needed. No automatic retry was made.',
            });
        } finally {
            window.onbeforeunload = beforeUnload;
            button.disabled = false;
            button.innerHTML = original;
            running = false;
        }
        if (confirmed) location.reload();
    });
});
