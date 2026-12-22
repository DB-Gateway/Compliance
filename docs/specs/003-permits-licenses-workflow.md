# SPEC-003: Permits & Licenses Account and Compliance Workflow

## Status
Approved — Implementing

## Desktop loading and save feedback

- Follow the DND desktop feedback patterns for navigation, delayed skeletons, quiet background refresh, reduced motion, offline recovery and slow saves.
- Use a spinner on the active action and progress beside each selected document. Site and Business Permit saves measure real bytes in the existing grouped request, then wait for server confirmation. Keep sibling forms, grouped DENR order and validation intact. Native form submissions show indeterminate transfer activity when byte counts are unavailable.
- Prevent duplicate submission and automatic replay. Preserve user input if an asynchronous response cannot be confirmed, including on lost connectivity, and distinguish validation errors from connection errors.
- On supporting documents, corporate files and renewals, a request for upload progress may receive the existing redirect destination as JSON after a successful save. Keep normal browser redirects and flash messages, validation, authorization and audit records unchanged.

## Summary
Introduces the **Permits & Licenses** team account role (`permits_licenses`), removes public self-registration in favor of System Administrator and code-seeded provisioning per [001-compliance-workflows-v0.3.md](001-compliance-workflows-v0.3.md) §2, establishes the shared `companies` and `sites` relational foundation, and implements the database-backed Permits & Licenses compliance module (§3e–g, §4):

- Legal-company **Corporate Document Repository** (VAT Registration Form 2303, SEC Registration, General Information Sheet) with version history and DND read/download access.
- Site-level **Permit Address Verification** comparing printed permit addresses verbatim against the site's lease reference address.
- **Green Prerequisite Gate** enforcing mandatory and conditional/local-applicability rules (with recorded N/A reasons) before starting or submitting a Business Permit application.
- **DTI Permit, CGLI Insurance, 5-Star Performance Bond, and Site BIR OCN / TIN** tracking.
- **Business Permit Lifecycle** with renewals, expiry-during-preparation submission blocks, immutable submission snapshots, LGU resubmission history, Dec 31 default expiry with override confirmation, and separate Receipt and Certified True Copy (CTC) tracking feeding LTO readiness.
- **Live Expiry Reminders & In-App Notifications** via Laravel's database notification channel and a deduplicated scheduled Artisan command (`compliance:dispatch-permit-reminders`).

## Roles & Authorization

| Role | Access & Responsibilities |
|---|---|
| `permits_licenses` (**Permits & Licenses**) | Network-wide access across all legal companies and dealership sites. Maintains corporate VAT Form 2303, SEC Registration, and GIS versions; onboards existing operating sites and supplies their baseline lease/permit records for renewals; maintains site permits, applicability decisions, address reviews, DTI/CGLI/Bond, Site BIR OCN/TIN, and Business Permit applications. Denied `/admin/*` and `/dnd/*` with HTTP 403. |
| `system_admin` (**System Administrator**) | Sole UI account creator (public sign-up removed). Full access to user provisioning, audit logs, master data, and the Permits & Licenses workspace (including baseline DND handoff documents on `dnd_proposal` sites). |
| `dnd` (**DND**) | Read/download access to corporate VAT Form 2303, SEC Registration, and GIS files via the shared download route. Denied Permits & Licenses management screens and mutations with HTTP 403. |

- Feature-gated behind `config('compliance.features.permits_licenses')` (`CMS_PERMITS_LICENSES_ENABLED`, default `true`) via `EnsureComplianceFeature` middleware (returns HTTP 404 when disabled).
- All uploaded compliance documents are stored on the private `local` disk (`storage/app/private/compliance-evidence/...`) and streamed only through authenticated, role-authorized download routes.

## Workflow & State Transitions

### DND Documents tab

The DND Documents tab shows the Dealer development Documents upload panel for linked dealers and standalone sites. Officers can upload one or more of VAT Registration (Form 2303), SEC Registration, and General Information Sheet (GIS). Existing files can be previewed, downloaded, or replaced.

### Permits tab

The Permits tab displays all sections in one continuous view. The sticky stepper shows progress. Checklist file actions appear alongside their documents.

Performance Bond uploads unlock for a current, address-cleared DTI permit with a valid expiry and a 5-star rating. While waiting for DTI, the bond shows a neutral locked status.

Site permit entry and Business Permit issuance omit the issue date and printed address. New entries may leave both empty. Direct Business Permit recording uses the validity year, defaulting to the current Manila year. The Compliance checklist owns applicability changes.

The Compliance checklist appears in the rail and starts with Requirements from DND, followed by Business Permit, BFP Permit, Sanitary Permit and the remaining applicable permit sections. Cards are unnumbered. When prerequisites block recording, the Business Permit card and its rail marker show lock icons. Permit panels and certificate subsections show Set as optional beside the heading when an applicability decision is allowed. Staff can restore them with Set as required. DND prerequisites offer these actions next to their document names in the checklist.

Checklist entries show Not Started before work begins and Pending with an orange clock once work is underway. Focusing an enabled document field marks that document Pending and the browser remembers the activity for the current user and site. Saved status and checklist completion continue to follow the recorded evidence. Locked entries use a dark gray marker. Applicability actions sit beside the title of the requirement they affect. Completed permit files appear below the title with preview and download actions.

The Validity column shows the recorded validity for Building and Occupancy Permits, including dates supplied with DND project-plan files. It shows a dash when the validity date has not been recorded. The Business Permit checklist card shows a dash until the permit is issued and its uploaded file is on record, then shows the confirmed validity beside the permit file.

The Permits tab opens with Business Permit. Its checklist includes all applicable DND and licensing prerequisites. The checklist groups fixed and adjustable requirements. A single click marks an eligible document optional or restores it to required. The decision records the actor and the checklist action in the audit history. A ready checklist unlocks direct recording of an issued permit with its number, permit file, validity date (December 31 by default), optional receipt number and matching file, and CTC secured Yes/No with evidence required for Yes. Existing applications retain their submission, correction, and issuance workflow.

### 1. Site Origin & Baseline Document Ownership
- On DND proposal sites, the checklist uses the files linked in Dealer Development for the lease contract, tax declaration, RPT document, building permit and occupancy permit. The files must exist in private storage. A recorded lease end date determines its last valid day. An existing current site permit takes precedence for that item. Submission preserves the exact DND file ID, filename, storage path and SHA-256 digest. Permits officers have read access to these baseline files.
- Changing the lease reference address in either workspace rechecks current address-checked permits and issued Business Permits. A reviewer who opened the comparison before an address change must review the new reference.
- **`existing_operating_site` sites:** Legacy operating sites onboarded directly for compliance/renewals allow `permits_licenses` and `system_admin` to maintain site identity, lease reference address, and baseline lease/permit evidence without recreating historical DND workflows.
- **Property tenure:** v1 supports `leased` sites only; `sites.property_tenure` is stored as an extensible string column for future company-owned rules.

### 2. Permit Address Verification (`PermitAddressComparator`)
Applies to all **site-location permits**: `bfp_fsic`, `sanitary_permit`, `building_inspection_certificate`, `dti_permit`, `dealer_denr_certificate`, `pco_denr_accreditation`, `dealer_hwgr_certificate`, `bir_registration_ocn`, and issued `business_permit`. Excludes `cgli_insurance`, `performance_bond`, and corporate head-office VAT/SEC/GIS files.

Both `lease_reference_address` and `printed_address` are preserved verbatim:
1. `matched` — Exact case-insensitive match (nonblocking).
2. `spacing_notice` — Whitespace/spacing-only difference (nonblocking notice).
3. `postal_code_warning` — 4-digit Philippine postal code omitted from one otherwise matching address (nonblocking warning).
4. `material_mismatch` — Conflicting postal codes or differing street number, street, unit, barangay, or city. Keeps the item **Pending** (blocks green gate) until:
   - Any active `permits_licenses` user or `system_admin` confirms **Same Site** with a required written reason (`confirmed_same_site`, recording reviewer ID, timestamp, reason, and audit log), OR
   - Staff uploads a corrected replacement permit for the right site.

### 3. Green Prerequisite Gate (`GreenPrerequisiteEvaluator`)
Starting a Business Permit application (`new` or `renewal`) requires all 12 green items to be resolved. Adjustable items are required by default and a valid document satisfies the requirement. Select **Set as optional** to record an exception in one click. Automatic exceptions still follow the site rules below.

| Key | Source | Mandatory vs Exception Rule | Validity & Reminder |
|---|---|---|---|
| `lease_contract` | DND / Baseline | Never waivable (leased v1) | Checked if expiry set |
| `tax_declaration` | DND / Baseline | Never waivable (leased v1) | No expiry |
| `rpt_document` | DND / Baseline | Never waivable (leased v1) | Checked if expiry set |
| `building_permit` | DND / Baseline | Mandatory for new construction; waivable with reason only for `existing_operating_site` or `renovation` | No expiry |
| `occupancy_permit` | DND / Baseline | Mandatory for new construction; waivable with reason only for `existing_operating_site` or `renovation` | No expiry |
| `bfp_fsic` | Permits & Licenses | **Critical — Never waivable** | 1-year validity; 2-month reminder |
| `sanitary_permit` | Permits & Licenses | Local requirement — allows explicit `Not applicable` + reason | 1-year validity; 2-month reminder |
| `building_inspection_certificate` | Permits & Licenses | Auto-`Not applicable` for `ground_up` construction (reason displayed); team assesses for `renovation` / existing sites | Checked if expiry set |
| `dti_permit` | Permits & Licenses | Auto-`Not applicable` unless `3S` or `has_workshop`. For those sites, the Compliance checklist can record a separate exception. | Dec 31 expiry; 2-month reminder; star rating 1–5 |
| `dealer_denr_certificate` | Permits & Licenses | Required by default with a recorded exception allowed | No expiry |
| `pco_denr_accreditation` | Permits & Licenses | Required by default with a recorded exception allowed. Initial recording uses the selected site, COA number, validity date and certificate file. Renewal records the selected site and certificate details. | 3-year validity with a **6-month** initial reminder and a **2-month** follow-up if pending |
| `dealer_hwgr_certificate` | Permits & Licenses | Required by default with a recorded exception allowed | No expiry |

#### Separate Non-Gate Trackers
- **DTI Renewal Requirements:**
  - `cgli_insurance` (policy number, file, 1-year validity, 2-month reminder). The Insurance - CGLI subsection can record a site-specific exception for CGLI.
  - `performance_bond` (policy number, file, 1-year validity, 2-month reminder) — required for DTI renewal when DTI `star_rating === 5`. Displays `Rating needed` when DTI star rating is not yet recorded.
- **Site BIR OCN / Registration Certificate / TIN:** `bir_registration_ocn` — site-level record capturing OCN, branch TIN, registration certificate upload, and address check; no expiry for OCN; separate from corporate VAT Form 2303.

### 4. Business Permit Lifecycle
`preparing` -> `submitted` <-> `lgu_correction_required` -> `issued`
- **Start (`preparing`):** Blocked if a required green item is missing, incomplete, pending address review, or expired, or if a recorded exception lacks a reason. Renewals reuse still-valid site permits and require replacement of expired items before starting.
- **Submit (`submitted`):** Re-validates all applicable green items on the live date (`Asia/Manila`). Missing stored files block readiness. The server verifies stored site permit bytes against the SHA-256 recorded at upload before capturing the submission checklist. If a requirement expired or its file became unavailable during preparation, the application is retained until the issue is resolved. On submission, creates an immutable `business_permit_submissions` snapshot recording exact document IDs, file paths, SHA-256 hashes, dates, and applicability decisions/reasons.
- **LGU Correction & Resubmission:** Flagging `lgu_correction_required` records LGU notes on the latest submission; resubmitting creates `submission_number + 1` with a fresh immutable snapshot under the same application.
- **Issuance (`issued`):** Records `issued_permit_number`, `permit_file`, `printed_address` (+ address check), and `confirmed_expiry_date` defaulting to `{$permit_year}-12-31`. If `printed_expiry_date` differs from December 31, requires explicit confirmation (`expiry_override_confirmed = true`) and uses the confirmed date for validity checks.
- **Receipt & CTC:** Recorded independently after issuance. A permit can be `issued` while Receipt or CTC is still pending. `isLtoBusinessPermitReady()` returns `true` only when status is `issued`, not expired, receipt is uploaded, and `ctc_status === 'obtained'` with CTC file uploaded.

### 5. Expiry Reminders & Auditability
- The inline document status alert on the Permits renewal detail page closes after five seconds. The desktop exit animation respects the user's reduced-motion preference.
- Daily scheduled command `compliance:dispatch-permit-reminders` (`08:00 Asia/Manila`) evaluates all active site permits and issued business permits, deduplicating via `permit_reminder_dispatches` so each window (`2_months`, `6_months`, `2_months_followup`) fires once per expiry date.
- Broadcasts `PermitExpiryReminderNotification` to all active `permits_licenses` users (falling back to active `system_admin` users if none exist).
- Every corporate document upload, site onboarding, permit upload, applicability change, address override, and business permit transition writes an `audit_logs` record under module `Permits & Licenses` in the same database transaction.

Reset and cleanup retries preserve private compliance evidence, including historical versions used in submission snapshots. Submission, correction, and issuance check the current application state under a row lock. Changing the lease reference address rechecks issued Business Permits and clears prior address overrides.

The dashboard, site expiry filter, and reminders use the most recent issued Business Permit by permit year, breaking ties by application ID. Reminder delivery requires both feature flags and commits the database notifications and deduplication record together.

The Business Permit dashboard card links to the Business Permit stage in the Permits directory. Pending counts sites with a started permit package. Completed counts sites whose current permit package is issued. Each count links to the matching stage and status filter.

Permit validity follows the Manila calendar. A permit is valid through its expiry date, and the Expiring Soon window includes its cutoff date.

The Business Permit package notifies Sales Support when a receipt or Certified True Copy becomes usable with the latest valid issued permit. Files saved in a draft are included when the permit is issued. Replacing a usable attachment sends a notice for that attachment.

## Data Model & Migrations
- `2026_11_27_000001_create_compliance_companies_and_sites_tables.php`: `companies`, `sites`.
- `2026_11_27_000002_create_permits_and_licenses_tables.php`: `corporate_documents`, `site_prerequisite_decisions`, `site_permits`, `business_permit_applications`, `business_permit_submissions`.
- `2026_11_27_000003_create_notifications_and_permit_reminders_tables.php`: `notifications`, `permit_reminder_dispatches`.

## UI & Design System

The desktop Site Permits form and lifecycle rail can be resized by dragging the divider or using its left and right arrow keys. The browser saves the signed-in account's split across site records.
- Each site permit panel has one Edit action for its saved documents. Each document saves independently and keeps edits in neighboring documents intact. A valid DENR item inside its reminder window displays a single Expiring Soon badge.
- Reuses Gateway `<x-ui.*>` primitives (`page-header`, `dashboard-cards`, `dashboard-card`, `panel`, `filter-toolbar`, `filter-search`, `filter-select`, `table`, `badge`, `button`, `alert`, `dialog`, `field`, `input`, `select`, `textarea`, `file-input`) and `<x-icons.*>` components per [DESIGN.md](../../DESIGN.md).
- Navigation: `PERMITS & LICENSES` sidebar group (`Site Permits`, `Corporate Documents`) plus live Permits & Licenses dashboard on `/dashboard`.
- Live topbar notification bell popup and `/notifications` center wired to database notifications.

## Verification Checklist

- The Permits directory shows the dealer's Active or Closed status in the first data column. **Export Report** downloads the selected rows on the current page as CSV, including their references and permit progress.
- `tests/Unit/PermitAddressComparatorTest.php`
- `tests/Feature/Auth/PublicRegistrationRemovedTest.php`
- `tests/Feature/ShellAccessTest.php` & `tests/Feature/AdminManagementTest.php`
- `tests/Feature/PermitsLicenses/CorporateDocumentsTest.php`
- `tests/Feature/PermitsLicenses/SitePermitsAndGreenGateTest.php`
- `tests/Feature/PermitsLicenses/BusinessPermitLifecycleTest.php`
- `tests/Feature/PermitsLicenses/PermitExpiryRemindersTest.php`
- `php artisan test`, `php artisan view:cache`, `vendor\bin\pint --test`, `npm run build`

## Reference allocation, address verification, and renewal history

- Each site and business permit reserves a distinct numeric reference within its type and year. Existing references count toward the sequence, including values longer than the minimum display width.
- Site permit uploads compare the printed address with the lease address under the same site lock used for address edits. Recheck current evidence whose stored comparison used an older address and retain reviews against the current reference.
- The Permits frontend lists each saved DND dealer, including drafts, using its dealer application reference and linked site. Reopening the directory reflects DND edits. View permits opens the linked site workspace. Verified renewal-seeder sample sites are excluded. If no dealerships are available, opening Permits returns the user to the Permits dashboard with a warning toast. A search or filter with no matches displays the empty results in the directory.
- The Permits directory at `/permits-licenses` uses the Dealer Development directory layout, with Stage options from the Permits lifecycle panel. Stage and Status together match the status of the selected section. Status alone matches the dealership’s overall permit status. These filters combine with Dealer, Company, Search, and Document Request. Completion counts applicable stages, and progress uses the same stage states and presentation as dashboard Recent Activity. The directory also lists standalone Permits sites. The former site-directory URL redirects to Permits with its filters. Dashboard site and readiness links open Permits directly.
- New DND dealers appear in Permits after DND uploads and checks the Notice of Award. Dealer Development requests and Permits requests for DND files open at that point on their respective sent and received sides; the Sales Support request follows the Business Permit checklist gate described below.
- The **Submit Documents** column shows outstanding corporate files **To DND** and, once the Business Permit checklist is complete and its form is unlocked, Business Permit CTC and receipt requests **To Sales Support**. The Sales Support request is hidden while the checklist is incomplete. The **Receive Documents** column shows outstanding Business Permit files requested from DND under **From DND**. Receive Documents shows the number of files received; hover over a request to see the file list with a check for a completed requirement or a clock for a pending one. File links open the applicable upload or checklist section.
- The dashboard shows Submit Documents to DND and Sales Support and Receive Documents from DND. The Pending substat counts open document work items and links to the matching filter; one dealership can contribute more than one work item. Each card also shows Completed: count each dealership once when it has at least one applicable request in that direction and all applicable requested files in that direction meet their requirements. Completed links open the corresponding filtered directory; counts reflect current evidence.
- On the dashboard Permits card, Pending counts dealerships with the overall Not Started status and opens that directory filter. Completed counts completed dealerships and opens the Completed filter. Within the directory, Pending represents permits in progress.
- The Permits and Renewals filters include Dealer and Document Request in the desktop filter row. The Renewals request filter shows renewal records for dealerships with matching open requests.
- Each renewal cycle has a stable detail link. Starting or refreshing a pending renewal reopens that cycle. A subsequent cycle preserves access to earlier completed records, including existing browser drafts.

## Dashboard recent activity

- The activity filter bar supports search, company, region, activity type, and the activity's last-updated date in the configured SLA timezone. Filters persist when changing activity tabs or pages.

- Permits activity shows the current Requirements from DND, Business Permits, BFP Permit, BIR Permit, and Other Permits progress for each tracked site. Business permit completion uses the Sales Support handoff rule.
- Renewal retains the current permit or document number when the optional replacement number is left blank; a number is required if none is recorded. Business Permit renewal retains its prerequisite gate, and DTI renewal shows its applicable supporting requirements. Other permit renewal pages do not present DND documents as prerequisites.
- Renewals activity shows Not Started for a permit due for renewal, In Progress for a saved business permit renewal awaiting issuance, and Completed for an issued renewal or a recorded site permit renewal. If the renewed document is due again, the next cycle takes precedence.

A site can have one Business Permit application per permit year. Starting, recording, and renewing serialize on the site. Renewal issuance uses the readiness check made after acquiring the site lock for both authorization and the submission snapshot.

A renewal expiry must be on or after the issue date. When staff omit the issue date the form uses the current Manila date. Expired evidence cannot supersede a valid current site permit.

Site permit renewals compare the version shown on the form with the current version under the site lock. If another save changes it, review the current version before submitting again.

The site permit card and Renewals share the expiry rule for replacing a currently valid document. A site permit card save applies to the version displayed when the card was loaded. If another save replaces that version, staff reload the card and review the current file and fields before saving again.

The Permits directory and Renewals queue display 10 matching rows per page. Dashboard Recent Activity displays 5. Pagination preserves active filters and existing ordering. Dashboard summary and activity counts still represent their full result sets.

The Renew Document form omits the printed address. A renewal submitted without one records the address check as `not_applicable`. If an existing client supplies a printed address for a site-location permit, the normal address comparison still applies.

DTI renewal displays the current star rating and accepts an updated rating. A renewal submission that omits the rating retains the current value. Performance Bond renewal uses the same DTI eligibility check as site uploads. Site BIR registration is maintained through the dedicated OCN/TIN form; a current registration missing either identifier is incomplete.
