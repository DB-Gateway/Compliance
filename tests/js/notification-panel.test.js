import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

const template = readFileSync(new URL('../../resources/views/layouts/notifications-popup.blade.php', import.meta.url), 'utf8');
const script = template.split('<script>')[1].split('</script>')[0]
    .replace(/@json\(route\('([^']+)'\)\)/g, '"$1"');

function openPage(login, storage, unreadIds, browser = {}) {
    const elements = new Map();
    const handlers = {};
    const element = () => ({
        hidden: true, dataset: {}, style: {},
        addEventListener() {}, setAttribute() {}, removeAttribute() {}, replaceChildren() {}, append() {}, focus() {},
    });
    let poll;
    const document = {
        visibilityState: 'visible',
        getElementById(id) {
            if (!elements.has(id)) elements.set(id, element());
            return elements.get(id);
        },
        createElement: element, createDocumentFragment: element,
        addEventListener(name, callback) { handlers[name] = callback; },
    };
    document.getElementById('gw-notifications').dataset.sessionKey = login;
    vm.runInNewContext(script, {
        document, AbortController, setTimeout, clearTimeout,
        window: { ...browser, setInterval(callback) { poll = callback; } },
        sessionStorage: { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) },
        fetch: async () => {
            browser.onRequest?.();
            return { ok: true, json: async () => ({
                unread: unreadIds.length, notifications: unreadIds.map(id => ({ id, is_unread: true })),
            }) };
        },
    });
    handlers.DOMContentLoaded();
    return {
        panel: elements.get('gw-notification-panel'),
        dismiss: () => handlers.keydown({ key: 'Escape' }),
        refresh: () => poll(),
    };
}

const settle = () => new Promise(resolve => setImmediate(resolve));

test('periodic refresh shares new arrivals within a login, but never across logins', async () => {
    const channels = [];
    let requests = 0;
    const browser = {
        onRequest() { requests++; },
        BroadcastChannel: class {
            constructor(name) { this.name = name; channels.push(this); }
            postMessage(data) {
                for (const peer of channels) {
                    if (peer !== this && peer.name === this.name) peer.onmessage({ data });
                }
            }
        },
        navigator: { locks: { request: async (_name, _options, task) => task({}) } },
    };
    const ids = [];
    const first = openPage('one', new Map(), ids, browser);
    const second = openPage('one', new Map(), ids, browser);
    const other = openPage('two', new Map(), [], browser);
    await settle();
    assert.equal(requests, 3);
    ids.push('arrival');
    first.refresh();
    await settle();
    second.refresh();
    await settle();
    assert.equal(requests, 4);
    assert.equal(second.panel.hidden, false);
    assert.equal(other.panel.hidden, true);
});

test('unread notifications open on login and on arrival, once per tab and login', async () => {
    const storage = new Map();
    const ids = [];
    let page = openPage('login-one', storage, ids);
    await settle();
    assert.equal(page.panel.hidden, true);
    ids.push('first');
    page.refresh();
    await settle();
    assert.equal(page.panel.hidden, false);
    page.dismiss();
    page.refresh();
    await settle();
    assert.equal(page.panel.hidden, true);
    page = openPage('login-one', storage, ids);
    await settle();
    assert.equal(page.panel.hidden, true);
    ids[0] = 'second';
    page.refresh();
    await settle();
    assert.equal(page.panel.hidden, false);
    page = openPage('login-two', storage, ids);
    await settle();
    assert.equal(page.panel.hidden, false);
});
