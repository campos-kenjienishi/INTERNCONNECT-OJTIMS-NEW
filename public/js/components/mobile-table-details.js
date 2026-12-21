(function () {
    'use strict';

    if (window.MobileTableDetails) return;
    const media = window.matchMedia('(max-width: 767px)');
    const tables = new WeakSet();
    let dialog;
    let sourceButton;
    let scheduled = false;

    function labelsFor(table) {
        const heading = table.tHead;
        if (!heading || heading.rows.length !== 1) return [];
        return Array.from(heading.rows[0].cells).map(cell => cell.textContent.trim().replace(/\s+/g, ' '));
    }

    function readableText(cell) {
        const copy = cell.cloneNode(true);
        copy.querySelectorAll('button, input, select, textarea, script, style, iframe, .mobile-table-details-button, .company-avatar, .student-avatar, .user-avatar, .file-icon-wrap, [aria-hidden="true"], [hidden]').forEach(node => node.remove());
        copy.querySelectorAll('div, p, br, small, li').forEach(node => node.append(document.createTextNode('\n')));
        return copy.textContent.split('\n').map(line => line.trim().replace(/[\t ]+/g, ' ')).filter(Boolean).join('\n') || 'Not provided';
    }

    function identityText(cell) {
        const name = cell.querySelector('.company-name-text, .file-name-text, .room-name-text, .student-cell strong, .user-name, .name-text, strong');
        return name ? name.textContent.trim().replace(/\s+/g, ' ') : readableText(cell).split('\n')[0];
    }

    function closeDetails() {
        if (dialog?.open) dialog.close();
        if (sourceButton?.isConnected) sourceButton.focus({ preventScroll: true });
    }

    function createDialog() {
        if (dialog) return;
        dialog = document.createElement('dialog');
        dialog.className = 'mobile-table-dialog';
        dialog.setAttribute('aria-labelledby', 'mobile-table-dialog-title');
        const header = document.createElement('div');
        header.className = 'mobile-table-dialog-header';
        const title = document.createElement('h2');
        title.id = 'mobile-table-dialog-title';
        title.textContent = 'Record details';
        const heading = document.createElement('div');
        heading.className = 'mobile-table-dialog-heading';
        const name = document.createElement('p');
        name.className = 'mobile-table-dialog-name';
        heading.append(title, name);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'mobile-table-dialog-close';
        close.textContent = '×';
        close.setAttribute('aria-label', 'Close details');
        close.addEventListener('click', closeDetails);
        header.append(heading, close);
        const content = document.createElement('dl');
        content.className = 'mobile-table-dialog-fields';
        dialog.append(header, content);
        document.body.append(dialog);
        dialog.addEventListener('close', () => {
            if (sourceButton?.isConnected) sourceButton.focus({ preventScroll: true });
        });
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            closeDetails();
        });
        dialog.addEventListener('click', event => {
            const bounds = dialog.getBoundingClientRect();
            if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeDetails();
        });
    }

    function showDetails(table, row, primary, button) {
        createDialog();
        const labels = labelsFor(table);
        const content = dialog.querySelector('dl');
        content.replaceChildren();
        dialog.querySelector('.mobile-table-dialog-name').textContent = identityText(row.cells[primary]);
        Array.from(row.cells).forEach((cell, index) => {
            if (!labels[index] || cell.classList.contains('mobile-table-actions') || cell.classList.contains('mobile-table-control')) return;
            const field = document.createElement('div');
            const label = document.createElement('dt');
            label.textContent = labels[index];
            const value = document.createElement('dd');
            value.textContent = readableText(cell);
            field.append(label, value);
            content.append(field);
        });
        sourceButton = button;
        if (!dialog.open) dialog.showModal();
    }

    function enhance(table) {
        if (table.closest('.modal, dialog, [data-mobile-details-ignore], .print-preview, .report-print-measure, .report-print-page, #print-area-wrapper, #printArea, #printContent, .dataTables_scrollHead, .dataTables_scrollFoot') || table.dataset.mobileDetails === 'off') return;
        if (Array.from(table.querySelectorAll('tbody input[type="radio"], tbody textarea, tbody select')).some(control => !control.closest('.modal, dialog, [hidden]'))) return;
        const labels = labelsFor(table);
        if (labels.length < 3 || Array.from(table.tHead.rows[0].cells).some(cell => cell.colSpan > 1 || cell.rowSpan > 1)) return;
        let primary = labels.findIndex(label => /^(student( name)?|company( name)?|template name|class( name)?|requirement|category|name|document)$/i.test(label));
        if (table.dataset.mobilePrimary) primary = labels.indexOf(table.dataset.mobilePrimary);
        if (primary < 0) primary = labels.findIndex(label => label && !/^(select|actions?|review|status)$/i.test(label));
        if (primary < 0) return;
        table.classList.add('mobile-details-table');
        document.body.classList.add('mobile-table-page');
        const container = table.closest('.table-responsive, .table-wrapper, .table-container, .table-scroll, .table-scroll-wrapper, .ojt-lifecycle-table');
        if (container) container.classList.add('mobile-details-container');
        const scroll = table.closest('.dataTables_scroll');
        if (scroll) scroll.classList.add('mobile-details-scroll');
        const visible = (table.dataset.mobileVisible || '').split(',').map(label => label.trim());
        Array.from(table.tBodies).forEach(body => Array.from(body.rows).forEach(row => {
            if (row.cells.length !== labels.length || Array.from(row.cells).some(cell => cell.colSpan > 1 || cell.rowSpan > 1)) {
                row.classList.add('mobile-table-summary-row');
                return;
            }
            Array.from(row.cells).forEach((cell, index) => {
                cell.dataset.mobileLabel = labels[index];
                if (index === primary) cell.classList.add('mobile-table-primary');
                if (/^(.*\s)?status$/i.test(labels[index]) || /^(completion|progress)$/i.test(labels[index])) cell.classList.add('mobile-table-status');
                const actionable = Array.from(cell.querySelectorAll('button, a[href], [role="button"], input[type="submit"]')).some(control => !control.classList.contains('mobile-table-details-button') && !control.closest('.modal, dialog, [hidden], .d-none, .print-requirement-lists'));
                cell.classList.toggle('mobile-table-actions', index !== primary && actionable);
                cell.classList.toggle('mobile-table-context', index !== primary && visible.includes(labels[index]));
                if (cell.querySelector('input:not([type="hidden"]), select, textarea')) cell.classList.add('mobile-table-control');
            });
            if (!row.cells[primary].querySelector(':scope > .mobile-table-identity')) {
                const identity = document.createElement('div');
                identity.className = 'mobile-table-identity';
                Array.from(row.cells[primary].childNodes).filter(node => !node.classList?.contains('mobile-table-details-button')).forEach(node => identity.append(node));
                row.cells[primary].prepend(identity);
            }
            if (table.hasAttribute('data-mobile-no-details') || row.querySelector('.mobile-table-details-button')) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'mobile-table-details-button';
            button.setAttribute('aria-haspopup', 'dialog');
            button.setAttribute('aria-label', 'View details: ' + identityText(row.cells[primary]));
            row.cells[primary].append(button);
        }));
        if (tables.has(table)) return;
        tables.add(table);
        table.addEventListener('click', event => {
            const button = event.target.closest('.mobile-table-details-button');
            if (!button || !media.matches) return;
            event.preventDefault();
            event.stopPropagation();
            showDetails(table, button.closest('tr'), primary, button);
        });
        if (window.jQuery) window.jQuery(table).on('draw.dt.mobileDetails', () => {
            closeDetails();
            enhance(table);
        });
    }

    function refresh() {
        document.querySelectorAll('table').forEach(enhance);
    }

    function strip(root) {
        root.querySelectorAll('.mobile-table-details-button').forEach(button => button.remove());
        root.querySelectorAll('.mobile-table-identity').forEach(identity => identity.replaceWith(...identity.childNodes));
        [root, ...root.querySelectorAll('[class]')].forEach(node => {
            Array.from(node.classList).filter(name => name.startsWith('mobile-table-') || name.startsWith('mobile-details-')).forEach(name => node.classList.remove(name));
        });
    }

    function start() {
        if (window.location.pathname.startsWith('/professor')) document.body.classList.add('professor-mobile');
        refresh();
        new MutationObserver(changes => {
            if (scheduled || !changes.some(change => change.target.closest?.('table') || Array.from(change.addedNodes).some(node => node.nodeType === 1 && (node.matches('table') || node.querySelector('table'))))) return;
            scheduled = true;
            requestAnimationFrame(() => { scheduled = false; refresh(); });
        }).observe(document.body, { childList: true, subtree: true });
        media.addEventListener('change', () => { if (!media.matches) closeDetails(); });
    }

    window.MobileTableDetails = { refresh, strip };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
