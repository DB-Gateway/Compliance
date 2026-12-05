import assert from 'node:assert/strict';
import test from 'node:test';
import { initAuditLogs } from '../../resources/js/ui/audit-logs.js';
import { initUiDialogs } from '../../resources/js/ui/dialog.js';

test('audit reference feedback follows modern and legacy clipboard results', async (t) => {
    const document = new EventTarget();
    const drawer = new EventTarget();
    const status = { textContent: '' };
    const label = { textContent: 'Copy Ref' };
    let clickHandler;
    let fallbackResult;
    document.getElementById = () => drawer;
    document.querySelectorAll = () => [];
    document.addEventListener = (type, handler) => { clickHandler ??= handler; };
    document.execCommand = () => fallbackResult;
    document.createElement = () => ({ style: {}, setAttribute() {}, select() {}, remove() {} });
    drawer.querySelector = () => status;
    drawer.appendChild = () => {};
    // The copy button's result event bubbles to this drawer in the browser.
    drawer.closest = () => true;
    const button = {
        dataset: {},
        closest: selector => selector === 'dialog' ? drawer : button,
        getAttribute: () => 'AUD-000001',
        querySelector: () => label,
        dispatchEvent: event => drawer.dispatchEvent(event),
    };
    const oldClipboard = Object.getOwnPropertyDescriptor(navigator, 'clipboard');
    globalThis.document = document;
    globalThis.window = { setTimeout() {} };
    t.after(() => {
        delete globalThis.document;
        delete globalThis.window;
        if (oldClipboard) Object.defineProperty(navigator, 'clipboard', oldClipboard);
        else delete navigator.clipboard;
    });
    initUiDialogs();
    initAuditLogs();

    for (const modern of [true, false]) {
        for (const success of [true, false]) {
            fallbackResult = success;
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: modern ? { async writeText() { if (!success) throw Error('Access denied'); } } : undefined,
            });
            await clickHandler({ target: button });
            assert.equal(label.textContent, success ? 'Copied!' : 'Copy failed');
            assert.equal(status.textContent, success ? 'Copied AUD-000001 to clipboard.' : 'Could not copy AUD-000001 to clipboard.');
        }
    }
});
