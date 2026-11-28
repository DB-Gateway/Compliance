# GW-CMS — Permits & Licenses Team
## Business workflow, feature specifications, UX blueprint and agent implementation guide

Version 0.1 | Planning baseline | 28 November 2026

**Audience:** Codex (business logic, planning, implementation and tests), Antigravity (frontend design and interaction prototype), and the project owner.

**State:** Requirements baseline, not an approved production specification. Do not implement an unresolved policy as a business rule. This document is not independent regulatory advice.

## 0. How to use this guide

Use this document as the common reference for both agents. Keep a single decision log and feature specification for each slice. **Current frontend integration state:** the Permits & Licenses UI is integrated directly into the **existing real frontend routes** (`/dashboard` for Permits & Licenses users, `/permits-licenses/dashboard`, `/permits-licenses/dealer-compliance`, `/permits-licenses/renewals`, and `/permits-licenses/company-documents`) and unified in the main sidebar — **not** under a separate `/permits-licenses/prototype/*` API or parallel app. **No new backend persistence or API endpoints are wired yet**; these real frontend screens are served from `PrototypeFixtures` (`app/Support/PermitsLicensesPrototype/PrototypeFixtures.php`) with client-side state so the team can refine one UI without confusion. Antigravity should refine the existing real frontend using fixtures only; Codex should inspect the real repository, validate the domain, obtain approval for open decisions, and replace `PrototypeFixtures` with real backend services slice by slice. Do not let fixtures establish database or authorization rules by accident.

### Sources and precedence

- **S1:** `compliance workfile_2.xlsx`, Sheet1 rows 10–11 (corporate files), 14–15 (facility classification/type), 18–24 (property documents/address), 31 (construction type), 37 and 47 (building and occupancy permits), 51–74 (Permits & Licenses duties), 78, 86, 97 and 104 (Sales Support dependencies). These rows were inspected directly.
- **S2:** `ACCREDITATION PROCESS.xlsx`, Sheet1 rows 7, 17–18 and 29 (Business Permit CTC and receipt, matching addresses). These rows were inspected directly.
- **S3:** User-confirmed decisions in the project conversation: shared departmental accounts, one role per account, all dealership coverage, departmental ownership, independent completion, Pending/Completed, warning-only address mismatch, Dealer and Branch separate, one facility per dealership, and Operations/Brand Head excluded.
- **S4:** `dnd-planning-context.xml`, existing planning context for DND. It is a planning reference, not evidence of implemented code. Its designation of Permits as deferred reflects the earlier DND-first scope; this guide plans that next module.
- **Repository:** Inspect the actual `AGENTS.md`, `DESIGN.md`, `docs/agent/architecture.md`, `docs/agent/business-rules.md`, `docs/agent/environment.md`, `docs/specs/_template.md`, existing routes, migrations, models, policies, Blade components and tests. Use actual paths if different. The repository was not accessible during preparation of this guide.

**Labels:** CONFIRMED = explicitly stated by user; WORKBOOK = requirement recorded in source; PROPOSED = recommended design/engineering behavior requiring approval; OPEN = decision not established. In conflicts, explicit latest user decisions take precedence over older planning artifacts. The workbook records company procedures; the department must validate regulatory rules before production use. Preserve source terms and identify ambiguities rather than filling them silently.

## 1. Scope and role

### 1.1 Purpose

Maintain the corporate and regulatory requirements that the Permits & Licenses Team owns, identify incomplete and expiring obligations, record new and renewed permits, and provide relevant evidence to DND and Sales Support. Support both new and existing dealerships.

### 1.2 Included duties

| Feature ID | Capability | Intended result |
|---|---|---|
| PL-F01 | Department workspace and authorization | Staff sees only appropriate actions and data |
| PL-F02 | Company Documents | Maintain VAT Registration (2303), SEC Registration and GIS for DND |
| PL-F03 | Dealer Compliance directory and detail | Locate the correct dealership and all applicable requirements |
| PL-F04 | Business Permit package | Maintain the permit, receipt, CTC and validity; review prerequisites |
| PL-F05 | Business & Local supporting permits | FSIC, Sanitary Permit, Building Inspection Certificate |
| PL-F06 | DTI & Insurance | DTI permit, star rating, CGLI and Performance Bond |
| PL-F07 | BIR Registration and DENR | OCN/COR, TIN, Dealer DENR certificate, PCO DENR COA and HWGR |
| PL-F08 | Renewals, expiration and reminders | Timely follow-up and preserved historical records |
| PL-F09 | Dashboard and work queue | Actionable cross-dealer priorities |
| PL-F10 | Documents, integration and audit | Shared authorized evidence without duplicate uploads |

### 1.3 Out of scope

Creating company/dealer/branch master records; editing DND leases or construction; BIR Team's financial statements; Inventory unsold units; LTO application management; Operations and Brand Head modules; full external government portal integration; legal approval or certification by the website; OCR/AI as an initial dependency; full generic workflow builder. Internal transactional approvals are within the overall system scope, but no extra approval stage is established for this department: it independently completes its own requirements.

### 1.4 Access rules

- CONFIRMED: Permits & Licenses uses a shared account, one role per account, and can manage its own responsibilities across all dealerships. DND does not approve each completed Permits requirement. System Admin manages accounts and permissions.
- WORKBOOK: Permits owns the corporate file repository for VAT 2303, SEC and GIS, and dealership permits listed in rows 52–74. BIR Team owns financial statements, not the OCN/TIN responsibilities assigned in rows 69–70 to Permits.
- PROPOSED: Enforce action-specific authorization on every server endpoint: list/view, create/update owned records, upload/download authorized evidence, complete owned requirements, initiate renewal, and view authorized history. Scope every lookup by the relevant owner and record relationship. Never trust a submitted company/dealer ID without verifying it.
- Read-only access to DND company/dealer data and relevant prerequisite documents; DND receives authorized corporate files; Sales Support receives authorized Business Permit package. Confirm exact cross-department read/download scope. System Admin business-document access is OPEN, not automatically granted.
- Do not create a second account system or parallel dealer registry. Reuse the existing role keys and authorization patterns after inspection. Shared-account audit records identify the account/department, not the individual employee. Support concurrent editors safely; do not attribute actions to an unverified person.

## 2. Information architecture and user journey

### 2.1 Sidebar (PROPOSED)

```
Permits & Licenses
  Dashboard
  Dealer Compliance
  Renewals
  Company Documents
```

Use the existing application header for notifications and account actions. A single menu per permit type is unnecessary. No duplicate Documents menu unless the existing shared document workspace already serves a distinct approved purpose.

### 2.2 Active real frontend routes (fixture-backed, no backend persistence yet)

| Page ID | Screen | Primary action | Active route (fixture-backed) |
|---|---|---|---|
| PL-P01 | Dashboard | Open the highest-priority work item | `GET /dashboard` (Permits role) / `GET /permits-licenses/dashboard` (`permits-licenses.dashboard`) |
| PL-P02 | Dealer Compliance listing | Find and open dealership | `GET /permits-licenses/dealer-compliance` (`permits-licenses.dealer-compliance.index`) |
| PL-P03 | Dealer Compliance details | Select a requirement to manage | `GET /permits-licenses/dealer-compliance/{dealerKey}` (`permits-licenses.dealer-compliance.show`) |
| PL-P04 | Business Permit detail | Record/update permit package | Tab inside Dealer Compliance details (`?tab=business_permit_package`) |
| PL-P05 | Requirement edit form | Save or complete one permit | Focused dialog inside Dealer Compliance details |
| PL-P06 | Renewals listing | Filter and open renewal candidates | `GET /permits-licenses/renewals` (`permits-licenses.renewals.index`) |
| PL-P07 | Renewal detail/form | Prepare or finish renewal | `GET /permits-licenses/renewals/{renewalKey}` (`permits-licenses.renewals.show`) |
| PL-P08 | Permit history | View previous issued records | History dialog inside Dealer Compliance details |
| PL-P09 | Company Documents listing | Choose registered company | `GET /permits-licenses/company-documents` (`permits-licenses.company-documents.index`) |
| PL-P10 | Company Documents details | View current documents and upload updates | `GET /permits-licenses/company-documents/{companyKey}` (`permits-licenses.company-documents.show`) |
| PL-P11 | Corporate document form | Upload or replace current version | Focused dialog inside Company Documents details |

Legacy `/permits-licenses/prototype/*` URLs redirect to the real `/permits-licenses/*` routes above. Use dialogs for short single-record updates, dedicated pages for renewal packages and company/dealer detail views, and preserve filter query parameters in back navigation. All screens above currently read synthetic data from `PrototypeFixtures` with no new backend API or database writes until Codex wires each approved slice.

### 2.3 Core user journeys

**A — New dealership:** DND creates an authorized master record → Permits selects it when the approved onboarding milestone is met → checks applicability and missing source documents → records available supporting permits → records issued Business Permit, receipt and CTC separately → other authorized departments receive document references. Permit preparation may occur in parallel only where approved. Do not assume all DND development must finish before any permit work, or assume immediate access is approved.

**B — Existing dealership:** Select verified existing dealer → enter known current permits and validity → mark missing evidence Pending → display upcoming or expired obligations → start renewal when necessary. Do not require historical DND applications to be reconstructed simply to record active permits. Actual import, onboarding and access rules need approval.

**C — Corporate document update:** Select existing company → select VAT 2303, SEC or GIS → upload/update current document → complete its requirement under approved criteria → DND reads authorized current evidence → historical submission references stay unchanged if version preservation is approved.

**D — Renewal:** Open a reminder or renewal queue item → view existing permit and days remaining → prepare applicable supporting requirements → process renewal outside the system → record new issued document and validity → complete renewal → preserve former record and refresh current views. No overwrite of currently valid permit during preparation.

## 3. UX and screen specifications

All designs below are PROPOSED. Use existing Gateway design tokens, typography, spacing, color, responsive layout, Blade primitives, Alpine.js patterns, and Lucide icons. Do not introduce a second design system, arbitrary font sizes, unrelated frameworks, or duplicate components. Inspect `DESIGN.md` before design or build.

### PL-P01 — Dashboard

**Purpose:** A daily work queue, not a static analytics page.

- Header: `Dashboard` and concise department subtitle. Primary actions `View Dealer Compliance` and `View Renewals` only where useful.
- Four summary cards: Total Dealerships (authorized in-scope master records), Pending Requirements (owned applicable requirements), Expiring Permits (unique current issued records within approved threshold), Expired Permits (current expired records). Clicking a card opens its exact filtered list. Do not count pending renewals twice or include DND prerequisites in owned completion totals.
- Requires Attention: dealer/company, permit type, reason, validity date where relevant, days remaining, direct action. Sort expired first, then approved upcoming deadlines, then missing dependencies. Allow `View all`.
- Upcoming renewals: list date, dealer, permit, existing renewal indicator, direct `Manage Renewal` action. Keep expiring and expired separate.
- Company document gaps: show missing required corporate evidence, not invented annual deadlines for SEC/GIS.
- Optional category summaries: count applicable recorded/currently valid requirements. Only show ratios after denominator and applicability rules are approved. No fake production statistics.
- Empty state: `No requirements need attention` only if data is complete; otherwise indicate that records have not yet been onboarded. Loading/error state and accessible retry.

### PL-P02 — Dealer Compliance listing

**Header:** `Dealer Compliance`; short explanation; search by dealer name, company and existing approved identifiers. Do not use BU code as a unique identity.

**Filters:** All, Pending, Expiring, Expired; company, brand, region, facility classification, permit type. Filters combine predictably, use existing pagination, support clear/reset, preserve filter and page in back navigation. Date ranges are monitoring filters, not reminder policies.

**Table:** Dealer (name plus approved secondary ID), company, facility/classification, requirements completed/applicable, expiring count, expired count, action `View Compliance`. Display both expiring and expired counts if both exist. Unknown applicability must be visible, not silently excluded. Default order proposed: actionable records first, then stable alphabetical order. Distinguish no matches from no dealer records. Mobile: responsive table or compact cards; preserve labels and actions.

**Do not add a Create Dealer button.** DND owns master data. Existing dealership record entry/import occurs via the approved master-data process, not a parallel registry.

### PL-P03 — Dealer Compliance details

**Header (read-only DND data):** Dealer name, company, brand, approved branch/facility reference, classification, Main/Satellite type, city/region, reference site address. Use actual available fields; unknown fields show `Not recorded` or `Waiting for DND`.

**Summary:** Owned requirement completion, pending requirements, expiring and expired current permits, unresolved applicability. Show critical alerts separately from percentage. A completed requirement does not prove present legal compliance or accreditation readiness.

**Section navigation:** Compact tabs or a sticky section navigation pattern already present in the project. Do not force a sequential stepper for routine permit updates. Use five groups:

1. Business & Local Permits — Business Permit, Receipt, CTC, FSIC, Sanitary Permit, Building Inspection Certificate.
2. DTI & Insurance — DTI Permit and Star Rating, CGLI, Performance Bond.
3. BIR Registration — OCN/COR, TIN.
4. DENR Compliance — Dealer DENR Certificate, PCO DENR COA, Dealer DENR HWGR.
5. Supporting Documents — read-only DND documents and address reference.

**Requirement row:** Name; Pending or Completed; separate validity condition and date where appropriate; applicability or reason; missing evidence/dependency; document link; action `Record`, `Update`, `Manage Renewal` or `View History` as applicable. A missing document and an expired document must be distinguishable. Do not use disabled buttons without explaining why. Never grant edit access for source documents owned by DND.

**Interaction:** Clicking one requirement opens a focused form. Save returns to its section and refreshes affected counts. Show field errors inline, loading/submission state, clear success/error feedback, and confirmation for destructive actions or replacing current evidence. Preserve unsaved input on validation error. Do not use a huge all-permits form.

### PL-P04 — Business Permit detail

Show one permit-period package with its own current permit record, receipt and CTC. Each has independent Pending/Completed tracking. Display the package period and current validity prominently. Proposed layout:

- Header: Dealer, permit period/year, validity condition, `Edit Permit`, `Manage Renewal` (when appropriate), `History`.
- `Supporting Requirements`: five DND references (Lease Contract, Tax Declaration, RPT, Building Permit, Occupancy Permit), FSIC (critical per workbook), optional LGU Sanitary Permit and Building Inspection Certificate. Display source department, recorded/available state, applicable date and authorized view/download. A missing source item should explain the dependency, not allow duplicate upload by Permits.
- `Permit Details`: number, encoded validity date, source document, recorded address if using proposed comparison, remarks.
- `Receipt`: receipt number and uploaded receipt belonging to this permit period.
- `Certified True Copy`: secured Yes/No and uploaded CTC belonging to this permit period.
- `Sales Support availability`: proposed informational indicator showing whether a valid permit plus CTC and receipt are available for the correct site and period. If CTC missing, show `Waiting for Certified True Copy`, not `All documents ready`.

The workbook says Sales Support's new application Business Permit CTC with Receipt requirement should auto-complete when the BP is updated based on validity date (row 86) and requires active CTC and receipt for accreditation (row 104). Proposed safer integration condition is valid permit, CTC secured and uploaded, matching-period receipt, correct record owner, and authorized access. Confirm precise completion behavior with Sales Support; do not silently replace its policy or let Permits edit its checklist directly.

### PL-P05 — Generic focused requirement form

Use one reusable visual structure, not one universal untyped database field set:

1. Header showing the selected dealer/company and requirement, read-only context.
2. Applicability (if conditional): why required, not applicable or needs verification; staff input only if authorized.
3. Requirement-specific data from the field catalog in section 4.
4. Current attachment(s), upload control, approved replacement behavior and history.
5. Optional remarks, warnings and missing completion evidence.
6. Actions: Cancel, Save, and Mark Completed (if manual completion is approved). Save partial input as Pending; Mark Completed validates all approved completion conditions. Do not force completion during save. If automatic completion is chosen, omit redundant manual action and expose the exact reason.

**Shared UI states:** empty/new, partially saved, completed, expired, missing prerequisite, not applicable, unknown applicability, access denied, invalid input, upload failed, concurrent modification, loading and server error. Use textual labels as well as colors and icons. Keep `Pending` and `Completed` as the only requirement status values; other states are metadata or feedback.

### PL-P06/P07/P08 — Renewals and history

**Renewal list:** search and filters for dealer/company, permit type, region, validity/date range, renewal Pending/Completed. Rows: dealer, permit, current validity date, days remaining, whether a renewal is already open, action. Default proposed: expired and nearest expiry first. Use filters such as 0–30, 31–90 days, but do not confuse them with actual scheduled reminders.

**Renewal detail:** current issued record read-only; applicable prerequisites; new permit/policy/certificate number, validity date, evidence and remarks; save incomplete renewal; complete only when approved conditions are satisfied. One open renewal per current record/period is a proposed guard against duplicates. If an existing open renewal is present, continue it rather than create another. Do not replace old evidence on start.

**History:** list issuance/version dates, former permit numbers, validity ranges, documents and account-level activity. Current record clearly distinguished; historical record read-only by default. Corrections require an approved workflow, not hard deletion or rewriting submitted evidence.

### PL-P09/P10/P11 — Company Documents

List registered companies from DND; columns company name/code (where verified), corporate document availability, action `Manage Documents`. Search and filter pending/completed. No Create Company action.

Company detail: read-only company name/address, three requirement cards — VAT Registration (2303), SEC Registration, General Information Sheet. Each shows current evidence, Pending/Completed, document date/reporting year only where applicable, upload/update action and view/history actions. Do not require an expiration date or annual GIS deadline that is not in the workbook.

Form: selected company, fixed or selected document type, file upload, optional date/reporting year, remarks; current version display, Save and completion action according to approved rules. Scope VAT 2303 as workbook company-level repository for prototype; confirm whether actual registration copies are company- or branch-specific before enforcing uniqueness and sharing. SEC and GIS can be independent file entries while grouped visually to match workbook row 11. Do not force a combined PDF. DND must be able to download the authorized current file without modifying it.

## 4. Complete requirement and form field catalog

**Legend:** Workbook fields are literal source requirements. UI/technical fields and completion criteria below are proposals unless explicitly stated. A partially saved form may omit mandatory completion evidence. File upload for Sanitary Permit and Building Inspection Certificate is a recommended addition, NOT stated in rows 58–61. No unapproved format regex, expiry duration, document size, or mandatory extra input.

### 4.1 Corporate requirements

| ID | Requirement / source | Workbook inputs and evidence | Proposed completion / validation |
|---|---|---|---|
| PL-R01 | VAT Registration (2303), S1 r10 | Upload VAT registration per company; DND can download | Correct authorized company/scope and uploaded readable file; preserve history; verify branch-specific variants (OPEN) |
| PL-R02 | SEC Registration, S1 r11 | Upload SEC registration per company; DND can download | Correct company and document type; valid upload |
| PL-R03 | General Information Sheet (GIS), S1 r11 | Upload GIS per company; DND can download | Correct company and file; reporting year optional pending approval |

### 4.2 Business & Local Permits

| ID | Requirement / source | Workbook fields and behavior | Proposed completion checks / notes |
|---|---|---|---|
| PL-R04 | Business Permit, r52,55 | BP number, upload BP, encode validity date; automatically expires Dec 31 | Permit number, date and file; propose Dec 31 suggestion from selected period, preserve issued date. Override/default policy OPEN. Store address on document separately if comparing |
| PL-R05 | Business Permit Receipt, r53 | Receipt number, upload receipt | Correct BP package, receipt number and file; not from another period/dealer |
| PL-R06 | CTC Business Permit, r54 | Secured Yes/No, upload CTC | Secured Yes plus file proposed; No remains Pending. Do not confuse current CTC with historical CTC |
| PL-R07 | BFP / FSIC, r56–57 | BFP permit number, upload Fire Safety Inspection Certificate, encode validity date; one-year validity; prompt 2 months before expiry; critical for BP | Number/date/evidence; no automatic issue date assumption; show missing/expired FSIC as critical dependency, hard-block policy OPEN |
| PL-R08 | Sanitary Permit, r58–59 | Permit number, encode validity; one-year validity; optional depending on LGU for BP | Applicability explicitly confirmed; number/date if applicable. Upload proposed, not workbook-mandated |
| PL-R09 | Building Inspection Certificate, r60–61 | Certificate number, encode validity; optional depending on LGU; not applicable for ground-up construction | Evaluate verified LGU and construction type; confirm exemption duration for subsequent renewals. Upload proposed, not workbook-mandated |

### 4.3 DTI & Insurance

| ID | Requirement / source | Workbook fields and behavior | Proposed completion checks / notes |
|---|---|---|---|
| PL-R10 | DTI Permit, r62–64 | DTI permit number, upload permit, encode star rating and validity; expires Dec 31; applies to 3S or with service workshop | Record number, date, file; star rating separately as evidenced; do not assume rating when absent; override policy OPEN |
| PL-R11 | Insurance — CGLI, r65–66 | Policy number, upload policy, encode validity; one-year validity; required for DTI renewal | Number/date/file; independent policy and current validity; renewal dependency, not automatically a prerequisite for every new DTI application |
| PL-R12 | Insurance — Performance Bond, r67–68 | Policy number, upload policy, encode validity; one-year validity; applies to 5-star-rated dealers, required for DTI renewal | Confirm rating from DTI certificate; number/date/file where applicable; unknown rating requires review |

### 4.4 BIR and DENR

| ID | Requirement / source | Workbook fields and behavior | Proposed completion checks / notes |
|---|---|---|---|
| PL-R13 | BIR — Official Certificate Number (OCN), r69 | Encode OCN and upload Certificate of Registration; no expiry | OCN plus document; store as identifier text, preserve leading zeros; distinguish from VAT 2303 repository until scope/reuse confirmed |
| PL-R14 | TIN No., r70 | Encode TIN | Identifier string, not numeric; no expiry rule or file upload specified; protect sensitive data; confirm scope |
| PL-R15 | For Dealer — DENR Certificate, r71 | Certificate number, upload certificate; no expiry | Number and file; confirm applicable facilities |
| PL-R16 | For PCO — DENR COA, r72–73 | COA number, upload certificate, encode validity date; three-year validity; must renew six months before expiry; example early notification April for Dec 31 expiry | Number/date/file; confirm PCO identity, relationship to facility, multiple PCOs and early reminder schedule; do not treat it as dealer-owned certificate by default |
| PL-R17 | For Dealer — DENR HWGR Certificate, r74 | Certificate number, upload certificate; no expiry | Number and file; confirm applicability; maintain correction/history process |

### 4.5 Common input and file rules (PROPOSED)

| Field class | UI and backend handling |
|---|---|
| Record owner | Display selected company/dealer/branch/facility from existing master data; server verifies relationship; cannot change ownership through a form parameter |
| Reference number | Trim accidental whitespace; preserve original reference, leading zeros and legitimate punctuation; no invented numbering pattern |
| Validity date | Date-only value; allow historical/expired records to be encoded; validate actual calendar date; do not reject solely because already expired |
| Issue date / period | Optional unless approved; do not manufacture dates to satisfy duration; derive Dec 31 only under approved default rule |
| Evidence | Allow only approved types/sizes using server-side validation, MIME/type checks and private storage; use safe filenames; validate upload success before marking completion |
| Remarks | Optional plain text, safely escaped; record reason for applicability exceptions or correction where required |
| Audit metadata | Created/updated/completed by account, timestamp, changes; not individual staff identity under shared account |
| Address on permit | Proposed optional recorded address for comparison to DND; preserve exact source text; do not overwrite authoritative lease/site address |

## 5. Dependencies and business logic

### 5.1 DND prerequisites (WORKBOOK)

| Reference | Source | Permits behavior |
|---|---|---|
| Lease Contract | S1 r18 | Retrieve authorized DND document; required for Business Permit per workbook |
| Tax Declaration | S1 r19 | Same |
| Real Property Tax | S1 r20 | Same |
| Site Address | S1 r21 | Lease-derived reference; permits should reflect it |
| Construction type | S1 r31 | Read-only input for Building Inspection applicability |
| Building Permit | S1 r37 | Retrieve authorized DND document; BP requirement |
| Occupancy Permit | S1 r47 | Retrieve authorized DND document; BP requirement |
| Facility classification | S1 r14 | Used to evaluate DTI rule; service-workshop presence may need separate approved data |

DND retains write ownership. Missing DND evidence displays `Waiting for DND`, links to the appropriate document when present, and never counts as work done by Permits. Do not hard-block permit preparation or completion until each prerequisite enforcement policy is approved. External issuance can be recorded with warnings when the approved policy permits; never imply that software changes official legal requirements.

### 5.2 Applicability decisions (WORKBOOK + PROPOSED implementation)

- DTI: required if facility classification is 3S OR verified service workshop exists. Unknown workshop data for non-3S => needs verification, not false/not applicable. Source r62.
- CGLI: required for DTI renewal, not inferred as required for all new DTI applications. Source r65.
- Performance Bond: applicable for 5-star dealers and required for DTI renewal; rating taken from DTI certificate. Missing rating => needs verification. Source r67.
- Sanitary Permit: optional depending on LGU. Confirm an explicit local determination and reason. Source r58.
- Building Inspection: LGU-dependent; workbook states not applicable to ground-up construction. Confirm whether exception is initial-only or applies to continuing compliance. Unknown construction type or LGU applicability remains unresolved. Source r60.
- DENR/BIR applicability is not completely specified in workbook. Do not infer universal applicability or exemption without stakeholder decision.

**Proposed representation:** separate `applicability` from `completion`: required/applicable, not applicable (reason), undetermined (needs verification). These are not additional completion statuses. Store source/rule version and decision metadata as needed; do not retroactively rewrite historical submitted applications when a classification/rating changes. Reevaluate current obligations through an approved process. Do not make a generic workflow/rules designer prematurely.

### 5.3 Completion and validity

Confirmed requirement statuses are `Pending` and `Completed`. Proposed completion semantics: `Pending` means approved completion criteria not yet fulfilled for the current requirement instance; `Completed` means recorded fulfillment for that instance. Manual vs automatic completion and reopen behavior must be approved per requirement. Do not treat upload alone as completion unless approved.

Separate date-derived condition: `Not recorded`, `Valid`, `Expiring soon`, `Expired`, `No expiry` where specified. These are display/derived conditions, not additional persisted workflow status values. A completed historical issuance may have expired; create or show a distinct Pending renewal obligation where appropriate. Pending/Completed renewal status does not erase current issuance validity. TIN is a registration identifier rather than an expiring permit; no expiry policy is specified for it.

Suggested calculations (subject to approval):

- Requirement completion = completed applicable owned obligations / total applicable owned obligations. Do not include source-department prerequisites. Report undetermined applicability separately; avoid misleading 100% if undetermined items remain. Zero denominator => `Not assessed`, not 100%.
- Current compliance coverage = currently valid, available and complete applicable evidence / applicable requirements for the assessed period. Define grouping (e.g. BP/receipt/CTC) and non-expiring documents with the department before implementing. Label as recorded compliance coverage, not legal certification. Critical missing/expired requirements always shown independently.
- Expiration = compare date-only validity to current business date in configured timezone (Asia/Manila proposed). Proposed inclusive expiry day: valid through recorded expiry date, expired the following day. Approve this before implementation; use frozen dates in tests. Do not invent threshold for expiring-soon.

### 5.4 Address consistency

S1 r21 says permits should reflect the lease-contract address; S2 rows 17–18 require BP, invoice and glass-door addresses to match for accreditation. User confirmed warning-only handling and manual verification for invoice/glass-door. Proposed Permits feature: display source lease/site address, permit address where manually recorded, comparison result (`Not verified`, `Matches`, `Mismatch`) and remarks. Preserve exact text, normalize only for a comparison suggestion, let staff verify discrepancies manually. Missing source address is `Not verified`, not `Matches`. Address mismatch alone never prevents saving/processing. Other validation still applies. Invoice and glass-door verification belongs to Sales Support, not a new Permits duty. Do not require OCR or AI.

### 5.5 Renewals and reminder schedule

| Requirement | Validity in S1 | Reminder / renewal rule |
|---|---|---|
| Business Permit | Dec 31; validity encoded (r52,55) | Reminder timing OPEN |
| FSIC | One year; validity encoded (r56–57) | Prompt two months before expiry |
| Sanitary Permit | One year (r59) | OPEN |
| Building Inspection | Encoded validity (r61) | OPEN |
| DTI | Dec 31; validity encoded (r62,64) | OPEN |
| CGLI | One year (r65–66) | OPEN |
| Performance Bond | One year (r67–68) | OPEN |
| PCO DENR COA | Three years (r72–73) | Must renew six months before expiry; example requests notification as early as April for Dec 31 expiry. Clarify separate early reminder versus renewal target. Do not hardcode April or six months as the sole notification timing until confirmed |
| BIR OCN/COR | No expiry (r69) | No scheduled expiry reminder |
| Dealer DENR Certificate | No expiry (r71) | No scheduled expiry reminder |
| Dealer DENR HWGR | No expiry (r74) | No scheduled expiry reminder |
| TIN / corporate documents | No expiry schedule specified | Do not invent recurrence |

Proposed service: compute due reminders from approved rules using calendar months rather than fixed 60/180-day approximations where the workbook says months. Approve month-end behavior and timezone. Persist a deduplication key (record/version + expiry + rule/offset), use an idempotent Laravel scheduler and record authorized department recipient. Reschedule/suppress obsolete future alerts when validity changes; retain history. Handle missed runs with approved catch-up behavior. Start in-app notifications; email/escalation channels only when approved. Notifications link directly to the relevant record. No external automatic renewal or government filing.

### 5.6 Cross-department document exchange

| Event | Proposed outcome |
|---|---|
| DND creates verified company | Company available to authorized corporate-document workflow |
| DND uploads property/construction evidence | Permits can view authorized references; no second copy |
| Permits updates VAT 2303, SEC or GIS | DND sees new current version for applicable work; preserve versions pinned to submitted records |
| Permits records a BP package | Sales Support can read relevant permit, receipt, CTC and validity when authorized |
| BP expires or CTC/receipt missing | Show current availability issue to Sales Support; historical application evidence unchanged |
| DND site address changes | Flag current comparison for re-verification, not automatic modification of issued document text |

All integration behavior must use existing domain service/contracts and authorization. Do not write to another department's records to simulate integration. If Sales Support is not implemented, provide tested read interfaces or documented integration contracts, not a fake completed LTO workflow. BIR Team remains owner of FS; Inventory has no Permits edit rights.

## 6. Proposed technical design (Codex planning input)

### 6.1 Inspect before choosing the model

Reuse existing master data, role policies, document/version entities, notification services, request validation, audit mechanisms, controllers, Blade primitives and test helpers. Do not assume that DND's prototype fixtures represent real persistent models. Determine whether the existing application supports only the shell or already has implemented DND capabilities. List actual evidence from code/tests. Do not create duplicate migrations or overwrite existing records.

The exact relationships of Dealer, Branch and Facility, the permit-holder scope and the PCO/2303 scope are OPEN. Confirm them before production schema changes that depend on them. Use synthetic fixture IDs and explicit read-only contracts for frontend design until resolved.

### 6.2 Conceptual domain records (not prescriptive table names)

| Concept | Responsibilities |
|---|---|
| Existing Company / Dealer / Branch / Facility | Authoritative identity and site context. Do not create parallel records. |
| Requirement definition | Stable code, label, group, owner, applicability policy, evidence requirements and completion rule. Keep initial definitions simple and versioned where needed. |
| Requirement instance | Relevant owner/period, Pending/Completed, applicability decision, supporting evidence, completion metadata. |
| Issued permit / certificate / policy | Type, approved holder reference, official identifier, validity date or approved no-expiry designation, current/historical identity. |
| Business Permit package | One issued Business Permit, related receipt and CTC, independent requirement completion and period linkage. |
| Renewal record | References current issued record, Pending/Completed, proposed/new evidence, successor issued record after completion. |
| Corporate document | Correct company or confirmed registration scope, document type, current version reference, completion metadata. |
| Document version and reference | Private stored file, owner, metadata, immutable evidence reference where required, authorized links to business records. |
| PCO record/reference | Approved association between responsible person and facility; personal data protection. Scope unresolved. |
| Notification | Due date, subject, approved recipient role, deduplication identity and read state. |
| Activity/audit event | Account, action, record, timestamp and appropriate change context, with restricted sensitive details. |

Use typed fields for important identifiers, dates and relationships. A shared permit-record pattern may work, but do not introduce unconstrained JSON/EAV or an elaborate polymorphic workflow system just to avoid normal domain modeling. Confirm record identity, uniqueness and historical version model. Preserve official codes as text; do not assume BU is unique. Use database constraints for approved invariants, foreign keys and transactional updates.

### 6.3 Backend boundaries

Use the existing Laravel conventions and keep controllers thin. Consider separate actions/services for corporate document upload, permit save, completion, renewal activation, eligibility evaluation, current document retrieval and reminder dispatch. Place authorization in policies/middleware and object-level checks, validation in form requests or equivalent, and business invariants in domain/application code. Do not rely on Blade visibility or Alpine state for security or completion rules.

A proposed completion action must validate ownership, scope, applicable requirement, required evidence and approved prerequisite policy in one operation. Audit only a successful persisted change. Where current-record replacement and renewal completion depend on each other, update them atomically. Ensure file storage and metadata do not become inconsistent if a DB transaction or upload fails; use the established cleanup strategy, not destructive bulk cleanup.

Use existing route naming and URL conventions. Separate read routes and mutation actions, protect against CSRF and IDOR, return appropriate validation/authorization responses, and paginate lists. Implement appropriate indexes for approved holder/type/period/current validity queries after checking real query patterns.

### 6.4 Security and concurrency

- Private file storage: authorize each view/download, no predictable public URLs or directory listings. Restrict file types/sizes according to approved policy, reject invalid MIME/content where possible and avoid executing uploaded files. Use safe generated paths and existing safe download mechanisms. Avoid leaking TIN, PCO data, confidential file names or signed documents to unauthorized users.
- Role checks at every endpoint and file access. Test direct URL/ID substitution; do not trust UI filters. Shared account cannot prove individual authorship. Keep account-level logs.
- Concurrent staff using the same account may edit the same record. Propose optimistic version checks or established concurrency mechanism and friendly stale-record handling. Prevent duplicate open renewal/current records with approved constraints and transactions. A stale form must not silently overwrite a newer version.
- Use synthetic test fixtures, not production business documents. Use isolated development/test DB; confirm DB ownership and connection before migrations. No production/shared DB resets, destructive migrations, credential changes, or copying confidential files without approval.
- Do not introduce new dependencies, public storage links, broad admin permissions, cross-role write grants, or frontend frameworks without review. Keep feature exposure gated according to existing architecture and approved rollout plan.

## 7. Agent workstreams and handoff

### 7.1 Recommended separation

| Work | Antigravity | Codex |
|---|---|---|
| User journey and page structure | Prototype and refine | Validate against requirements |
| Visual design, layout, component reuse | Primary | Preserve approved design in implementation |
| Interactive frontend state | Synthetic fixtures, visual states | Connect real data after approval |
| Domain relationships and migrations | Do not implement in prototype | Analyze, propose and implement approved scope |
| Authorization, persistence, calculations | Illustrate only; never claim security | Implement and test server-side |
| Integration, scheduler, files | Demonstrate expected behavior | Implement and verify real behavior |
| Acceptance tests | Visual interaction scenarios | Automated feature tests, DB checks, browser verification |

Both tools may be capable of coding; the separation is a recommended project guardrail, not a limitation of either tool. Use one active writer for a given code area at a time. Review and integrate changes deliberately to avoid conflicting edits.

### 7.2 Antigravity frontend deliverables (real frontend, fixture-backed)

Work directly in the existing real Permits & Licenses frontend routes (`/permits-licenses/dashboard`, `/permits-licenses/dealer-compliance`, `/permits-licenses/renewals`, `/permits-licenses/company-documents`) and unified sidebar rather than creating a separate prototype API or parallel route namespace. Keep data strictly backed by `PrototypeFixtures` (`app/Support/PermitsLicensesPrototype/PrototypeFixtures.php`) and client-side Alpine.js state until Codex connects real backend services; do not add migrations or persist fake records to the operational database. Keep fixture adapters cleanly isolated so Codex can swap them out slice by slice.

Prototype these screens in order: Company Documents listing/detail/form; Dealer Compliance listing/detail; Business Permit package; small permit forms and conditional rules; Renewals listing/detail/history; Dashboard with derived fixture counts. Use a compact sidebar. Preserve DND page styles but adapt interaction to recurring permit work rather than a large DND wizard.

Fixture scenario set (invented data only):

| Scenario | Required UI behavior |
|---|---|
| Company with SEC available, GIS missing | DND-readable current SEC, GIS Pending with Upload action |
| 3S dealer with valid BP and missing CTC | BP valid, CTC Pending, clear Sales Support availability warning |
| Dealer missing Occupancy Permit | Show `Waiting for DND`; read-only prerequisite; no cross-dept edit |
| Non-3S dealer with unknown workshop presence | DTI applicability needs verification; not silently N/A |
| DTI 5-star dealer with missing bond | Show applicable bond and renewal dependency |
| Expired FSIC | Show expired condition and renewal action independently of old completion |
| Valid FSIC, open renewal | Show current validity and renewal Pending separately |
| Ground-up construction | Show exemption logic as proposed/needs confirmation; no perpetual rule baked into fixture service |
| Address mismatch | Warning visible; save continues |
| No expiry certificate | No fake expiry date, no countdown |
| Empty search / upload failure / stale edit | Clear empty/error/recovery states |

Interactions: clickable summary/filter links, searchable/paginated list simulation, tabs preserving selected dealer, record dialogs with validation feedback, conditional fields, save/resume incomplete state, CTC Yes/No, history navigation, renewal draft and completion simulation, notification deep-links. Use responsive layouts, keyboard navigation, accessible labels and focus, mobile overflow checks and existing color tokens. Do not make fake file upload look like a real persisted or verified document; label prototype fixtures and simulated actions.

**Handoff package:** approved screen map, component inventory/reuse list, fixture data contract with field meanings and assumptions, interaction/state matrix, screenshots or browser capture at desktop/mobile widths, and unresolved UI/logic decisions. Identify each placeholder that must be removed or replaced by real backend. Do not commit real credentials or business evidence. Use real project component/route naming after inspection.

### 7.3 Codex implementation approach

Use the project's chosen vertical-slice spec-driven TDD and three-tier verification workflow. Before coding each slice, read the existing code and tests, produce or update the approved spec based on `docs/specs/_template.md`, map acceptance criteria to tests, and resolve only the decisions that affect that slice. Document unresolved dependencies in the decision log. Do not allow a frontend fixture to define approved policy.

For each slice: Draft spec -> stakeholder approval -> write mapped failing tests -> implement smallest complete change -> run focused and regression tests -> run isolated MariaDB verification if relevant -> browser desktop/mobile checks for Blade changes -> document outcomes and checkpoint. Keep new features disabled or unexposed until the required release gate is approved. Do not silently dismiss pre-existing failing tests; distinguish baseline failures from regressions and report blocked verification.

### 7.4 Phased implementation backlog

| Slice | Deliverables | Approval/dependency gate |
|---|---|---|
| PL-S01 Workspace foundation | Role/route authorization, existing company/dealer read contracts, sidebar, safe fixture prototype or existing real data | Verify actual auth/master-data code and role key; exact dealer/site relation if persistence required |
| PL-S02 Corporate documents | Company list/detail, SEC/GIS and VAT 2303 upload/update, private files, current reference, DND authorized retrieval | Confirm read/download scope, 2303 registration scope, completion criteria and history policy. SEC/GIS may proceed separately if 2303 blocked |
| PL-S03 Dealer Compliance + BP package | Dealer index/detail, DND references, Business Permit + receipt + CTC, validity fields, address warning | Confirm holder scope, onboarding milestone, period identity, prerequisite enforcement and completion criteria |
| PL-S04 Local supporting permits | FSIC, Sanitary Permit, Building Inspection forms, applicability and prerequisite links | Confirm LGU handling, ground-up exception, optional file evidence and date rules |
| PL-S05 DTI & Insurance | DTI, star rating, CGLI, Performance Bond, applicable renewal dependencies | Confirm service workshop source and rating handling, precise renewal blockers |
| PL-S06 BIR & DENR | OCN/COR, TIN, Dealer DENR, PCO COA, HWGR | Confirm scope/PCO relationships, applicability, sensitive-data access |
| PL-S07 Renewals and scheduler | Open/continue renewals, current/history, reminders, expiry calculations, deduplication | Confirm current-record activation, reminder intervals, date boundary, PCO schedule. Add history primitives when needed in earlier slices, do not defer preservation |
| PL-S08 Dashboard and integrations | Real filtered counts, prioritized work queue, notifications, Sales Support read integration, regression/UAT | Approve dashboard counting semantics and BP handoff policy; validate all earlier slices |

**First working slice:** Company Documents (start SEC and GIS if the VAT 2303 holder scope is not resolved). It tests secure uploads, role enforcement, shared document ownership, version/reference behavior and DND integration without requiring final dealer-level permit cardinality. Build the workspace scaffolding needed for that slice, not every dashboard and schema at once. After it works, proceed to the Business Permit package and local dependencies.

## 8. Acceptance criteria and verification catalog

These test cases are planning targets. Approved spec decides exact behavior where a proposed policy is identified. Use feature tests for authorization, persistence and business rules; unit tests for pure date/applicability/calculation logic; isolated MariaDB checks for database invariants/concurrency; and browser verification for real interactions. Record test results, not fictional pass counts.

| AC ID | Slice / scenario | Expected outcome |
|---|---|---|
| PL-AC01 | S01 Permits login | Shared authorized role sees correct department navigation |
| PL-AC02 | S01 Other departmental role attempts Permits write | Denied server-side; no side effects |
| PL-AC03 | S01 Existing dealers across scope | All authorized in-scope dealerships accessible; no duplicate creation |
| PL-AC04 | S01 Direct object ID manipulation | Unauthorized/incorrect relationship denied, including file endpoints |
| PL-AC05 | S02 Company selection | Reads DND master record; cannot mutate it |
| PL-AC06 | S02 Corporate upload | Correct company and document type persisted; private file retrievable by authorized user |
| PL-AC07 | S02 DND document retrieval | Authorized DND view/download; write denied |
| PL-AC08 | S02 Corporate update | Current version updates; pinned historical evidence stays unchanged under approved preservation policy |
| PL-AC09 | S02 Invalid/failed upload | No false completion or orphaned current file reference; useful validation error |
| PL-AC10 | S03 Partial permit save | Pending record saved and resumable; no forced completion (proposed) |
| PL-AC11 | S03 Approved completion criteria satisfied | Completion and associated metadata updated atomically |
| PL-AC12 | S03 Missing required evidence on completion | Prevent false completion under approved rule; preserve entered input |
| PL-AC13 | S03 BP valid but CTC missing | BP validity retained, CTC Pending, package not represented as fully ready under proposed handoff rule |
| PL-AC14 | S03 Receipt/CTC from different period or dealer | Cannot satisfy current permit package under proposed matching rule |
| PL-AC15 | S03 DND evidence missing | Explicit Waiting for DND indicator; no unauthorized upload/edit; approved block/warn policy applied |
| PL-AC16 | S03 Address mismatch | Warning displayed; mismatch alone does not block authorized processing |
| PL-AC17 | S03 Address unknown | Not verified; no false match |
| PL-AC18 | S04 FSIC recorded | Number, evidence and validity retained; dependency visible in BP |
| PL-AC19 | S04 LGU-dependent permit | Approved applicability and reason correctly represented |
| PL-AC20 | S04 Ground-up construction | Approved exception applies only in approved scope; renewal not silently exempted |
| PL-AC21 | S05 3S dealer | DTI applicability evaluated as required |
| PL-AC22 | S05 Non-3S with verified service workshop | DTI applicability evaluated as required |
| PL-AC23 | S05 Non-3S workshop unknown | Needs verification rather than automatically N/A |
| PL-AC24 | S05 Five-star DTI dealer | Performance Bond applicability and renewal dependency shown |
| PL-AC25 | S05 Rating unknown/changed | Review/re-evaluate current obligation; preserve historical evidence |
| PL-AC26 | S05 DTI renewal | Applicable current CGLI and bond displayed; approved prerequisite policy enforced |
| PL-AC27 | S06 OCN/TIN | Identifiers preserved as text, correct scope and authorization |
| PL-AC28 | S06 Non-expiring certificate | No false expiry condition or expiry reminder |
| PL-AC29 | S06 PCO COA | Correct holder relationship and validity; private evidence restricted |
| PL-AC30 | S07 Start renewal | Existing current permit remains unchanged; renewal Pending |
| PL-AC31 | S07 Duplicate renewal attempts | Existing draft resumed or approved duplicate guard enforced, including concurrent calls |
| PL-AC32 | S07 Complete renewal | New issued record activated per approved policy; old record/history retained |
| PL-AC33 | S07 Expiration boundary | Validity correct before, on and after expiry according to approved inclusive/exclusive rule |
| PL-AC34 | S07 FSIC reminder | Calendar-month two-month reminder generated at approved boundary |
| PL-AC35 | S07 PCO reminders | Only approved early reminder/renewal target rules generated |
| PL-AC36 | S07 Scheduler rerun | No duplicate reminders; changed validity handled under approved policy |
| PL-AC37 | All Stale edit/transaction failure | Safe failure, no lost update or invalid current/history pair |
| PL-AC38 | S08 Dashboard counts | Derived from same authorized list query; no duplicate or foreign-owned counts |
| PL-AC39 | S08 Filter / notification links | Open correct filtered list or exact record; back navigation retains filters |
| PL-AC40 | S08 Sales Support read | Correct current BP package available to authorized recipient; foreign write denied |
| PL-AC41 | S08 Historical application | Document update or expiration does not silently replace pinned submission evidence |
| PL-AC42 | All Browser UX | Desktop/mobile layout, labels, focus, validation, upload and renewal flows verified with actual interaction |
| PL-AC43 | All Audit | Correct departmental account/timestamp/action recorded; no claim of individual identity |
| PL-AC44 | All Regression | Existing DND/other authorized workflows unaffected; baseline failures documented |
| PL-AC45 | S08 Progress | Applicable owned denominator, zero/unknown handling and critical alerts follow approved calculation |

Minimum user acceptance scenarios: upload corporate document and retrieve via DND; find missing occupancy evidence; record BP and receipt while CTC is pending; update CTC and view approved Sales Support availability; handle LGU-specific requirement; renew a valid or expired FSIC; verify a 5-star DTI renewal; confirm that a non-expiring DENR certificate never appears in expiry queue; attempt unauthorized edit; resume work from notification. Use authorized test records only.

## 9. Open decisions / blockers register

Confirm these before implementing the affected business rules, not necessarily before creating exploratory wireframes. Prioritize questions blocking the first slice; keep the rest in a decision log with owner, decision, rationale, date and affected spec IDs.

| ID | Priority / owner | Decision needed |
|---|---|---|
| PL-D01 | P0 DND + Permits | Exact Company/Dealer/Branch/Facility identity and permit-holder scope per type; satellite inclusion |
| PL-D02 | P0 DND + Permits | Is VAT 2303 strictly company-level, branch-specific, or both? How does it relate to OCN/COR? |
| PL-D03 | P0 Department leads + IT | Authorized cross-department read/download matrix and confidential file access; System Admin business access |
| PL-D04 | P0 Permits | Exact completion criteria per item, manual vs automatic completion, correction/reopen authority |
| PL-D05 | P0 DND + Permits | When may new dealer permit preparation begin? When does existing dealer onboarding occur? |
| PL-D06 | P1 Permits | Which missing/expired supporting documents block completion vs warn? Preserve confirmed warning-only address mismatch |
| PL-D07 | P1 Permits | Does Sanitary/Building Inspection require uploads, and who records LGU applicability? |
| PL-D08 | P1 Permits | Scope/duration of ground-up Building Inspection exemption |
| PL-D09 | P1 DND + Permits | Verified service workshop source; applicable DTI and insurance rules with missing rating/classification |
| PL-D10 | P1 Permits | BP/DTI Dec 31 default versus actual issued validity exception; issue/effective date and expiry-day boundary |
| PL-D11 | P1 Permits | Required BIR/DENR holder scope, PCO identity and whether multiple PCOs per site are possible |
| PL-D12 | P1 Permits | Current permit selection, overlapping renewals, corrections, activation and history policy |
| PL-D13 | P1 Permits | PCO six-month renewal target vs April early warning; all other unspecified reminder offsets, recipients and channels |
| PL-D14 | P1 Sales Support + Permits | Exact automatic completion and validity conditions for BP CTC with receipt in new/renewal LTO workflows; historical snapshots |
| PL-D15 | P1 DND + Permits | Existing records import, authoritative datasets, incomplete/missing evidence and duplicate reconciliation |
| PL-D16 | P1 Permits + IT | File type/size, retention/version/deletion, audit detail, access controls and concurrency policy |
| PL-D17 | P1 Permits | Progress/counting unit, applicability denominator, critical alert rules and monitoring thresholds |
| PL-D18 | P2 IT + project owner | Rollout gates, backup/recovery, scheduler execution environment, UAT and deployment approval |

Do not turn these proposed decisions into defaults merely because the user has not answered them. Work on unaffected slices and prototype states. The workbook is not a verified regulatory rulebook; validate actual current LGU/agency procedures with responsible staff before production deployment.

## 10. Ready-to-use agent prompts

### 10.1 Antigravity — real frontend (fixture-backed, no backend yet)

> Read `permits-and-licenses-development-guide.md`, `AGENTS.md`, `DESIGN.md`, existing Blade components, layouts, navigation and DND frontend conventions. Update and refine the existing real Permits & Licenses frontend routes (`/permits-licenses/dashboard`, `/permits-licenses/dealer-compliance`, `/permits-licenses/renewals`, `/permits-licenses/company-documents`) directly — do not create a separate `/permits-licenses/prototype/*` API or duplicate menu. Keep all data backed by `PrototypeFixtures` (no backend persistence, migrations, or new API endpoints yet). Use the existing Gateway design system, typography, spacing, UI primitives (`<x-ui.*>`), Alpine.js conventions and Lucide icons (`<x-icons.*>`). Keep the sidebar limited to Dashboard, Dealer Compliance, Renewals and Company Documents. Use focused reusable permit forms, readable status/validity indicators, compact sections, clear calls to action, responsive behavior and all relevant empty/error/conditional states. Treat unresolved decisions as explicit assumptions for review, not final behavior. Preserve the existing project theme and functionality.

### 10.2 Codex — planning mode

> Read `permits-and-licenses-development-guide.md`, `compliance workfile_2.xlsx` (Sheet1 rows 10–11, 14–15, 18–24, 31, 37, 47, 51–74, 78, 86, 97 and 104), `ACCREDITATION PROCESS.xlsx`, `dnd-planning-context.xml`, and actual project documentation/code/tests. Analyze the current implementation and separate confirmed rules, workbook requirements, proposals and unresolved decisions. Use vertical-slice spec-driven TDD and the existing three-tier verification approach. Plan PL-S01 and PL-S02 first, prioritizing SEC/GIS if VAT 2303 scope is unresolved. Reuse existing auth/master data/document mechanisms and approved Gateway UI. Do not invent dealer/branch relationships, completion rules, hard blockers or approval steps. Produce an approved-spec-ready plan with domain boundaries, permissions, routes/pages, fields/validation, document lifecycle, integration contracts, acceptance tests, migration impact, blockers and safe incremental rollout. Reference exact code and source evidence. Ask for decisions affecting the current slice only. Planning only: no application code, migrations, database or environment changes until approved.

### 10.3 Codex — approved implementation slice

> Implement only the approved Permits & Licenses slice and its acceptance criteria. Re-read the spec, decision log, `AGENTS.md`, `DESIGN.md` and relevant code. Write mapped failing tests first. Preserve DND and other departmental behavior, server-side permissions, private file access, Pending/Completed semantics and existing UI conventions. Replace prototype fixtures only through approved real data contracts; do not leave fixtures on production routes. Use the existing architecture, avoid duplicate data or generalized abstractions, and keep feature exposure gated according to the approved rollout. Verify focused tests, regression suite, isolated MariaDB checks where relevant, and actual desktop/mobile browser behavior for Blade changes. Record commands, results, blockers, baseline failures and any deviations. Do not expand scope or implement unresolved business rules. Deliver a checkpoint and stop for review before the next slice.

### 10.4 Recommended working sequence

1. Put this guide in the repository, e.g. `docs/requirements/permits-and-licenses-development-guide.md`; adjust file paths to the actual repo.
2. Run the Codex planning prompt to inspect the real codebase and resolve first-slice decisions.
3. Use Antigravity for the approved frontend prototype, optionally in a separate branch with no concurrent writes to the same files.
4. Review the UX with staff; update the decision log and acceptance criteria. Have Codex inspect and integrate only approved prototype changes.
5. Implement one approved vertical slice with tests and real data; remove/replace its fixtures safely.
6. Verify and checkpoint, then repeat for the next slice. Do not attempt all permits or all departments in one agent run.

## 11. Definition of done for a slice

A slice is complete only when the approved spec and source traceability are present; mapped acceptance criteria pass or explicit unresolved exceptions are approved; role and document access tests pass; DB checks are performed in an authorized isolated environment where relevant; browser behavior is actually verified for affected UI; no production fixture exposure, accidental cross-role writes or unrelated regressions are introduced; and the decision log and checkpoint are updated. Any blocked check must be disclosed. No claim of readiness based solely on screenshots, generated code, or hardcoded dashboard values.

## 12. Preparation notes

The source workbook and accreditation workbook were inspected directly, along with the DND XML planning baseline. This guide preserves all 17 distinct corporate/permit requirements represented by PL-R01–PL-R17. Receipt and CTC are individually tracked but linked to one Business Permit period. The guide adds proposed interfaces, architectural choices, history behavior, tests and implementation sequencing; these are not additional confirmed business requirements. No repository, application code, production database, original spreadsheet or existing DND XML was modified. No regulatory source was independently checked. Exact site/permit ownership, LGU applicability, completion policy and PCO reminder schedule remain blockers for the affected production slices.
