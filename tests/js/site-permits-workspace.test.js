import assert from 'node:assert/strict';
import test from 'node:test';
import { registerSitePermitsWorkspace } from '../../resources/js/ui/site-permits-workspace.js';

function createWorkspace(config = {}) {
    let factory;
    registerSitePermitsWorkspace({
        data(_name, fn) {
            factory = fn;
        },
    });
    return factory(config);
}

test('syncBusinessPermitLockState smoothly unlocks without replacing the form and reports unlock transition', () => {
    const workspace = createWorkspace({ bpReady: false });
    const controls = { id: 'bp-record-controls', dataset: { ready: '0' } };
    let replaced = false;
    controls.replaceWith = () => {
        replaced = true;
    };

    const previousDocument = globalThis.document;
    globalThis.document = {
        getElementById(id) {
            return id === 'bp-record-controls' ? controls : null;
        },
        querySelectorAll() {
            return [];
        },
        querySelector() {
            return null;
        },
    };

    try {
        const updatedDoc = {
            getElementById(id) {
                return id === 'bp-record-controls' ? { dataset: { ready: '1' } } : null;
            },
            querySelector() {
                return null;
            },
        };

        const justUnlocked = workspace.syncBusinessPermitLockState(updatedDoc);
        assert.equal(justUnlocked, true);
        assert.equal(workspace.bpReady, true);
        assert.equal(controls.dataset.ready, '1');
        assert.equal(replaced, false);

        // Calling again while already open does not re-trigger the unlock toast transition.
        assert.equal(workspace.syncBusinessPermitLockState(updatedDoc), false);
    } finally {
        globalThis.document = previousDocument;
    }
});
