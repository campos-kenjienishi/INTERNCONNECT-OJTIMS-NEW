const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const { spawn } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const publicRoot = path.join(root, 'public');
const fixture = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/css/dashboard-global.css"><link rel="stylesheet" href="/css/professor/class.css">
<link rel="stylesheet" href="/css/student_downloadablefile-responsive.css">
<link rel="stylesheet" href="/css/student/file.css"><link rel="stylesheet" href="/css/student/companies.css">
<link rel="stylesheet" href="/css/coordinator/reports-expired.css"><link rel="stylesheet" href="/css/report-print.css">
<link rel="stylesheet" href="/css/professor/requirement-status.css">
<link rel="stylesheet" href="/css/coordinator/upload.css">
<link rel="stylesheet" href="/css/completion-certificates.css"><link rel="stylesheet" href="/css/components/mobile-table-details.css">
<style>body{margin:0;padding:16px;font-family:Arial,sans-serif;background:#f8fafc}main{max-width:1000px;margin:auto}.table-card{padding:16px}h1{font-size:22px}td,th{padding:12px}table{width:100%;min-width:950px}#excluded{min-width:0}.modal{display:none}</style></head><body><main>
<h1>Professor mobile table preview</h1><p>Synthetic test records — no production information.</p>
<div class="table-responsive"><div class="dataTables_scroll"><div class="dataTables_scrollHead"><table><thead><tr><th>Program</th><th>Class Name</th><th>Semester</th><th>Needing Approval</th><th>Students List</th><th>Templates</th><th>Announcement</th><th>Action</th></tr></thead></table></div><div class="dataTables_scrollBody" style="overflow:auto"><table id="professor" data-mobile-layout="class"><thead><tr><th>Program</th><th>Class Name</th><th>Semester</th><th>Needing Approval</th><th>Students List</th><th>Templates</th><th>Announcement</th><th>Action</th></tr></thead><tbody>
<tr><td>BSIT</td><td>BSIT 4-1</td><td>2nd Semester</td><td><a href="#pending" class="btn-action btn-approval"><i aria-hidden="true">◉</i><span class="desktop-class-action-label">View</span><span class="mobile-class-action-label">Pending requests</span></a></td><td><button id="students-action" type="button" class="btn-action btn-students"><i aria-hidden="true">♟</i><span class="desktop-class-action-label">View</span><span class="mobile-class-action-label">Class students</span></button></td><td><button class="btn-action btn-template"><i aria-hidden="true">↑</i><span class="desktop-class-action-label">Upload</span><span class="mobile-class-action-label">Upload templates</span></button></td><td><button class="btn-action btn-announce"><i aria-hidden="true">➤</i><span class="desktop-class-action-label">Add</span><span class="mobile-class-action-label">Post announcement</span></button></td><td><div class="actions-cell"><button id="original-action" class="icon-action-btn btn-archive btn-unarchive-room" type="button">↶<span class="mobile-class-action-label">Restore class</span></button><button class="icon-action-btn btn-remove btn-remove-room" type="button">×<span class="mobile-class-action-label">Delete class</span></button></div><div id="moa-actions-source-test" hidden><button>Hidden remove MOA</button></div><div class="d-none" id="hidden-class-menu"><button>Hidden menu</button></div><div class="modal" id="nested-professor-modal"><div class="modal-dialog modal-template-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title"><span class="template-modal-heading">Room Templates<span class="template-modal-separator"> - </span><span class="template-modal-room">DOST LAB SY 2025–2026 Very Long Classroom Name</span></span></h5><button class="btn-close" aria-label="Close">×</button></div><div class="modal-body"><textarea>Announcement</textarea><select><option>BSIT</option></select><div class="template-list-header"><strong>Uploaded in this room</strong><div class="template-list-toolbar"><input style="width:240px" placeholder="Search templates"></div></div></div><div class="modal-footer"><button>Close</button><button>Upload Template</button></div></div></div></div></td></tr>
</tbody></table></div></div></div>
<div class="table-responsive"><table id="coordinator"><thead><tr><th>Student Name</th><th>School Year</th><th>Program</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<tr><td>&lt;img src=x onerror=alert(1)&gt;</td><td>2026–2027</td><td>Bachelor of Secondary Education major in English</td><td>Ongoing</td><td><button type="button">View</button></td></tr>
</tbody></table></div>
<div class="table-card"><div class="table-card-body"><div class="dataTables_scroll"><div class="dataTables_scrollBody" style="overflow:auto"><table id="fileTable"><thead><tr><th>Name</th><th>Date</th><th>Actions</th></tr></thead><tbody><tr><td style="background:#f3f3f3"><div class="file-name-cell"><div class="file-icon-wrap">PDF</div><div><div class="file-name-text">General document template</div></div></div></td><td>December 2026</td><td><div class="action-btn-group"><button class="btn btn-view">View</button><a class="btn btn-download" href="#download">Download</a></div></td></tr></tbody></table></div></div></div></div>
<div class="table-card-body"><div class="table-responsive"><table id="company"><thead><tr><th>Company</th><th>Contact</th><th>Year</th><th>Actions</th></tr></thead><tbody><tr><td class="company-name-cell" style="background:#eee"><div class="company-cell"><div class="company-avatar">A</div><div><div class="company-name-text">Alpha Centauri Garments Corporation</div><div class="company-sub">117 Mother Ignacia Quezon City <span>Linked</span></div></div></div></td><td>09175310010</td><td>2025–2026</td><td><div class="actions-cell"><button class="icon-action-btn" aria-label="Download">↓</button><button class="icon-action-btn" aria-label="Print">▣</button></div></td></tr></tbody></table></div></div>
<div class="table-responsive"><table id="student"><thead><tr><th>Requirement</th><th>File</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<tr><td>Resume</td><td>resume.pdf</td><td>Pending</td><td><button type="button">Download</button></td></tr>
</tbody></table></div>
<form id="original-form"><table id="selection"><thead><tr><th>Select</th><th>Student</th><th>Program</th></tr></thead><tbody><tr><td><input type="checkbox" name="student_ids[]" value="7"></td><td>Sample Student</td><td>BSIT</td></tr></tbody></table></form>
<div class="modal"><table id="nested-modal"><thead><tr><th>Student</th><th>Year</th><th>Status</th></tr></thead><tbody><tr><td>Hidden</td><td>2026</td><td>Ongoing</td></tr></tbody></table></div>
<div class="table-card"><table id="upload-templates" data-mobile-layout="templates"><thead><tr><th>Name</th><th>Date</th><th>Actions</th></tr></thead><tbody><tr><td>Template PDF</td><td>December 2026</td><td><div class="actions-wrap"><button class="btn-view"><i aria-hidden="true">◉</i> View</button><a class="btn-download" href="#download-template"><i aria-hidden="true">↓</i> Download</a><button class="btn-remove"><i aria-hidden="true">×</i> Remove</button></div></td></tr></tbody></table></div>
<table data-mobile-details="off" id="excluded"><thead><tr><th>Name</th><th>Year</th><th>Status</th></tr></thead><tbody><tr><td>Excluded</td><td>2026</td><td>Ongoing</td></tr></tbody></table>
<table id="requirement-status"><thead><tr><th>Student</th><th>Progress</th><th>Requirements</th><th>Approval Status</th></tr></thead><tbody><tr><td>Sample Student</td><td>85%</td><td><div class="requirement-menu-row"><button>View Submitted</button><button>View Missing</button></div><div class="print-requirement-lists"><div>SUBMITTED — Acceptance Letter</div></div></td><td>Approved 22</td></tr></tbody></table>
<table id="ratings" data-mobile-primary="Question" data-mobile-visible="Section,Score" data-mobile-no-details><thead><tr><th>Section</th><th>Question</th><th>Score</th></tr></thead><tbody><tr><td>Work Habits</td><td>Punctual</td><td>5 / 5</td></tr></tbody></table>
<table id="empty-actions"><thead><tr><th>Student</th><th>Status</th><th>Action</th></tr></thead><tbody><tr><td>Sample</td><td>Not sent</td><td>—</td></tr></tbody></table>
</main><script>history.replaceState(null,'','/professor/class');window.actionClicks=0;document.querySelector('#original-action').addEventListener('click',()=>window.actionClicks++);</script>
<script src="/js/components/mobile-table-details.js"></script><script src="/js/report-print.js"></script></body></html>`;

test('mobile details preserve original actions, selection, redraws, desktop and print layouts', { timeout: 90000 }, async context => {
    const server = http.createServer((request, response) => {
        const pathname = new URL(request.url, 'http://localhost').pathname;
        if (pathname === '/') {
            response.setHeader('Content-Type', 'text/html; charset=utf-8');
            response.end(fixture);
            return;
        }
        const filename = path.resolve(publicRoot, '.' + pathname);
        if (!filename.startsWith(publicRoot + path.sep) || !fs.existsSync(filename) || !fs.statSync(filename).isFile()) {
            response.writeHead(404).end();
            return;
        }
        response.setHeader('Content-Type', filename.endsWith('.css') ? 'text/css' : 'application/javascript');
        fs.createReadStream(filename).pipe(response);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'internconnect-mobile-test-'));
    const executable = process.env.CHROME_BIN || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    const browser = spawn(executable, ['--headless=new', '--no-first-run', '--disable-extensions', '--disable-background-networking', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true });
    let socket;
    try {
        const address = await new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(Error('Chrome startup timed out')), 20000);
            browser.on('error', error => { clearTimeout(timer); reject(error); });
            browser.stderr.on('data', data => {
                const match = String(data).match(/DevTools listening on (ws:\/\/\S+)/);
                if (match) { clearTimeout(timer); resolve(new URL(match[1])); }
            });
        });
        const targets = await (await fetch(`http://${address.host}/json/list`)).json();
        socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
        await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
        let sequence = 0;
        const pending = new Map();
        const errors = [];
        socket.addEventListener('message', ({ data }) => {
            const result = JSON.parse(data);
            if (result.method === 'Runtime.exceptionThrown') errors.push(result.params.exceptionDetails.text);
            const waiter = pending.get(result.id);
            if (!waiter) return;
            clearTimeout(waiter.timer);
            pending.delete(result.id);
            result.error ? waiter.reject(Error(JSON.stringify(result.error))) : waiter.resolve(result.result);
        });
        const command = (method, params = {}) => new Promise((resolve, reject) => {
            const identifier = ++sequence;
            const timer = setTimeout(() => { pending.delete(identifier); reject(Error(method + ' timed out')); }, 15000);
            pending.set(identifier, { resolve, reject, timer });
            socket.send(JSON.stringify({ id: identifier, method, params }));
        });
        const evaluate = async expression => {
            const result = await command('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
            if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails));
            return result.result.value;
        };
        await command('Page.enable');
        await command('Page.bringToFront');
        await command('Emulation.setFocusEmulationEnabled', { enabled: true });
        await command('Runtime.enable');
        await command('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: false });
        await command('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/` });
        for (let attempt = 0; attempt < 60; attempt++) {
            if (await evaluate('document.readyState === "complete" && !!window.MobileTableDetails')) break;
            await new Promise(resolve => setTimeout(resolve, 100));
        }
        await context.test('all roles use compact rows without replacing action nodes', async () => {
            for (const identifier of ['professor', 'coordinator', 'student']) {
                assert.equal(await evaluate(`document.querySelector('#${identifier} .mobile-table-details-button').getBoundingClientRect().height >= 44`), true);
                assert.equal(await evaluate(`getComputedStyle(document.querySelector('#${identifier} .mobile-table-details-button')).display`), 'flex');
                assert.equal(await evaluate(`document.querySelector('#${identifier}').scrollWidth <= document.querySelector('#${identifier}').clientWidth + 1`), true);
            }
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#students-action").closest("td")).display'), 'block');
            assert.equal(await evaluate('getComputedStyle(document.querySelector(".dataTables_scrollHead")).display'), 'none');
            assert.equal(await evaluate('getComputedStyle(document.querySelector(".dataTables_scrollBody")).overflowX'), 'visible');
            await evaluate('document.querySelector("#original-action").click()');
            assert.equal(await evaluate('window.actionClicks'), 1);
            assert.equal(await evaluate('document.querySelector("#nested-modal").classList.contains("mobile-details-table")'), false);
            assert.equal(await evaluate('document.querySelector("#excluded").classList.contains("mobile-details-table")'), false);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#moa-actions-source-test")).display'), 'none');
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#hidden-class-menu")).display'), 'none');
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#nested-professor-modal")).display'), 'none');
        });
        await context.test('dialog displays safe record text and restores focus', async () => {
            await evaluate('document.querySelector("#coordinator .mobile-table-details-button").click()');
            assert.equal(await evaluate('document.querySelector("dialog").open'), true);
            assert.equal(await evaluate('document.querySelector("dialog h2").textContent'), 'Record details');
            assert.equal(await evaluate('document.querySelector(".mobile-table-dialog-name").textContent'), '<img src=x onerror=alert(1)>');
            assert.equal(await evaluate('document.querySelectorAll("dialog img, dialog script, dialog input").length'), 0);
            assert.equal(await evaluate('document.querySelector("dialog").textContent.includes("major in English")'), true);
            await evaluate('document.querySelector(".mobile-table-dialog-close").click()');
            await new Promise(resolve => setTimeout(resolve, 80));
            assert.equal(await evaluate('document.activeElement.classList.contains("mobile-table-details-button")'), true);
        });
        await context.test('form checkboxes retain their original form and values', async () => {
            assert.equal(await evaluate('document.querySelector("#selection input").form.id'), 'original-form');
            await evaluate('document.querySelector("#selection input").click()');
            assert.equal(await evaluate('new FormData(document.querySelector("#original-form")).get("student_ids[]")'), '7');
        });
        await context.test('real file-table minimum widths and company headings are corrected', async () => {
            assert.equal(await evaluate('document.querySelector("#fileTable").getBoundingClientRect().width <= document.querySelector("#fileTable").parentElement.clientWidth'), true);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#fileTable td")).backgroundColor'), 'rgba(0, 0, 0, 0)');
            assert.equal(await evaluate('Math.abs(document.querySelector("#fileTable .btn-view").getBoundingClientRect().top - document.querySelector("#fileTable .btn-download").getBoundingClientRect().top) < 2'), true);
            await evaluate('document.querySelector("#company .mobile-table-details-button").click()');
            assert.equal(await evaluate('document.querySelector(".mobile-table-dialog-name").textContent'), 'Alpha Centauri Garments Corporation');
            assert.equal(await evaluate('document.querySelector("dialog dd").textContent.startsWith("A\\n")'), false);
            assert.equal(await evaluate('document.querySelector("dialog").textContent.includes("117 Mother Ignacia")'), true);
            await evaluate('document.querySelector(".mobile-table-dialog-close").click()');
        });
        await context.test('redrawn rows gain exactly one functional details button', async () => {
            await evaluate(`document.querySelector('#student tbody').innerHTML='<tr><td>Certificate</td><td>certificate.pdf</td><td>Approved</td><td><button>Download</button></td></tr>'`);
            await new Promise(resolve => setTimeout(resolve, 100));
            await evaluate('MobileTableDetails.refresh(); MobileTableDetails.refresh(); document.querySelector("#student .mobile-table-details-button").click()');
            assert.equal(await evaluate('document.querySelectorAll("#student .mobile-table-details-button").length'), 1);
            assert.equal(await evaluate('document.querySelector("dialog").textContent.includes("certificate.pdf")'), true);
            await command('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
            await command('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
            await new Promise(resolve => setTimeout(resolve, 80));
            assert.equal(await evaluate('document.querySelector("dialog").open'), false);
        });
        await context.test('report measurement and generated print previews keep real table cells', async () => {
            await evaluate(`(async () => { window.printTestMarkup = '<section class="report-print-page"><header>Sample report</header>' + document.querySelector('#company').outerHTML + '<footer>Page 1 of 1</footer></section>'; window.printTestResult = await ReportPrint.paginate(window.printTestMarkup); })()`);
            assert.equal(await evaluate('window.printTestResult.includes("mobile-details-table") || window.printTestResult.includes("mobile-table-identity")'), false);
            assert.equal(await evaluate('window.printTestResult.includes("Alpha Centauri")'), true);
            await evaluate(`const preview = document.createElement('div'); preview.id='print-area-wrapper'; preview.innerHTML=window.printTestResult; document.body.append(preview); MobileTableDetails.refresh();`);
            assert.equal(await evaluate('document.querySelectorAll("#print-area-wrapper .mobile-details-table, #print-area-wrapper .mobile-table-details-button").length'), 0);
        });
        await context.test('professor modal titles and template search fit without clipping', async () => {
            await evaluate('document.querySelector("#nested-professor-modal").classList.add("show")');
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#nested-professor-modal .btn-close")).flexGrow'), '0');
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#nested-professor-modal .modal-header")).flexShrink'), '0');
            assert.equal(await evaluate('document.querySelector("#nested-professor-modal .btn-close").getBoundingClientRect().right <= innerWidth'), true);
            assert.equal(await evaluate('document.querySelector("#nested-professor-modal .modal-content").scrollWidth <= document.querySelector("#nested-professor-modal .modal-content").clientWidth + 1'), true);
            await evaluate('document.querySelector("#nested-professor-modal").classList.remove("show")');
            assert.equal(await evaluate('document.querySelector("#company .mobile-table-primary").getBoundingClientRect().width > 250'), true);
        });
        await context.test('class actions have context and requirement lists stay print-only', async () => {
            assert.notEqual(await evaluate('getComputedStyle(document.querySelector(".mobile-class-action-label")).display'), 'none');
            assert.equal(await evaluate('document.querySelector("#professor .btn-approval .mobile-class-action-label").textContent'), 'Pending requests');
            assert.equal(await evaluate('document.querySelector("#original-action").getBoundingClientRect().width > 100'), true);
            assert.equal(await evaluate('Math.abs(document.querySelector("#professor .btn-approval").getBoundingClientRect().top - document.querySelector("#students-action").getBoundingClientRect().top) < 2'), true);
            assert.equal(await evaluate('getComputedStyle(document.querySelector(".print-requirement-lists")).display'), 'none');
            assert.equal(await evaluate('document.querySelectorAll("#empty-actions .mobile-table-actions").length'), 0);
        });
        await context.test('ratings show the question and score without a redundant dialog', async () => {
            assert.equal(await evaluate('document.querySelector("#ratings .mobile-table-primary").textContent.trim()'), 'Punctual');
            assert.equal(await evaluate('document.querySelectorAll("#ratings .mobile-table-details-button").length'), 0);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#ratings td:last-child")).display'), 'block');
        });
        await context.test('three class-management actions fit without breaking words', async () => {
            await evaluate(`const action=document.createElement('button');action.className='icon-action-btn btn-edit';action.innerHTML='<span class="mobile-class-action-label">Archive class</span>';document.querySelector('#professor .actions-cell').append(action);`);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor .actions-cell")).gridTemplateColumns.split(" ").length'), 3);
            assert.equal(await evaluate('Array.from(document.querySelectorAll("#professor .actions-cell button")).every(button => button.getBoundingClientRect().right <= button.parentElement.getBoundingClientRect().right + 1)'), true);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor .mobile-class-action-label")).wordBreak'), 'normal');
        });
        await context.test('professor header and page spacing fit the phone', async () => {
            await evaluate(`const sample=document.createElement('div');sample.id='professor-layout-test';sample.innerHTML='<div class="topbar"><span class="topbar-title">On-the-Job Training Information Management System</span></div><div class="main-content"><div class="page-content"><div class="stats-row"><div class="stat-card">Total Categories</div><div class="stat-card">Basic Requirements</div><div class="stat-card">Other Requirements</div></div></div></div>';document.body.append(sample);`);
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor-layout-test .topbar-title")).display'), 'none');
            assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor-layout-test .page-content")).marginTop'), '0px');
            assert.equal(await evaluate('document.querySelector("#professor-layout-test .stats-row").scrollWidth <= document.querySelector("#professor-layout-test .stats-row").clientWidth'), true);
            await evaluate('document.querySelector("#professor-layout-test").remove()');
        });
        const output = path.join(root, 'storage/app/testing/mobile-tables');
        fs.mkdirSync(output, { recursive: true });
        for (const width of [320, 375, 390, 768, 1440]) {
            await command('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false });
            await new Promise(resolve => setTimeout(resolve, 80));
            if (width < 768) {
                assert.equal(await evaluate('getComputedStyle(document.querySelector("#upload-templates .actions-wrap")).display'), 'grid');
                assert.equal(await evaluate('Array.from(document.querySelectorAll("#upload-templates .actions-wrap > *")).every(button => button.scrollWidth <= button.clientWidth + 1 && getComputedStyle(button).whiteSpace === "nowrap")'), true);
                assert.equal(await evaluate('Math.abs(document.querySelector("#upload-templates .btn-view").getBoundingClientRect().top - document.querySelector("#upload-templates .btn-download").getBoundingClientRect().top) < 2'), true);
                assert.equal(await evaluate('document.querySelector("#upload-templates .btn-remove").getBoundingClientRect().top >= document.querySelector("#upload-templates .btn-view").getBoundingClientRect().bottom'), true);
                assert.equal(await evaluate('document.querySelector("#professor").getBoundingClientRect().right <= innerWidth'), true);
                assert.equal(await evaluate('document.querySelector("#fileTable").scrollWidth <= document.querySelector("#fileTable").clientWidth + 1'), true);
                assert.equal(await evaluate('Array.from(document.querySelectorAll("#professor .mobile-table-actions > button, #professor .mobile-table-actions > a")).every(button => button.scrollWidth <= button.clientWidth + 1)'), true);
                assert.equal(await evaluate('Array.from(document.querySelectorAll("#professor .mobile-table-actions > button > .mobile-class-action-label, #professor .mobile-table-actions > a > .mobile-class-action-label")).every(label => label.scrollWidth <= label.clientWidth + 1)'), true);
            } else {
                assert.equal(await evaluate('getComputedStyle(document.querySelector("#upload-templates .actions-wrap")).display'), 'flex');
                assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor .mobile-table-details-button")).display'), 'none');
                assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor thead")).display'), 'table-header-group');
            }
            const screenshot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
            fs.writeFileSync(path.join(output, `Mobile-Tables-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        }
        await command('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: false });
        await evaluate('document.querySelector("#company .mobile-table-details-button").click()');
        const light = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        fs.writeFileSync(path.join(output, 'Mobile-Tables-Details-Light.png'), Buffer.from(light.data, 'base64'));
        await evaluate('document.querySelector(".mobile-table-dialog-close").click()');
        await evaluate('document.body.classList.add("dark-mode"); document.querySelector("#professor .mobile-table-details-button").click()');
        const dark = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        fs.writeFileSync(path.join(output, 'Mobile-Tables-Details-Dark.png'), Buffer.from(dark.data, 'base64'));
        await command('Emulation.setEmulatedMedia', { media: 'print' });
        assert.equal(await evaluate('getComputedStyle(document.querySelector(".print-requirement-lists")).display'), 'grid');
        assert.equal(await evaluate('getComputedStyle(document.querySelector("#professor thead")).display'), 'table-header-group');
        assert.equal(await evaluate('getComputedStyle(document.querySelector(".mobile-table-details-button")).display'), 'none');
        assert.deepEqual(errors, []);
    } finally {
        socket?.close();
        browser.kill();
        await new Promise(resolve => server.close(resolve));
    }
});
