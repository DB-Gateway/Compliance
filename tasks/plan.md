# Implementation Plan: Permits & Licenses Documents Directory & Shared Past-Year Archive Engine

**Spec:** [docs/specs/010-permits-document-directory.md](../docs/specs/010-permits-document-directory.md)
**Task List:** [tasks/todo.md](todo.md)

## 1. Architecture & Shared Engine Design

Rather than duplicating DND's controller, views, Alpine component, and storage tables for Permits & Licenses (and again later for Sales Support), we build a **shared department-scoped Documents Directory engine** with thin department adapters:

```
┌──────────────────────────────────────────────────────────────────────┐
│ System Admin Root (/documents)                                       │
│   ├── Dealer Development  ──► DndDocumentDirectoryAdapter            │
│   ├── Permits & Licenses  ──► PermitsDocumentDirectoryAdapter        │
│   └── (Future) Sales Support ──► SalesSupportDocumentDirectoryAdapter│
└──────────────────────────────────────────────────────────────────────┘
                                 │
                                 ▼
┌──────────────────────────────────────────────────────────────────────┐
│ Shared Documents Directory Engine                                    │
│   • DocumentDirectoryBrowser (grouping, region order, search, sort,  │
│     breadcrumbs, Manila year aggregation, 10-per-page pagination)    │
│   • DocumentStorageItem (department-scoped custom folders & uploads) │
│   • ArchivedDocument (department-scoped past-year archive repository)│
│   • Shared Blade views: resources/views/documents-directory/*        │
│   • Shared Alpine/JS: documentDirectory (aliased as dndDocuments)    │
└──────────────────────────────────────────────────────────────────────┘
```

### Department Adapter Contract (`App\Contracts\DocumentDirectoryAdapter`)
Each department supplies only what differs:
- `department(): string` (`'dnd'`, `'permits_licenses'`, future `'sales_support'`)
- `title(): string` (`'Documents Directory'`), `storageTitle(): string` (`'DND storage'` / `'Permits storage'`)
- `sections(): array` (e.g., Permits: `['dnd_requirements' => 'Requirements from DND', 'business_permit' => 'Business Permit', 'other_permits' => 'Other Permits']`)
- `archiveDocumentTypes(): array` (type key → `[label, section_key, has_validity_hint]`)
- `visibleSites(): Collection` (Permits uses `Site::availableToPermits()` + `isAvailableToPermits()`)
- `workflowFiles(Site $site): Collection` (normalizes live workflow files into the shared tile/row DTO with `date`, `section`, `expiry`, `editable`, `replace_url`, `delete_url`, `shared_warning`, `revision`, `properties`)
- `routeFor(...)` helpers for directory navigation, custom storage, and past-year archive actions.

### Why `archived_documents` is Separate from Live Permit Tables
- Live tables (`site_permits`, `business_permit_applications`, `corporate_documents`) power the **Green Prerequisite Gate**, **Expiry Reminders**, **Permits Dashboard counts**, and **Sales Support LTO handoffs**.
- Storing past-year backfills in `archived_documents` with a unique constraint on `(department, site_id, document_year, document_type)` guarantees **BR-006 (strict archive-only + overwrite-on-reupload)**:
  - Zero risk of polluting `is_current`, triggering false reminders on 2023 permits, or breaking submission snapshots.
  - Uploading the same `(year, document_type)` from either a permit's **Document History (`+ Add past record`)** or the **Documents Directory (`Create → Archive past document`)** cleanly overwrites the existing record, retires the displaced file after commit, and keeps both screens live-synced.
  - No-expiry permits never show **Document History** and are excluded from the archive type list.

## 2. Dependency Graph

```
Task 1: Storage & Archive Migrations + Models (department on dnd_storage_items + archived_documents)
   │
   ├── Task 2: Shared Directory Engine + Views Extraction (keep all DND tests green)
   │      │
   │      ├── Task 3: Permits Directory Read Flow (visibility parity, 3 sections, sidebar link)
   │      │      │
   │      │      ├── Task 4: Permits Custom Storage CRUD (Permits storage panel + isolation)
   │      │      │
   │      │      └── Task 5: Permits Workflow File Replace & Delete (editable guards, shared-company confirm)
   │      │
   │      ├── Task 6: Shared Past-Year Archive ("Archive past document" in Create menu for Permits + DND)
   │      │
   │      └── Task 7: System Admin Account-Folder Root (/documents + consolidated sidebar)
   │
   └── Task 8: Full Verification (MariaDB migration/rollback, Pint, Vite build, Desktop Browser QA)
```

## 3. Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Breaking existing DND Documents Directory tests or UI during shared extraction | Extract shared views/engine in Task 2 with DND regression suite run immediately as Checkpoint 1 before adding Permits features. Keep `dndDocuments` Alpine alias and all `/dnd/documents*` routes unchanged. |
| Standalone Permits sites (`existing_operating_site`) have no `DealerApplication` | Key shared dealer folders by `Site` (`site_id`), displaying `dealerApplication->reference_code ?? site->reference_code` and `site->operating_name`. Keep DND route binding compatible with `DealerApplication`. |
| Accidentally deleting/replacing a file pinned by an immutable `business_permit_submissions` snapshot | Query `business_permit_submissions` JSON/snapshot references before allowing replace/delete; treat pinned files as read-only in both UI and server guard, and retain referenced files on disk after commit. |
| Staff accidentally uploading a current-year active permit via "Archive past document" | Server validates `document_year < current Manila year` (`max: currentYear - 1`) and dialog shows an inline hint linking current-year active permits to the Permits page. |
| Cross-department data leaks (DND seeing Permits storage/archives or vice versa) | Every query on `DocumentStorageItem` and `ArchivedDocument` scopes explicitly by `department`, enforced at both controller and route authorization layers. |
