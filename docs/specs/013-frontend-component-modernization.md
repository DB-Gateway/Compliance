# SPEC-013: Sticky Edit/Save/Cancel & Core `<x-ui.*>` Primitives

## 1. Status
Implemented — Verified (DND Tier 3 passed; Admin Tier 3 requires Admin sign-in)
- Updated: 2027-01-02
- Updates / Supersedes: `DESIGN.md` (`## Components`, `## Responsive design and accessibility`, `## Frontend verification checklist`)
- Canonical rules merged: Yes (`DESIGN.md` updated for sticky bar + core primitives)

## 2. Summary
- **Problem**: Page-level `Edit`/`Save`/`Cancel` bars drift from DND Dealer Development's canonical sticky pattern, and core primitives (dropdown/popover menus, tabs, checkboxes, slide-over drawers) are duplicated across views instead of living in `<x-ui.*>`.
- **Purpose**: Standardize page-level sticky action bars and introduce the core domain-free `<x-ui.*>` primitives backed by native browser APIs (`popover="auto"`, `role="tablist"`, `<dialog>` drawer variant).
- **Outcome**: Consistent interaction and styling across all 6 active roles, less duplicated markup/JS, and clean primitives ready for later extraction into a standalone UI package for other internal systems.
- **Related specs**: Split from original broad modernization draft into `SPEC-013` (primitives & sticky actions), `SPEC-014` (cross-module layout/feedback components), `SPEC-015` (shared JS helpers), and `SPEC-016` (tablet & native CSS/HTML polish).

## 3. Scope
### In Scope
- **Shared sticky `Edit`/`Save`/`Cancel` bar** (page/section panels only — modal and dialog footers excluded):
  - Promote `.dd-sticky-section-actions` (`position: sticky; bottom: 0; z-index: 4; padding-block: 10px; border-top: 1px solid var(--ui-divider); background: var(--ui-surface)`) and companion `scroll-margin-bottom: 76px` on `:is(input, textarea, select, button)` from `resources/css/dealer-development.css:6103-6114` into shared `resources/css/ui.css`.
  - Canonical pattern (`dnd/dealer-development/partials/section-actions.blade.php:1-25`): natural button width (no `w-40`), `Edit` (`variant="secondary"`, `size="md"`, `<x-icons.pencil width="15" height="15" />`), `Cancel` (`variant="secondary"`, `size="sm"`, no icon), `Save` (`variant="primary"`, `size="sm"`, no icon, `Save` / `Save Changes` / `Saving…`).
- **Core `<x-ui.*>` primitives**:
  - `<x-ui.dropdown-menu>` (Popover API `popover="auto"` + `popovertarget`, light-dismiss & Escape).
  - `<x-ui.tabs>` (`role="tablist"` / `aria-selected`).
  - `<x-ui.checkbox>` (consistent label, error, disabled, spacing).
  - `<x-ui.dialog>` `drawer` variant (replaces duplicated inline `.audit-drawer` and `.user-drawer` `<style>` blocks).
- Update `DESIGN.md` (`## Components`, `## Responsive design and accessibility`, `## Frontend verification checklist`) for shipped primitives and tablet (`768px`–`1024px`) rules.
- **Modern Web Guidance guides to retrieve before coding**: `menu`, `viewport-aware-dropdowns`, `context-menu`, `position-aware-tooltips`, `tabs`, `dialog`, `navigation-drawer`, `prevent-page-scroll-under-modal-dialog`, `natural-interactions`, `checkbox`, `brand-consistent-forms` (via `npx.cmd -y modern-web-guidance@latest retrieve "<id>"`). External refs: [WAI-ARIA APG](https://www.w3.org/WAI/ARIA/apg/patterns/) and MDN Baseline checks.

### Out of Scope
- Modal/dialog footer buttons.
- Backend controllers, routes, queries, migrations, or authorization rules.
- Mobile layouts (`< 768px`).
- Extracting the separate standalone UI package repository (future `SPEC-017`).

## 4. Business Rules
- BR-001: Preserve all existing workflow behavior, form field names/values, validation, CSRF, and audit logging identically.
- BR-002: Reuse canonical Gateway tokens from `resources/css/tokens.css` and `DESIGN.md`.
- BR-003: Keep component APIs domain-free (no hardcoded GW-CMS routes, roles, or module logic) for reuse by other internal systems.
- BR-004: Preserve or improve accessibility semantics (`aria-label`, `aria-expanded`, `aria-selected`, `role="tablist"`, keyboard Tab/Enter/Space/Escape).
- BR-005: Check uncommitted changes in `dealer-development-entry.js`, `permits-licenses-prototype.js`, and `resources/views/permits-licenses/*` before editing.

## 5. Roles & Authorization
No authorization changes. All 6 active roles in `User::ROLES` (`system_admin`, `dnd`, `permits_licenses`, `bir`, `sales_support`, `inventory`) retain existing middleware, record scope, and feature gates (`config/compliance.php`).

## 6. Workflow & State Transitions
- No domain state transitions change.
- Dropdowns/popovers delegate open/close/Escape/light-dismiss/top-layer stacking to native `popover="auto"`.

## 7. Data Model & Migrations
None. Zero schema or seed changes.

## 8. Dependencies & Impact
### Sticky `Edit`/`Save`/`Cancel` Targets (non-modal/non-dialog only)
- Canonical CSS: `resources/css/dealer-development.css:6103-6114` → `resources/css/ui.css`.
- DND internal rail: `dnd/dealer-development/create.blade.php:531-533,576-578`, `partials/lifecycle-rail.blade.php:73-82`.
- Sales Support: `sales-support/applications/create.blade.php:77-103`, `sales-support/renewals/show.blade.php:163-184`, `partials/accreditation-panel.blade.php:194-214`, `application-details-panel.blade.php:71-101,236-272`, `photos-panel.blade.php:179-227`, `supporting-documents-panel.blade.php:72-113`.
- Permits & Licenses: `permits-licenses/sites/partials/business-permit-package.blade.php:231-257`, `permits-sections-tab.blade.php:370-398,407-430`. (`464`, `504`, `548` confirmed modal footers — unchanged.)
- BIR: `bir/supporting-documents/show.blade.php:120-128`.
- Inventory: `inventory/tasks/worksheet.blade.php:2-5`.
- System Admin: `admin/areas-branches/edit.blade.php:21-24`, `admin/users/edit.blade.php:42-48`.

### Core Primitive Targets
- `<x-ui.dropdown-menu>`: `components/dropdown.blade.php:17` (replaces clickable `<div @click>`), `layouts/notifications-popup.blade.php:2-6`, `documents-directory/item-actions.blade.php:1-17`, `dnd/leases-dashboard-card.blade.php:184-205`, `dnd/dealer-development/partials/read-only-dossier.blade.php:881-902`, `dnd/reports/index.blade.php:85-133`, `dnd/reports/partials/header-toolbar.blade.php:29-88`, `dnd/reports/partials/section-card.blade.php:152-201`.
- `<x-ui.tabs>`: `notifications/index.blade.php:47-69`, `bir/dashboard.blade.php:37-43`, `permits-licenses/sites/show.blade.php:42-62`, `inventory/dashboard.blade.php:26-34`, `layouts/notifications-popup.blade.php:14-21`.
- `<x-ui.checkbox>`: `admin/areas-branches/branch-fields.blade.php:39`, `admin/reset-data-option.blade.php:2`, `admin/reset-data-dialogs.blade.php:36`, `admin/users/branch-options-script.blade.php:65-73`, `documents-directory/item-dialogs.blade.php:25,48,52,56`, `auth/login.blade.php:108`, `permits-licenses/sites/show.blade.php:173-176`, `onboard-site-dialog.blade.php:71-74`, `inventory/tasks/show.blade.php:166`, `sales-support/applications/partials/draft-item.blade.php:419-435,450-465`.
- `<x-ui.dialog>` `drawer` variant: `admin/audit-logs/index.blade.php:20-37`, `admin/users/index.blade.php:9-32`.

## 9. UI & Design System
- Components live in `resources/views/components/ui/` with styles in `resources/css/ui.css`.
- Reuse `<x-icons.*>` for icons. Keep touch-friendly hit targets for tablet (`768px`–`1024px`).
- Existing semantic HTML baseline: `<dialog>` 1 (`role="dialog"` 0), `role="button"` 0, `<div @click>` 2 (`components/dropdown.blade.php:17` migrated here; `permits-sections-tab.blade.php:69` event-delegation wrapper stays).

## 10. Acceptance Criteria
- AC-001 (BR-001, BR-002): Given any migrated page-level `Edit`/`Save`/`Cancel` bar across all 6 roles, when scrolled or interacted with, then buttons match DND's canonical size, width, icons, and sticky bottom behavior; modal/dialog footers stay unchanged.
- AC-002 (BR-003, BR-004): Given any migrated `<x-ui.dropdown-menu>` using `popover="auto"`, when triggered, Escape-pressed, or clicked outside, then it opens/closes in the top layer with zero clipping and no custom outside-click listener.
- AC-003 (BR-002, BR-004): Given migrated `<x-ui.tabs>`, `<x-ui.checkbox>`, and `<x-ui.dialog>` drawer variant, when rendered at desktop and tablet (`768px`, `1024px`), then visuals match `DESIGN.md` tokens, keyboard navigation works, and form submissions match prior behavior.

## Implementation Slices
Execute clean primitive/CSS slices first; defer callers with uncommitted edits until settled.
- [x] Slice 1 (Sticky action bar CSS): Promote `.dd-sticky-section-actions` → `.ui-sticky-section-actions` (keep alias) in `resources/css/ui.css`, referencing `resources/css/dealer-development.css` — Verify: `npm run build`
- [x] Slice 2 (New `<x-ui.*>` primitives + render tests): Add `dropdown-menu`, `tabs`, `checkbox`, and `<x-ui.dialog>` `drawer` variant under `resources/views/components/ui/` + focused PHPUnit Blade render tests — Verify: `php artisan test --filter=UiComponent`
- [x] Slice 3 (Clean-file sticky bar migrations): Migrate DND internal rail, BIR, Inventory, and Admin targets listed in Section 8 (plus Permits & Sales Support sticky bars; unrelated dirty edits preserved) — Verify: targeted PHPUnit tests + `npm run build`
- [x] Slice 4 (Clean-file primitive migrations): Migrate `components/dropdown.blade.php`, `admin/audit-logs/index.blade.php`, `admin/users/index.blade.php`, `admin/areas-branches/branch-fields.blade.php`, `admin/reset-data-option.blade.php`, `documents-directory/item-dialogs.blade.php`, `permits-licenses/sites/show.blade.php`, `onboard-site-dialog.blade.php`, and `inventory/tasks/show.blade.php` (`auth/login.blade.php` skipped: uses standalone `login-des.css` without `ui.css`; page-navigation `<nav>` links kept as `aria-current="page"` per MWG `tabs` guidance) — Verify: targeted PHPUnit tests + `npm run build`
- [x] Slice 5 (Deferred dirty-tree callers): Migrate `dnd/leases-dashboard-card.blade.php`, `dnd/reports/index.blade.php`, `dnd/reports/partials/header-toolbar.blade.php`, `sales-support/applications/partials/draft-item.blade.php`, and `layouts/notifications-popup.blade.php` (preserving all unrelated uncommitted edits) — Verify: affected PHPUnit + `node --test` + `npm run build`

## 11. Verification Checklist
### Tier 1 — Automated Tests
- [x] Run affected PHPUnit tests on in-memory SQLite.
- [x] Run affected `node --test tests/js/...` tests.
- [x] Run `npm run build` after asset changes.

### Tier 2 — Database Verification
- [x] N/A — zero DB changes.

### Tier 3 — Browser Verification
- [x] Verify DND Dashboard Leases `Expiring` popover and DND Reports `Add Section` / `Presets` popovers at desktop (`1280px`) and tablet (`1024px`, `768px`).
- [ ] Verify `/admin/users`, `/admin/audit-logs`, and `/admin/branches/1/edit` drawers/checkboxes/sticky bar in browser once signed in as System Administrator.

### Canonical Sync (Delta Merge-Back)
- [x] Document shipped primitives and sticky action rules in `DESIGN.md`.
- [x] Update `docs/specs/README.md` status and date.

## 12. Open Questions & Decisions
- **Approved**: Keep `<x-ui.dialog>` native `<dialog>` base.
- **Approved (Browser support)**: Modern desktop and tablet browsers (latest Chrome, Edge, Firefox, Safari) with lightweight CSS/JS fallback only when `<= 20` lines and no new packages (recorded in `AGENTS.md`).
- **Approved (Dirty working tree)**: Create new `<x-ui.*>` components and shared CSS/JS on clean files first; defer dirty/uncommitted callers until committed.
- **Approved (Package naming contract)**: Prefix all new shared components and classes with `ui-*` only (`ui-sticky-section-actions`, etc.) and keep existing `dd-*`/`pl-*`/`dr-*` aliases temporarily so nothing breaks.
- **Approved (Sticky bar behavior)**: Match DND identically — sticky bottom bar whenever `Edit`, `Cancel`, or `Save` is visible on a page section (modals/dialogs excluded).
- **Approved (Save label rule)**: Standardize visual/size/natural-width/sticky/no-icon strictly to DND; use `Save` / `Save Changes` / `Saving…` everywhere except explicit upload-only actions where `Save & Upload` adds clarity.
- **Approved (Component tests)**: Add one focused PHPUnit Blade render test per new `<x-ui.*>` component (props, ARIA, slots, keyboard attributes) plus `node --test` for any new JS helper.
- **Approved (Legacy cleanup)**: Verify zero callers before deleting dead legacy partials immediately; keep CSS class aliases until all callers migrate.

## 13. Completion Evidence
- Implementation summary:
  - **Slice 1 (Sticky bar CSS):** Promoted `.ui-sticky-section-actions` (with `.dd-sticky-section-actions` alias, `.ui-panel` `overflow: clip`, `scroll-margin-bottom: 76px`, and button press feedback) into `resources/css/ui.css`; removed duplicate rule from `resources/css/dealer-development.css`; updated `section-actions.blade.php`.
  - **Sticky bar caller migrations (all 6 roles):** Migrated DND (`create.blade.php`, `lifecycle-rail.blade.php`), BIR (`supporting-documents/show.blade.php`), Inventory (`tasks/worksheet.blade.php` + updated `LtoInventoryWorkflowTest.php`), Admin (`areas-branches/edit.blade.php`, `users/edit.blade.php`), Permits (`business-permit-package.blade.php`, `permits-sections-tab.blade.php`), and Sales Support (`applications/create.blade.php`, `renewals/show.blade.php`, `accreditation-panel.blade.php`, `application-details-panel.blade.php`, `photos-panel.blade.php`, `supporting-documents-panel.blade.php`) using Hydrogen Medium subagents while preserving unrelated uncommitted edits and keeping modal/dialog footers untouched.
  - **Slice 2 (Core `<x-ui.*>` primitives):** Added `dropdown-menu.blade.php` (`popover="auto"` + `popovertarget`), `tabs.blade.php` (`role="tablist"`/`role="tab"`, `underline`/`pill`), `checkbox.blade.php` (`accent-color`), and `drawer` variant on `dialog.blade.php` (`drawer` prop or `variant="drawer"`). Added matching styles and modal `overscroll-behavior: contain` in `resources/css/ui.css`, created `resources/js/ui/primitives.js` (tabs keyboard/click sync + compact popover positioning fallback), wired `initUiPrimitives()` in `resources/js/app.js`, and added `tests/Feature/UiComponentsTest.php`.
  - **Slice 4 & 5 (Caller migrations):** Migrated Admin drawers (`audit-logs/index.blade.php`, `users/index.blade.php`) to `<x-ui.dialog drawer>`, checkboxes (`branch-fields.blade.php`, `item-dialogs.blade.php`, `sites/show.blade.php`, `onboard-site-dialog.blade.php`, `inventory/tasks/show.blade.php`, `reset-data-option.blade.php`, `draft-item.blade.php`) to `<x-ui.checkbox>` / `.ui-checkbox`, dropdowns (`components/dropdown.blade.php`, `dnd/leases-dashboard-card.blade.php`, `dnd/reports/index.blade.php`, `dnd/reports/partials/header-toolbar.blade.php`) to native `popover="auto"` + `popovertarget`, and `layouts/notifications-popup.blade.php` tablist to `data-ui-tablist` with roving `tabindex`. Kept `<a href>` page navigation links (`notifications/index`, `bir/dashboard`, `inventory/dashboard`, `permits-licenses/sites/show`) as `<nav>` with `aria-current="page"` per MWG `tabs` guidance; kept `auth/login.blade.php` standalone (`login-des.css`).
  - **Final cleanup & JS test:** Migrated remaining clean checkboxes (`admin/reset-data-dialogs.blade.php` Dealer Operations group checkbox and `admin/users/branch-options-script.blade.php` dynamic branch picker checkbox) to `ui-checkbox`. Added `tests/js/ui-primitives.test.js`. Fixed unlayered CSS conflicts on native popovers in `resources/css/dashboard-cards.css`, `resources/css/dnd-reports.css`, and `resources/css/ui.css`.
- Tests executed and results:
  - Sticky bar slice: 127/128 PHPUnit tests passed (1 pre-existing unrelated failure in `DealerDevelopmentCreateTest > owned dealer saves property details without lease contract or…` expecting `Site Details` on dashboard); 29/29 affected JS tests passed; `pint --test tests/Feature/LtoInventoryWorkflowTest.php` passed; `vite build --logLevel warn` exited 0.
  - Slice 2: `php artisan test --compact --no-ansi --filter=UiComponent` — 4 passed (60 assertions); `pint --test tests/Feature/UiComponentsTest.php` passed; `node --check resources/js/ui/primitives.js` exited 0; `vite build --logLevel warn` exited 0.
  - Slice 4 & 5: `php artisan test --compact --no-ansi tests/Feature/UiComponentsTest.php tests/Feature/UsersAndRolesInterfaceTest.php tests/Feature/BranchAdministrationTest.php tests/Feature/LtoInventoryWorkflowTest.php tests/Feature/PermitsLicenses/PermitsRoleAndAccessTest.php tests/Feature/DndDashboardRedesignTest.php` — 31 passed (549 assertions); `node --test --test-reporter=dot tests/js/dnd-reports.test.mjs tests/js/notification-panel.test.js` — 11/11 passed; `vite build --logLevel warn` exited 0.
  - Final Tier 1 pass: `vite build --logLevel warn` exited 0; `node --test --test-reporter=dot tests/js/ui-primitives.test.js tests/js/dnd-reports.test.mjs tests/js/notification-panel.test.js tests/js/sales-support-lto-application.test.js tests/js/site-permits-workspace.test.js tests/js/workspace-feedback.test.js` — **43/43 passed**; `php artisan test --compact --no-ansi --filter=UiComponent` — **4 passed (60 assertions)**.
- Browser verification results (`http://127.0.0.5:8000`, DND Officer session):
  - `/dashboard`: **PASS** at `1280x800`, `1024x768`, `768x1024` — Leases `Expiring` popover starts hidden, opens directly under trigger, labels/counts aligned, closes on `Escape`, zero console errors, zero horizontal overflow.
  - `/dnd/dealer-development/reports`: **PASS** at `1280x800`, `1024x768`, `768x1024` — `Add Section` and `Presets` popovers start hidden, open cleanly on top, close on `Escape`, zero console errors, zero page-level horizontal overflow (minor internal horizontal scrollbar inside Presets popover).
  - `/admin/users`, `/admin/audit-logs`, `/admin/branches/1/edit`: returned HTTP `403` because current browser session is DND Officer.
- Known limitations: `resources/css/ui.css` `.ui-success-steps` `border-left: 4px solid var(--ui-status-done)` is pre-existing styling left untouched. `auth/login.blade.php` does not load `ui.css`. Page-navigation `<nav>` links intentionally remain links rather than `role="tab"`. Minor internal horizontal scrollbar inside DND Reports `Presets` popover.
- Remaining issues: Re-run browser check for `/admin/*` drawers, checkboxes, and sticky bar after signing in as System Administrator.
