# SPEC-016: Tablet (`768px`–`1024px`) Layouts & Native HTML/CSS Polish

## 1. Status
Draft
- Updated: 2027-01-02
- Updates / Supersedes: `DESIGN.md` (`## Responsive design and accessibility`, `## Frontend verification checklist`); expands desktop-only default in `AGENTS.md` (pending approval)
- Canonical rules merged: No

## 2. Summary
- **Problem**: Several views rely on fixed widths, `!flex-nowrap`, hover-only tiny touch targets, or viewport `@media` queries that overflow, clip, or squeeze between `768px` and `1024px`. A few pure-UI disclosures, focus highlights, thumbnails, and long lists can also adopt zero-JS native HTML/CSS.
- **Purpose**: Make desktop and tablet (`768px`–`1024px` portrait & landscape) clean across all 6 active roles using native CSS/HTML (`@container`, `:has()`, `:focus-within`, `<details>/<summary>`, `loading="lazy"`, `decoding="async"`, `content-visibility: auto`, `@media (hover: none)`).
- **Outcome**: Zero horizontal overflow or cramped controls on tablet, usable touch targets, and lighter rendering with minimal code changes.

## 3. Scope
### In Scope
- **High-priority tablet (`768px`–`1024px`) layout & touch fixes**:
  - Permits: remove `!flex-nowrap` on `permits-licenses/renewals/index.blade.php:14`; add `@container` on `.pl-permits-main` (`permits-sections-tab.blade.php:437`); change `grid-cols-2` → `grid-cols-1 sm:grid-cols-2` in `dashboard-activity.blade.php:28` and `prototype/dealer-compliance/index.blade.php:81`.
  - Inventory: keep `.inventory-worksheet-remove` visible and touch-sized under `@media (hover: none), (pointer: coarse)` (`inventory-worksheet.css:169-181`); add `@container` on `.inventory-worksheet-panel` for 4-col table & signature grid (`inventory-worksheet.css:1-16,213-222`); add `flex-wrap` on `inventory/tasks/show.blade.php:48,66`.
  - BIR: fix `#recent-activity` `table-layout: fixed` squeeze at `<= 1024px` (`bir/dashboard.blade.php:33,47-51`); switch `lg:` filter toolbar to `@container` (`bir/supporting-documents/index.blade.php:15`); add `shrink-0` on badge (`bir/supporting-documents/show.blade.php:12-15`).
  - Sales Support: `#lto-range-form` `grid-cols-1 sm:grid-cols-2` (`applications/index.blade.php:61`); `attachment-chip.blade.php:70` 3-col stack below `lg:`; replace `absolute right-8` clear button (`draft-item.blade.php:96`); lightbox padding `px-12 sm:px-14` (`showroom-photos-dialog.blade.php:149-179`); `@container` on `.pl-permits-main` (`create.blade.php:39`, `renewals/show.blade.php:119`); table scroll checks (`applications/index.blade.php:108-115`, `renewals/index.blade.php:45-54`).
  - DND: `#dd-range-form` `grid-cols-1 sm:grid-cols-2` (`dnd/dealer-development/index.blade.php:133`); remove fixed `min-w-[200px]`/`[220px]` on narrow dialogs (`bulk-add-dialog.blade.php:137`, `drilldown-dialog.blade.php:15`); clamp `w-60`/`w-72` report menus (`dnd/reports/index.blade.php:99`, `header-toolbar.blade.php:44`); `@container`/`lg:grid-cols-3` on `section-card.blade.php:85,141,238`; wrap `grid-cols-3`/`grid-cols-2` in `bulk-add-dialog.blade.php:37,191` & `export-dialog.blade.php:13`.
  - System Admin: wrap 5-col dashboard KPI cards & drop `!basis-36` (`admin/dashboard-overview.blade.php:15,51`); `#user-month` `lg:flex-[1_1_10rem]` & group secondary Users row actions into `<x-ui.dropdown-menu>` (`admin/users/index.blade.php:129,188-198`).
  - Cross-cutting: `#notif-range-form` `grid-cols-1 sm:grid-cols-2` (`notifications/index.blade.php:129`); `@container` on `documents-directory/file-list.blade.php:15`, `admin/audit-logs/index.blade.php:43-87`, `admin/settings/index.blade.php:14-18,89-99`, `profile/edit.blade.php:39-61`, `sales-support/applications/partials/checklist-panel.blade.php:27`, `permits-licenses/corporate-documents/index.blade.php:70`; `documents-directory/index.blade.php:105` (`w-44`), `item-dialogs.blade.php:66`; raise `auth/demo-account-picker.blade.php:15` 3-col breakpoint from `1024px` to `1120px`.
- **Native HTML/CSS polish (zero-JS wins)**:
  - `<details>/<summary>` for local-only disclosures: `lease-details-section.blade.php:764-775`, `read-only-dossier.blade.php:316-327`, `dnd/reports/index.blade.php:51-67,138-174`, `accreditation-panel.blade.php:158-186`, `sales-support/renewals/show.blade.php:62-76`.
  - `:focus-within` / `:has()`: `project-plan-section.blade.php:131-134,267,296`, `draft-item.blade.php:425-445` (`.lto-modal-confirm-row:has(input:checked)`), `inventory/tasks/worksheet.blade.php:76-107` (`tr:has(input[aria-invalid="true"])`), `business-permit-package.blade.php:193`.
  - `loading="lazy" decoding="async"` on thumbnail pickers/grids (`representative-preset-dialog`, `secretary-preset-picker`, `preset-modal`, `showroom-photos-dialog`, `corporate-documents/preview.blade.php:19`, `layouts/app.blade.php:119`, `profile/edit.blade.php:92`).
  - `content-visibility: auto` with `contain-intrinsic-size` on long lists/grids (`notifications/index.blade.php:181-247`, `documents-directory/{admin-root,index,file-list}`, `admin/{audit-logs,users}`, `bir/{dashboard,rows}`, `dnd/{leases-dashboard-card,reports dialogs}`, `permits-licenses/{corporate-documents,company-record}`, `sales-support/{presets,representative-preset-dialog}`, `inventory/tasks/worksheet.blade.php`).
- Update `DESIGN.md` → `## Responsive design and accessibility` and `## Frontend verification checklist`.
- **Modern Web Guidance guides to retrieve before coding**: `form-factor-adaptation`, `size-aware-styling`, `responsive-design`, `css-layout`, `usage-aware-component-variations`, `defer-rendering-heavy-content`, `interactions-in-complex-layouts`, `search-hidden-content`, `content-first-noise-reduction`, `improve-text-layout-and-legibility`, `motion` (via `npx.cmd -y modern-web-guidance@latest retrieve "<id>"`). External refs: MDN Baseline checks for tablet browser support.

### Out of Scope
- Mobile layouts (`< 768px`).
- Replacing `<div role="progressbar">` in `sticky-stepper.blade.php` with `<progress>` (cross-browser vendor CSS churn).
- Backend queries, routes, or authorization changes.

## 4. Business Rules
- BR-001: Preserve desktop (`1280px+`) visual design identically.
- BR-002: Ensure tablet portrait (`768px`) and landscape (`1024px`) render without unintended horizontal page overflow, clipped popovers, or overlapping controls.
- BR-003: Ensure touch/stylus targets remain usable on tablet (`hover: none`, `pointer: coarse`).
- BR-004: Keep native disclosures keyboard-accessible (Enter/Space) and respect `prefers-reduced-motion`.

## 5. Roles & Authorization
No authorization changes across all 6 active roles.

## 6. Workflow & State Transitions
No workflow changes. Only pure local disclosure toggles shift from Alpine `x-show` to native `<details>/<summary>`.

## 7. Data Model & Migrations
None. Zero schema or seed changes.

## 8. Dependencies & Impact
- CSS files: `ui.css`, `dealer-development.css`, `dashboard-cards.css`, `inventory-worksheet.css`, `permits-workspace.css`, `permits-licenses-prototype.css`.
- Blade views listed in Section 3 across all 6 roles and cross-cutting layouts.
- Note: coordinate with `SPEC-013` (especially `<x-ui.dropdown-menu>` used to declutter Admin Users row actions).

## 9. UI & Design System
- Follow `DESIGN.md` tokens and desktop reference layouts.
- Document verified tablet breakpoints (`768px`, `1024px`) in `DESIGN.md`.

## 10. Acceptance Criteria
- AC-001 (BR-001, BR-002): Given desktop (`1280px+`) and tablet (`768px`, `1024px`), when visiting every listed view across all 6 roles, then zero unintended horizontal page overflow, clipped popovers, or overlapping controls occur.
- AC-002 (BR-003): Given touch/coarse pointer mode on tablet, when editing the Inventory worksheet, then row-remove controls remain visible and tappable.
- AC-003 (BR-004): Given migrated `<details>/<summary>` disclosures, when toggled via mouse or keyboard, then sections expand/collapse smoothly without Alpine toggle state.

## Implementation Slices
Note: Re-check target selectors before editing; line numbers recorded during draft may shift.
- [ ] Slice 1 (Top 3 tablet bugs): Fix Permits `!flex-nowrap` (`renewals/index.blade.php`), Inventory touch remove target + `@container` (`inventory-worksheet.css`, `inventory/tasks/show.blade.php`), and BIR `#recent-activity` table squeeze (`bir/dashboard.blade.php`) — Verify: `npm run build` + `768px`/`1024px`/`1280px` screenshots
- [ ] Slice 2 (Remaining role tablet layouts): Apply `@container`, responsive `grid-cols-1 sm:grid-cols-2`, and narrow dialog fixes across Permits, Sales Support, DND, Admin, and cross-cutting views (coordinate Admin Users dropdown with `SPEC-013`) — Verify: `npm run build` + affected PHPUnit tests
- [ ] Slice 3 (Native HTML/CSS polish): Migrate local disclosures to `<details>/<summary>`, add `:has()`/`:focus-within`, `loading="lazy" decoding="async"`, and `content-visibility: auto` on listed views — Verify: `npm run build` + keyboard/reduced-motion spot check

## 11. Verification Checklist
### Tier 1 — Automated Tests
- [ ] Run affected PHPUnit tests (SQLite in-memory) and `node --test tests/js/...`.
- [ ] Run `npm run build` for changed CSS/Blade assets.

### Tier 2 — Database Verification
- [ ] N/A — zero DB changes.

### Tier 3 — Browser Verification
- [ ] Capture screenshots at `768px`, `1024px`, and `1280px+` for Permits renewals, Inventory worksheet, BIR dashboard/list, Sales Support LTO App/Renewal, DND directory/reports, Admin dashboard/users, Notifications, and Documents Directory.
- [ ] Update `DESIGN.md` tablet checklist.

### Canonical Sync (Delta Merge-Back)
- [ ] Fold verified tablet (`768px`–`1024px`) rules into `DESIGN.md` and update desktop-only wording in `AGENTS.md` if approved.
- [ ] Update `docs/specs/README.md` status and date.

## 12. Open Questions & Decisions
- **Approved**: Mobile (`< 768px`) stays out of scope.
- **Approved (Tablet sidebar)**: Keep existing app shell/sidebar behavior unchanged for now; make inner panels and tables adapt cleanly via `@container` and horizontal table scroll at `768px`–`1024px`.
- **Open**: Fix the 3 worst tablet bugs first (`permits` `!flex-nowrap`, `inventory` touch remove button & signature grid, `bir` table squeeze) as a quick initial slice.

## 13. Completion Evidence
- Implementation summary: Pending approval (Draft).
- Tests executed and results: N/A.
- Browser verification results: N/A.
- Known limitations: None yet.
- Remaining issues: Review and approve after `SPEC-013`–`SPEC-015` (or cherry-pick top 3 tablet bugs anytime).
