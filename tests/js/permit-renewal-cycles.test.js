import assert from 'node:assert/strict';
import test from 'node:test';
import { registerPermitsLicensesPrototype } from '../../resources/js/ui/permits-licenses-prototype.js';

test('renewal history survives duplicate legacy keys, refresh, and another cycle', () => {
    const base = 'rnw-dlr-test-fsic-draft';
    const dealer = { key: 'dlr-test', requirements: { fsic: { number: 'OLD', open_renewal_key: base } } };
    const legacy = { key: base, dealer_key: dealer.key, requirement_key: 'fsic' };
    const seed = {
        meta: { reference_date: '2026-12-01' }, companies: [], dealers: [dealer],
        requirement_catalog: { fsic: { label: 'FSIC' } },
        renewals: [{ ...legacy, status: 'Pending' }, { ...legacy, status: 'Completed' }],
    };
    let saved = JSON.stringify(seed);
    let currentUrl;
    globalThis.window = {
        localStorage: { getItem: () => saved, setItem: (_, value) => { saved = value; } },
        location: { href: 'https://example.test/renewals/start--dlr-test--fsic?back=index' },
        history: { replaceState: (_, title, url) => { currentUrl = url; } },
    };
    const components = {};
    const stores = {};
    registerPermitsLicensesPrototype({
        data: (name, factory) => { components[name] = factory; },
        store(name, store) {
            if (store) stores[name] = store;
            return stores[name];
        },
    });
    stores.plProto.showToast = () => {};
    const routes = { renewalShowBase: 'https://example.test/renewals' };
    const open = (config) => {
        const detail = components.plRenewalDetail({ dataset: seed, routes, ...config });
        detail.init();
        return detail;
    };
    const start = { startDealerKey: dealer.key, startReqKey: 'fsic' };
    const pending = open(start);
    assert.equal(pending.renewalKey, base + '-2');
    assert.equal(pending.dealer.requirements.fsic.open_renewal_key, pending.renewalKey);
    assert.equal(currentUrl.pathname, '/renewals/' + pending.renewalKey);
    assert.equal(currentUrl.search, '?back=index');
    Object.assign(pending.form, { number: 'NEW', fileName: 'renewed.pdf', validityDate: '2027-01-01' });
    pending.saveRenewal('complete');
    assert.equal(open({ renewalKey: pending.renewalKey }).renewal.status, 'Completed');
    assert.equal(open(start).renewalKey, base + '-3');
    stores.plProto.seed = null; // A new page visit reloads persisted browser state.
    assert.equal(open({ renewalKey: base }).renewal.status, 'Completed');
    assert.equal(open({ renewalKey: base + '-2' }).renewal.draft_number, 'NEW');
    assert.equal(open(start).renewalKey, base + '-3');
});
