# SPEC-004 — Permits & Licenses workspace and Company Documents

**Status** Reviewed with the project owner on 28 November 2026. Planning complete for PL-S01 and PL-S02. Implementation, verification and release acceptance are pending.

**Release scenario** DND registers a legal company. In a separate session, Permits uploads its GIS. DND downloads that version for the selected company. After Permits uploads a correction, DND can retrieve both versions by ID. SEC Registration and head-office VAT 2303 follow the same independent lifecycle.

**Current DND read access.** Company Documents exposes all four folder categories to DND, including corporate version history, current site permits, and the latest issued business permit and its receipt and certified true copy. DND can preview and download these files. Uploads and replacements remain with Permits and System Admin. The three-document dealer application package has its own scope.

## Requirements and repository review

- The [development guide](../requirements/permits-and-licenses-development-guide.md) is the primary planning source. The original compliance workbook, Sheet1 B10:D11, assigns these three company documents to the License Team and provides for DND downloads. Workbook rows 51–74 and the accreditation workbook concern later dealer and permit slices. They introduce no company-document expiry or distributor approval step.
- [SPEC-001](001-compliance-workflows-v0.3.md) and [SPEC-002](002-dnd-workflow.md) describe DND company registration, separate version selection, and eventual sharing of exact submitted versions. [SPEC-003](003-permits-licenses-workflow.md) describes the existing Permits workspace. This increment transfers persistent company registration into DND and defines completion, archive access and the retrieval handoff.
- The [routes](../../routes/web.php) already protect the management workspace and separately authorize version downloads. The [corporate document controller](../../app/Http/Controllers/PermitsLicenses/CorporateDocumentController.php) already stores versioned evidence and audit records. Its current upload writes the file before the transaction and locks existing current documents. The [schema](../../database/migrations/2026_11_27_000002_create_permits_and_licenses_tables.php) has a lookup index but permits duplicate version numbers and current flags. The [view](../../resources/views/permits-licenses/corporate-documents/index.blade.php) can present a historical file as current when the current flag is missing.
- The [DND controller](../../app/Http/Controllers/Dnd/DealerDevelopmentController.php) uses session companies, sample evidence and a session draft. The [entry interaction](../../resources/js/ui/dealer-development-entry.js) can infer a selection from a matching name and supplies fallback filenames. These paths must use durable company and version IDs for the three Permits records. Dealer, site and branch identifiers do not identify a legal company.

## Decision log

The project owner confirmed these decisions during planning and review on 28 November 2026.

| ID | Decision | Consequence |
| --- | --- | --- |
| 1 | DND registers and selects the shared legal company | Permits reads the master. Retire registration from the Permits screen and endpoint when persistent DND registration is available. |
| 2 | Include head-office VAT 2303, SEC Registration and GIS | Each has one current version per legal company. Site OCN/COR and TIN have separate ownership records and rules. |
| 3 | System Admin retains full corporate-document access | Admin and Permits can upload corrections for active companies. Existing authorized DND registration is also available to Admin. |
| 4 | Successful upload completes that document | Missing initial evidence is Pending. Replacement creates a new version. There is no separate manual completion, withdrawal or deletion action in this release. |
| 5 | DND can retrieve current and historical versions network-wide | Current comes first. History and downloads are read-only for DND. |
| 6 | The handoff ends at retrieval | A download has no dispatch side effect. Permanent recipient and exact-version submission records belong to the DND distribution slice. |
| 7 | Dashboard stays the department landing page | Put Company Documents first in the department menu, move its dashboard action out of Material Address Discrepancies, and retain the existing Permits link. |
| 8 | Only the file requires staff input | Keep PDF, JPEG and PNG, up to 10 MiB per file. Metadata is optional. GIS reporting year and annual deadlines are outside this release. |
| 9 | Inactive companies form a read-only archive | Default to active companies. Authorized staff can find archived evidence. New company selections and uploads require an active company. |
| 10 | DND may continue a draft already linked to a company that later becomes inactive | Preserve the saved association and allow draft edits and historical reads. Server validation distinguishes that saved association from a new selection. |
| 11 | An explicit change of applicant company clears the draft's corporate dispatch confirmation and date | Explain the reset, preserve all other draft content and enforce it on save. Reselecting the same ID, downloading evidence or replacing a file for the same company leaves the manual confirmation intact. |
| 12 | A later storage failure preserves recorded completion | Show Completed and a separate **File unavailable** warning when the current file cannot be retrieved. Block the broken download and direct staff to recovery or replacement. Archive restrictions still apply. |

## First release in delivery order

| Checkpoint | Dependency | Acceptance at the normal user entry point |
| --- | --- | --- |
| **PL-S01 · Workspace and company registration** | Existing authenticated shell, DND picker and shared `Company` model | DND registers a unique legal name and address and immediately selects the returned database ID. Another session can find it. Permits can select it read-only. Dashboard and existing permit routes remain reachable. Gate-off prevents exposure of corporate evidence while DND company registration still works. |
| **PL-S02 · Company Documents** | PL-S01 supplies the company identity. Existing private storage, corporate records and audit log supply the document foundation. | From the searchable directory, Permits or Admin opens an active company, uploads any of the three types, sees its independent status, replaces it and retrieves both versions. Directory filters, pagination and Back preserve context. Archived companies have a read-only detail and history. |
| **PL-S02 · DND retrieval** | The company picker and committed version records from the first two checkpoints | In Dealer Development → Documents, DND sees the selected company's real current and historical files, downloads the exact version, and sees Pending for an absent type. A company switch clears obsolete results even if an earlier request finishes late. Provide a read-only archive lookup without selecting the archived company for a new entry. |

### Pages, fields and contracts

- **Company identity.** Keep the DND registration action and picker response usable by their existing client. Require trimmed legal name (200 characters) and legal address (1,000), enforce uniqueness, and return the persisted ID and canonical name/address. Audit the registering account. Derive identity from that ID server-side. A draft with a synthetic ID or free-text name retains its other fields and displays a reselection prompt. Never infer an association or import a session company by name.
- **Directory and detail.** Keep the existing management index URL. Search the registered master, paginate, and offer active/archive, document-type and Pending/Completed filters. With all types selected, Pending means at least one of the three has no recorded current upload and Completed means all three have one. With a type selected, evaluate only that type. File availability is separate. Distinguish an empty registry, an empty archive and a search with no matches. Detail shows legal name/address and three cards with status, version label, filename, upload time, account, download and history.
- **Upload.** Bind the chosen company and type on the server. Accept one file using server-validated content type and size. Generate a default label from type and version. Optional fields are label (200 characters), reference number (120, retained as text), filing date, effective date (valid dates) and notes (2,000). Display the current version in the replacement dialog. On validation failure, preserve entered metadata and explain when the file must be reselected.
- **Read access.** Keep authenticated legacy version-download links working. New company-scoped reads validate the company, type and version together. Reject mismatched combinations even for users with access to both companies. Serve private bytes only after authentication, account, password, role and feature checks. DND reads through its own surface. Keep the separate BIR financial statement out of corporate completion and present its source honestly wherever the new handoff appears.
- **UI.** Follow [DESIGN.md](../../DESIGN.md). Use the shared header, filter toolbar, responsive table, panels, labeled badges, field controls, dialog, buttons and upload primitives. The existing full-width dropzone lacks a named multipart file input. Extend it compatibly for this use and verify actual bytes reach the server. Keep existing DND dropzones working. Include accessible field errors, keyboard picker navigation, dialog focus restoration, long filenames and labeled mobile table cells.

### Version integrity and rollout

Use the shared company row to serialize writes, including first uploads. Compare the version seen by the uploader to the locked current version. Reject a stale form and show the newer version for fresh confirmation. Within one transaction, replace the current marker, retain the supersession link, insert version metadata and write the audit event. The old evidence must remain downloadable by its exact ID. Detect storage failure before reporting success. After rollback, remove only an unreferenced file created by that attempt. Preserve history and the previously committed current version.

Preflight existing evidence read-only for duplicate version numbers, multiple or missing current markers within a populated company/type, broken supersession relationships and unavailable files. Record affected IDs for reconciliation. Do not choose a historical row as current automatically. Introduce additive uniqueness constraints for company/type/version and at most one current row per company/type. Coordinate the writer change with the migration because the old writer inserts the new current row before clearing the old marker. Verify upgrade and rollback on disposable data with existing history. An application rollback must use a compatible writer or revert the constraint change while keeping all evidence.

Follow the [project guide](../../AGENTS.md). Verify the change in isolation before enabling it for staff. The existing department flag also controls current permit features and reminders. Keep it available to those workflows during rollout. Staff acceptance and authorization to deploy are release decisions.

## Acceptance tests and three-tier verification

| Guide criteria | Failing test to write first | Expected result |
| --- | --- | --- |
| AC01, 02, 04, 05 | Exercise DND, Permits, Admin, guest, inactive account, forced-password-change account and feature-off paths. Register, attempt a duplicate and submit a conflicting company name/ID. | One canonical company. Correct middleware outcomes; rejected requests create no record or audit event. DND may register a company independently of the Permits flag. Test both archive discovery and denial of new inactive-company selections. |
| AC05–07 | Upload each type for Company A and only SEC for B. Filter by one type and all types. Retrieve through a separate DND session and exercise a wrong company/type/version combination. | Statuses and results match each company's actual records. Admin can correct evidence, DND can retrieve authorized versions, and DND cannot upload. |
| AC08, 37, 43 | Replace GIS v1 with v2, then submit a stale form. Compare exact downloaded bytes and hashes. Race first uploads and replacements. Inject storage and transactional audit failures. | One current version, unique numbers, intact history, and one account-attributed audit event per committed upload. Failed attempts leave the old state and bytes intact. Direct legacy links still retrieve the intended version. |
| AC09 | Submit a missing, invalid or oversized file, invalid metadata or a mismatched target. Separately simulate loss of a previously committed current file. | Failed initial upload remains Pending. Later file loss retains Completed in the directory, reports unavailable evidence and prevents a broken download from appearing successful. |
| AC07, 42, 44 | Reopen a synthetic-ID draft, an existing draft whose linked company became inactive, and a draft marked dispatched. Switch companies, refresh, then switch quickly while reads are in flight. | Explicit reselection for synthetic IDs; editable existing archived-company draft; dispatch confirmation/date reset only on company change. No evidence belonging to the previous company appears, and retrieval creates no recipient record. |

1. **Automated TDD:** establish the baseline on explicitly selected in-memory SQLite, then run failing tests, the smallest working change, focused tests and the full regression suite for each checkpoint. Adapt the existing tests that expect Permits company creation and DND session-only registration. Preserve the assertions for historical downloads and role boundaries. Include Blade compilation, asset build and existing DND, site, business-permit and reminder regressions.
2. **Isolated MariaDB:** use an identified disposable database and synthetic evidence. Exercise the forward migration against existing versions, invalid-data preflight and rollback. Use separate connections for simultaneous first uploads and replacements. Inspect current rows, version numbers, hashes, files and audits. SQLite results alone cannot demonstrate MariaDB locking.
3. **Browser and staff acceptance:** use separate DND and Permits sessions on desktop and mobile. Register a company, upload GIS v1, retrieve it, replace it, then download both versions. Exercise a second company, archive retrieval, stale replacement, unavailable files, keyboard-only controls, error recovery and back navigation. Check layout at a narrow mobile width with a long filename. Record build/test results, browser evidence, known baseline failures and staff sign-off separately.

**Verification status at review.** An earlier PHPUnit baseline attempt stopped during bootstrap before executing any tests. Establish a working in-memory run before recording red or green results. MariaDB, browser and staff acceptance are pending.

## Later slices and their decision gates

| Slice | Dependencies and decisions required before changing its rules | Guide acceptance |
| --- | --- | --- |
| **PL-S03 · Dealer Compliance and Business Permit package** | Confirm dealer/site/branch holder, satellites, DND onboarding milestone and legacy-site intake, period identity, independent permit/receipt/CTC completion and prerequisite enforcement. Read DND lease, tax declaration, real property tax, building and occupancy evidence. Reconcile the guide's confirmed warning-only mismatch with SPEC-003's implemented blocking gate before changing it. | AC03 and AC10–17 |
| **PL-S04 · Local supporting permits** | Use the agreed holder and DND construction data. Confirm FSIC dependency, LGU applicability and supporting uploads for Sanitary and Building Inspection, and the duration of the ground-up exception. | AC18–20 |
| **PL-S05 · DTI and insurance** | Establish the workshop source and treatment of unknown classification or star rating. Confirm when CGLI and a performance bond are required for DTI renewal. | AC21–26 |
| **PL-S06 · BIR and DENR** | Confirm site OCN/COR and TIN coverage, dealer certificate scope, PCO identity/cardinality and access to sensitive identifiers. | AC27–29 |
| **PL-S07 · Renewals and reminders** | Use approved permit records and validity rules. Confirm date boundaries, overlapping renewals, successor activation, reminder offsets, recipients and PCO early warning. Reconcile with the existing scheduler and deduplication. | AC30–36 |
| **PL-S08 · Department dashboard and integrations** | Approve counting units, applicability, expiry thresholds and Sales Support's valid same-period BP/receipt/CTC handoff. Coordinate historical submission references with the DND or Sales Support workflow that owns the submission. | AC38–41 and AC45 |

AC37 and AC42–44 apply across affected slices. For AC08, this release proves that an exact historical version ID continues to retrieve the same evidence. Proof that a named distributor received a pinned version belongs to the later submission workflow. Dealer-directory coverage under AC03 is a PL-S03 acceptance scenario.

## Company Documents file manager — 1 December 2026

The directory reads legal companies, current corporate documents and linked site evidence from the database. The Secretary's Certificate is a separate corporate version series. Permits and System Admin can retrieve these certificates. DND retains its existing access to VAT, SEC registration and GIS. New Company Documents uploads use PRIVATE storage and the name `ACRONYM_Document-Type_YYYY-MM-DD_vNN.ext`. The date is the Manila upload date. The issue or filing date is separate optional metadata. Retain the submitted filename, checksum and immutable previous versions. Use the same naming rule for the older corporate upload form. Existing site permit evidence remains owned by its site workflow.

When the Permits & Licenses feature is enabled, DND retains direct read access to Company Documents as described above. The Documents sidebar link appears for Permits and System Admin. Upload and replacement remain Permits and System Admin actions.

In Company Documents, System Admin and Permits & Licenses can open a completed dealer’s folder inside the dealer’s legal company. The folder uses the dealer’s operating name and has subfolders for Dealer Information, Documents, Lease Details, and Project Plan & Billing. The files come from the same private records used by the completed Dealer Development view. A dealer appears after Save and Complete, and the folder is read-only with previews for PDF and image files.
Completed dealer section folders display each available upload as a Company Documents file card with its filename and document type. Selecting a previewable card opens the stored file in the read-only preview dialog.

In the System Admin and Permits & Licenses directories, the only subfolders at a company’s root are its completed new dealers. The root lists current company-owned Lease Contract, Tax Declaration, Real Property Tax (RPT) Document, Building Permit and Occupancy Permit uploads. Each company maintains its own versions through Manage company documents. A dealer’s site evidence stays inside its dealer folder, including current permits and the latest issued business permit package in Documents.

The directory, company, category, dealer and dealer section folders share Grid and List controls. Changing the layout in any folder sets the browser preference for subsequent folder navigation and visits.

## BIR dashboard and DND Documents

Show Received Requests (From DND pending and Completed) and All Activity for eligible Financial Statement requests only. Recent Activity links to each dealer. Separate Last Updated and Status and display only BIR uploader names.
