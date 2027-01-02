# SPEC-014: Cross-Module Layout, Feedback & Form Components

## 1. Status
Draft
- Updated: 2027-01-02
- Updates / Supersedes: `DESIGN.md` (`## Components`)
- Canonical rules merged: No

## 2. Summary
- **Problem**: Repeated page-level patterns (dealer overviews, activity toolbars, lifecycle rails, resizable workspaces, empty states, flash/error banners, toasts, date-range filters, preview modals, and inline SVGs) are duplicated across all 6 roles.
- **Purpose**: Extract shared domain-free `<x-ui.*>` components and adopt already-existing `<x-ui.*>` / `<x-icons.*>` components so every module shares one consistent layout and feedback language.
- **Outcome**: Large reduction in duplicated Blade markup across DND, Permits, Sales Support, BIR, Inventory, Admin, and cross-cutting views; ready for future extraction into a standalone UI package.
- **Depends on**: `SPEC-013` (recommended first).
- **Modern Web Guidance guides to retrieve before coding**: `accessibility`, `dialog`, `search-hidden-content`, `anchor-positioning-tab-underline`, `natural-interactions`, `content-first-noise-reduction`, `dynamic-sort`, `persistent-toast-notifications`, `forms`, `validate-input-after-interaction`, `spinner`, `skeleton` (via `npx.cmd -y modern-web-guidance@latest retrieve "<id>"`). External refs: [WAI-ARIA APG](https://www.w3.org/WAI/ARIA/apg/patterns/) and MDN Baseline checks.

## 3. Scope
### In Scope
- **High-ROI cross-module `<x-ui.*>` extractions**:
  - `<x-ui.dealer-overview>` (6× across Sales Support, Permits, Inventory, Documents Directory).
  - `<x-ui.activity-toolbar>` (5× — all 5 dashboards).
  - `<x-ui.lifecycle-rail>` (4× — DND, Permits, Sales Support).
  - `<x-ui.resizable-workspace>` (4× — DND, Permits, Sales Support).
  - `<x-ui.table-empty-state>` / `<x-ui.empty-state>` (13×+).
  - `<x-ui.table-row>` (with `href`), `<x-ui.dealer-company-cell>`, `<x-ui.updated-cell>`, `<x-ui.timestamp>`.
  - `<x-ui.flash-alerts>`, `<x-ui.form-errors>`, `<x-ui.field-error>`, `<x-ui.feedback-toast>`.
  - `<x-ui.document-preview-dialog>` (promote Permits preview modal also used by BIR).
  - `<x-ui.avatar>` (3×), `<x-ui.filter-summary>` (2×), `<x-ui.icon-button>` (9×), `<x-ui.key-value-grid>` (5×+).
  - `<x-ui.date-range-filter>` (5× duplicate `Edit` overlay + range dialog).
  - `<x-ui.dialog>` `<x-slot:footer>` standardization (replace inline footer divs in Permits & Admin).
  - `<x-ui.filter-search :highlighted>` prop (replaces manual `ui-filter-control-active`).
- **Validation & copy standard (aligned with Modern Web Guidance)**:
  - Pair `<x-ui.field-error>` (field-level issue) with `<x-ui.validation-banner>` (section/page summary, save failure, prerequisite block, or conflict).
  - `<x-ui.field-error>` renders `<p class="ui-field-error">` at `12px` (`--ui-type-caption`), `font-weight: 500`, `line-height: 1.4` so it stays readable while visually lighter than the `12.5px` / `600` section banner. Support both server-rendered (`:message` / slot) and Alpine (`x-show`, `x-text`, `x-cloak`, `:id` via `$attributes`), plus an opt-in `icon` prop.
  - Set `aria-invalid="false"` by default until invalid (never leave empty required controls unset for Firefox/Safari). Link `aria-describedby` to the error ID only while the error is visible when using Alpine or dynamic validation.
  - Validate on `blur` (after interaction) or on save/submit click; clear on `input` once resolved. Avoid disabling Save solely when `!isDirty` if users need click-to-validate feedback.
  - Keep field error copy to one short action-first sentence (no `"Please"`, no repeating the section name already stated in the banner). Banners state what is blocked, what is missing (fields/count), and the next step.
- **Secondary shared components**:
  - `<x-ui.combobox>`, `<x-ui.segmented-control>`, `<x-ui.password-input>`, `<x-ui.star-rating>` (CSS `:has(input:checked)`).
  - `<x-ui.company-create-dialog>`, `<x-ui.checklist-remove-dialog>`, `<x-ui.document-row>` / `<x-ui.document-file-card>`.
- **Adopt existing `<x-ui.*>` & `<x-icons.*>`**:
  - Replace `window.confirm(...)` in `permits-licenses/sites/partials/checklist-decision.blade.php:3` and `resources/js/ui/dnd-reports.js:1880` with `<x-ui.confirm-dialog>`.
  - Replace raw `.ui-alert`, `.ui-badge`, `.ui-btn`, `.ui-field`, `.ui-select`, `.ui-input`, and custom toast wrappers across all modules.
  - Extract inline `<svg>` icons (`dnd/reports/*` 7×, Permits star icon 2×) into `<x-icons.*>`.
- **Module-specific duplicated partials**:
  - DND: `part-head` (13×), `doc-status-pill` (8×), `section-type-badge` (5×), `dossier-section-header` (4×), `subcard-header` (4×), `soa-card-header` (2×), `summary-status-bar` (2×), 3× `leaseStatus` badge map, reuse `<x-ui.validation-banner>` (3×), lease escalation forecast (2×).
  - Permits: `locked-notice` (5×), `preview-trigger` (6×+), `site-baseline-fields` (2×), `document-card` (2×), `add-past-record-button` (2×), `document-history` rows (2×), audit/remove unused legacy `prerequisites-tab.blade.php`.
  - Sales Support: dossier section panel & `#cancelEntryDialog` (LTO App vs Renewal), `preset-id-uploader` (3×), `file-thumbnail-badge` (8×+), `remove-document-dialog` (2–3×), `subpart-header` (6×+), `empty-file-row` (5×), `local-file-dropzone` (4×), `checklist-row` (4×), `company-document-card` (2×), `upload-progress-bar` (2×), `delete-preset-confirm` (2×).
  - Cross-cutting: `documents-directory/partials/{sort-toggle,folder-item}`, auth `.gateway-brand` header, restyle Breeze `auth/{confirm-password,verify-email}.blade.php`, remove unused `profile/partials/update-profile-information-form.blade.php`.

### Out of Scope
- Backend controllers, queries, migrations, or role/authorization changes.
- Sticky `Edit`/`Save`/`Cancel` and core primitives (`SPEC-013`).
- Shared JS helper extraction (`SPEC-015`) and tablet/native CSS polish (`SPEC-016`).
- Standalone UI package repository extraction (future `SPEC-017`).

## 4. Business Rules
- BR-001: Preserve all behavior, validation messages, CSRF, input names/values, and audit events identically.
- BR-002: Reuse `resources/css/tokens.css` and `DESIGN.md` conventions strictly.
- BR-003: Keep `<x-ui.*>` components domain-free for reuse across other internal systems.
- BR-004: Keep module-specific partials inside their module folder (`dnd/`, `permits-licenses/`, `sales-support/`).

## 5. Roles & Authorization
No authorization changes across `system_admin`, `dnd`, `permits_licenses`, `bir`, `sales_support`, and `inventory`.

## 6. Workflow & State Transitions
No domain workflow changes. Only confirmation UX changes from browser-native `window.confirm()` to `<x-ui.confirm-dialog>`.

## 7. Data Model & Migrations
None. Zero schema or seed changes.

## 8. Dependencies & Impact
- Primary areas: `resources/views/components/ui/`, `resources/views/components/icons/`, and callers across `dnd/`, `permits-licenses/`, `sales-support/`, `bir/`, `inventory/`, `admin/`, `auth/`, `profile/`, `notifications/`, `documents-directory/`, `layouts/`.
- Note exact line numbers were audited during planning; re-verify each target with compact search before editing because unrelated feature work may shift lines.

## 9. UI & Design System
- Follow `DESIGN.md` tokens and component patterns.
- Update `DESIGN.md` → `## Components` only for newly shipped shared `<x-ui.*>` components.

## 10. Acceptance Criteria
- AC-001 (BR-001): Given any migrated `window.confirm()` action (Permits checklist decision, DND reports preset delete), when triggered, then `<x-ui.confirm-dialog>` renders and cancelling leaves data unchanged.
- AC-002 (BR-002, BR-003): Given any migrated cross-module component (`dealer-overview`, `activity-toolbar`, `lifecycle-rail`, `empty-state`, `flash-alerts`, `form-errors`, `date-range-filter`), when rendered across roles, then visuals and form behavior match before migration.
- AC-003 (BR-001, BR-004): Given all 6 roles, when automated tests run after each slice, then zero regressions occur.

## Implementation Slices
Execute after `SPEC-013`. Keep each slice reviewable and avoid overlapping uncommitted files.
- [ ] Slice 1 (14a — Layout & feedback `<x-ui.*>`): Add `dealer-overview`, `activity-toolbar`, `lifecycle-rail`, `resizable-workspace`, `empty-state`/`table-empty-state`, `table-row`, `dealer-company-cell`, `updated-cell`, `timestamp`, `flash-alerts`, `form-errors`, `feedback-toast`, `document-preview-dialog`, `avatar`, `filter-summary`, `icon-button`, `key-value-grid` + PHPUnit render tests — Verify: `php artisan test --filter=UiComponent` & `npm run build`
- [ ] Slice 2 (14b — Forms, dialogs & confirm replacements): Add `date-range-filter`, `dialog` footer standardization, `filter-search :highlighted`, secondary form components, extract inline SVGs to `<x-icons.*>`, replace `window.confirm()` in Permits checklist & DND reports — Verify: affected PHPUnit + `node --test tests/js/dnd-reports.test.mjs` + `npm run build`
- [ ] Slice 3 (14c — Module-specific partials & dead cleanup): Extract DND, Permits, Sales Support, and Documents Directory duplicated partials; verify zero callers before deleting dead legacy files (`prerequisites-tab.blade.php`, unused Breeze profile partial) — Verify: affected PHPUnit feature tests + `npm run build`

## 11. Verification Checklist
### Tier 1 — Automated Tests
- [ ] Run affected PHPUnit feature/view tests (SQLite in-memory) per slice.
- [ ] Run affected `node --test tests/js/...` tests.
- [ ] Run `npm run build` for changed assets.

### Tier 2 — Database Verification
- [ ] N/A — zero DB changes.

### Tier 3 — Browser Verification
- [ ] Verify representative views across all 6 roles at desktop and tablet (`768px`, `1024px`).
- [ ] Capture screenshots and update `DESIGN.md`.

### Canonical Sync (Delta Merge-Back)
- [ ] Document newly shipped shared `<x-ui.*>` / `<x-icons.*>` components in `DESIGN.md`.
- [ ] Update `docs/specs/README.md` status and date.

## 12. Open Questions & Decisions
- **Open**: Ship in 2–3 small slices (e.g., 14a layout/feedback, 14b forms/confirm dialogs, 14c module-only partials) to keep diffs easy to review.
- **Approved (Component tests & cleanup)**: Add one focused PHPUnit Blade render test per new `<x-ui.*>` component; verify zero callers before deleting dead legacy partials immediately; keep CSS class aliases until all callers migrate.

## 13. Completion Evidence
- Implementation summary (Chat 1 of 3): Extracted and migrated 11 shared `<x-ui.*>` components (`dealer-overview`, `activity-toolbar`, `lifecycle-rail`, `resizable-workspace`, `empty-state`, `table-empty-state`, `flash-alerts`, `form-errors`, `feedback-toast`, `document-preview-dialog`, `date-range-filter`) and shared `.ui-empty-state*` / `.ui-date-range-edit` styles in `resources/css/ui.css`, with 30 caller views migrated across DND, Permits, Sales Support, BIR, Inventory, Admin, Notifications, and Documents Directory.
- Tests executed and results:
  - `php artisan test --filter=UiComponentsTest --compact --no-ansi`: 12 passed (108 assertions).
  - `php artisan test tests/Feature/PermitsLicenses/DocumentRenewalWorkspaceTest.php --compact --no-ansi`: 20 passed (269 assertions).
  - `php artisan test --filter="UiComponentsTest|DealerDevelopment|DndDashboard|SalesSupport|PermitsLicenses|LtoInventory|LtoRenewal" --compact --no-ansi`: 227 passed, 12 failed (8 pre-existing 422 validation failures in `DndDashboardTest`/`DealerDevelopmentCreateTest`/`SitePermitsSplitViewTest` from uncommitted `DealerDevelopmentPersistence` changes; 2 fixed in `DocumentRenewalWorkspaceTest` via `<p class="dr-company-name">`; 2 in `SitePermitsSplitViewTest` tied to `createDndSiteWithFiles` 422).
  - `node --test --test-reporter=dot tests/js/ui-primitives.test.js tests/js/ui-helpers.test.mjs tests/js/sales-support-lto-application.test.js`: 52 passed.
  - `npx vite build --logLevel warn`: passed.
- Browser verification results: Flash browser check on `http://127.0.0.1:8007/dashboard` (Permits & Licenses Officer) at `1280x800`, `1024x768`, and `768x1024`: HTTP 200, zero console errors, all `app-*.css`/`utilities-*.css`/`app-*.js` loaded `200 OK`, zero document-level horizontal overflow (`scrollWidth <= innerWidth`). Pre-existing `.permits-dashboard-filters` select/overflow behavior at `1024px`/`768px` noted for `SPEC-016`.
- Known limitations: Remaining Slice 1/2/3 items (`table-row`, `dealer-company-cell`, `updated-cell`, `timestamp`, `avatar`, `filter-summary`, `icon-button`, `key-value-grid`, `window.confirm()` replacements, module-only partials, dead file cleanup) deferred to Chats 2 and 3 of 3.
- Remaining issues: Re-run `DndDashboardTest` and `SitePermitsSplitViewTest` once uncommitted `DealerDevelopmentPersistence` changes are resolved.
