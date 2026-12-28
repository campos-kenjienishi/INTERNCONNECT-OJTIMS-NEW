const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const { spawn } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const publicRoot = path.join(root, 'public');
const shellSource = fs.readFileSync(path.join(root, 'resources/views/professor/setup-tour.blade.php'), 'utf8');
const shell = shellSource.slice(shellSource.indexOf('<div id="professorSetupGuide"'), shellSource.lastIndexOf('<script'));

test('professor guide welcome, interaction gates, deferred setup, replay and mobile layout', { timeout: 90000 }, async () => {
    let welcomed = false;
    let welcomeCalls = 0;
    let loginKey = 'login-one';
    const server = http.createServer((request, response) => {
        const pathname = new URL(request.url, 'http://localhost').pathname;
        if (pathname === '/professor/setup-guide/welcome') {
            welcomeCalls++;
            response.setHeader('Content-Type', 'application/json');
            response.end(JSON.stringify({ show_welcome: !welcomed }));
            welcomed = true;
            return;
        }
        if (pathname.startsWith('/professor/')) {
            const base = `http://127.0.0.1:${server.address().port}`;
            const isHome = pathname === '/professor/home';
            const markup = shell.replace(/<div id="professorSetupGuide"[^>]*>/, `<div id="professorSetupGuide" data-professor-id="42" data-base-url="${base}" data-login-key="${loginKey}" data-welcome-eligible="${isHome && !welcomed ? '1' : '0'}" data-welcome-url="${base}/professor/setup-guide/welcome" data-bud-base="${base}/images/mascot/" data-csrf-token="test">`).replace(/\{\{[^}]+\}\}/g, '');
            response.setHeader('Content-Type', 'text/html; charset=utf-8');
            response.end(`<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/student/setup-tour.css"><style>body{margin:0;padding:20px;font-family:Arial;background:#f7f8fa}main{max-width:1000px;margin:auto}section{background:white;padding:20px;border:1px solid #ddd;margin:20px 0}button,input{padding:12px}#termsModalOverlay{position:fixed;inset:0;background:white;z-index:9999}.modal:not(.show){display:none}</style></head><body>
                ${isHome && !welcomed ? '<div id="termsModalOverlay">Terms take priority</div>' : ''}
                <button id="outside" onclick="window.outsideClicks++">Outside target</button><button id="icSpeedDialTrigger">Tools</button>
                <main><h1>Professor workspace</h1>
                <section data-professor-guide="class" data-guide-saved="1"><h2>Classes</h2><button id="open-class" onclick="document.querySelector('#addRoomModal').classList.add('show')">Add New Class</button><div data-professor-guide="enrollment"><p>Pending requests, class students, templates and announcements</p></div></section>
                <section data-professor-guide="categories" data-guide-saved="0"><h2>File categories</h2><button>Add File Category</button></section>
                <section data-professor-guide="template" data-guide-saved="1"><h2>Evaluation template</h2><form><input name="title" value="OJT Evaluation"><button type="button">Save Template Changes</button></form></section>
                <section data-professor-guide="requirements">Requirement status by class</section><section data-professor-guide="evaluations">Evaluation status by class</section><section data-professor-guide="certificates">Certificate submissions</section></main>
                <div id="addRoomModal" class="modal"><div class="modal-dialog"><form><label>Class name<input id="class-name" name="room"></label><button type="button" id="cancel-class" onclick="document.querySelector('#addRoomModal').classList.remove('show')">Cancel</button></form></div></div>
                ${markup}<script>window.outsideClicks=0</script><script src="/js/professor/setup-tour.js"></script></body></html>`);
            return;
        }
        const filename = path.resolve(publicRoot, '.' + pathname);
        if (!filename.startsWith(publicRoot + path.sep) || !fs.existsSync(filename) || !fs.statSync(filename).isFile()) {
            response.writeHead(404).end();
            return;
        }
        response.setHeader('Content-Type', filename.endsWith('.css') ? 'text/css' : filename.endsWith('.js') ? 'application/javascript' : 'image/png');
        fs.createReadStream(filename).pipe(response);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'internconnect-professor-guide-'));
    const browser = spawn(process.env.CHROME_BIN || 'C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--no-first-run', '--disable-extensions', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true });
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
        const waitFor = async expression => {
            for (let attempt = 0; attempt < 100; attempt++) {
                try { if (await evaluate(expression)) return; } catch (error) {}
                await new Promise(resolve => setTimeout(resolve, 70));
            }
            throw Error('Condition did not become true: ' + expression);
        };
        const click = action => evaluate(`document.querySelector('#professorSetupGuide [data-guide-action="${action}"]').click()`);
        const ready = () => waitFor('document.querySelector("#professorSetupGuide")?.dataset.initialized === "true"');
        const onStep = step => waitFor(`JSON.parse(localStorage.getItem('internconnect.professor-setup.v1.42')).step === ${step} && document.querySelector('#professorSetupGuide [data-guide-counter]')?.textContent.includes('${step === 7 ? 'WALKTHROUGH COMPLETE' : 'STEP ' + (step + 1) + ' OF 7'}')`);
        await command('Page.enable');
        await command('Runtime.enable');
        await command('Page.bringToFront');
        await command('Emulation.setFocusEmulationEnabled', { enabled: true });
        await command('Emulation.setDeviceMetricsOverride', { width: 375, height: 667, deviceScaleFactor: 1, mobile: false });
        await command('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/professor/home` });
        await ready();
        assert.equal(welcomeCalls, 0);
        await evaluate('document.querySelector("#termsModalOverlay").hidden=true');
        await waitFor('document.querySelector("#professorGuideTitle").textContent.includes("Bud")');
        assert.equal(welcomeCalls, 1);
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-layer]").hidden'), false);
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-hint]").hidden'), true);
        await click('skip');
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-layer]").hidden'), true);
        await command('Page.reload');
        await ready();
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-layer]").hidden'), true);
        assert.equal(welcomeCalls, 1);
        await evaluate('window.dispatchEvent(new CustomEvent("internconnect:open-professor-guide"))');
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-hint]").hidden'), true);
        await click('next');
        await onStep(0);
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-hint]").hidden'), false);
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-action=next]").disabled'), true);
        await evaluate('document.querySelector("#outside").click()');
        assert.equal(await evaluate('window.outsideClicks'), 0);
        await evaluate('document.querySelector("#open-class").click();document.querySelector("#class-name").focus()');
        assert.equal(await evaluate('document.activeElement.id'), 'class-name');
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide .setup-guide-panel").classList.contains("is-minimized")'), true);
        await evaluate('document.querySelector("#cancel-class").click()');
        await click('minimize');
        await evaluate('document.querySelector("#professorSetupGuide [data-guide-confirm]").click()');
        await click('next');
        await onStep(1);
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-confirm]").disabled'), true);
        await click('skip');
        await onStep(2);
        await evaluate('const input=document.querySelector("[data-professor-guide=template] input");input.value="Unsaved";input.dispatchEvent(new Event("input",{bubbles:true}))');
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-action=next]").disabled'), true);
        await command('Page.reload');
        await ready();
        await onStep(2);
        await evaluate('document.querySelector("#professorSetupGuide [data-guide-confirm]").click()');
        const output = path.join(root, 'storage/app/testing/professor-guide');
        fs.mkdirSync(output, { recursive: true });
        for (const width of [320, 375, 1440]) {
            await command('Emulation.setDeviceMetricsOverride', { width, height: 800, deviceScaleFactor: 1, mobile: false });
            await evaluate('window.dispatchEvent(new Event("resize"))');
            assert.equal(await evaluate('document.querySelector("#professorSetupGuide .setup-guide-panel").getBoundingClientRect().width <= innerWidth'), true);
            assert.equal(await evaluate('document.querySelector("#professorSetupGuide .setup-guide-panel").getBoundingClientRect().left >= 0'), true);
            assert.equal(await evaluate('document.querySelector("#professorSetupGuide .setup-guide-panel").getBoundingClientRect().right <= document.documentElement.clientWidth'), true);
            const screenshot = await command('Page.captureScreenshot', { format: 'png' });
            fs.writeFileSync(path.join(output, `Professor-Guide-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        }
        await click('next');
        await onStep(3);
        await evaluate('document.querySelector("#open-class").click()');
        assert.equal(await evaluate('document.querySelector("#addRoomModal").classList.contains("show")'), false);
        for (const step of [4, 5, 6, 7]) { await click('next'); await onStep(step); }
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-hint]").textContent.includes("Set up file categories")'), true);
        await click('next');
        assert.equal(await evaluate('JSON.parse(localStorage.getItem("internconnect.professor-setup.v1.42")).status'), 'completed');
        await evaluate('window.dispatchEvent(new CustomEvent("internconnect:open-professor-guide"))');
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-hint]").hidden'), true);
        await click('next');
        await onStep(0);
        loginKey = 'login-two';
        await command('Page.reload');
        await ready();
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-layer]").hidden'), true);
        assert.equal(await evaluate('JSON.parse(localStorage.getItem("internconnect.professor-setup.v1.42")).status'), 'paused');
        await evaluate('window.dispatchEvent(new CustomEvent("internconnect:open-professor-guide"))');
        await command('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        assert.equal(await evaluate('document.querySelector("#professorSetupGuide [data-guide-layer]").hidden'), true);
        assert.deepEqual(errors, []);
    } finally {
        socket?.close();
        browser.kill();
        server.closeAllConnections();
        await new Promise(resolve => server.close(resolve));
    }
});
