import test from 'node:test';
import assert from 'node:assert/strict';
import { companyFolderView } from '../../resources/js/ui/company-folder-view.js';

test('a view selected in any folder carries over to other folders and restored pages', () => {
    const values = new Map();
    globalThis.localStorage = { getItem: key => values.get(key), setItem: (key, value) => values.set(key, value) };
    const root = companyFolderView();
    assert.equal(root.viewMode, 'grid');
    root.setView('list');
    const dealer = companyFolderView();
    assert.equal(dealer.viewMode, 'list');
    dealer.setView('grid');
    root.restoreView();
    assert.equal(root.viewMode, 'grid');
    assert.equal(companyFolderView('list').viewMode, 'list');
    assert.equal(companyFolderView('invalid').viewMode, 'list');
});
