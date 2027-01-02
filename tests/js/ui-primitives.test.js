import test from 'node:test';
import assert from 'node:assert/strict';
import { initUiPrimitives } from '../../resources/js/ui/primitives.js';

function createTabFixture({ disabledIndex = 1, ariaDisabledIndex = -1 } = {}) {
    const listeners = new Map();
    const panelsById = new Map();
    const tabs = [];
    let focusedTab = null;

    const container = {
        querySelector(selector) {
            for (const panel of panelsById.values()) {
                if (selector.includes(panel.panelKey)) {
                    return panel;
                }
            }
            return null;
        },
    };

    const tablist = {
        parentElement: container,
        closest(selector) {
            if (selector === '[data-ui-tablist]') return tablist;
            if (selector === '[data-ui-tabs], .ui-tabs') return container;
            return null;
        },
        querySelectorAll(selector) {
            if (selector === '[role="tab"]') {
                return tabs;
            }
            if (selector === '[role="tab"]:not(:disabled):not([aria-disabled="true"])') {
                return tabs.filter(
                    (tab) => !tab.disabled && tab.getAttribute('aria-disabled') !== 'true',
                );
            }
            return [];
        },
    };

    const makeTab = (index, panelKey) => {
        const attrs = new Map([
            ['role', 'tab'],
            ['data-ui-tab-panel', panelKey],
            ['aria-selected', index === 0 ? 'true' : 'false'],
            ['tabindex', index === 0 ? '0' : '-1'],
        ]);
        if (index === ariaDisabledIndex) {
            attrs.set('aria-disabled', 'true');
        }

        const tab = {
            id: `tab-${index}`,
            disabled: index === disabledIndex,
            focusCount: 0,
            getAttribute(name) {
                return attrs.get(name) ?? null;
            },
            setAttribute(name, value) {
                attrs.set(name, String(value));
            },
            focus() {
                this.focusCount += 1;
                focusedTab = this;
            },
            closest(selector) {
                if (selector === '[data-ui-tablist] [role="tab"]') return this;
                if (selector === '[data-ui-tablist]') return tablist;
                return null;
            },
        };

        const panel = {
            id: panelKey,
            panelKey,
            hidden: index !== 0,
        };
        panelsById.set(panelKey, panel);
        tabs.push(tab);
        return { tab, panel };
    };

    const items = [
        makeTab(0, 'panel-0'),
        makeTab(1, 'panel-1'),
        makeTab(2, 'panel-2'),
        makeTab(3, 'panel-3'),
    ];

    const document = {
        addEventListener(type, handler) {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(handler);
        },
        getElementById(id) {
            return panelsById.get(id) ?? null;
        },
        querySelector() {
            return null;
        },
    };

    const dispatch = (type, event) => {
        for (const handler of listeners.get(type) ?? []) {
            handler(event);
        }
    };

    return {
        document,
        tabs: items.map((item) => item.tab),
        panels: items.map((item) => item.panel),
        getFocusedTab: () => focusedTab,
        dispatch,
    };
}

function installGlobals(t, document) {
    const prevDoc = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const prevCss = Object.getOwnPropertyDescriptor(globalThis, 'CSS');

    Object.defineProperty(globalThis, 'document', {
        value: document,
        configurable: true,
        writable: true,
    });
    Object.defineProperty(globalThis, 'CSS', {
        value: {
            escape: (value) => String(value),
            supports: () => true,
        },
        configurable: true,
        writable: true,
    });

    t.after(() => {
        if (prevDoc) Object.defineProperty(globalThis, 'document', prevDoc);
        else delete globalThis.document;

        if (prevCss) Object.defineProperty(globalThis, 'CSS', prevCss);
        else delete globalThis.CSS;
    });
}

test('initUiPrimitives returns safely without throwing when document is undefined', (t) => {
    const prevDoc = Object.getOwnPropertyDescriptor(globalThis, 'document');
    delete globalThis.document;
    t.after(() => {
        if (prevDoc) Object.defineProperty(globalThis, 'document', prevDoc);
    });

    assert.doesNotThrow(() => {
        assert.equal(initUiPrimitives(), undefined);
    });
});

test('delegated click updates aria-selected, roving tabindex, and panel hidden state', (t) => {
    const fixture = createTabFixture({ disabledIndex: 1 });
    installGlobals(t, fixture.document);
    initUiPrimitives();

    // Clicking an enabled tab activates it and hides other panels.
    fixture.dispatch('click', { target: fixture.tabs[2] });

    assert.deepEqual(
        fixture.tabs.map((tab) => tab.getAttribute('aria-selected')),
        ['false', 'false', 'true', 'false'],
    );
    assert.deepEqual(
        fixture.tabs.map((tab) => tab.getAttribute('tabindex')),
        ['-1', '-1', '0', '-1'],
    );
    assert.deepEqual(
        fixture.panels.map((panel) => panel.hidden),
        [true, true, false, true],
    );

    // Clicking a nested child inside a tab still resolves via closest().
    fixture.dispatch('click', {
        target: {
            closest(selector) {
                return fixture.tabs[3].closest(selector);
            },
        },
    });
    assert.equal(fixture.tabs[3].getAttribute('aria-selected'), 'true');
    assert.equal(fixture.panels[3].hidden, false);

    // Clicking a disabled tab does nothing.
    fixture.dispatch('click', { target: fixture.tabs[1] });
    assert.equal(fixture.tabs[3].getAttribute('aria-selected'), 'true');
    assert.equal(fixture.tabs[1].getAttribute('aria-selected'), 'false');
});

test('delegated keydown navigates enabled tabs with ArrowRight, ArrowLeft, Home, and End', (t) => {
    const fixture = createTabFixture({ disabledIndex: 1, ariaDisabledIndex: 2 });
    installGlobals(t, fixture.document);
    initUiPrimitives();

    const press = (target, key) => {
        let prevented = false;
        fixture.dispatch('keydown', {
            target,
            key,
            preventDefault() {
                prevented = true;
            },
        });
        return prevented;
    };

    // ArrowRight from tab 0 skips disabled tab 1 and aria-disabled tab 2 -> tab 3.
    assert.equal(press(fixture.tabs[0], 'ArrowRight'), true);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[3]);
    assert.equal(fixture.tabs[3].getAttribute('aria-selected'), 'true');
    assert.equal(fixture.tabs[3].getAttribute('tabindex'), '0');
    assert.equal(fixture.tabs[0].getAttribute('aria-selected'), 'false');
    assert.equal(fixture.tabs[0].getAttribute('tabindex'), '-1');
    assert.equal(fixture.panels[3].hidden, false);
    assert.equal(fixture.panels[0].hidden, true);

    // ArrowRight from last enabled tab 3 wraps around to tab 0.
    assert.equal(press(fixture.tabs[3], 'ArrowRight'), true);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[0]);
    assert.equal(fixture.tabs[0].getAttribute('aria-selected'), 'true');

    // ArrowLeft from first enabled tab 0 wraps around to last enabled tab 3.
    assert.equal(press(fixture.tabs[0], 'ArrowLeft'), true);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[3]);
    assert.equal(fixture.tabs[3].getAttribute('aria-selected'), 'true');

    // Home jumps to first enabled tab 0.
    assert.equal(press(fixture.tabs[3], 'Home'), true);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[0]);
    assert.equal(fixture.tabs[0].getAttribute('aria-selected'), 'true');

    // End jumps to last enabled tab 3.
    assert.equal(press(fixture.tabs[0], 'End'), true);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[3]);
    assert.equal(fixture.tabs[3].getAttribute('aria-selected'), 'true');

    // Unrelated keys do not prevent default or move focus.
    assert.equal(press(fixture.tabs[3], 'Enter'), false);
    assert.equal(fixture.getFocusedTab(), fixture.tabs[3]);
});
