import test from 'node:test';
import assert from 'node:assert/strict';
import { companyFolderView } from '../../resources/js/ui/company-folder-view.js';
import { registerPermitsLicensesPrototype } from '../../resources/js/ui/permits-licenses-prototype.js';

let documentManager;
registerPermitsLicensesPrototype({
    store() {},
    data(name, factory) {
        if (name === 'plCompanyDocsIndex') documentManager = factory;
    },
});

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

test('the Permits file list pages after filtering the entire folder and keeps the page across layouts', () => {
    const files = Array.from({ length: 30 }, (_, index) => ({
        id: index + 1,
        title: `Evidence ${String(index + 1).padStart(2, '0')}`,
        file_name: `evidence-${index + 1}.pdf`,
        category_key: index < 29 ? 'corporate' : 'business_local',
        category_label: index < 29 ? 'Corporate Documents' : 'Business & Local Permits',
    }));
    const directory = documentManager({
        folders: [{ key: '1', files }],
        referenceDate: '2026-12-14',
        initialFilters: { company: '1', sort: 'name_asc' },
        filesPerPage: 25,
    });

    assert.equal(directory.visibleFiles.length, 25);
    assert.equal(directory.filePagination.last, 2);
    directory.changeFilePage(2);
    directory.setView('list');
    assert.deepEqual(directory.visibleFiles.map(file => file.id), [26, 27, 28, 29, 30]);
    directory.search = 'evidence-30.pdf';
    directory.changeFilePage(1);
    assert.deepEqual(directory.visibleFiles.map(file => file.id), [30]);
    assert.equal(directory.filePagination.total, 1);
});

test('Sales folders keep the active file page and discard an obsolete search response', async t => {
    const href = 'http://localhost/sales-support/documents/1';
    const previousWindow = globalThis.window;
    globalThis.window = { location: { href } };
    t.after(() => { globalThis.window = previousWindow; });
    const result = (current, name) => ({
        key: '1',
        categories: [],
        files: [{ file_name: name }],
        file_page: { current, total: 30, last: 2, categories: [] },
    });
    const requested = [];
    t.mock.method(globalThis, 'fetch', (url, options) => new Promise(resolve => {
        requested.push({ url, options, resolve });
    }));

    const directory = documentManager({
        filesUrl: href,
        folders: [result(1, 'first.pdf')],
        initialFilters: { company: '1', category: 'applications', sort: 'updated_desc' },
        filesPerPage: 25,
    });
    const stale = directory.changeFilePage(2);
    directory.search = 'late invoice';
    const current = directory.changeFilePage(1);
    assert.equal(requested[0].url.searchParams.get('page'), '2');
    assert.equal(requested[0].options.signal.aborted, true);
    assert.equal(requested[1].url.searchParams.get('search'), 'late invoice');
    assert.equal(requested[1].url.searchParams.get('category'), 'applications');
    assert.equal(requested[1].url.searchParams.get('sort'), 'updated_desc');
    requested[1].resolve(Response.json(result(1, 'matching.pdf')));
    await current;
    requested[0].resolve(Response.json(result(2, 'obsolete.pdf')));
    await stale;
    assert.equal(directory.visibleFiles[0].file_name, 'matching.pdf');
    assert.equal(directory.filePagination.current, 1);
    assert.equal(directory.filesLoading, false);
});
