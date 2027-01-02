# SPEC-012: DND Reports Builder

## 1. Status
Implemented (Tier 1 & Tier 2 Verified; Tier 3 Browser Verification Pending)
- Updated: 2026-12-29
- Updates / Supersedes: None (additive module gated by `config('compliance.features.dnd_reports')`)
- Canonical rules merged: N/A

## 2. Summary
- **Business problem and purpose:** Dealers Network Development (DND) officers and System Administrators need an interactive, multi-section reporting workspace inside GW-CMS to analyze live dealership and lease records using Matrix, Tabular, and Bar Chart views, filter globally and per section (`AND`/`OR`), drill down into authorized dealer/lease records, save reusable presets and bulk packs, and export real PDF and Excel (`.xlsx`) reports.
- **Expected outcome:** A native Laravel 12 + Blade + Alpine.js + Tailwind v3 Reports workspace under DND navigation (`dnd.dealer-development.reports.*`) backed by live DND-only records, dynamic escalated rent (`LeaseRent::amounts()`), shared-lease deduplication by `SiteLease::id`, audited exports, and Gateway UI components (`DESIGN.md`).
- **Source reference:** Approved integration plan (`cmc_dnd_reports_integration_plan.md`) and UI/behavior reference (`compliance_lease_report_builder_v3.tsx`).

## 3. Scope
### In Scope
- Feature-gated DND Reports workspace (`config('compliance.features.dnd_reports')`, default `false`).
- Live DND-only dataset (`DealerApplication` + `Site` + current `SiteLease`, respecting `Site`'s `renewal_samples` global scope).
- Multi-section report builder supporting **Matrix**, **Tabular**, and **Bar Chart** views with global and per-section `AND`/`OR` filters.
- Dynamic rent and lease evaluation using `CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'))`, `LeaseRent::amounts($lease, $today)['current_rent']`, `LeaseDirectory::termOverview()`, and `SiteLease::applicableEndDate()`.
- Shared-lease deduplication by unique `SiteLease::id` (`sites.current_lease_id`) across `lease_count`, `sum_rent`, `avg_rent`, Tabular totals, PDF, and XLSX.
- Personal report presets and bulk packs for `dnd`; personal + shared (`scope = 'shared'`) presets and bulk packs for `system_admin`.
- Real PDF (`setasign/tfpdf`) and Excel `.xlsx` (`ZipArchive` + `XMLWriter`) exports stored privately with authorized downloads, `AuditLogger` events, and scheduled TTL retention pruning.
- Export History backend authorized for both `system_admin` (all jobs) and `dnd` (own jobs only), with UI gated behind `dnd_reports_history_ui_for_dnd` (default `false`; rendered for `system_admin` only).

### Out of Scope
- `lessor` field (removed — not in schema).
- `permitCompliance` field (removed — DND-only scope, zero dependency on Permits & Licenses).
- `document` field / multi-document matrix (deferred to Phase 2).
- Showing Export History UI controls to `dnd` users (backend ready; UI hidden while `dnd_reports_history_ui_for_dnd === false`).
- Modifying existing `POST /dnd/dealer-development/export` (`DealerDevelopmentReport::workbook()`).
- Scheduled/emailed recurring reports, non-DND module builders, mobile/tablet layouts, and creating test/demo accounts or mock dealers in the live database.

## 4. Business Rules
- **BR-001 (Feature Gate):** All `/dnd/dealer-development/reports*` routes require `config('compliance.features.dnd_reports') === true` (returns `404` when disabled; navigation link hidden).
- **BR-002 (Dynamic Clock & Rent):** All date evaluations (`asOf`, `expiryWindow`, `remainingValidityDays`, `leaseStatus`, export filenames, PDF/XLSX headers) use `CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'))`. Current monthly rent is computed via `LeaseRent::amounts($lease, $today)['current_rent']`. Owned sites and leases with `null` `current_rent` (future start, expired, pre-terminated, or incomplete dates) are treated as `null` (`N/A` / `—`) and excluded from `avg_rent` denominators.
- **BR-003 (Pre-termination Override):** Expiry date uses `SiteLease::applicableEndDate()` (pre-termination date overrides `end_date` when valid) and `SiteLease::noticeCutoff($today)` (6-month notice cutoff).
- **BR-004 (Shared-Lease Deduplication):** When multiple active dealer rows reference the same `SiteLease::id` (`sites.current_lease_id`), `lease_count`, `sum_rent`, `avg_rent`, and Tabular rent totals deduplicate by unique `leaseId` so shared hub leases are never double-counted. `count` counts dealers; `avg_validity` averages non-null `remainingValidityDays` across unique leases (or per-row when `leaseId` is null, which has `null` validity anyway).
- **BR-005 (Removed & Deferred Fields):** `lessor`, `permitCompliance`, and `document` are strictly forbidden. Server endpoints reject any request containing them with HTTP `422`. Legacy saved presets containing unknown/removed keys are gracefully sanitized on read with a non-blocking warning metadata flag (`warnings: string[]`).
- **BR-006 (Conditional Dealer Operational Status):** When `config('compliance.features.dealer_operational_status') === false`, `dealerStatus` is omitted from active UI filter/dimension pickers and sanitized if encountered in saved presets.
- **BR-007 (Locked Tabular First Column):** In Tabular sections, `dealer` (`Dealer Name`) is always locked as column 1 and cannot be removed or reordered.
- **BR-008 (Checkmark Metric Constraint):** In Matrix sections, `matrixValue = 'checkmark'` is only valid when `rowField === 'dealer'`. Changing `rowField` away from `dealer` falls back to `count` in UI and is rejected (`422`) on direct API submission if mismatched.
- **BR-009 (Export Integrity & Failure Handling):** XLSX exports store numeric metrics as numeric XML cells (`t="n"`), enforce unique sheet names `<= 31` chars (stripping `\ / ? * [ ] :`), and neutralize spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`) by prefixing a single quote `'` on string cells. PDF exports use `setasign/tfpdf`, support `landscape` and `portrait`, draw vector bar charts, and verify UTF-8 `₱` glyph support or fall back cleanly to `PHP `. Failed exports persist `status = 'failed'`, record an audit log entry, and return HTTP `500` — never a false success response.
- **BR-010 (Canonical Labels):** Use `Site::FACILITY_TYPES` (`Main Facility`, `Satellite`, `Stock Yard`), `Site::REGIONS`, `Site::CLASSIFICATIONS`, `DealerDevelopmentController::statusLabels()` (`Pending`, `Completed`), and `DealerApplication::LIFECYCLE_SECTIONS` (`Site Details` for Owned sites on `lease-details`).

## 5. Roles & Authorization
- **`User::ROLE_DND`:** Full access to Reports page, dataset, personal presets (`scope = 'personal'`, `owner_user_id = auth()->id()`), personal bulk packs, PDF/XLSX export generation, and own export history + downloads (`requested_by = auth()->id()`). Cannot view/modify other users' personal presets/packs, cannot create/modify/delete shared presets/packs, cannot view or download other users' export jobs. Export History UI trigger is hidden while `config('compliance.features.dnd_reports_history_ui_for_dnd') === false`.
- **`User::ROLE_SYSTEM_ADMIN`:** Full access to Reports page, dataset, personal + shared (`scope = 'shared'`) presets and bulk packs, PDF/XLSX export generation, and all export history + downloads. Export History UI trigger is visible.
- **All other roles (`bir`, `permits_licenses`, `sales_support`, `inventory`):** HTTP `403` on all routes; navigation link hidden.
- **Unauthenticated / inactive / password-change-required users:** Standard `auth`, `active`, `password.changed` middleware redirects/denials.

## 6. Frozen API & Data Contract

### 6.1 Routes
All routes live under `middleware(['auth', 'active', 'password.changed', 'role:dnd,system_admin', 'feature:dnd_reports'])`, prefix `dnd/dealer-development/reports`, route name prefix `dnd.dealer-development.reports.`:

| Method | Path | Controller Method | Route Name |
|---|---|---|---|
| `GET` | `/dnd/dealer-development/reports` | `ReportsController@index` | `dnd.dealer-development.reports.index` |
| `GET` | `/dnd/dealer-development/reports/dataset` | `ReportsController@dataset` | `dnd.dealer-development.reports.dataset` |
| `POST` | `/dnd/dealer-development/reports/presets` | `ReportsController@storePreset` | `dnd.dealer-development.reports.presets.store` |
| `PATCH` | `/dnd/dealer-development/reports/presets/{preset}` | `ReportsController@updatePreset` | `dnd.dealer-development.reports.presets.update` |
| `DELETE` | `/dnd/dealer-development/reports/presets/{preset}` | `ReportsController@destroyPreset` | `dnd.dealer-development.reports.presets.destroy` |
| `POST` | `/dnd/dealer-development/reports/bulk-packs` | `ReportsController@storeBulkPack` | `dnd.dealer-development.reports.bulk-packs.store` |
| `PATCH` | `/dnd/dealer-development/reports/bulk-packs/{bulkPack}` | `ReportsController@updateBulkPack` | `dnd.dealer-development.reports.bulk-packs.update` |
| `DELETE` | `/dnd/dealer-development/reports/bulk-packs/{bulkPack}` | `ReportsController@destroyBulkPack` | `dnd.dealer-development.reports.bulk-packs.destroy` |
| `POST` | `/dnd/dealer-development/reports/export` | `ReportsController@export` | `dnd.dealer-development.reports.export` |
| `GET` | `/dnd/dealer-development/reports/history` | `ReportsController@history` | `dnd.dealer-development.reports.history` |
| `GET` | `/dnd/dealer-development/reports/exports/{exportJob}/download` | `ReportsController@download` | `dnd.dealer-development.reports.exports.download` |

### 6.2 Dataset Row Schema (`GET /dataset` and Blade bootstrap)
```json
{
  "asOf": "2026-12-29",
  "timezone": "Asia/Manila",
  "features": {
    "dealerOperationalStatus": false,
    "historyUi": false
  },
  "permissions": {
    "canManageSharedPresets": false,
    "canViewAllExportHistory": false
  },
  "rows": [
    {
      "id": 12,
      "referenceCode": "DEALER-2026-001",
      "dealer": "Metro Auto Makati",
      "dealerUrl": "/dnd/dealer-development/12/edit",
      "company": "AutoNation PH Corp.",
      "region": "NCR District 1",
      "city": "Makati City",
      "facilityClass": "3S",
      "facilityType": "Main Facility",
      "facilityHub": "Standalone",
      "ownership": "Leased",
      "dealerStatus": "Active",
      "applicationStatus": "Completed",
      "currentStage": "Project Plan",
      "leaseId": 45,
      "leaseUrl": "/dnd/dealer-development/leases/45",
      "leaseStatus": "Active",
      "renewalIntent": "Renew Lease",
      "expiryWindow": "≤ 12 mos",
      "leaseTermBand": "5+ yrs",
      "preTerminated": false,
      "sharedLease": false,
      "leaseExpiry": "2027-08-15",
      "remainingValidityDays": 229,
      "remainingValidityLabel": "7 Months, 17 Days",
      "monthlyRent": 485000.0
    }
  ],
  "presets": [],
  "bulkPacks": [],
  "warnings": []
}
```
Field derivations:
- `dealerUrl`: `route('dnd.dealer-development.completed', $app)` when `$app->status === 'completed'`, else `route('dnd.dealer-development.edit', $app)`.
- `leaseUrl`: `$lease ? route('dnd.dealer-development.leases.show', $lease) : null`.
- `company`: `$site->company?->name ?: 'Unassigned'`.
- `region`: `filled($site->region) ? $site->region : 'Region not recorded'`.
- `city`: `$site->city ?: ($lease?->city ?: 'Not recorded')`.
- `facilityClass`: `$site->facility_classification ?: 'Not recorded'`.
- `facilityType`: `Site::FACILITY_TYPES[$site->facility_type] ?? 'Not recorded'`.
- `facilityHub`: `filled($site->facility_hub) ? $site->facility_hub : 'Standalone'`.
- `ownership`: `$site->property_tenure === Site::TENURE_OWNED ? 'Owned' : 'Leased'`.
- `dealerStatus`: `$site->dealer_operational_status === Site::DEALER_STATUS_CLOSED ? 'Closed' : 'Active'`.
- `applicationStatus`: `DealerDevelopmentController::statusLabels()[$app->status] ?? 'Pending'`.
- `currentStage`: for `'lease-details'` and Owned site -> `'Site Details'`; else `DealerApplication::LIFECYCLE_SECTIONS[$app->current_stage] ?? 'Dealer Information'`.
- `renewalIntent`: `'renew' => 'Renew Lease'`, `'extend' => 'Extend Lease'`, `'end' => 'End Lease'`, else `null`.
- `leaseTermBand`: `'under_1' => '< 1 yr'`, `'1_to_3' => '1–3 yrs'`, `'3_to_5' => '3–5 yrs'`, `'5_plus' => '5+ yrs'`, else `null`.
- `expiryWindow`: `null` if Owned or no `$expiry`; `'Expired'` if `$expiry->lt($today)`; `'≤ 3 mos'` if `$expiry->lte($today->addMonthsNoOverflow(3))`; `'≤ 6 mos'` if `$expiry->lte($today->addMonthsNoOverflow(6))`; `'≤ 12 mos'` if `$expiry->lte($today->addMonthsNoOverflow(12))`; else `'> 12 mos'`.
- `leaseStatus`: `'Not available'` if Owned or missing `start_date`/`applicableEndDate()`; else `LeaseDirectory` rules (`Expired`, `Active` for future start, `Expiring` if `<= noticeCutoff($today)`, else `Active`).
- `preTerminated`: `$lease ? $lease->hasPretermination() : false`.
- `sharedLease`: `$leaseId !== null && ($leaseSiteCounts[$leaseId] ?? 0) > 1`.
- `monthlyRent`: `null` if Owned or no lease; else `LeaseRent::amounts($lease, $today)['current_rent']`.

### 6.3 Allow-Lists (Strictly DND-Only)
- **Forbidden keys (always `422`):** `lessor`, `permitCompliance`, `document`.
- **Matrix `rowField`:** `dealer`, `company`, `region`, `city`, `facilityClass`, `facilityType`, `facilityHub`, `ownership`, `leaseStatus`, `applicationStatus`, `currentStage`, plus `dealerStatus` when `dealer_operational_status` flag is `true`.
- **Matrix `colField`:** `none`, `leaseStatus`, `ownership`, `applicationStatus`, `currentStage`, `facilityClass`, `facilityType`, `facilityHub`, `region`, `company`, plus `dealerStatus` when flag is `true`.
- **Matrix `matrixValue`:** `count`, `lease_count`, `checkmark` (only when `rowField === 'dealer'`), `sum_rent`, `avg_rent`, `avg_validity`.
- **Bar `barCategory`:** same as Matrix `rowField`.
- **Bar `barMetric`:** `count`, `lease_count`, `sum_rent`, `avg_rent`, `avg_validity`.
- **Bar `barOrientation`:** `horizontal`, `vertical`.
- **Bar `barSortBy`:** `value`, `category`.
- **Bar `barSortDir`:** `asc`, `desc`.
- **Bar `barLimit`:** `all`, `top_5`, `top_10`, `bottom_10`.
- **Tabular `groupBy`:** `none`, `region`, `company`, `facilityClass`, `facilityType`, `facilityHub`, `ownership`, `leaseStatus`, `applicationStatus`, `currentStage`, plus `dealerStatus` when flag is `true`.
- **Tabular `tabularColumns`:** `dealer` (locked Col 1), `company`, `region`, `city`, `facilityClass`, `facilityType`, `facilityHub`, `ownership`, `applicationStatus`, `currentStage`, `leaseStatus`, `renewalIntent`, `expiryWindow`, `leaseTermBand`, `monthlyRent`, `leaseExpiry`, `remainingValidityDays`, plus `dealerStatus` when flag is `true`.
- **Tabular `sortBy`:** `dealer`, `company`, `region`, `city`, `facilityClass`, `facilityType`, `ownership`, `leaseStatus`, `applicationStatus`, `currentStage`, `monthlyRent`, `leaseExpiry`, `remainingValidityDays`, plus `dealerStatus` when flag is `true`.
- **Filter `field`:** `company`, `dealer`, `region`, `city`, `facilityHub`, `facilityClass`, `facilityType`, `ownership`, `applicationStatus`, `currentStage`, `leaseStatus`, `renewalIntent`, `expiryWindow`, `leaseTermBand`, `sharedLease`, `preTerminated`, plus `dealerStatus` when flag is `true`.
- **Filter `operator`:** `is_any`, `is_none`.
- **Filter `logic`:** `AND`, `OR`.

### 6.4 Preset & Bulk Pack JSON Shape
- Preset payload (`POST /presets`, `PATCH /presets/{preset}`):
  - `name` (required, string, max 120)
  - `description` (nullable, string, max 255)
  - `scope` (`'personal'` | `'shared'`; `dnd` may only submit `'personal'`, `403` if `'shared'`)
  - `config` (`{ schemaVersion: 1, title?: string, globalFilters: FilterRule[], globalFilterLogic: 'AND'|'OR', sections: SectionConfig[] }`)
- Bulk pack payload (`POST /bulk-packs`, `PATCH /bulk-packs/{bulkPack}`):
  - `name` (required, string, max 120)
  - `description` (nullable, string, max 255)
  - `scope` (`'personal'` | `'shared'`; `dnd` may only submit `'personal'`, `403` if `'shared'`)
  - `config` (`{ schemaVersion: 1, sections: SectionConfig[] }`)

### 6.5 Export & History Contract
- `POST /export` body: `{ title, format: 'pdf'|'xlsx', orientation?: 'landscape'|'portrait', oneSheetPerSection?: bool, includeSummarySheet?: bool, globalFilters: [], globalFilterLogic: 'AND'|'OR', sections: [...] }`.
- `POST /export` returns `201` with `{ job: { id, title, format, status, fileName, fileSize, sectionCount, rowCount, createdAt, requestedBy, downloadUrl } }`, or `500` on failure with `{ message, job }`.
- `GET /history` returns `200` with `{ jobs: [...], meta: { total, page, perPage } }` (`system_admin`: all jobs; `dnd`: own jobs only).
- `GET /exports/{exportJob}/download` streams private file with `Cache-Control: private, no-store` and `Content-Disposition: attachment`.

## 7. Data Model & Migrations
Three additive migrations (zero modifications to existing tables):
1. `dnd_report_presets`: `id`, `owner_user_id` (FK `users.id` cascade), `scope` (`string(20)`, default `'personal'`, indexed), `name` (`string(120)`), `description` (`string(255)` nullable), `schema_version` (`unsignedSmallInteger`, default `1`), `config_json` (`json`), `timestamps`.
2. `dnd_report_bulk_packs`: `id`, `owner_user_id` (FK `users.id` cascade), `scope` (`string(20)`, default `'personal'`, indexed), `name` (`string(120)`), `description` (`string(255)` nullable), `schema_version` (`unsignedSmallInteger`, default `1`), `config_json` (`json`), `timestamps`.
3. `dnd_report_export_jobs`: `id`, `requested_by` (FK `users.id` cascade), `title` (`string(160)`), `format` (`string(10)`), `status` (`string(20)`), `section_count` (`unsignedSmallInteger`, default `0`), `row_count` (`unsignedInteger`, default `0`), `file_name` (`string(200)` nullable), `file_path` (`string(255)` nullable), `file_size` (`unsignedBigInteger` nullable), `options_json` (`json` nullable), `error_message` (`string(500)` nullable), `expires_at` (`timestamp` nullable, indexed), `timestamps`.

Retention: scheduled daily command `compliance:prune-dnd-report-exports` deletes expired export files and records (`expires_at < now()`, default 14-day TTL).

## 8. Dependencies & Impact
- Shared glue files: `config/compliance.php`, `routes/web.php`, `routes/console.php`, `resources/views/layouts/navigation.blade.php`, `resources/js/app.js`, `resources/css/app.css`.
- Reuses `App\Services\Dnd\LeaseRent`, `App\Services\Dnd\LeaseDirectory`, `App\Services\AuditLogger`, `App\Models\Site`, `App\Models\SiteLease`, `App\Models\DealerApplication`, `setasign/tfpdf`, PHP `ZipArchive` & `XMLWriter`.
- Does not alter `POST /dnd/dealer-development/export` or any existing DND screens.

## 9. UI & Design System
- Native Blade + Alpine.js (`x-data="dndReports(...)"`) inside `layouts.app` with no duplicate topbar.
- Gateway tokens (`--ui-canvas`, `--ui-surface`, `--ui-border`, `--ui-ink-strong`, `--ui-crimson-500`, `--ui-cobalt-700`, `--ui-shadow-card`), `<x-ui.*>`, `<x-icons.*>`. No Tailwind v4 utilities (`shadow-xs`, `shadow-2xs`).
- Keyboard-activatable `<button>` drill-downs in Matrix and Bar views opening a drill-down modal with direct links to `dealerUrl` and `leaseUrl`.
- Modals/drawers use `<x-ui.dialog>` + `dialog.js` (focus trap, `Escape`, focus return).
- Export History trigger and drawer markup are rendered only when `$canViewHistoryUi` (`$user->isSystemAdministrator() || config('compliance.features.dnd_reports_history_ui_for_dnd')`).

## 10. Acceptance Criteria
- **AC-001 (Feature Gate):** When `dnd_reports` is `false`, `/dnd/dealer-development/reports*` returns `404` and sidebar link is hidden.
- **AC-002 (RBAC):** Non-`dnd`/non-`system_admin` roles receive `403` on all report routes.
- **AC-003 (Export History Scoping):** `dnd` sees only own jobs via `GET /history`, receives `403` downloading another user's job, and does not see the Export History button in HTML while `dnd_reports_history_ui_for_dnd` is `false`; `system_admin` sees all jobs and the UI button.
- **AC-004 (Preset Scoping):** `dnd` CRUDs own personal presets only (`403` on shared or another user's preset); `system_admin` manages personal and shared presets.
- **AC-005 (Shared-Lease Dedup & Dynamic Rent):** Two active dealers sharing one `SiteLease::id` count as `1` in `lease_count` and contribute rent once in `sum_rent`/`avg_rent`/Tabular totals; Owned sites and `null` `current_rent` leases display `N/A`/`—` and are excluded from `avg_rent` denominators; `pretermination_date` overrides `end_date`.
- **AC-006 (Scope Cuts):** `lessor`, `permitCompliance`, and `document` are absent from dataset/UI/exports and rejected with `422` on create/update/export; stale presets with removed keys are sanitized on read with warning.
- **AC-007 (Exports & Security):** XLSX generates valid zip/XML with numeric cells, `<= 31`-char unique sheet names, and formula-injection escaping (`=`, `+`, `-`, `@`, `\t`, `\r`). PDF generates valid `%PDF-` in landscape/portrait with vector bars and clean currency formatting. Download returns `Cache-Control: private, no-store` and logs audit events.
- **AC-008 (UI & Accessibility):** Desktop `1440×900` and `1280×720` render cleanly inside `layouts.app` with Gateway tokens, locked Tabular Col 1, keyboard drill-downs, and `<x-ui.dialog>` focus handling.

## 11. Verification Checklist
### Tier 1 — Automated Tests
- [x] PHPUnit unit tests (`ComplianceReportAggregatorTest`, `ComplianceReportExportersTest`) in in-memory SQLite.
- [x] PHPUnit feature tests (`ReportsTest`) covering RBAC, feature gate, presets, bulk packs, exports, history, and downloads.
- [x] `node --test tests/js/dnd-reports.test.mjs` covering filter logic, stale preset sanitization, and locked dealer column.
- [x] `./vendor/bin/pint --test` and `npm run build`.

### Tier 2 — Database Verification
- [x] Isolated MariaDB `migrate`, `rollback --step=3`, `migrate` (verified on temporary `gw_cms_reports_mig_test`, then dropped).

### Tier 3 — Browser Verification
- [ ] Desktop verification at `1440×900` and `1280×720` with real `dnd` and `system_admin` accounts (`CMS_DND_REPORTS_ENABLED=true` locally).

## 12. Open Questions & Decisions
- All decisions locked per `cmc_dnd_reports_integration_plan.md` §1 and §8.

## 13. Completion Evidence
- **Implementation summary:** Implemented full GW-CMS DND Reports Builder (Option A native Blade + Alpine.js + Tailwind v3 + Gateway tokens), 3 additive tables, models, policies, `ComplianceReportDataset`, `ComplianceReportAggregator`, `ComplianceReportXlsxExporter`, `ComplianceReportPdfExporter`, `ReportsController`, and scheduled export pruning.
- **Tests executed and results:**
  - `php artisan test tests/Unit/Dnd/ComplianceReportAggregatorTest.php tests/Unit/Dnd/ComplianceReportExportersTest.php tests/Feature/Dnd/ReportsTest.php`: **13 passed (109 assertions)**.
  - `node --test tests/js/dnd-reports.test.mjs`: **8 passed, 0 failed**.
  - `./vendor/bin/pint --test` on all created/modified PHP files: **passed**.
  - `npm run build`: **passed** (`public/build/assets/dnd-reports-BQ7aLANn.js` 32.78 kB).
  - Isolated MariaDB (`gw_cms_reports_mig_test`): `migrate`, `migrate:rollback --step=3`, `migrate` all exited `0`.
  - DND regression suite (`DealerDevelopmentCompletedTest`, `DealerDevelopmentCreateTest`, `DndDashboardRedesignTest`): **69 passed, 1 pre-existing failure** (`DealerDevelopmentCreateTest:1597` on unrelated working-tree `dashboard` change).
- **Browser verification results:** Pending live sign-in with real `dnd` and `system_admin` accounts at `http://127.0.0.1:8007/dnd/dealer-development/reports` (`CMS_DND_REPORTS_ENABLED=true` set locally).
- **Known limitations:** Multi-document (`document`) reporting deferred to Phase 2; Export History UI hidden for `dnd` while `dnd_reports_history_ui_for_dnd` is `false`.
- **Remaining issues:** None in DND Reports scope.
