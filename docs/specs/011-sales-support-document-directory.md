# SPEC-011: Sales Support Documents Directory (Shared Department Engine)

## 1. Status
Implemented — Verified (Automated Feature Tests, Pint, View Cache, Vite Build, and Desktop Browser Walkthrough)

## 2. Summary
- Completely removes the legacy read-only company-only Sales Support **Documents** page (`SalesSupport\CompanyDocumentDirectory` and `/sales-support/documents/{company}`) and replaces it with the shared **Documents Directory** template used by Permits & Licenses ([SPEC-010](010-permits-document-directory.md)) and DND ([SPEC-009](009-dnd-document-directory.md)).
- Tailors content to the **Sales Support** LTO workflow (**New LTO Application** and **LTO Renewal**), showing **department-wide** LTO documents per dealership rather than scoping strictly to a single signed-in Sales Support user.
- Separates permanent dealership **Photos** into a dedicated **`Photos`** folder at the same directory level as each dealership's per-year folders (`Dealer → [Year folders…, Photos]`), while each year folder contains two workflow sections: **`New LTO Accreditation`** (for the initial application year) or **`Renewed LTO Accreditation`** (for renewed / pre-existing accreditation years), plus **`Documents & IDs`**.
- Tracks per-year lifecycle badges on the right-most side of every year folder (`Current`, `Pending`, `Archived`): starting a renewal creates the new year folder with **`Pending`** while the prior year remains **`Current`**; completing the renewal promotes the renewed year to **`Current`** and marks the previous year **`Archived`** (read-only, preserving all original files untouched).
- Adds a **`Sales Support`** account folder to System Admin's unified **Documents Directory** root (`/documents`), renames the Sales Support sidebar link to **Documents Directory**, and extends **Admin → Reset Data** (`LTO (Sales Support)`) to clean up Sales Support custom storage and archived documents.

## 3. Scope
### In Scope
- **Sales Support Documents Directory (`/sales-support/documents/{company?}/{site?}/{year?}`):**
  - Shared directory template (`resources/views/documents-directory/*`), root grouping (`Dealer` default, `Company`, `Region`, `Dealer Status`, `Facility Hub`, `Facility Class`), search, section filter, sort toggles, Grid/List toggle, single-click selection, double-click/Enter open, right-click/`Shift+F10` context menu, preview modal, Properties/Rename/Replace/Delete/Create dialogs, and toast feedback.
  - Visible dealerships synced with the **LTO Application** and **LTO Renewal** workspaces (DND dealers with confirmed Notice of Award & approved Business Plan, DND dealers with existing saved LTO drafts whose site remains available, and any site with an `LtoAccreditation` record including pre-existing operating sites). Legacy standalone draft `LTO-2026-0042` without a `Site` stays in LTO Application only.
  - Department-wide LTO file resolution across all `LtoDraftItem` rows for each dealership (`sales_support` and `system_admin` access).
  - Permanent **`Photos`** folder at the same directory level as per-year folders (`/sales-support/documents/{company}/{site}/photos`).
  - Per-year folders with right-aligned status badges (**`Current`**, **`Pending`**, **`Archived`**) and dynamic first section label (**`New LTO Accreditation`** vs. **`Renewed LTO Accreditation`**) plus **`Documents & IDs`**.
  - **Sales Support storage** (`department = 'sales_support'`, private path `sales-support-storage/`) with full Create Folder / Upload File / Rename / Replace / Delete / Properties / Preview / Download parity on active dealers & non-archived scopes.
  - Confirmed **Replace** and **Delete** on editable Sales Support workflow uploads (`LtoDraftItem` attachments in active/pending terms and `Photos`), while keeping **Archived** workflow years, Closed dealers, Permits-owned Business Permit CTC/Receipt files, and Inventory-owned Unsold Units PDFs strictly read-only.
  - **Archive past document** (`Create → Archive past document`) wired to the shared `ArchivedDocumentController` with `department = 'sales_support'`.
- **System Admin Root & Navigation:**
  - Add **`Sales Support`** folder to `/documents` (`Admin\DocumentsRootController`) when `compliance.features.sales_support` is enabled, with breadcrumb `Documents Directory / Sales Support / ...`.
  - Rename Sales Support sidebar item to **Documents Directory** and mark System Admin's **Documents Directory** link active on `sales-support.documents.*`.
- **Legacy Removal & Admin Reset Data:**
  - Remove `app/Services/SalesSupport/CompanyDocumentDirectory.php` and old `sales-support.documents.show` route/behavior.
  - Update `DatabaseResetService` so resetting **LTO (Sales Support)** deletes `sales_support` custom storage items, `sales_support` archived documents, and their private files without affecting `dnd` or `permits_licenses` storage items.

### Out of Scope
- Modifying the LTO Application or LTO Renewal checklist screens, form fields, or Inventory handoff logic.
- Adding a Photos upload step to the LTO Renewal checklist (Photos remain permanent at the dealership level).
- Creating new legal companies from Sales Support's Documents Directory.

## 4. Business Rules
- **BR-001 (Dealership Visibility Sync):** Sales Support Documents Directory lists every `Site` that is either:
  1. Linked to a `DealerApplication` eligible for New LTO Application (`canRequestCompanyDocuments()`), OR
  2. Linked to a `DealerApplication` that already has saved department-wide `LtoDraftItem` rows (excluding legacy standalone `LTO-2026-0042`) while `$site->isAvailableToPermits()` holds, OR
  3. Linked to an `LtoAccreditation` record (including pre-existing operating sites).
  Pre-NOA DND drafts are excluded. Closed dealers remain visible in read-only mode.
- **BR-002 (Dealership Directory Layout — Per-Year Folders + Permanent `Photos` Folder):**
  - Inside a dealership folder (`/sales-support/documents/{company}/{site}`), display:
    - Per-year folders (`2026`, `2027`, …) with their lifecycle status badge aligned on the **right-most side** of the folder tile and list row (`Current`, `Pending`, or `Archived`).
    - A permanent **`Photos`** folder at the exact same directory level (`/sales-support/documents/{company}/{site}/photos`) containing the dealership's permanent LTO photos (`Showroom with display units`, `LTO Process Flow Tarpaulin`, `Glass Door Signage`, `Front Showroom Facade`). Photos are never moved into year folders and are never archived when an accreditation is renewed.
- **BR-003 (Year Folder Lifecycle, Single-Year Renewals & Status Transitions):**
  - **New Application year folder:** Uses the New Application Manila year (from accreditation/draft uploads, falling back to dealer/site creation year). Section 1 is titled **`New LTO Accreditation`**. Status badge is **`Current`** (`variant="neutral"`) until a renewal completes.
  - **Pre-existing accreditation (no New Application):** Uses the recorded accreditation's baseline year (`expires_on` / creation year) with Section 1 titled **`Renewed LTO Accreditation`** (`Current` until renewal completes).
  - **Renewal year folder (one year per renewal cycle):** When a renewal cycle starts (any renewal draft item or Inventory task exists), its single-year folder (`max(previousYear + 1, priorExpiryYear + 1)` while pending, matching `max(previousYear + 1, validityDateYear)` on completion) appears immediately with status badge **`Pending`** (`variant="in-progress"`) and Section 1 titled **`Renewed LTO Accreditation`**, while the previous active year remains **`Current`**.
  - **Completion transition:** Only when the renewal process is completed (`completed_renewal_cycle >= cycle`, final renewed certificate + validity saved) does the renewed year folder switch to **`Current`** (`variant="neutral"`) and the prior active year folder switch to **`Archived`** (`variant="neutral"`). No files from the archived year are moved, replaced, or removed.
  - **Manual past-year archive folders:** Any past year (`< current Manila year`) created via `Create → Archive past document` displays with an **`Archived`** badge.
- **BR-004 (Year-Folder & Photos Sections):**
  - Inside a **Year folder**:
    1. **`New LTO Accreditation`** (New Application year) or **`Renewed LTO Accreditation`** (Renewed / pre-existing / manual past-archive year):
       - LTO Accreditation Certificate (`lto_accreditation`) with validity/expiry badge (`fields['validity-date']`).
       - Manually archived past-year `lto_accreditation` documents (`Archived` badge + validity badge).
    2. **`Documents & IDs`:**
       - *New Application year:* Signed Application Form (`signed-form`), Secretary's Certificate (`secretary_certificate`), Corporate Secretary IDs (`corporate_secretary_ids`), Authorized Signatory IDs (`authorized_signatory_ids`), Invoice (`invoice`), Inspection Certificate (`inspection_certificate`), and Business Permit CTC & Official Receipt (matching the year's permit or current permit while Active; always read-only).
       - *Renewed year:* Signed Renewal Form (`renewal-signed-form`), Secretary's Certificate (`secretary_certificate`), Corporate Secretary IDs (`corporate_secretary_ids`), Authorized Signatory IDs (`authorized_signatory_ids`), Business Permit CTC & Official Receipt (from that cycle's immutable `permit_evidence` snapshot when completed, or live permit while pending; always read-only), and Signed Unsold-Unit Document (`LtoInventoryTask` for that cycle; always read-only).
       - Manually archived past-year LTO supporting documents in this section (`Archived` badge).
  - Inside **`Photos`**:
    - **`Photos`** section: Showroom with display units (`showroom`, supports multiple images), LTO Process Flow Tarpaulin (`lto_tarpaulin`), Glass Door Signage (`glass_door`), Front Showroom Facade (`facade`).
- **BR-005 (Department-Wide Access & Read-Only / Mutation Guards):**
  - Directory file listings and streaming endpoints resolve LTO drafts department-wide per dealership (not filtered to `$request->user()->id`) so all `sales_support` users and `system_admin` see consistent files.
  - **Always Read-Only (Open, Download, Properties only):**
    - Every workflow and storage item inside an **`Archived`** workflow year folder (no Replace, Delete, Rename, or Create inside archived workflow years).
    - All files on **Closed** dealerships (`site->isDealerClosed()`).
    - Permits-owned **Business Permit CTC & Receipt** (live or snapshotted).
    - Inventory-owned **Signed Unsold-Unit Document**.
  - **Editable on Active Dealers (Non-Archived Workflow Year & `Photos`):**
    - Confirmed **Replace** (with SHA-256 revision check) and **Delete** on Sales Support `LtoDraftItem` attachments, recording `AuditLog` under `Sales Support` and cleaning up displaced files after commit.
    - Deleting the active `lto_accreditation` certificate is blocked (must **Replace** instead so an active accreditation is never left certificate-less).
    - Replacing a `Photos` attachment requires image MIME (`jpg,jpeg,png`); other LTO documents accept `pdf,jpg,jpeg,png` (max 10 MB).
- **BR-006 (Sales Support Custom Storage & Past-Year Archive):**
  - Custom storage uses `DocumentStorageItem` with `department = 'sales_support'`, panel title **`Sales Support storage`**, folder heading **`Sales Support folders`**, stored under `sales-support-storage/`, completely isolated from `dnd` and `permits_licenses`.
  - Scopes: `root`, `company:{company_id}`, `site:{site_id}`, `site:{site_id}:year:{YYYY}`, `site:{site_id}:photos`. Blocked on Closed dealers and locked workflow `Archived` year folders.
  - `Create → Archive past document` uses `ArchivedDocument` with `department = 'sales_support'`, allowing past-year (`< current Manila year`) LTO document backfill on active dealers with overwrite-on-reupload per `(department, site_id, document_year, document_type)`.
- **BR-007 (System Admin Root & Reset Data):**
  - `/documents` lists **`Dealer Development`**, **`Permits & Licenses`**, and **`Sales Support`** (when `compliance.features.sales_support` is enabled) with live dealership counts.
  - Resetting **LTO (Sales Support)** in `DatabaseResetService` deletes `dnd_storage_items` where `department = 'sales_support'`, `archived_documents` where `department = 'sales_support'`, and cleans up `sales-support-storage/` and `document-archives/sales_support/` files. Resetting **DND** only deletes `dnd_storage_items` where `department = 'dnd'`.

## 5. Roles & Authorization
| Role | Access |
|---|---|
| `sales_support` | Full access to `/sales-support/documents*` (browse, preview, download, Sales Support storage CRUD, editable active workflow evidence Replace/Delete, past-year archive CRUD). Denied `/dnd/documents*`, `/permits-licenses/documents*`, and `/documents` with HTTP `403`. |
| `system_admin` | Access to `/documents` (including `Sales Support` folder) and full access to `/sales-support/documents*` under Sales Support directory rules. |
| `dnd`, `permits_licenses`, `bir`, `inventory` | Denied `/sales-support/documents*` with HTTP `403`. |
| Feature Gate | `/sales-support/documents*` is gated by `feature:sales_support` (HTTP `404` when disabled). Admin `/documents` hides the `Sales Support` folder when `sales_support` is disabled. |

## 6. Data Model & Migrations
- No new database migrations required: reuses `dnd_storage_items` (`department = 'sales_support'`), `archived_documents` (`department = 'sales_support'`), `lto_draft_items`, `lto_accreditations`, `lto_inventory_tasks`, and `business_permit_applications`.

## 7. Acceptance Criteria
- **AC-001 (Old Page Removed & New Directory Active):** Legacy `SalesSupport\CompanyDocumentDirectory` and `/sales-support/documents/{company}` JSON endpoint are removed; `/sales-support/documents` renders the shared Documents Directory template with grouping (`Dealer` default), search, sort, Grid/List, and sidebar label **Documents Directory**.
- **AC-002 (Dealership Scope & Department-Wide Files):** Only LTO-eligible / LTO-accredited dealerships appear (pre-NOA excluded; standalone `LTO-2026-0042` excluded). Files uploaded by any Sales Support user appear department-wide and stream cleanly for both `sales_support` and `system_admin`.
- **AC-003 (Permanent `Photos` Folder):** Inside a dealership, **`Photos`** appears in the same directory as the year folders, displays all 4 LTO photo types (including multiple showroom images), and stays active/editable after renewal.
- **AC-004 (Year Folder Lifecycle & Right-Aligned Badges):**
  - New Application year folder shows **`Current`** (neutral badge) on the right-most side and Section 1 **`New LTO Accreditation`**.
  - Starting a renewal creates the next year folder with **`Pending`** and Section 1 **`Renewed LTO Accreditation`** while the New Application year stays **`Current`**.
  - Completing the renewal promotes the renewed year to **`Current`** and marks the New Application year **`Archived`**; all New Application files remain intact and read-only, and custom storage creation inside the archived year is rejected.
  - Pre-existing accreditations without a New Application display **`Renewed LTO Accreditation`**.
- **AC-005 (Permits Template Feature Parity):** Sales Support storage CRUD (`Sales Support storage`), editable active-term workflow Replace/Delete (with revision check, archived-year guard, closed-dealer guard, sole-accreditation delete guard, and Permits/Inventory read-only enforcement), and `Create → Archive past document` all function and audit under `Sales Support`.
- **AC-006 (System Admin Root & Reset Data):** System Admin sees **`Sales Support`** under `/documents` with breadcrumb return; disabling `sales_support` hides it; Admin **Reset Data → LTO (Sales Support)** clears Sales Support storage & archived documents without touching DND or Permits storage.
- **AC-007 (Authorization):** `dnd`, `permits_licenses`, `bir`, and `inventory` receive HTTP `403`; guests redirect to login; inactive / must-change-password accounts are redirected; feature-off returns HTTP `404`.
