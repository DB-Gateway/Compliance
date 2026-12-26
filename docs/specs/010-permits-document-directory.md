# SPEC-010: Permits & Licenses Documents Directory (Shared Department Engine)

## 1. Status
Implemented — Verified (Automated Tests, View Cache, Build, Local MariaDB Migration; Desktop Browser Walkthrough Pending)

## 2. Summary
- Introduces a **Documents Directory** for the **Permits & Licenses** account (`permits_licenses`) with the exact same layout, navigation hierarchy, interactions, and custom-storage parity as the DND Documents Directory ([SPEC-009](009-dnd-document-directory.md)).
- Refactors the DND Documents Directory presentation, routing helpers, and storage primitives into a **shared, department-scoped Documents Directory engine** so **DND**, **Permits & Licenses**, and future **Sales Support** directories share one UI/interaction codebase while enforcing strict per-department document scopes, visibility rules, and authorization boundaries.
- Gives **System Administrators** a unified **Documents Directory** root organized in a **folder-per-account** layout (`Dealer Development (DND)`, `Permits & Licenses`, and extensible for `Sales Support`), while each department role lands directly inside its own scoped directory.

## 3. Scope
### In Scope
- **Shared Directory Engine (`App\Support\DocumentDirectory\*` & `resources/views/documents-directory/*`):**
  - Reusable directory layout, breadcrumb bar, root grouping selector (`Dealer`, `Company`, `Region`, `Dealer Status`, `Facility Hub`, `Facility Class`), search, section filter, sort toggles, shared Grid/List preference, single-click selection, double-click/Enter open, right-click/`Shift+F10` context menu, preview modal, Properties/Rename/Replace/Delete/Create dialogs, upload dropzone, and shared toast feedback.
  - Reusable department-scoped custom storage model/service (`department_storage_items` or `department` column on storage items) so each department has isolated folders/files without duplicating controllers or views.
  - Department adapter contract (`DepartmentDocumentDirectory`) supplying: department key/title, visible sites/dealers, year-folder sections, workflow file resolution, expiry metadata, editability rules, and storage routes.
- **Permits & Licenses Documents Directory (`/permits-licenses/documents`):**
  - Sidebar link **Documents Directory** for `permits_licenses`.
  - Visible dealerships/sites match the Permits page (`Site::availableToPermits()` + `isAvailableToPermits()`, i.e., DND dealers after Notice of Award is uploaded and confirmed, excluding sample renewal sites, plus standalone Permits sites `existing_operating_site`).
  - Year-folder sections:
    1. **Requirements from DND**
    2. **Business Permit**
    3. **Other Permits**
  - **Permits storage** panel (Create Folder / Upload File, Rename, Replace with revision check, Delete nonempty-guarded, Properties, Preview, Download) at company/dealer/year locations including nested folders.
  - **Archive past document** (shared engine feature): structured past-year repository upload inside the existing **Create** menu (`Folder`, `Upload file`, `Archive past document`) for backfilling past-year documents (`< current Manila year`) with optional validity/expiry dates and reference numbers. Strictly archive-only (never alters live compliance/checklists/reminders), auto-creates the target past Year folder, displays in the matching workflow section with an `Archived` badge + validity indicator, and is inherited by DND and future Sales Support with their own document types.
  - Confirmed **Replace** and **Delete** on editable Permits workflow uploads directly from the directory, while keeping DND-origin files, closed dealers, historical versions, and submitted-snapshot evidence read-only.
- **System Admin Account-Folder Root (`/documents`):**
  - Unified **Documents Directory** sidebar link for `system_admin` displaying top-level folders per account/department (`Dealer Development`, `Permits & Licenses`, and ready to register `Sales Support`).
  - Drilling into an account folder renders that department's directory with a top breadcrumb back to `Documents Directory` (account root).
- **Sales Support Readiness:**
  - Document the adapter hookup point for `sales_support` so Sales Support can plug into the same engine in a follow-up slice without changing shared UI/JS/storage infrastructure.

### Out of Scope
- Changing DND's existing document rules, file visibility, or DND storage data (DND remains backward-compatible with [SPEC-009](009-dnd-document-directory.md)).
- Implementing the Sales Support document catalog/sections in this slice (only ensuring the shared engine cleanly supports it).
- Replacing or altering Permits workflow logic (Green Prerequisite Gate, Business Permit lifecycle, address comparison, expiry reminders, or DND handoff rules in [SPEC-003](003-permits-licenses-workflow.md)).
- Creating new legal companies from the Permits Documents Directory (company registration remains owned by DND and System Admin per [SPEC-004](004-company-documents-workspace.md)).

## 4. Business Rules
- **BR-001 (Visibility Parity with Permits Page):** The Permits Documents Directory lists only dealerships/sites available to Permits (`Site::availableToPermits()` filtered by `isAvailableToPermits()`), including DND-linked dealers after Notice of Award confirmation (excluding verified renewal-seeder sample sites) and standalone `existing_operating_site` records. Pre-NOA DND drafts are never exposed.
- **BR-002 (Hierarchy, Grouping & Sorting Parity):**
  - Default root hierarchy is `Dealer → Year`.
  - Root grouping control supports `Dealer` (default), `Company` (`Company → Dealer → Year`), `Region` (`Region → Dealer → Year`), `Dealer Status` (`Active` / `Closed` → `Dealer → Year`), `Facility Hub` (`Hub → Dealer → Year`), and `Facility Class` (`Class → Dealer → Year`).
  - `Region` pins `Region not recorded` above the ascending order (`North Luzon`, `NCR District 1–4`, `South Luzon`, `Visayas`, `North Mindanao`, `South Mindanao`).
  - Counts, search, sorting, and breadcrumbs behave identically to [SPEC-009](009-dnd-document-directory.md), including Manila calendar years based on saved upload date (falling back to the site/dealer creation year when no uploads exist) and keeping a year folder accessible while it contains Permits storage.
  - Inside a dealer or year folder, show the dealership operating name, reference code (DND application reference or Permits site reference for standalone sites), and facility ownership header below the filters in the same panel.
- **BR-003 (Permits Year-Folder Sections):** Inside a dealership's year folder, display three workflow sections (filterable via the section dropdown, paged 10 files at a time):
  1. **Requirements from DND:**
     - DND-linked baseline files accessible to Permits (`lease_contract`, `tax_declaration`, `rpt_document`, `building_permit`, `occupancy_permit` from linked DND `SiteFile` records, or baseline `SitePermit` records on standalone sites).
     - Current legal-company corporate documents managed on the Permits DND Documents tab (`vat_registration_2303`, `sec_registration`, `gis`) shown in their upload year when available.
  2. **Business Permit:**
     - `business_permit_applications` files: Issued Business Permit (`permit_file`), Official Receipt (`receipt_file`), and Certified True Copy (`ctc_file`), placed in their Manila upload year with per-file validity/expiry badges (`confirmed_expiry_date`).
  3. **Other Permits:**
     - All other `site_permits` files: `bfp_fsic`, `sanitary_permit`, `building_inspection_certificate`, `dti_permit`, `cgli_insurance`, `performance_bond`, `bir_registration_ocn`, `dealer_denr_certificate`, `pco_denr_accreditation`, and `dealer_hwgr_certificate`, placed in their Manila upload year with per-file validity/expiry badges (`expiry_date`).
  - Exclude missing files on disk and exclude `CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256` specimen files. Never apply a current version's expiry date to a historical file.
- **BR-004 (Permits Custom Storage):**
  - Uses the shared storage panel titled **Permits storage**, isolated to `department = 'permits_licenses'` (never reads or mutates `dnd` storage items).
  - Supports Create **Folder** and **File** (PDF, JPEG, PNG; same size limits and dropzone UX as DND) at company, dealer, and dealer-year locations (including nested folders).
  - Supports **Rename** (changes display title, preserves original filename), **Replace** (checks reviewed file revision hash before replacing), **Delete** (confirms deletion, rejects nonempty folders, deletes private file after commit), **Properties**, **Open** (preview), and **Download**.
  - Prevents duplicate sibling names within the same scope/parent and audits every create, rename, replace, and delete under module `Permits & Licenses`.
  - Custom storage actions never alter workflow records, completion status, or company master data.
- **BR-005 (Workflow File Replace & Delete Rules — Full DND Parity):**
  - **Always Read-Only (Properties, Open, Download only):**
    - All DND-origin `SiteFile` baseline documents (`lease_contract`, `tax_declaration`, `rpt_document`, `building_permit`, `occupancy_permit` from DND).
    - All files belonging to a **Closed** dealership (`dealer_status === 'closed'`).
    - Historical (non-current) `SitePermit` and `CorporateDocument` versions.
    - Any `SitePermit` or `BusinessPermitApplication` file referenced by an immutable `business_permit_submissions` snapshot.
  - **Editable Permits Workflow Uploads (confirmed Replace / Delete allowed for `permits_licenses` and `system_admin` on active dealers):**
    - Current `SitePermit` uploads (excluding snapshot-pinned files): Replace updates the permit file/metadata and retires the displaced private file after commit if unreferenced; Delete clears/removes the current permit attachment if not snapshot-pinned and records an audit event.
    - Current `BusinessPermitApplication` attachments (`permit_file`, `receipt_file`, `ctc_file`) when not pinned by a locked submission snapshot: Replace updates the attachment (triggering Sales Support receipt/CTC notice if applicable); Delete clears the attachment and updates readiness state.
    - Current `CorporateDocument` (`vat_registration_2303`, `sec_registration`, `gis`) on an active company: requires **separate shared-company confirmation** stating that the change affects every linked dealer under that company (mirroring DND's shared-lease confirmation). Replace creates a new version per [SPEC-004](004-company-documents-workspace.md) version-integrity rules; Delete is disallowed on shared corporate documents if historical version immutability requires retaining prior versions (or retires current marker only if approved — default: **Replace allowed with shared-company confirmation; Delete disallowed** to preserve corporate version history per SPEC-004 Decision #4).
  - **Revision & Safety Checks:** Check the reviewed file revision before replacing or deleting; if another officer already replaced it, reject with a fresh-review message. Failed validation, unauthorized requests, or rolled-back transactions must preserve the existing file on disk.
- **BR-006 (Past-Year Document Archive — Shared Engine Feature):**
  - Past-year historical uploads are strictly **archive-only**: archived past-year records never modify current Permits checklists, active permits, Green Prerequisite Gate evaluation, expiry reminder dispatches, or Sales Support handoffs.
  - **Applicable types only (expiring permits/documents):** Only expiring permits/documents synced with the Permits page (`business_permit`, `bfp_fsic`, `sanitary_permit`, `dti_permit`, `cgli_insurance`, `performance_bond`, `pco_denr_accreditation`, and `building_inspection_certificate` when applicable) have **Document History** and can be archived as past-year records. No-expiry documents (`bir_registration_ocn`, `dealer_denr_certificate`, `dealer_hwgr_certificate`, `tax_declaration`, `vat_2303`, `sec_registration`, `gis`) do **not** show **Document History**.
  - **Entry points (zero extra chrome, reusing one shared modal & endpoint):**
    1. **Permits page (`permit-document-history.blade.php`):** No extra header buttons or helper text. Only an **`+ Add past record`** button inside the existing collapsible **Document History** of applicable expiring permits (active dealers only; hidden/blocked for closed dealers). Document Type is pre-bound to that permit.
    2. **Documents Directory (`Create` menu):** Uses the exact existing DND design (`Folder`, `Upload file`) and adds **only** **`Archive past document`** inside the `Create` menu on Dealer and Year pages.
  - **Form fields:**
    - **Document Type** (required in Directory — restricted to applicable expiring types only; pre-bound on Permits page).
    - **Document Year** (required integer `< current Manila year`, e.g., `2000` to `currentYear - 1`; pre-selected when opened inside a past Year folder; auto-creates that Year folder in the Directory if missing).
    - **File** (required PDF/JPEG/PNG using the shared dropzone).
    - **Validity / Expiry Date** (optional).
    - **Reference / Permit Number** (optional text, max 120 chars).
  - **Overwrite rule (Same Year + Same Document Type):** At most one archived record exists per `(department, site_id, document_year, document_type)`. Uploading a document for the same dealership, same year, and same document type — whether from the Permits page or from the Documents Directory — **overwrites** the existing archived record and file in one transaction, writes an `audit_logs` entry, retires the displaced private file after commit (`DB::afterCommit()`), and immediately syncs both the permit's **Document History** table and the **Documents Directory** Year folder.
  - Full management (**Preview**, **Download**, **Properties**, **Edit metadata/validity**, **Replace file** with revision check, **Delete** with confirmation and post-commit file cleanup) is allowed for the owning department (and `system_admin`) on active dealers; closed dealers are read-only, and cross-department archived files are never exposed or editable outside their owning department.
- **BR-007 (System Admin Per-Account Folder Layout):**
  - System Admin opens **Documents Directory** (`/documents`) and sees account folders:
    - **Dealer Development** → opens DND Documents Directory (all DND dealers, DND storage, DND sections) with root breadcrumb `Documents Directory / Dealer Development`.
    - **Permits & Licenses** → opens Permits Documents Directory (Permits-visible sites, Permits storage, Permits sections) with root breadcrumb `Documents Directory / Permits & Licenses`.
    - Future **Sales Support** folder plugs into the same registry without changing the root view.
  - System Admin retains full read/write permissions inside each department folder according to that department's rules.

## 5. Roles & Authorization
| Role | Access |
|---|---|
| `permits_licenses` | Full access to `/permits-licenses/documents*` (view, preview, download, Permits storage CRUD, editable Permits workflow replace/delete). Read-only on DND-origin baseline files. Denied `/dnd/documents*`, `/documents` (admin root), and `/sales-support/documents*` with HTTP `403`. Blocked from mutations on Closed dealers via `BlockClosedDealerPermitChanges`. |
| `system_admin` | Access to `/documents` (per-account folder root) plus `/dnd/documents*` and `/permits-licenses/documents*`. |
| `dnd` | Retains existing access to `/dnd/documents*`. Denied `/permits-licenses/documents*` and `/documents` with HTTP `403`. |
| `sales_support`, `bir`, `inventory` | Denied `/permits-licenses/documents*` and `/documents` with HTTP `403`. |
| Feature Gate | `/permits-licenses/documents*` is gated by `feature:permits_licenses` (returns HTTP `404` when disabled). Admin `/documents` hides the `Permits & Licenses` folder when `permits_licenses` feature is disabled. |

## 6. Workflow & State Transitions
- **Navigation:**
  - `permits_licenses`: `Documents Directory` (root, grouped by `Dealer` by default) → `Site/Dealer` → `Year` (sections + `Permits storage` + nested folders).
  - `system_admin`: `Documents Directory` (account folders) → `Permits & Licenses` (or `Dealer Development`) → same hierarchy as that department.
- **Concurrency & Transactions:**
  - Storage creates/renames/replaces/deletes run inside `DB::transaction()` with duplicate sibling `name_key` check and `audit_logs` write in the same transaction.
  - Workflow evidence replace/delete locks the owning `Site` / `Company` / `BusinessPermitApplication` row (`lockForUpdate()`), verifies the file revision hash, checks closed-dealer and snapshot-pinning guards, commits DB + audit log, and deletes displaced unreferenced files only after commit (`DB::afterCommit()`).

## 7. Data Model & Migrations
- **Department-Scoped Custom Storage:** Add a `department` column (string, indexed, default `'dnd'`) to `dnd_storage_items` (exposed through a shared `DocumentStorageItem` model with `DndStorageItem` kept backward-compatible) with composite unique constraint on `(department, scope, parent_id, name_key)`.
  - Scope key format: `site:{site_id}` and `site:{site_id}:year:{YYYY}` for Permits (and future Sales Support), while preserving existing `dealer:{dealer_id}:year:{YYYY}`, `company:{company_id}`, `legacy:{folder_id}`, `root` for DND.
- **Department-Scoped Historical Archives (`archived_documents`):**
  - New additive table `archived_documents` storing strict archive-only past-year repository files shared across `dnd`, `permits_licenses`, and future `sales_support`:
    - `id`, `department` (string, indexed), `company_id` (nullable FK), `site_id` (FK to `sites`), `dealer_application_id` (nullable FK to `dealer_applications`), `document_year` (unsignedSmallInteger, indexed), `section_key` (string), `document_type` (string), `title` (string), `reference_number` (nullable string 120), `validity_date` (nullable date), `file_path` (string), `original_file_name` (string), `mime_type` (string), `file_size` (unsignedBigInteger), `file_sha256` (string 64), `uploaded_by` (FK to `users`), `updated_by` (nullable FK to `users`), timestamps.
    - Composite index on `(department, site_id, document_year)` for fast year-folder resolution and section rendering, and unique constraint on `(department, site_id, document_year, document_type)` enforcing one archived record per year and document type (overwrite-on-reupload).
  - Private file storage path: `storage/app/private/document-archives/{department}/site-{site_id}/{document_year}/...`.
- No destructive changes to `site_permits`, `business_permit_applications`, `corporate_documents`, or `site_files`.

## 8. Dependencies & Impact
- **Shared Modules to Extract/Create:**
  - `App\Contracts\DocumentDirectoryAdapter` (interface for department directories).
  - `App\Http\Controllers\DocumentDirectory\DirectoryController` (or shared trait/service `DocumentDirectoryBrowser`) handling grouping, region ordering, sorting, search, breadcrumbs, pagination, and view model assembly for DND, Permits, and future Sales Support.
  - `App\Http\Controllers\DocumentDirectory\StorageController` (department-scoped storage CRUD, preview/download, revision check, audit logging).
  - `App\Http\Controllers\Admin\DocumentsRootController` (System Admin per-account folder root at `/documents`).
  - `App\Services\PermitsLicenses\PermitsDocumentDirectory` (implements `DocumentDirectoryAdapter`: Permits visibility, 3 sections, expiry resolution, editability flags).
  - `App\Http\Controllers\PermitsLicenses\DocumentsController` and `App\Http\Controllers\PermitsLicenses\DocumentEvidenceController` (Permits workflow replace/delete with snapshot/closed-dealer/shared-company guards).
- **Views & Frontend:**
  - Move/share `resources/views/dnd/documents/*` into `resources/views/documents-directory/*` (keep thin wrappers or direct shared includes so DND, Permits, and Sales Support render identical markup, keyboard shortcuts, context menus, and dialogs).
  - Reuse existing Alpine component (`dndDocuments` → generalized `documentDirectory` with `dndDocuments` alias so zero existing JS breaks) and existing CSS (`resources/css/dealer.css` / `permits-licenses-prototype.css`).
  - Update [navigation.blade.php](file:///c:/xampp/htdocs/GW-CMS/resources/views/layouts/navigation.blade.php):
    - Show **Documents Directory** link under Permits & Licenses for `permits_licenses`.
    - Consolidate System Admin's sidebar Documents link to `/documents` (account-folder root) instead of duplicate DND/Company Documents links.
- **Downstream Compatibility:**
  - Existing DND routes (`/dnd/documents*`, `/dnd/storage*`) and all existing DND Documents Directory tests remain green.
  - Existing Corporate Document download routes (`corporate-documents.download`) and Site Permit download routes remain intact.

## 9. UI & Design System
- Exact visual and behavioral parity with DND Documents Directory ([009-dnd-document-directory.md](file:///c:/xampp/htdocs/GW-CMS/docs/specs/009-dnd-document-directory.md)) using Gateway `<x-ui.*>` and `<x-icons.*>` components.
- Desktop-first verification (`1440px` / `1280px`):
  - Single-click selects item; double-click or `Enter` opens folder/preview.
  - Right-click or `Shift+F10` opens context menu (`Rename`, `Replace`, `Delete`, `Properties` for Permits storage; `Replace`, `Delete`, `Properties` for editable Permits workflow files; `Properties` only for read-only DND/historical/closed items).
  - Validity/expiry badges beside document details (time remaining, expires today, expired) for expiring permits and issued Business Permits.
  - Upload dropzone with centered icon above "Upload file", hints/limits, and original filename as initial display title.
  - Shared success/error toast feedback and partial-region filter updates (`X-Gateway-Filter: regions`).
  - System Admin account root uses the same folder cards (Grid/List toggle, search, counts of dealers/sites per department).

## 10. Direct Implementation Plan (Incremental Slices)
1. **Slice 1 — Storage Schema & Shared Directory Engine:**
   - Add `department` column + scoped uniqueness migration to storage items; introduce `DocumentStorageItem` (with `DndStorageItem` backward-compatible).
   - Extract shared `DocumentDirectoryBrowser` service and shared `resources/views/documents-directory/*` partials; verify all existing DND Documents Directory tests stay green.
2. **Slice 2 — Permits Read Directory & Navigation:**
   - Implement `PermitsDocumentDirectory` adapter (visibility parity with Permits page, 3 sections: `Requirements from DND`, `Business Permit`, `Other Permits`, Manila year spans, expiry metadata, read-only DND baseline files).
   - Add `/permits-licenses/documents*` routes, `PermitsLicenses\DocumentsController`, and `permits_licenses` sidebar link.
   - Write failing tests first for visibility (pre-NOA excluded, post-NOA included, standalone sites included, sample SHA excluded), grouping, year/section filtering, and role/feature gates.
3. **Slice 3 — Permits Custom Storage & Editable Workflow Replace/Delete:**
   - Wire department-scoped Permits storage CRUD (`Permits storage` panel, revision check, nonempty folder guard, audit logging).
   - Implement `PermitsLicenses\DocumentEvidenceController` for confirmed Replace/Delete on editable `SitePermit`, `BusinessPermitApplication`, and shared-company `CorporateDocument` (Replace only with shared-company warning), enforcing DND read-only, closed-dealer, and submission-snapshot protections.
   - Write failing tests for each mutation, guard, revision conflict, and rollback file preservation.
4. **Slice 4 — System Admin Account-Folder Root:**
   - Add `/documents` (`Admin\DocumentsRootController`) rendering account folders (`Dealer Development`, `Permits & Licenses`) with breadcrumbs back to `Documents Directory` when browsing either department as `system_admin`.
   - Update `navigation.blade.php` for `system_admin` and verify role boundaries + feature-off hiding.
5. **Slice 5 — Verification & Browser Check:**
   - Run focused + regression PHPUnit suites on SQLite, Pint, `npm run build`, isolated MariaDB migration/rollback check, and desktop browser verification for `permits_licenses`, `system_admin`, and `dnd`.

## 11. Acceptance Criteria
- **AC-001 (Visibility & Scope — BR-001):** Given a pre-NOA DND draft, a post-NOA DND dealer, and a standalone Permits site, when `permits_licenses` opens `/permits-licenses/documents`, then only the post-NOA DND dealer and standalone site appear (matching the Permits page).
- **AC-002 (Sections & Metadata — BR-002, BR-003):** Given a dealership with DND baseline files, corporate VAT/SEC/GIS, an issued Business Permit + receipt + CTC, and BFP/DTI/PCO permits, when `permits_licenses` opens its Manila upload year folder, then files are grouped under **Requirements from DND**, **Business Permit**, and **Other Permits** with accurate per-file expiry badges and working preview/download.
- **AC-003 (Grouping & DND UI Parity — BR-002):** Given dealerships across multiple companies, regions, statuses, hubs, and classes, when `permits_licenses` switches root grouping, searches, sorts, or toggles Grid/List, then hierarchy, counts, region ordering, and breadcrumbs match DND behavior.
- **AC-004 (Permits Custom Storage — BR-004):** Given `permits_licenses` inside a dealer or year folder, when they create nested folders, upload, rename, replace (with revision check), and delete a file in **Permits storage**, then items are isolated from DND storage, audited, and nonempty folder deletion is rejected.
- **AC-005 (Workflow Replace/Delete & Protections — BR-005):** Given an active dealership, when `permits_licenses` replaces/deletes an editable current site permit or unpinned Business Permit attachment, the change commits and retires unreferenced displaced files; when attempting to replace/delete a DND-origin file, a closed-dealer file, a historical version, or a snapshot-pinned file, the server rejects the request and preserves the file.
- **AC-006 (Past-Year Document Archive & Overwrite — BR-006):** Given `permits_licenses` on an active dealership, only expiring permits show **Document History** with **`+ Add past record`** (no-expiry permits hide Document History, and no extra header buttons are added). Uploading a past-year document (`< current Manila year`) via **`+ Add past record`** or **`Create → Archive past document`** (required: Document Year, Document Type, File; optional: Validity Date, Reference #) auto-creates the Year folder, renders the file in both the permit's Document History and the matching Directory section with an `Archived` badge, and never alters live compliance; uploading again for the **same year and same document type** from either screen **overwrites** the existing archived record and retires the displaced file after commit. Submitting the current or a future year is rejected.
- **AC-007 (System Admin Account-Folder Root — BR-007):** Given `system_admin`, when opening **Documents Directory** (`/documents`), then department folders (`Dealer Development`, `Permits & Licenses`) are displayed and drilling into either preserves a breadcrumb back to the account-folder root; `permits_licenses` and `dnd` receive HTTP `403` on `/documents`.
- **AC-008 (Authorization & Feature Gate):** Given `dnd`, `sales_support`, `bir`, or `inventory`, requesting `/permits-licenses/documents*` returns HTTP `403`; disabling `compliance.features.permits_licenses` returns HTTP `404` and hides the Permits folder from System Admin's root.

## 12. Verification Checklist

### Tier 1 — Automated Tests
- [ ] `tests/Feature/PermitsLicenses/DocumentsDirectoryTest.php` (visibility, grouping, sections, expiry, role/feature gates).
- [ ] `tests/Feature/PermitsLicenses/DocumentsDirectoryStorageTest.php` (Permits storage CRUD, isolation from DND storage, revision conflict, audit logs).
- [ ] `tests/Feature/PermitsLicenses/DocumentsDirectoryEvidenceTest.php` (editable replace/delete, DND read-only guard, closed-dealer guard, snapshot-pinned guard, shared-company confirmation).
- [ ] `tests/Feature/Admin/DocumentsDirectoryRootTest.php` (System Admin account-folder root, breadcrumbs, authorization).
- [ ] Existing DND Documents Directory & Permits regression suites pass (`php artisan test`).
- [ ] `vendor\bin\pint --test`, `php artisan view:cache`, `npm run build`.

### Tier 2 — Database Verification
- [ ] Migration and rollback verified on isolated MariaDB database.
- [ ] Existing `dnd_storage_items` data preserved with `department = 'dnd'`.
- [ ] Composite unique constraint `(department, scope, parent_id, name_key)` verified.

### Tier 3 — Desktop Browser Verification
- [ ] Verify `permits_licenses` flow (root grouping, dealer/year drilldown, 3 sections, Permits storage CRUD, editable replace/delete, read-only DND file context menu).
- [ ] Verify `system_admin` flow (account-folder root → Permits & Licenses / Dealer Development → breadcrumb back).
- [ ] Verify `dnd` regression (no visual or behavioral regressions on DND Documents Directory).
