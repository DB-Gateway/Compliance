# SPEC-015: Shared Domain-Free Frontend JS Helpers

## 1. Status
Draft
- Updated: 2027-01-02
- Updates / Supersedes: None (internal JS helper consolidation)
- Canonical rules merged: N/A

## 2. Summary
- **Problem**: Common frontend utilities (`fetch` + CSRF headers, file-size/date/currency formatters, `localStorage` wrappers, file preview modals, download triggers, toast timers, dialog open/close calls, and inline `<script>` blocks) are copy-pasted across `resources/js/ui/` and Blade templates.
- **Purpose**: Consolidate these utilities into small, domain-free ES modules under `resources/js/ui/` with unit tests, and fix one unrevoked `URL.createObjectURL` leak in `profile/edit.blade.php`.
- **Outcome**: Fewer duplicated JS lines, consistent error/CSRF/dialog handling across all 6 roles, and portable JS helpers ready for extraction into a standalone UI package for other internal systems.
- **Modern Web Guidance guides to retrieve before coding**: `performance`, `efficient-background-processing` (note: `js/structured-clone` remains excluded for Alpine reactive Proxies).

## 3. Scope
### In Scope
- `resources/js/ui/http.js` — `fetchJson(url, options)`, `csrfHeaders()`, `postFormForPreview()`, `parseContentDispositionFilename()` (consolidates **23×** DND/Sales Support/Inventory + cross-cutting calls in `desktop-notifications.js`, `document-reads.js`, `notifications-popup.js`).
- `resources/js/ui/formatters.js` — `formatFileSize(bytes, emptyLabel)` (**7×**), `formatManilaDateTime(iso, options)` (**7×**), `formatPhpCurrency(value, options)` (**7+×**); reuse `parseIsoDate` / `formatDisplayDateUtc` from `lease-escalation.js` in `permits-licenses-prototype.js`.
- `resources/js/ui/storage.js` — `readStorage(key, fallback)` / `writeStorage(key, value)` (`site-permits-workspace.js`, `company-folder-view.js`, `desktop-notifications.js`, `workspace-resize.js`, `notifications-popup.js`).
- `resources/js/ui/file-staging.js` — `validateFiles(files, opts)` + `createStagedFileList()` (Sales Support + DND).
- `resources/js/ui/document-preview.js` & `file-preview-modal.js` — `openDocumentPreview(detail)`, `filePreviewModalMixin(dialogId)`, `detectPreviewKind(name, mime)` (DND, Permits, Sales Support, Inventory).
- `resources/js/ui/download-file.js` — `triggerFileDownload(url, filename)` (**4×**).
- `resources/js/ui/toast.js` — `toastManager()` + `createUploadProgress()` (DND, Permits, Sales Support, Inventory).
- `resources/js/ui/dialog.js` — `openDialog(idOrRef)` / `closeDialog(idOrRef)` (consolidates **30+** repeated `document.getElementById('...Dialog')` calls across DND, Permits, Sales Support, Admin, and `documents-directory`).
- `resources/js/ui/preset-manager.js` — `createPresetManager(config)` (3× in `dealer-development-entry.js`).
- Move inline `<script>` blocks into bundled modules: `layouts/notifications-popup.blade.php:37-308` → `notifications-popup.js`, `admin/areas-branches/index.blade.php:139-159`, `admin/users/branch-options-script.blade.php:1-94`, `bir/supporting-documents/show.blade.php:28-51`.
- Bug fix: revoke previous `URL.createObjectURL(file)` on photo change in `resources/views/profile/edit.blade.php:180`.
- Remove direct `.ui-btn-*` DOM mutation in `resources/js/ui/users-and-roles.js:24-27`.

### Out of Scope
- Replacing `JSON.parse(JSON.stringify(...))` with `structuredClone()` on Alpine reactive Proxy state (`dealer-development-entry.js:3617`, `dnd-reports.js:1561`, `dnd-reports.js:2002`) — throws `DataCloneError` on Proxies.
- Changing backend endpoints, JSON shapes, or Blade visuals.
- Optional `[...list].sort(...)` → `list.toSorted(...)` cleanup (defer until uncommitted edits in those files settle).

## 4. Business Rules
- BR-001: Preserve all existing request headers (`X-CSRF-TOKEN`, `Accept: application/json`), error handling (`422`, `409`, `403`, `500`), and `keepalive: true` flags.
- BR-002: Keep helpers pure and domain-free (no hardcoded routes or role checks) for reuse by other internal systems.
- BR-003: Add focused `node --test` unit tests under `tests/js/` for each new helper before migrating callers.
- BR-004: Preserve all Alpine reactive behavior and existing `tests/js/` contracts.

## 5. Roles & Authorization
No authorization changes. Helpers forward existing CSRF tokens and respect server-side `403`/redirect responses identically.

## 6. Workflow & State Transitions
No workflow changes. Client-side upload/preview/toast/dialog behavior remains identical.

## 7. Data Model & Migrations
None. Zero schema or seed changes.

## 8. Dependencies & Impact
- Affected JS files: `dealer-development-entry.js`, `dealer-development-completed.js`, `dnd-documents.js`, `dnd-reads.js`, `dnd-reports.js`, `dealer-report.js`, `lease-escalation.js`, `site-permits-workspace.js`, `company-folder-view.js`, `permits-licenses-prototype.js`, `sales-support-lto-application.js`, `inventory-worksheet.js`, `audit-logs.js`, `users-and-roles.js`, `desktop-notifications.js`, `document-reads.js`, `workspace-resize.js`, `dialog.js`.
- New helper modules under `resources/js/ui/` and unit tests under `tests/js/`.
- Note: coordinate with uncommitted edits in `dealer-development-entry.js`, `permits-licenses-prototype.js`, and `sales-support-lto-application.js`.

## 9. UI & Design System
Zero visual changes expected. Existing dialogs, toasts, previews, and upload flows keep identical appearance.

## 10. Acceptance Criteria
- AC-001 (BR-002, BR-003): Given each new helper (`http.js`, `formatters.js`, `storage.js`, `file-staging.js`, `download-file.js`, `toast.js`, `dialog.js`), when `node --test` runs, then all unit tests pass.
- AC-002 (BR-001, BR-004): Given migrated callers across DND, Permits, Sales Support, Inventory, BIR, Admin, and cross-cutting views, when exercised in a desktop browser, then CSRF requests, downloads, previews, toasts, and dialogs behave identically with zero console errors.
- AC-003: Given repeated profile photo selections on `profile/edit.blade.php`, when changing the selected image multiple times, then the previous object URL is revoked.

## Implementation Slices
Write focused `node --test` unit tests first for each helper before migrating callers.
- [ ] Slice 1 (Core pure helpers + leak fix): Add `resources/js/ui/{http,formatters,storage}.js` + unit tests in `tests/js/`; fix `URL.revokeObjectURL` leak in `resources/views/profile/edit.blade.php` — Verify: `node --test tests/js/` & `npm run build`
- [ ] Slice 2 (Upload/preview/toast/dialog helpers): Add `file-staging.js`, `document-preview.js`, `file-preview-modal.js`, `download-file.js`, `toast.js`, `preset-manager.js`, extend `dialog.js` + unit tests — Verify: `node --test tests/js/` & `npm run build`
- [ ] Slice 3 (Inline `<script>` extraction + clean callers): Bundle inline scripts from `layouts/notifications-popup.blade.php`, `admin/areas-branches/index.blade.php`, `admin/users/branch-options-script.blade.php`, `bir/supporting-documents/show.blade.php`; clean `users-and-roles.js` DOM mutation; migrate clean callers — Verify: `node --test tests/js/`, affected PHPUnit tests, `npm run build`
- [ ] Slice 4 (Deferred dirty-tree callers): Migrate `dealer-development-entry.js`, `permits-licenses-prototype.js`, and `sales-support-lto-application.js` after uncommitted edits land — Verify: full `node --test tests/js/` & `npm run build`

## 11. Verification Checklist
### Tier 1 — Automated Tests
- [ ] Run `node --test tests/js/...` for all new helpers and existing JS tests.
- [ ] Run affected PHPUnit tests (SQLite in-memory) for views whose inline `<script>` moved.
- [ ] Run `npm run build` to verify Vite bundling.

### Tier 2 — Database Verification
- [ ] N/A — zero DB changes.

### Tier 3 — Browser Verification
- [ ] Smoke-test AJAX saves, previews, downloads, toasts, and dialogs with DevTools console clean.

### Canonical Sync (Delta Merge-Back)
- [ ] Note shared JS helpers in `docs/agent/architecture.md` if reusable across modules.
- [ ] Update `docs/specs/README.md` status and date.

## 12. Open Questions & Decisions
- **Approved**: Keep `JSON.parse(JSON.stringify(...))` on Alpine reactive Proxies.
- **Open**: Migrate `http.js` + `formatters.js` + `storage.js` first (zero risk, highest fan-in), then `dialog.js` / `preview` / `toast`.

## 13. Completion Evidence
- Implementation summary: Pending approval (Draft).
- Tests executed and results: N/A.
- Browser verification results: N/A.
- Known limitations: None yet.
- Remaining issues: Review and approve before editing.
