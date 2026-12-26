# Tasks: Permits & Licenses Documents Directory & Shared Past-Year Archive

**Spec:** [docs/specs/010-permits-document-directory.md](../docs/specs/010-permits-document-directory.md)
**Plan:** [tasks/plan.md](plan.md)

---

## Task 1: Add Department Storage Scope & `archived_documents` Schema

**Description:** Add an additive `department` column (default `'dnd'`) and composite unique index `(department, scope, parent_id, name_key)` to `dnd_storage_items`, create the `archived_documents` table for strict archive-only past-year uploads, and introduce the shared `DocumentStorageItem` and `ArchivedDocument` Eloquent models while keeping `DndStorageItem` backward-compatible.

**Acceptance criteria:**
- [x] Existing `dnd_storage_items` rows automatically default to `department = 'dnd'` and rollback cleanly restores prior indexes.
- [x] Duplicate `(department, scope, parent_id, name_key)` is rejected within the same department, while identical names in different departments (`dnd` vs `permits_licenses`) succeed.
- [x] `ArchivedDocument` model enforces unique `(department, site_id, document_year, document_type)` for clean overwrite-on-reupload and supports private file properties, revision hash, validity status, and `department`/`site_id`/`document_year` scoping.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/DocumentDirectory/StorageAndArchiveSchemaTest.php tests/Feature/DndDocumentDirectoryTest.php` (18 passed, 342 assertions)
- [x] Migration rollback check on SQLite in-memory tests.

**Dependencies:** None

**Files likely touched:**
- `database/migrations/2026_12_26_000001_add_department_to_storage_and_create_archived_documents_table.php`
- `app/Models/DocumentStorageItem.php`
- `app/Models/DndStorageItem.php`
- `app/Models/ArchivedDocument.php`

**Estimated scope:** Small (4 files)

---

## Task 2: Extract Shared Documents Directory Engine & Views (DND Parity)

**Description:** Extract the reusable folder browser logic (root grouping, Manila region order, sorting, search, breadcrumbs, pagination, and shared Blade views under `resources/views/documents-directory/`) behind a `DocumentDirectoryAdapter` contract, and wire `Dnd\DocumentsController` to use it with zero behavioral regressions.

**Acceptance criteria:**
- [x] `DocumentDirectoryAdapter` contract and `DocumentDirectoryBrowser` service drive DND Documents Directory.
- [x] Shared Blade partials in `resources/views/documents-directory/*` render DND with identical HTML/ARIA/keyboard/context-menu behavior.
- [x] Existing Alpine `dndDocuments` component continues working (aliased to shared `documentDirectory`).

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/DndDocumentDirectoryTest.php tests/Feature/DocumentDirectory/StorageAndArchiveSchemaTest.php` (18 passed, 342 assertions)
- [x] Build succeeds: `php artisan view:cache`

**Dependencies:** Task 1

**Files likely touched:**
- `app/Contracts/DocumentDirectoryAdapter.php`
- `app/Services/DocumentDirectory/DocumentDirectoryBrowser.php`
- `app/Http/Controllers/Dnd/DocumentsController.php`
- `resources/views/documents-directory/*` (extracted from `resources/views/dnd/documents/*`)

**Estimated scope:** Medium (shared extraction; verify existing tests pass immediately)

---

## Checkpoint 1: After Tasks 1–2
- [x] All existing DND Documents Directory tests pass without regressions
- [x] `php artisan view:cache` and `vendor\bin\pint --test` pass
- [x] Schema and shared engine foundation are stable before adding Permits routes

---

## Task 3: Permits Documents Directory Read Flow, Visibility & Sidebar Link

**Description:** Implement `PermitsDocumentDirectory` adapter and `PermitsLicenses\DocumentsController` serving `/permits-licenses/documents*` with exact visibility parity to the Permits page (`Site::availableToPermits()` + `isAvailableToPermits()`, including standalone sites and excluding pre-NOA drafts and sample renewal files), the 3 year-folder sections (**Requirements from DND**, **Business Permit**, **Other Permits**), per-file validity/expiry badges, and the `Documents Directory` sidebar link for `permits_licenses`.

**Acceptance criteria:**
- [x] Pre-NOA DND drafts and renewal sample SHA files are excluded; post-NOA DND dealers and standalone Permits sites appear.
- [x] Year folders group files into `Requirements from DND`, `Business Permit`, and `Other Permits` with accurate Manila upload years and per-file expiry badges.
- [x] Root grouping (`Dealer`, `Company`, `Region`, `Dealer Status`, `Facility Hub`, `Facility Class`), search, sort, Grid/List, preview, and download match DND behavior.
- [x] `permits_licenses` and `system_admin` can access; `dnd`, `sales_support`, `bir`, `inventory` get HTTP `403`; feature flag off returns HTTP `404`.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/PermitsLicenses/DocumentsDirectoryTest.php`
- [x] Manual check: Sidebar link visible for `permits_licenses` and highlights when active.

**Dependencies:** Task 2

**Files likely touched:**
- `app/Services/PermitsLicenses/PermitsDocumentDirectory.php`
- `app/Http/Controllers/PermitsLicenses/DocumentsController.php`
- `routes/web.php`
- `resources/views/layouts/navigation.blade.php`
- `resources/views/layouts/app.blade.php`
- `tests/Feature/PermitsLicenses/DocumentsDirectoryTest.php`

**Estimated scope:** Medium (5–6 files)

---

## Task 4: Permits Custom Storage (`Permits storage` CRUD & Isolation)

**Description:** Wire department-scoped custom storage routes and controller actions for Permits & Licenses (`Create Folder`, `Upload File`, `Rename`, `Replace` with revision check, `Delete` rejecting nonempty folders, `Preview`, `Download`, `Properties`) under the **Permits storage** panel, strictly isolated from DND storage and audited under `Permits & Licenses`.

**Acceptance criteria:**
- [x] `permits_licenses` and `system_admin` can create nested folders, upload, rename, replace, and delete files in **Permits storage** at company, dealer, and dealer-year scopes.
- [x] Duplicate sibling names and nonempty folder deletions are rejected; stale replacement revision hashes are rejected.
- [x] Permits storage never appears in DND Documents Directory and DND storage never appears in Permits Documents Directory.
- [x] Closed dealerships block Permits storage mutations; every mutation writes an `audit_logs` record.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/PermitsLicenses/DocumentsDirectoryStorageTest.php`

**Dependencies:** Task 3

**Files likely touched:**
- `app/Http/Controllers/DocumentDirectory/StorageController.php`
- `routes/web.php`
- `tests/Feature/PermitsLicenses/DocumentsDirectoryStorageTest.php`

**Estimated scope:** Small (3 files)

---

## Task 5: Permits Workflow File Replace & Delete (Full DND Parity + Guards)

**Description:** Implement `PermitsLicenses\DocumentEvidenceController` allowing confirmed Replace and Delete directly from the directory for editable current `SitePermit` uploads, unpinned `BusinessPermitApplication` attachments (permit/receipt/CTC), and Replace (with shared-company confirmation) for current `CorporateDocument` (VAT 2303, SEC, GIS), while enforcing read-only protection on DND-origin files, closed dealers, historical versions, and submission-snapshot-pinned files.

**Acceptance criteria:**
- [x] Replacing/deleting an editable `SitePermit` or unpinned `BusinessPermitApplication` file updates the underlying record (live-synced with Permits page), writes an audit log, and retires unreferenced displaced files after commit.
- [x] Replacing a current `CorporateDocument` requires shared-company confirmation and creates a new version per SPEC-004; deleting a `CorporateDocument` is rejected.
- [x] Attempts to replace/delete DND-origin `SiteFile`s, closed-dealer files, historical versions, or snapshot-pinned files are rejected and preserve existing files on disk.
- [x] Stale revision hashes are rejected; rolled-back/failed requests preserve existing files.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/PermitsLicenses/DocumentsDirectoryEvidenceTest.php` (4 passed, 50 assertions)

**Dependencies:** Task 3

**Files likely touched:**
- `app/Http/Controllers/PermitsLicenses/DocumentEvidenceController.php`
- `routes/web.php`
- `resources/views/documents-directory/item-dialogs.blade.php`
- `tests/Feature/PermitsLicenses/DocumentsDirectoryEvidenceTest.php`

**Estimated scope:** Medium (4 files)

---

## Checkpoint 2: After Tasks 3–5
- [x] All Permits Documents Directory, Storage, and Workflow Evidence tests pass
- [x] Live sync verified between Permits page and Permits Documents Directory
- [x] Existing Permits & DND regression suites pass

---

## Task 6: Shared Past-Year Archive (`Archive past document` in Directory & Per-Permit `Document History`)

**Description:** Add **only** `Archive past document` inside the existing `Create` menu (`Folder`, `Upload file`, `Archive past document`) on Dealer and Year pages (keeping exact DND layout/design), and add **only** an `+ Add past record` button inside the collapsible **Document History** of applicable expiring permits on the Permits page (no extra header buttons/text; no Document History on no-expiry permits). Both entry points share one modal and endpoint restricted to applicable expiring permit/document types, requiring `Document Year (< current Manila year)` and `File` (with `Validity Date` and `Reference #` optional). Re-uploading for the same dealership, year, and document type from either screen overwrites the existing archived record and retires the displaced file after commit, keeping Document History and Documents Directory live-synced without touching live compliance tables.

**Acceptance criteria:**
- [x] On the Permits page, only expiring permits show **Document History** with `+ Add past record` (no-expiry permits hide Document History; no extra header buttons or text are added).
- [x] In Documents Directory, `Create` keeps exact DND design and adds only `Archive past document` with applicable expiring permit/document types; Document Year (`< current Manila year`) and File are required, Validity Date and Reference # are optional.
- [x] Saving from either screen auto-creates the target past Year folder, displays the file in both Document History and the matching Directory section with an `Archived` badge, and never alters live compliance/checklists/reminders.
- [x] Uploading again for the **same year and same document type** (from either Permits page or Documents Directory) **overwrites** the existing archived record, writes an audit log, and deletes the displaced file after commit.
- [x] Owning department can edit metadata/validity, replace file (revision-checked), and delete archived documents on active dealers; closed dealers are read-only; works identically in Permits and DND with strict department isolation.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/DocumentDirectory/ArchivedDocumentTest.php`
- [x] Build succeeds: `npm run build`

**Dependencies:** Task 3, Task 4

**Files likely touched:**
- `app/Http/Controllers/DocumentDirectory/ArchivedDocumentController.php`
- `resources/views/documents-directory/create-menu.blade.php`
- `resources/views/documents-directory/archive-dialog.blade.php`
- `resources/views/documents-directory/file-tile.blade.php`
- `resources/views/documents-directory/file-list.blade.php`
- `resources/views/permits-licenses/sites/partials/permit-document-history.blade.php`
- `resources/views/permits-licenses/sites/partials/permits-sections-tab.blade.php`
- `routes/web.php`
- `tests/Feature/DocumentDirectory/ArchivedDocumentTest.php`

**Estimated scope:** Medium (6–7 files)

---

## Task 7: System Admin Per-Account Folder Root (`/documents`)

**Description:** Add `Admin\DocumentsRootController` at `/documents` rendering account/department folders (`Dealer Development`, `Permits & Licenses`, extensible for `Sales Support`), prepend the `Documents Directory` root breadcrumb when `system_admin` browses inside a department directory, and consolidate System Admin's sidebar Documents link to `/documents`.

**Acceptance criteria:**
- [x] `system_admin` opening `/documents` sees department folders (`Dealer Development`, `Permits & Licenses`) using the shared folder card UI (Grid/List, search, dealer counts).
- [x] Drilling into either department as `system_admin` shows breadcrumb `Documents Directory / <Department>` linking back to `/documents`.
- [x] Disabling `compliance.features.permits_licenses` hides the `Permits & Licenses` folder from `/documents`.
- [x] Non-admin roles (`permits_licenses`, `dnd`, `sales_support`, `bir`, `inventory`) receive HTTP `403` on `/documents`.

**Verification:**
- [x] Tests pass: `php artisan test tests/Feature/Admin/DocumentsDirectoryRootTest.php` (5 passed)

**Dependencies:** Task 3

**Files likely touched:**
- `app/Http/Controllers/Admin/DocumentsRootController.php`
- `resources/views/documents-directory/admin-root.blade.php`
- `resources/views/layouts/navigation.blade.php`
- `routes/web.php`
- `tests/Feature/Admin/DocumentsDirectoryRootTest.php`

**Estimated scope:** Small (5 files)

---

## Task 8: Final Verification — Regressions, MariaDB, Build & Desktop Browser QA

**Description:** Run full verification tiers per [AGENTS.md](../AGENTS.md): focused and regression PHPUnit suites, Pint style check, Blade view cache, Vite production build, isolated MariaDB migration + rollback check, and desktop browser verification across `permits_licenses`, `system_admin`, and `dnd` accounts.

**Acceptance criteria:**
- [x] Full relevant PHPUnit suite passes on in-memory SQLite (78 passed, 1,297 assertions).
- [x] `vendor\bin\pint --test`, `php artisan view:cache`, and `npm run build` pass cleanly.
- [x] Forward migration applied on local MariaDB (`2026_12_26_000001_add_department_to_storage_and_create_archived_documents_table`); rollback verified on SQLite.
- [ ] Desktop browser walkthrough verified with screenshots for `permits_licenses`, `system_admin`, and `dnd`.

**Verification:**
- [x] `php artisan test` (78 passed, 1,297 assertions across 10 suites)
- [x] `vendor\bin\pint --test`
- [x] `npm run build` (5.28s)
- [ ] Desktop browser checks recorded.

**Dependencies:** Tasks 1–7

**Files likely touched:**
- None (verification & polish fixes only)

**Estimated scope:** Small
