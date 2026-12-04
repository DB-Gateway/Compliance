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

test('focusing a permit field starts its checklist document and section', () => {
    const workspace = createWorkspace();
    assert.equal(workspace.checklistStatus('not-started', 'denr'), 'not-started');
    workspace.startChecklistDocument({ target: { matches: () => false } }, 'denr', 'dealer_denr');
    assert.equal(workspace.checklistStatus('not-started', 'denr'), 'not-started');

    workspace.startChecklistDocument({ target: { matches: () => true } }, 'denr', 'dealer_denr');
    assert.equal(workspace.checklistStatus('not-started', 'denr'), 'pending');
    assert.equal(workspace.checklistStatus('not-started', 'denr', 'dealer_denr'), 'pending');
    assert.equal(workspace.checklistStatus('not-started', 'denr', 'dealer_hwgr'), 'not-started');
    assert.equal(workspace.checklistStatus('locked', 'denr'), 'locked');
    assert.equal(workspace.checklistStatus('completed', 'denr'), 'completed');
});

test('Business Permit badges use readiness, recorded status, and field activity', () => {
    const workspace = createWorkspace({ bpReady: false });
    assert.equal(workspace.businessPermitStatus('not-started'), 'locked');
    assert.equal(workspace.businessPermitStatus('issued'), 'issued');

    workspace.bpReady = true;
    assert.equal(workspace.businessPermitStatus('not-started'), 'not-started');
    workspace.startChecklistDocument({ target: { matches: () => true } }, 'business-permit', 'business-permit');
    assert.equal(workspace.businessPermitStatus('not-started'), 'pending');
    assert.equal(workspace.businessPermitStatus('pending'), 'pending');
    workspace.bpReady = false;
    assert.equal(workspace.businessPermitStatus('pending'), 'locked');
});

test('pending checklist activity survives a new page instance for the same user and site', () => {
    const previousWindow = globalThis.window;
    const stored = new Map();
    globalThis.window = {
        localStorage: {
            getItem: key => stored.get(key) ?? null,
            setItem: (key, value) => stored.set(key, value),
        },
    };
    try {
        const config = { checklistStorageKey: 'checklist:user-1:site-2' };
        createWorkspace(config).startChecklistDocument({ target: { matches: () => true } }, 'sanitary', 'sanitary_permit');

        const reopened = createWorkspace(config);
        assert.equal(reopened.checklistStatus('not-started', 'sanitary', 'sanitary_permit'), 'pending');
        assert.equal(reopened.checklistStatus('completed', 'sanitary'), 'completed');
        assert.equal(createWorkspace({ checklistStorageKey: 'checklist:user-1:site-3' }).checklistStatus('not-started', 'sanitary'), 'not-started');
        assert.equal(createWorkspace({ checklistStorageKey: 'checklist:user-2:site-2' }).checklistStatus('not-started', 'sanitary'), 'not-started');
    } finally {
        globalThis.window = previousWindow;
    }
});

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
