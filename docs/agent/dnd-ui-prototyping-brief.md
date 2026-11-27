# DND UI prototyping brief

**Handoff for a separate Codex chat · GW-CMS · 27 November 2026**

> Use @Product Design in GW-CMS Frontend Prototype Mode. Design a workspace where Dealers Network Development (DND) staff can open a dealership site, record what was sent to its distributor, manage its lease and construction, and reconcile contractor billing. Start with the site overview and demonstrate how a user moves between independent sections. Use the confirmed rules below. Treat proposed screens and provisional decisions as review material. Use isolated synthetic records, files, dates and notifications. Keep the work frontend-only.

## 1. Scope and authority

The unit of work is **one site**. A proposal, its submissions, lease terms, contractor records and bills stay associated with that site. The creator can begin with just the operating name and applicant legal company. A branch directory entry and a business plan can both come later. Staff can work wherever information is ready. A pending item blocks only an action with an explicit prerequisite below. There is no site-opening approval or confirmed overall completion percentage.

The source of the confirmed rules is the interview baseline and subsequent decisions consolidated in **GW-CMS initial requirements and workflows v0.3**, still in review. The workbook supplies field names, document lists, and illustrative schedules. Later interview decisions govern where they clarify the workbook. The proposed page structure in §5 and examples in §7 are design choices. The decisions in §6 still need business confirmation.

## 2. Confirmed responsibilities and access

| Actor | What the DND prototype must represent |
|---|---|
| DND staff | Create a site, select or add its legal company, maintain its sections, read and download company documents used for distributor applications, record external decisions and actual submissions, and track project and lease obligations. Geographic scope is provisional (§6). |
| Responsible DND owner | The creator initially owns the site. The owner can transfer it to another active DND user. Retain who transferred it and when. Future lease and project reminders follow the new owner. Editing access and reminder ownership are separate. |
| System Administrator | Sole account creator under the release plan. Each user has one role. The administrator links each distributor login to its organization and can reassign a site when the owner is unavailable or inactive. A deactivated or suspended owner triggers a reassignment flag. Due reminders go to System Administrators until reassignment. |
| Distributor | One active login per participating organization. Receives an in-app link for each submission and resubmission. Can view and download only the exact versions explicitly sent to that organization. Drafts, later unshared replacements, other recipients’ submissions and company folders are private. The distributor decides on the plan outside GW-CMS. |
| BIR | Maintains each legal company’s financial statements, reporting period end dates and corrected versions. DND selects evidence from that repository. |
| Permits & Licenses | Maintains VAT, SEC and GIS company documents, site permits, applicability decisions and business permit applications. DND supplies or references site and project evidence. |
| Gateway, architect, contractor and authorized signatories | Conduct inspections, approve designs where applicable, provide bids or statements, accept completion, or sign and notarize externally as appropriate. DND records these events and evidence. These activities imply no additional application logins. |
| Sales Support and Inventory | Sales Support reuses site data and eligible company documents for LTO accreditation. Corporate secretary and signatory personal IDs are restricted to Sales Support. Inventory handles its own renewal task. Show only relevant handoffs in DND. |

## 3. Confirmed fields, transitions and validations

Each subsection below describes a part of the same record. Status belongs to the item named. For example, a plan can be **Approved by distributor** while its final copy is pending, its agreement is unsigned and its project is already being planned.

### Site identity and facility

| Form or action | Fields and rules |
|---|---|
| Create site | Dealership operating name and one applicant legal company. Select an existing company or add one inline with legal name and company address and immediately select it. One company can serve many sites. Keep the company’s legal address distinct from the lease-based site address used for permits. |
| Describe facility | Facility type (Main or Satellite), facility classification (3S, 2S, 1S, Mall Inline, Car Display only, Service only, Stock Yard), workshop presence for non-3S sites, optional remarks. The distributor approves 3S, 2S and 1S. |
| Link satellite | A satellite at a second address has its own site record. It can stay in draft without a parent. To leave draft, link exactly one main facility of the same applicant company. A main facility may have multiple satellites. Different operating names or areas are allowed. |

### Distributor submissions, award and agreement

| Action | Capture or display | Transition or prerequisite |
|---|---|---|
| Record business plan submission | Receiving distributor explicitly selected or confirmed and exact plan copy sent. Keep recipient and version in submission history. | Preparation → **Submitted**. Confirm recipient for each release, including resubmissions. |
| Record external decision | Submitted version, distributor decision and changes requested for a revision. | **Submitted → Revision requested → Submitted** on the same site with a new version, or **Submitted → Approved by distributor**. Retain prior submissions. Decline and reapplication are outside this release. |
| File final plan and Notice of Award | Designate the unchanged approved submitted copy as final or upload the approved copy. Separately confirm receipt of the Notice of Award and attach the notice. | Record approval even if the final file is outstanding. After approval, the pending final file allows both award recording and submission of a complete company package. |
| Prepare corporate authorization | Applicant company, authorized signatory’s complete name, Secretary’s Certificate template, generated draft, executed upload. A signed and notarized Board Resolution is an alternative. | Signing and notarization happen externally. A generated draft alone leaves the item pending. Reuse executed evidence only for the same legal company, after DND confirms the wording covers this application and signatory on each use. |
| Assemble company package | Five items for the applicant company: executed authorization, financial statement, VAT registration (2303), SEC registration and General Information Sheet (GIS). Show file versions and financial reporting period end. | Latest statement is determined by reporting period end. For corrections within a period, BIR designates the corrected version. Alert DND if the selected version is replaced before submission. Preserve the version actually sent. |
| Record package sent | Complete checklist, explicitly confirmed recipient and exact versions actually sent. | Record submission after actual sending. A distributor notice links to the submitted snapshot. Opening a later file in the repository must leave the sent copy accessible as sent. Same-recipient policy is open (§6). |
| Track Dealer Agreement | Receipt of final draft, authorized signature, notarization and executed agreement file. | Complete only once signed, notarized and uploaded. Lease work, project planning and initial inspection may proceed while the agreement is pending. |

### Lease and site details

- **Term form.** Capture lease contract, tax declaration, real property tax (RPT) document, site address from the lease, city, region, lot area in square metres, site plan, start date, end date and initial monthly rent. Region choices are NCR Districts 1, 2, 3 and 4, North Luzon, South Luzon, Visayas, North Mindanao and South Mindanao. Derive duration and remaining period from dates.
- **Escalations.** Enter each increase’s percentage and effective lease month. Count from the lease start date and apply the percentage to the monthly rent immediately before the increase. Show distinct rates within a year when applicable. For a 15 January 2026 start, month five of year two begins on 15 May 2027. The workbook’s 5% example is illustrative.
- **Expiry and decisions.** In-app reminders go to the responsible owner at 12, 9, 6 and 3 months before expiry. Record **Renew**, **Extend** or **End**. Renew or Extend records intention. Keep the current reminder schedule until the signed agreement and new end date are recorded. Then open a new term on the same site and retain all prior dates, documents, rents and increases. End keeps the term active through its end date and retains the site history afterward.

### Project planning, bidding and construction

| Action | Fields and evidence | Gate or effect |
|---|---|---|
| Plan and inspect | Renovation or Ground-up construction. Initial inspection conductor (Gateway or architect), completion and report. Architectural approval by Gateway or distributor as applicable, plus final plans. | Initial inspection can proceed while the Dealer Agreement is pending. Project type feeds permit applicability. |
| Compare bids and record contractor award | Participating contractors, each contractor’s site inspection and report, bid proposals, comparison attachment, selected contractor and award reason. | Winner needs a proposal on file. A single bid is sufficient with the single-bid circumstance and selection reason. Multiple bids require an attached comparison. The one-award limit is provisional. This contractor award is separate from the distributor’s Notice of Award. |
| Start construction | Recorded contractor award, building permit number, permit date and uploaded permit, project start date and target completion date. | Award and all three permit details are prerequisites to starting. Capture target at start. |
| Revise target or finish | Original target, revised target and reason, actual project end date. | Preserve original target. Use the revised target for reminders and **Overdue**. Notify the owner two calendar months before target, or immediately for a target entered within that window. Skip the reminder once actual completion is recorded. An unfinished project becomes Overdue after its target passes, without daily notices. |
| Turn over | Actual end date, punch-list items and resolution, turnover date. Separately capture occupancy permit number, date and file. | Turnover follows actual end and requires every punch-list item resolved. A pending occupancy permit allows turnover but leaves a downstream business permit prerequisite outstanding. |
| Record technical compliance and acceptance | Mechanical, electrical, structural, plumbing and electronics each have a compliance check and plan upload. Capture Certificate of Completion file and Gateway acceptance. | All applicable disciplines must be compliant with plans on file before acceptance. Certificate upload and recorded acceptance unlock final billing. |

### Contractor billing and payments

| Action | Fields and reconciliation |
|---|---|
| Record progress billing | During construction, record contractor, project, Statement of Account (SOA) date, newly billed amount and SOA file. For a cumulative statement, enter only the increment. Show total billed, paid and outstanding per SOA and across the project. |
| Record payment | Capture payment amount, voucher or payment evidence and allocation amount per SOA. Allow instalments. One voucher may cover multiple SOAs of the same contractor on the same project. Count it once in the project total. Each SOA’s outstanding amount is its billed increment less allocated payments. |
| Record final billing | After certificate upload and acceptance, the final SOA may have zero newly billed. Keep outstanding balances on the SOAs where they arose. A final SOA does not imply that a contractor has been fully paid. |

## 4. Confirmed downstream dependencies

- **Business permit readiness.** Lease contract, tax declaration, RPT, building permit and occupancy permit feed the applicable green prerequisites. Permits & Licenses may collect other evidence in parallel. Starting the business permit application requires all applicable green items complete, with permitted exceptions explicitly marked Not applicable and reasons recorded. A blank item blocks starting. Show DND’s contribution separately from overall permit readiness.
- **Permit address review.** Preserve both the lease address and the address printed on the permit. Spacing-only differences give a notice. An omitted postal code on an otherwise matching address gives a warning. Both are nonblocking. Conflicting postal codes or other material differences keep the item pending. The uploader may confirm the same site with a reason and recorded identity. A different site requires a corrected upload.
- **Facility and project type.** A 3S facility or a site with a workshop triggers DTI applicability. Local business permit applicability is a separate decision. Ground-up construction automatically makes the building inspection certificate Not applicable with a displayed reason. For renovation, Permits & Licenses assesses applicability.
- **LTO handoff.** Sales Support uses the DND site address, site-specific LTO supervisor mobile number and branch email. The plan does not assign DND ownership of those contact fields. The Secretary’s Certificate may be reused if its wording covers both uses. Existing operating sites can enter at LTO renewal without recreating historical DND or construction records. LTO, Inventory, ERP setup, staffing and Brand Head screens are outside this brief.

## 5. Proposed navigation, pages and status presentation

**Existing shell reference.** The current sidebar offers Dashboard → DND / Dealer Development, plus Notifications and My Profile. Dealer Development has a searchable list with company, stage and status filters and a create/resume entry flow. The create screen has six anchors: Dealer Information, Business Plan, Notice of Award, Company Profile, Lease / Site Details and Review & Save. Dealer Information has a working session-backed mock. Later sections are placeholders. Incomplete draft saving, the 17% first-section indicator and generic list statuses are prototype conventions. They do not establish release gates. The shell guide also identifies Compliance Hub and Dealer Network as DND destinations. Keep the site workflow accessible independently of directory membership.

| Proposed page or surface | What the user can do |
|---|---|
| Dashboard and Notifications | Open an owned site from a lease reminder, project reminder or reassignment flag. Keep notification examples tied to a specific site and due event. |
| Dealer Development list and New Site | Search by operating name or company, filter by owner or attention needed, create a site, resume a draft or open an existing site. Use the current searchable company picker and inline add-company pattern. |
| Site overview | Show operating name, company, owner, type, parent link and section-level statuses. Open any section directly. Put transfer and ownership history here. Show the missing evidence next to the action it affects. |
| Facility and distributor work | Provide distinct views for facility details, plan submissions and revisions, Notice of Award, company checklist and Dealer Agreement. A submission detail shows recipient, version and exact files. Show a read-only recipient preview using fixtures. |
| Lease and site | Separate current term, escalation schedule, expiry decision and term history. Surface the lease reference address where documents are checked. |
| Project and construction | Group inspections, architectural approval, contractor bids and award, start and targets, punch list and turnover, permits, discipline plans and certificate acceptance. Link the specific missing permit, bid or plan from a blocked action. |
| Contractor billing | Show SOA ledger and project totals. Open an SOA to see its file, instalments and balance. Open a voucher to see a single payment and its allocations. |

Use the confirmed plan statuses verbatim. Elsewhere, use descriptive fixture labels such as **Final copy pending**, **Awaiting executed agreement**, **Occupancy permit pending** or **Partially paid** when the underlying condition is true. These labels are proposed UI copy. A single stage badge or linear “Next” button cannot convey parallel work. Keep navigation available while explaining precisely what will unlock a blocked action.

## 6. Unresolved business decisions

| Decision status | Question | Proposed treatment for frontend review |
|---|---|---|
| Provisional | Can DND view and update proposals and browse Dealer Network across all areas? | Demonstrate network-wide coverage with synthetic sites. Mark coverage for confirmation. Keep ownership-based reminders in both scenarios. |
| Pending confirmation | Must the company package go to the same distributor as the business plan? | Prefill the previous recipient for review and require explicit confirmation. Illustrate a different recipient as an alternative for discussion. Leave the production restriction undecided. |
| Pending clarification | Are company-owned sites in scope? Which evidence and address replace lease prerequisites? | Use a leased site for the complete walkthrough. Flag the owned-site case for review without inventing substitute evidence or an automatic exemption. |
| Provisional | Is each project limited to one contractor award, or can awards be split? | Show one award and mark the assumption. Keep multi-SOA voucher allocation distinct from splitting an award. |

**Details to resolve before functional design.** Obtain the approved Secretary’s Certificate template and confirm export layout. Confirm how DND records distributor approval of a facility classification, who maintains site contact details, and how discipline applicability is determined. The updated workbook mentions PDF export of the generated certificate draft. A sample preview can demonstrate the operation pending the actual template. MAIRDOE number ownership (site or company) remains an open Sales Support decision with no DND creation gate.

## 7. Prototype walkthrough and handoff

Use these synthetic scenarios to verify that the design makes the confirmed distinctions visible.

1. **Start from partial information.** Create a site with operating name and company, without a branch or plan. Open Lease immediately. Save a second-address satellite as draft, then link a same-company main facility to leave draft.
2. **Follow one submitted file.** Send plan v1, record revision comments, submit v2 and record approval. Demonstrate both designating v2 as final and waiting for a different approved copy. Record the Notice of Award with the final copy pending. Replace a selected financial statement, show the alert, then record the exact package sent. The recipient preview still opens the versions that recipient received.
3. **Follow responsibility across a term.** While an agreement is pending, inspect a site and enter lease details. Show a mid-year increase, an expiry reminder, intention to extend and the signed new term. Transfer ownership and show the next reminder’s recipient. Also show the administrator fallback for a suspended owner.
4. **Exercise just the relevant gates.** Compare single- and multi-bid cases. Show why construction start is blocked without the building permit file. Revise the target with a reason and show an overdue unfinished project. Resolve the last punch-list item after actual end, record turnover with occupancy pending, and show the business permit dependency still outstanding.
5. **Reconcile a contractor.** Use two SOAs for the same contractor and project with billed increments of 100,000 and 40,000. Allocate one 90,000 voucher as 70,000 and 20,000. Display 90,000 paid once, SOA balances of 30,000 and 20,000, and 50,000 outstanding. After Gateway accepts the uploaded certificate, add a zero-increment final SOA and preserve both balances.

For the prototype chat, inspect Gateway’s existing Blade, Alpine.js, tokens, `<x-ui.*>` and `<x-icons.*>` patterns. Explore and obtain approval for an open design direction before building the interactive preview. Simulate submissions, uploads, calculations, notices and role views locally. Leave real data access, storage, authorization, notifications, migrations and production routes for subsequent specification and testing. Deliver the selected reference, local preview instructions and the desktop, mobile, keyboard and focus checks performed. Identify mocked behaviors and decisions still awaiting review.

### Source trail

- [Consolidated system plan](../specs/001-compliance-workflows-v0.3.md), §§1–4 for DND, §§5–6 for downstream dependencies, §§7–8 for open decisions and acceptance cases.
- Workbook `compliance workfile_2_organized.xlsx`, Sheet1 rows 2–16, 19–32 and 34–51. The lease escalation sheet and Sheet3 are examples. The companion `compliance workfile_updated_organize_v1.xlsx` adds the draft PDF export note at Sheet1 E8. Both reside in the local Gateway Documents / Compliance System folder.
- [Shell business rules](business-rules.md), [current DND controller](../../app/Http/Controllers/Dnd/DealerDevelopmentController.php), [current entry screens](../../resources/views/dnd/dealer-development) and [current shell tests for Dealer Development](../../tests/Feature/DealerDevelopmentCreateTest.php) distinguish existing UI from release requirements.
- [Frontend Prototype Mode](frontend-prototype-mode.md) and [Gateway design system](../../DESIGN.md) govern the frontend handoff.
