# GW-CMS initial requirements and workflows — version 0.3

**Status:** In review, 27 November 2026. The core workflow baseline was approved in the requirements interview. This version consolidates that baseline, subsequent decisions and the latest Sales Support form clarification for review before individual module planning. It records intended product behavior. Current shell behavior and prototypes are documented separately.

## 1. Reading this specification

All signed-in desktop workspaces keep the header and saved sidebar width stable on reload, navigation and history traversal. Show the thin navigation bar, respect reduced motion and retain native navigation and each account's existing form behavior. Guest screens and partial filter responses omit the workspace frame.

Across accounts, dealer directories and dealer-based work queues show up to 10 matching rows per page. Dashboard activity lists retain their five-row pages. Company document folders show up to 25 files per page.

The primary requirements source is `compliance workfile_2_organized.xlsx`. Sheet1 covers DND and distributor work (rows 2–16), leases (19–32), construction and billing (34–51), Permits & Licenses (54–77), Sales Support and Inventory (79–108), and future Operations and Brand Head work (110–118). Sheet3 illustrates contractor billings. The **lease escalation** sheet illustrates rent calculations. Both sample schedules are examples. The workbook’s green highlighting identifies business permit prerequisites.

The user’s interview decisions resolve ambiguities in the workbook. Later corrections take precedence. Workbook details without an agreed operating rule are identified below. The two supplied blank LTO PDFs are the layout references for exported forms. All three source files are in the local Gateway Documents / Compliance System folder.

### Baseline and delivery scope

- **Initial business roles:** DND, Permits & Licenses, BIR, Inventory, Sales Support and Distributor. System Administrator provisions accounts and handles administrative reassignment.
- **Independent sections:** A site is the shared record. Staff may enter, update and complete different sections independently, including while another section is pending. Workbook order describes activities. Only an explicit prerequisite gates an action. There is no separate site-opening approval.
- **Release boundary:** Operations and Brand Head workflows are deferred. ERP or staffing updates cannot block initial-release work. Individual module planning starts with DND after consolidated requirements approval. Use the repository’s SDD, TDD and feature-gate conventions for subsequent implementation.

## 2. Accounts, visibility and ownership

| Role | Initial responsibilities and access |
|---|---|
| System Administrator | Sole account creator. Remove public sign-up and direct registration. Every account has exactly one role. Administrator creates each distributor login and links it to its organization. Can reassign a site if its owner is unavailable or inactive. |
| DND | Provisionally may create, view and update proposals across all areas and view the network-wide Dealer Network directory. Can add an applicant company with legal name and address and immediately select it. Can read and download the company documents used for distributor applications across the network. |
| BIR | Maintains the financial statement repository by legal company and reporting period. |
| Permits & Licenses | The workbook’s “License team” and “Permits & Licenses” are one team. Maintains corporate VAT, SEC and GIS files, site permits, applicability decisions and business permit applications. |
| Sales Support | Prepares LTO applications and renewals, manages corporate secretary and signatory IDs, coordinates the shared Inventory task and records accreditation. Personal IDs in the company folder are restricted to Sales Support in the initial workflow. |
| Inventory | Shared team queue. Sees the site, applicant company, renewal list status and unsold-unit task. Can import or enter vehicles and complete the task. Access excludes the rest of the application and personal IDs. |
| Distributor | One active login per participating distributor organization. Read-only access and downloads apply to the exact versions DND explicitly submitted to that organization. Drafts, unshared replacements, other organizations’ submissions and company folders are outside this access. |

The DND creator becomes the responsible staff member for the site. The owner can transfer responsibility to another active DND user. Record who transferred it and when. Future project and lease reminders follow the new owner. If the owner is deactivated or suspended, flag the site for reassignment and route reminders that fall due to System Administrators until reassignment. Network-wide proposal editing and individual reminder ownership are separate rules.

After the initial System Administrator is provisioned at setup, only signed-in, active System Administrators who have completed their password setup can create users, individually or through CSV import in User Management. Both methods record the acting administrator. The login screen offers sign-in and password recovery. The former public account creation URL returns HTTP 404 for both GET and POST.

For implementation, preserve the shell’s server-side authentication, active-account and role checks, organization isolation, CSRF protection, session revocation and auditability. The current directory behavior described in [the shell business rules](../agent/business-rules.md) and [architecture guide](../agent/architecture.md) differs from the initial-release requirements above.

## 3. DND site entry

The standalone [SPEC-002 — Dealer Network Development workflow](002-dnd-workflow.md) collects the DND sections, ownership rules, handoffs and verification scenarios for module planning.

The DND entry has four sections in display order: **Dealer Info, Documents, Lease Details, Project Plan & Billing**. Dealer Info and Documents together cover the Dealership Application. DND first identifies the site, then tracks the distributor milestones in Documents. Once the site exists, lease and project work can progress independently while distributor work is pending. Only the prerequisites for a particular action gate that action. Permits & Licenses, BIR, Inventory and Sales Support retain their own responsibilities.

### Dealer Info

Group the fields under site identity and ownership, company profile and facility details. Show the responsible DND user and handover recorded under section 2.

**Identity.** DND may create a site using only its dealership operating name and applicant legal company, before any branch directory entry or business plan exists. Start in whichever section has information ready. Each site has one applicant company. A company may cover many sites. A satellite at a second address gets its own entry. It may begin as a draft before its parent exists, but must link to one main facility before leaving draft. A main facility can have several satellites. Parent and satellite must share the applicant company and may have different operating names or areas.

DND records main/satellite type and facility classification. Workbook choices are 3S, 2S, 1S, Mall Inline, Car Display only, Service only and Stock Yard. The distributor approves 3S, 2S and 1S classifications. DND records workshop presence for non-3S sites and may add remarks.

### Documents

#### a. Business Plan

DND may start during preparation. For each submission, DND selects the receiving distributor and attaches the exact copy sent. The distributor communicates decisions outside GW-CMS. DND tracks Submitted, Revision requested and Approved by distributor. Record requested changes against the submitted version and preserve each resubmission on the same site entry. DND may record approval before the final copy arrives. Designate an unchanged approved version as final or upload the approved copy. Decline and reapplication are outside initial scope.

#### b. Notice of Award

After distributor approval, DND confirms receipt and uploads the notice. A pending final business plan upload does not block this milestone or submission of the complete company package.

#### c. Secretary’s Certificate or Board Resolution

DND uploads either a signed, notarized Secretary’s Certificate or a signed, notarized Board Resolution to satisfy this single authorization requirement. For a Secretary’s Certificate, GW-CMS generates the draft with the applicant company and authorized signatory’s full name for signing and notarization outside the system. When reusing either document, DND confirms it belongs to the same legal company and its wording covers the application and signatory.

#### d. Financial Statement

BIR maintains the applicant company’s statements by reporting period end date. The latest period determines the latest statement. BIR explicitly marks a correction for the same period as a replacement. If a selected statement is replaced before submission, alert DND and record the version actually sent.

#### e. VAT Registration (Form 2303)

Permits & Licenses maintains the file for the legal company. DND selects the applicable version for the site’s distributor submission.

#### f. SEC Registration

Permits & Licenses maintains the applicant company’s SEC registration. DND selects its version for the submission.

#### g. General Information Sheet (GIS)

Permits & Licenses maintains the applicant company’s GIS. DND selects its version separately from the SEC registration.

#### h. Requirement Submission to Distributor

This part records the submission milestone. DND may assemble documents as they arrive. Following receipt of the Notice of Award, record submission once the complete package has actually been sent. The package requires one executed authorization from part c and each document in parts d through g. Confirm the recipient and preserve the exact versions sent. The receiving distributor gets an in-app notice for each submission or resubmission, including revised business plans. Whether the package must go to the business plan recipient remains open.

#### i. Dealer Agreement

DND records receipt of the final draft. Complete the item after authorized signature, notarization and upload of the executed agreement. Lease work, project planning and the initial inspection may proceed while it is pending.

### Lease Details

Lease-expiry and construction-deadline reminders use in-app notifications only for the initial release.

**Lease record.** Capture the contract, tax declaration, real property tax (RPT) document, lease-based site address, city, region, lot area in square metres, site plan, start and end dates, and initial monthly rent. Workbook regions are NCR Districts 1–4, North and South Luzon, Visayas, and North and South Mindanao. Calculate lease duration and remaining period. The company’s legal address and the site’s permit reference address serve different purposes.

DND records each increase’s percentage and effective lease month. Count months from the lease start date and apply each percentage to the monthly rent immediately before that increase. Show the applicable rent over the lease term, including split-rate years. For a lease beginning 15 January 2026, month five of year two begins 15 May 2027. The example sheet’s 5% annual increase is illustrative.

Send in-app reminders to the site owner 6 and 3 months before the applicable expiry (the pre-termination date if set, otherwise the original end date). DND records Renew, Extend or End. An intention to renew or extend leaves reminders tied to the current term until the signed agreement and new end date are recorded. A signed renewal or extension creates a term on the same site and retains prior documents, dates, rates and increases. End keeps the term active through its end date and preserves the site and its history afterward.

### Project Plan & Billing

#### Project Plan

Choose Renovation or Ground-up construction. Gateway or the architect conducts the initial site inspection. DND records who conducted it, completion and the uploaded report. Record architectural approval by Gateway or the distributor, as applicable, and upload final plans. Track participating contractors, contractor site inspections and reports, bid proposals, bid comparison, selected contractor and award reason. The winner must have a proposal on file. One bid is sufficient when the single-bid circumstance and selection reason are recorded. Attach the comparison for multiple bids. Provisionally, each project has at most one award.

**Construction milestones.** Starting construction requires the recorded contractor award plus the building permit number, permit date and uploaded permit. DND records the target completion date at start and the actual end date when work finishes. A revised target requires a reason and preserves the original target. Use the revised date for reminders and overdue status. Send the responsible DND user an in-app reminder two calendar months before target completion, or immediately if the target is entered inside that window. Skip it when actual completion is already recorded. An unfinished project shows Overdue after its target passes, without daily notices.

Turnover follows the actual project end date and requires all punch-list items resolved. DND can record turnover while the occupancy permit is pending. Record the occupancy permit number, date and file for the business permit prerequisite. DND can save mechanical, electrical, structural, plumbing and electronics plans as they become available. Gateway acceptance follows automatically when all required plans and the Certificate of Completion are on file. Previously recorded Not applicable decisions still satisfy their disciplines. Gateway acceptance gates final billing.

#### Billing

DND records each contractor Statement of Account (SOA) with its date, newly billed amount, amount paid and payment voucher when available. Progress billing can occur during construction. For a cumulative statement enter only the increment. Track paid and outstanding amounts per SOA and across the project. An SOA can receive instalments. Record payment evidence. One voucher can cover several SOAs of the same contractor on the same project, allocating the payment across them and counting the payment once. After certificate acceptance, the final statement may have zero newly billed. Outstanding amounts remain on their original SOAs.

## Review (site overview)

Recommended contents for review: show the saved site information, document and milestone status, and any prerequisites blocking a specific action. Link back to the section that owns the item. For example, Billing can show that final billing is waiting for Gateway acceptance and link to the Certificate of Completion within Project Plan & Billing. Review introduces no site-wide completion or approval gate.

## 4. Permits & Licenses

**Address checks.** Staff enter the address printed on the uploaded permit alongside the lease reference address. Preserve both as entered. Spacing-only differences show a nonblocking notice. A postal code omitted from one otherwise matching address produces a nonblocking warning. Conflicting postal codes or other material differences, including street number, street, unit, barangay or city, keep the item pending. The uploader may confirm the same site with a recorded reason. Retain the reviewer’s identity and explanation. A permit for another site requires a corrected upload.

**Green prerequisite gate.** Teams may collect documents in parallel. Starting a business permit application requires every applicable green item complete and each permitted exception explicitly marked Not applicable. A blank item blocks starting. Permits & Licenses records the reason for local or optional exceptions. The workbook identifies the following items.

| Sheet1 rows | Prerequisite and applicability |
|---|---|
| 20–22, 40, 50 | Lease contract, tax declaration, RPT document, building permit and occupancy permit. Company-owned sites remain an open question. |
| 59–60 | BFP permit number, Fire Safety Inspection Certificate and validity. The workbook calls this critical and specifies one-year validity and a two-month expiry prompt. |
| 61–64 | Sanitary permit and building inspection certificate with numbers and validity. Local requirements apply. Automatically resolve the building inspection certificate as Not applicable for ground-up construction, displaying the reason. For renovations the team assesses applicability. The workbook gives the sanitary permit one-year validity and a two-month prompt. |
| 65–69 | DTI permit applies to 3S or a site with a workshop. Record number, file, validity and star rating. Local business permit applicability is separate. CGLI insurance is a DTI renewal requirement. Record policy number, file and validity. Workbook timing is 31 December expiry for DTI, one year for CGLI and a two-month prompt for each. |
| 74–77 | Dealer DENR certificate, PCO DENR Certificate of Accreditation with validity, and dealer HWGR certificate. Record numbers, supporting files and business permit applicability. Workbook gives the dealer certificates no expiry. Identify both PCO and covered site. PCO accreditation has three-year validity in the workbook. The agreed first renewal reminder is six calendar months before expiry, with a two-month follow-up if pending. |

For DTI renewal, a five-star rating also requires a performance bond. Show Rating needed if the rating is missing. Record the bond policy number, validity and file. The workbook specifies one-year validity and a two-month prompt. The bond is outside the workbook’s green-highlighted list. Separately capture the BIR Official Certificate Number, registration certificate and TIN. The workbook specifies no expiry for the OCN.

**Business permit lifecycle.** Renewals can reuse still-valid applicable site documents. Replace expired requirements before starting. If a requirement expires during preparation, retain the application and block submission until it is resolved. Submission preserves checklist decisions, reasons, dates and exact document versions. Local-government corrections and resubmissions remain under the same application with their own submission history.

Record the issued permit number, permit file and confirmed validity date. Default the expiry to 31 December of the permit year. Flag a different printed date for staff confirmation and use that confirmed date for validity checks. Record the receipt number and upload, and the certified true copy (CTC) status and file separately. The permit can be issued while the CTC or receipt is pending.

## 5. Sales Support, LTO accreditation and Inventory

**Application and company folder.** Sales Support selects New Application or Renewal, including for previously expired accreditation. Show prior accreditation number and expiry when available. Existing operating sites can enter at renewal without rebuilding original DND or construction history. Preparation can start before all business permit documents are ready. Use the DND site address, site-specific LTO supervisor mobile number and branch email.

“LTO Portal – Credentials” means a per-legal-company reference folder in GW-CMS. It contains company authorization documents, corporate secretary ID and authorized signatory ID. Record the representative, designation and address for form preparation. Sales Support selects documents matching the company, application and actual signer. A Secretary’s Certificate may serve both DND and LTO uses if its wording covers both. Personal IDs remain under Sales Support access. Portal passwords are outside this workflow. The workbook requests a MAIRDOE account number for a new application. Its organizational scope is unresolved.

### Exact-template form workflow

| Sales Support choice | Supplied blank template | Layout |
|---|---|---|
| New Application | `LTO NEW APPLICATION FORM (blank).pdf` | Two pages |
| Renewal | `LTO RENEWAL FORM (blank).pdf` | Four pages |

Sales Support enters and reviews the application details. GW-CMS fills the corresponding locations on the selected original template for export or printing. Preserve its pages and layout. The authorized person signs and has the printed form notarized outside GW-CMS. Sales Support uploads the signed, notarized copy and selects Submit to mark **that form item** Completed. Generation, export and printing leave the item Pending. This action does not submit the full LTO application. Further conditions and detailed template field mappings can be specified later.

### Checklists and accreditation

- **New application:** MAIRDOE account number, signed notarized application form, notarized Secretary’s Certificate, corporate secretary and actual signatory IDs, valid business permit CTC with receipt, blank invoice PDF, and required site photos and inspection evidence. Workbook examples cover showroom angles with display units, LTO process-flow tarpaulin, glass-door signage with company name, address and operating hours, front façade with company name, brand logo and address, and actual inspection certificate.
- **Renewal:** Signed notarized renewal form, valid business permit CTC with receipt, Inventory’s completed unsold-unit item, notarized Secretary’s Certificate and supporting IDs.
- For either path, the business permit item completes automatically when the site has a valid permit, CTC and receipt. Reopen it if the permit expires before submission. Keep other prepared items. Require all items on the selected checklist before recording submission. Preserve the exact document versions and site contact details used.
- Keep the submitted application open until Sales Support records the issued accreditation number, enters its validity date and uploads the accreditation certificate.

### Shared Inventory task for renewals

1. Renewals in the notice window appear as pending tasks in the shared Inventory queue. Sales Support can also send **Notify Inventory** from any renewal checklist. The whole Inventory team receives the in-app notice.
2. Any active Inventory user can enter one vehicle per chassis number or VIN manually or import an Excel `.xlsx` list. Combine both methods in the same list. Flag duplicates within that renewal. Import valid rows and identify skipped row numbers and reasons, including missing or duplicate identifiers.
3. **Nonempty list:** Add the authorized person’s name and designation. Export a print-ready PDF with the site, company, vehicle identifiers and signature line. Changes to vehicles or signatory details after export require a fresh PDF. Inventory obtains the signature externally and uploads the signed form. That upload completes the task.
4. **Empty list:** Export the same form with a no-unsold-vehicles declaration and collect the signature. Only the signed PDF upload completes the task.
5. The signed PDF upload updates the checklist item for Sales Support, records the completing Inventory user and notifies the requesting Sales Support user in-app.

### Desktop performance acceptance criteria

- Authorized GET filters may request only their named result regions, including related counts and navigation. Preserve full-page navigation, authorization, validation, history, focus and cancellation of stale requests. Unsupported pages retain their full response.
- Load styles and scripts for the current workspace. Keep shared controls consistent, avoid repeated CSS declarations and prefetch only static code for a likely next action on deliberate intent. Respect reduced data usage.
- Defer offscreen Dealer Development lease and project controls and file preview dialog initialization until needed. Direct links, keyboard and checklist navigation, saving, validation, read tracking and selected files must continue to work. Mount each control once.
- Reuse company lookups only within the current form, invalidating them on add, edit and removal. Never share records between sessions.
- Coordinate periodic notification refreshes across visible tabs for the same login and record context. Preserve initial, manual and read updates, per-tab display and independent polling when coordination is unavailable.

## 6. Deferred scope and decisions

The shared Inventory queue determines who receives a task. Geographic coverage for Inventory was left open. The exact LTO PDF field mappings and any additional conditions for the forms remain for later specification.

| Status | Decision |
|---|---|
| Pending clarification | Whether company-owned sites are in scope. If so, determine which ownership evidence and address replace the lease-based prerequisites. |
| Pending clarification | Whether the MAIRDOE number belongs to the site or legal company. |
| Pending confirmation | Whether the receiving distributor for the company package must match the business plan recipient. Explicit recipient confirmation applies in either case. |
| Provisional | DND geographic coverage is network-wide. Actual coverage has yet to be confirmed. |
| Provisional | One contractor award per project. Split awards are outside the initial assumption. |
| Future scope | Operations and Brand Head accounts, permissions and workflows. Deferred Operations intent is per-site, per-ERP business-unit setup and rollout/training, each independently Not started, Pending or Completed. Pending includes started work on hold. Deferred Brand Head intent is actual sales and aftersales headcounts per site, with zero distinguished from unreported. Brand Head access scope remains undecided. |

For future planning, Operations may begin while LTO accreditation is pending. Rollout or training may begin while business-unit setup for that ERP is pending. The Brand Head may record staffing while Operations work is still underway.

## 7. Acceptance checks for later module planning

- Verify role and organization isolation, admin-only provisioning, company-document reuse, restricted personal IDs, distributor access to explicitly shared versions and owner handover with reminder fallback.
- Exercise site creation without a plan, independent sections, satellite draft linking, revision and unchanged final plan, approval before final upload and submitted packages retaining superseded files.
- Exercise mid-year escalation, term history, signed versus intended renewal, target revisions and overdue status. Check single bids, instalments, split voucher allocations, zero-increment final billing and turnover with an outstanding occupancy permit.
- Trace green prerequisites through unresolved, valid, expired and allowed Not applicable cases. Check address normalization and reviewed discrepancies, local applicability, PCO reminder dates and permit renewal/resubmission history.
- Verify both LTO exports against their original PDFs for field placement, page layout and print legibility. Confirm signed-form item completion and full application submission are distinct. Check an expiring business permit, historical renewal entry, both Inventory completion paths, partial Excel imports, shared notices and accreditation issuance.
