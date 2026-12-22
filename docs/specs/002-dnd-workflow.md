# SPEC-002 — Dealer Network Development workflow

**Status:** In review. Extracted from the [GW-CMS v0.3 requirements baseline](001-compliance-workflows-v0.3.md). The primary workbook is `compliance workfile_2_organized.xlsx`, Sheet1 rows 2–51, with billing examples on Sheet3 and rent examples on the lease escalation sheet.

## Desktop loading and save feedback

- Keep the DND desktop sidebar and header visually stable across dashboard, directory and record navigation and reloads. Restore the saved sidebar width before first paint, keep an opaque frame during page changes and respect reduced motion. Retain native history, reloads and unsaved-change checks.

- DND navigation and reload show a thin top bar. Result changes and uncached company files show delayed skeletons, with a small spinner for background refreshes that retain existing content. Clear activity on success, cancellation, errors and history restoration.
- Show a spinner on the submitting action only. For document saves keep one transaction, show each selected file's transfer progress in its own field and distinguish queued, uploading and awaiting server confirmation. Never claim success from bytes sent alone.
- Indicate a slow response after eight seconds without progress. Announce offline and reconnection, preserve local edits and file selections on network failure, and never automatically retry a write. Preserve existing validation, access, conflict and completion rules. Support reduced motion and assistive technology.

## 1. Workflow at a glance

Lease and project changes require a stored, approved Business Plan and a stored, confirmed Notice of Award. Replacing either file in the Documents Directory clears that file’s confirmation and date. Keep existing work visible while locked. An expired lease blocks project changes only. The completed dealer form can still save other changes, including a renewal.

For Permits, use actual stored evidence and the applicable lease end date, including pre-termination. The last day is inclusive. Notify active Permits staff once per qualifying DND upload submission when files become current. Lease decision history records the prior values before applying the update.

The Dealer Development directory shows up to 10 dealers per page, including filtered and sorted results.

When a signed-in recipient manually views a document or request section, mark matching notifications read for that account, dealer and renewal cycle. Keep unrelated documents, other accounts and deadline reminders unread. Opening a directory alone does not count.

A site and its dealer application share one `DEALER-YYYY-NNN` reference across departments. Keep the existing site year and number when converting legacy references, including linked LTO drafts. New references use the Manila calendar year and at least three digits.

| Track | First action | What follows |
|---|---|---|
| Dealership application | DND opens the site with the operating name and applicant company. | Submit the business plan, record distributor approval and receipt of the Notice of Award, submit the complete company package, then track the executed Dealer Agreement. Documents can be collected as they arrive. |
| Lease | Enter available site and lease details. | Track terms, rent increases, expiry and renewal independently of distributor approval. |
| Project Plan & Billing | Record project type and inspections. | Track bids, award and building permit before construction starts. Record progress billings during construction. Gateway acceptance of the Certificate of Completion gates final billing. |

## 2. Access and ownership

DND provisionally has network-wide access to create, view and update proposals, browse the Dealer Network and download applicant-company documents. DND may create a company with its legal name and address and immediately use it. BIR maintains financial statements. Permits & Licenses maintains VAT, SEC and GIS records. Personal IDs in the company folder are restricted to Sales Support.

System Admin may remove unused companies from active choices through a checkbox list. The entire selection must be active and free of sites and corporate documents. Deactivation preserves records and logs each change.

System Admin can open Modify Companies from Dealer Information even without a selection, search available companies by name or address, and edit a company's legal name and registered address without switching the dealer's company. Cancel and Save Changes return to the filtered list. The dialog updates the shared company record and records the old and new values in the audit log. Dealer and document links continue to use the same company ID.

Only a System Administrator creates accounts. Each has one role. Each distributor organization has one active login and may view or download only the exact versions explicitly submitted to it. DND records decisions communicated outside GW-CMS.

The DND creator becomes the responsible staff member for the site. The owner can transfer responsibility to another active DND user. Record who transferred it and when. Future project and lease reminders follow the new owner. If the owner is deactivated or suspended, flag the site for reassignment and route reminders that fall due to System Administrators until reassignment. Network-wide proposal editing and individual reminder ownership are separate rules.

## 3. DND site entry

The DND entry has four sections in display order: **Dealer Info, Documents, Lease Details, Project Plan & Billing**. Dealer Info and Documents together cover the Dealership Application. DND first identifies the site, then tracks the distributor milestones in Documents. Once the site exists, lease and project work can progress independently while distributor work is pending. Only the prerequisites for a particular action gate that action. Permits & Licenses, BIR, Inventory and Sales Support retain their own responsibilities.

### Dealer Info

On starting or resuming an entry, all four section panels are collapsed. Each title toggles its panel independently. Selecting a step opens its panel. After a successful Save & Continue, return to collapsed headings at the next section. Validation errors keep the working section open.

Group the fields under site identity and ownership, company profile and facility details. Show the responsible DND user and handover recorded under section 2.

**Identity.** DND may create a site using only its dealership operating name and applicant legal company, before any branch directory entry or business plan exists. Dealer Information can be saved as a partial draft once the dealership operating name and applicant company are set. When either identity field is missing, Save shows the missing fields in the existing validation alert. The existing exit dialog explains which fields are missing when the officer tries to leave with unsaved changes and offers Keep Editing or Discard Changes. The same identity fields are required before editing or uploading files in another section. Completing Dealer Information requires one applicant company. A company may cover many sites. A satellite at a second address gets its own entry. It may begin as a draft before its parent exists, but must link to one main facility before leaving draft. A main facility can have several satellites. Parent and satellite must share the applicant company and may have different operating names or areas.

DND records facility type, classification, and hub. Workbook classification choices are 3S, 2S, 1S, Mall Inline, Car Display only, Service only and Stock Yard. The distributor approves 3S, 2S and 1S classifications. DND records workshop presence for non-3S sites and may add remarks.

### Documents

#### a. Business Plan

The Business Plan upload accepts PDF, PNG, and JPEG files up to 10 MB. Previously uploaded files remain available.

DND may start during preparation. For each submission, DND selects the receiving distributor and attaches the exact copy sent. The distributor communicates decisions outside GW-CMS. DND tracks Submitted, Revision requested and Approved by distributor. Record requested changes against the submitted version and preserve each resubmission on the same site entry. Upload the final copy and confirm that it is final and approved before moving to the Notice of Award. Decline and reapplication are outside initial scope.

#### b. Notice of Award

After uploading and confirming the final Business Plan, DND uploads the Notice of Award and checks the confirmation that it is signed and notarized. The uploaded file and confirmation unlock the remaining Dealer Documents, Lease Documents (Site Details for owned property), and Project Plan. If either is removed, existing lease and project details remain available for viewing and editing is locked until the award is restored.

Show a toast when confirming the Business Plan unlocks the Notice of Award and when confirming the Notice of Award unlocks the remaining uploads. Before removing either confirmation, show a warning explaining that dependent steps will lock and outstanding department requests may clear on save; canceling keeps the confirmation. Only the checkbox toggles each confirmation. After the save commits, a separate toast names any departments that received a new or reopened request for missing company documents. Display simultaneous toasts in a vertical stack.

#### c. Secretary’s Certificate or Board Resolution

DND uploads either a signed, notarized Secretary’s Certificate or a signed, notarized Board Resolution to satisfy this single authorization requirement. For a Secretary’s Certificate, GW-CMS generates the draft with the applicant company and authorized signatory’s full name for signing and notarization outside the system. When reusing either document, DND confirms it belongs to the same legal company and its wording covers the application and signatory.

#### d. Financial Statement

BIR maintains the applicant company’s statements by reporting period end date. The latest period determines the latest statement. BIR explicitly marks a correction for the same period as a replacement. If a selected statement is replaced before submission, alert DND and record the version actually sent.

BIR and System Administrators can file a Financial Statement. Permits officers can read its version history. Upload notifications identify the team of the account that filed the version.

The BIR DND Documents directory lists saved dealerships with their reference, dealer and company, Financial Statement, and last update with status. **Completed** means the dealership has a current Financial Statement available in private storage. **Pending** means the active company is awaiting a statement at the DND document request stage. Earlier or otherwise inactive requests without a statement show **Not Started**. The last update shows the statement date and uploader when on file and the dealer record update otherwise. Search, Company, Region, and Status filters can be combined.

The BIR detail page shows a single Financial Statement panel for the selected dealer and applicant company. Staff can preview and download the current statement. BIR and System Administrators can use Edit on active records to replace the current statement or confirm its removal. Removal retains the filed version in history, restores any available company-wide fallback and refreshes document requests. Confirming removal of a company-wide statement affects all dealers using that version. Use the shared success toast after an upload or removal.

When a dealer has a saved and confirmed Business Plan and Notice of Award and is missing its Financial Statement, active BIR accounts see a request in their top-bar bell and Notifications page. The request identifies the company and dealership and opens the Financial Statement upload in DND Documents. Refreshing or saving the same DND entry again preserves the request’s read state. Once a statement is on file, it clears the request from every BIR inbox for dealers using that company.

#### e. VAT Registration (Form 2303)

Permits & Licenses maintains the file for the legal company. DND selects the applicable version for the site’s distributor submission.

#### f. SEC Registration

Permits & Licenses maintains the applicant company’s SEC registration. DND selects its version for the submission.

#### g. General Information Sheet (GIS)

Permits & Licenses maintains the applicant company’s GIS. DND selects its version separately from the SEC registration.

When BIR or Permits & Licenses uploads required company documents, the top-bar bell shows one in-app notification per submission for each active DND officer whose saved entry uses the uploaded version. A single-file alert names the document and says whether it is available or updated. A multi-file Permits & Licenses alert names the applicable documents and identifies which were added or updated. The notification opens Other Documents on the officer’s newest entry using that evidence. The bell refreshes while the page is visible, and opening the notification marks it as read.

The dealer package and request queues use the current applicant company’s current version for that site when one is filed. Otherwise they use that company’s current company-wide version. The selected version must be available in private storage to satisfy a request. Reassigning the applicant resets company-document dispatch and recomputes requests for the replacement company.

For each dealer with a saved and confirmed Business Plan and Notice of Award, the Permits & Licenses bell and inbox show one request listing the missing Permits-owned company files. The request opens the dealer’s Supporting Documents tab. Refreshes and repeated saves preserve its read state. Uploading files shortens the request, and completing it removes it from the inbox. Newly needed files reopen the request.

`CMS_DND_DOCUMENT_NOTIFICATIONS_ENABLED` controls these alerts and inherits `CMS_WORKFLOW_NOTIFICATIONS_ENABLED` when unset.

#### Additional Dealer Documents

DND can add a document to the dealer record from the Dealer Documents header. The document name is required. Validity and Document Number are independently optional. Selecting Validity adds an expiration date field. The new document appears before Requirement Submission to Distributor and can receive one file using the standard Dealer Documents upload control. The row, selected fields, values, and attachment are saved with the dealer. Additional documents do not change the standard checklist or the requests sent to BIR and Permits & Licenses.

System Administrators can select and remove added documents from the Dealer Documents header. Removal affects only the selected documents on that dealer record and their private attachments. Record removals in the audit log.

#### h. Requirement Submission to Distributor

The corporate documents milestone is complete when the selected company has a current Financial Statement, VAT Registration, SEC Registration and GIS available, and DND has confirmed dispatch. DND can save a draft while waiting for uploads.

Confirming dispatch with the complete corporate package records the applicant, date and exact four document versions. The completed Dealer Development page displays the current company documents. Saved dispatch versions remain in the evidence history. Earlier dispatches without recorded versions retain their confirmation and date, and the page indicates that their versions were not recorded. A later department upload does not alter earlier dispatch evidence. If a package changes before confirmation is saved, reload the current files and review them before confirming.

This part records the submission milestone. DND may assemble documents as they arrive. Following receipt of the Notice of Award, record submission once the complete package has actually been sent. The package requires one executed authorization from part c and each document in parts d through g. Confirm the recipient and preserve the exact versions sent. The receiving distributor gets an in-app notice for each submission or resubmission, including revised business plans. Whether the package must go to the business plan recipient remains open.

#### i. Dealer Agreement

Changing the applicant company clears the current Secretary Certificate or Board Resolution, distributor submission confirmation, and Dealer Agreement. Save the company change before uploading documents for the replacement applicant. Prior dispatches retain their evidence, and the reassignment audit records the former applicant’s attachment references.

Dealer Agreement status starts as Pending. The agreement unlocks after the Business Plan, Notice of Award, Secretary Certificate or Board Resolution, and four corporate documents are complete, and DND has confirmed submission to the distributor. An agreement already on file can be viewed or downloaded while the upload is locked. Uploading the signed and notarized agreement automatically selects Signed & notarized. Completing the item requires both the status and the attachment. Lease work, project planning and the initial inspection may proceed while it is pending.

### Create New Entry availability

Dealer operational status is separate from application and site workflow status. Existing and newly created dealer sites default to Active. DND and system administrators can choose Active or Closed from the Dealer Status dropdown in Dealer Information. The dropdown shows the saved status until the user confirms the change. Closure pauses dealer work in DND, Permits, and LTO while preserving access to existing records and allowing lease management. Lease, permit, and LTO expiry reminders continue. DND suppresses overdue request notices during closure and uses the original request dates when work resumes.

The Dealer Development directory displays Dealer Status and Dealer & Company as its first two data columns when dealer operational status is enabled. Dealer names open their records, and references remain searchable. The Dealer Status filter combines with the Progress filter, which continues to show Pending and Completed applications.

**Export Report** opens a confirmation dialog for the checked saved dealers on the current page. The Excel workbook contains their references, dealer and company names, operational status, outstanding document counts, last update, and section progress.

When the gated closure flow is used, capture a versioned Permits request summary at closure. Permits uses that snapshot while the dealer is closed, even if a company-wide document is updated for another dealer. Reopening clears the snapshot and recomputes the current request summary. Original request notifications and their timestamps remain intact during closure.

Remarks are optional. Facility Hub is required to complete Dealer Information in the editor, directory, and dashboard. A draft may be saved before a hub is selected. Older records already completed with a blank hub keep their status. Clearing a previously saved hub makes Dealer Information pending.

Facility Classification offers 3S, 2S, 1S, Mall Inline, Car Display only, Service only, and Stock Yard. Existing 4S records can keep their saved classification or switch to a current option. Facility Type offers Main Branch, Satellite Branch, and Stock Yard. Facility Hub sits next to Remarks and offers Standalone, Bacoor hub, Otis hub, Carmona hub, and Talisay Cebu hub. DND and System Admin users can add named options from each field. New options are selected immediately, audited, and available on later records. Option names are unique within each field, ignoring case.

System Administrators can select one or more unused custom options to remove from the Facility Classification, Facility Type, and Facility Hub lists. The checklist shows default and assigned options with disabled checkboxes. Removals commit together and each removal is audited.

Dealer Information, Documents, Lease Details, and Project Plan (Section 4) are available now. Show Review as Upcoming. Only available sections contribute to progress or accept navigation. All four Create Dealer sections stay open. Save keeps the current panel and scroll position and shows a confirmation toast when progress is saved. Missing required fields keep the section incomplete. Completing Documents requires the final Business Plan and Notice of Award, with confirmation for each upload. Completing Lease Details requires site location, lot area, city, workbook region, valid lease start/end dates (`end_date > start_date`), and starting monthly rent, while allowing property/site document uploads to be attached progressively. Project End Date records actual completion and appears after Project Start Date. Project Turnover Date is available after Project Start Date and Project End Date are entered. It records actual handover and must fall on or after Project End Date. Existing target dates remain planning data. Completing Project Plan requires project type, and enforces SPEC-001 prerequisites for revised targets, single contractor award with proposal/reason (and bid comparison for multiple bids), construction start (award + building permit number/date/file), turnover (actual end date + resolved punch-list, allowed with occupancy permit pending), and completion evidence (Certificate of Completion and all applicable engineering plans). Show the remaining section milestones while the officer works.

The Dealer Development Progress column reflects each saved section using the same statuses as the Create Dealer section header. An untouched section is Not Started, a partially filled section is Pending, and a section meeting its requirements is Completed.

The **Submit Documents** and **Receive Documents** columns display the number of files still requiring action, such as **2 Pending**, and **Completed** when all applicable files meet their requirements. The Submit Documents preview lists Business Permit files under **To Permits & Licenses**. The Receive Documents preview groups company files under **From Permits & Licenses** and **From BIR**. Receive Documents requests become available after the Business Plan and Notice of Award are uploaded and confirmed, stay visible when completed, and link to the company files in Dealer Documents. Hovering over either status opens its file preview, with a check for a file that meets the requirement and a clock while action is pending. The Document request filter shows all open requests or either request direction.

Use Save or Save Changes in the current section to persist pending fields and selected attachments. Moving between fields or sections keeps edits pending. When the officer tries to edit a different section with unsaved changes, show an informational toast naming the section to save or discard. Keep the current edit and allow browsing other sections. The exit dialog can save those edits before leaving. When all four available sections meet their completion requirements, the saved entry shows 99% and remains Incomplete while the form asks for confirmation. Cancel closes the dialog and retains the saved progress. Save and Complete checks the saved requirements, marks the entry Completed at 100%, and opens its read-only completion page. Required attachments must resolve through their saved document records to the correct dealer or shared lease and an available private file. Filename metadata alone never satisfies a requirement. A missing file keeps the section incomplete and preserves its saved reference for review. Staff can reopen confirmation for a fully saved entry.

When staff edit a completed dealer and leave the edit page with unsaved changes, the Save Changes dialog offers to save or discard those changes before opening the selected page. Closing the dialog returns to the editor.

Dealer Documents displays the Business Plan, Notice of Award, Secretary Certificate or Board Resolution, Financial Statement, VAT Registration (2303), SEC Registration and General Information Sheet, Requirement Submission to Distributor, and Dealer Agreement in that order. Its headings use document names. Dealer Documents is complete when the required files and statuses are recorded and staff answer Yes to the submission question. The Business Plan upload opens first. The Notice of Award PDF, PNG, or JPEG upload unlocks after staff upload the plan and confirm that it is final and approved. The remaining documents unlock after staff upload the Notice of Award and confirm that it is signed and notarized. A replacement file requires confirmation again. Staff can save a draft while the award is pending.

In the DND editor, the Business Plan, Notice of Award, Secretary Certificate or Board Resolution, and Dealer Agreement use file uploads. Attaching a PDF, PNG, or JPEG of the signed and notarized certificate records it as Signed and Notarized. Attaching the executed agreement records it as executed. Upload validation appears next to the corresponding file input. Previously generated certificate drafts open as Pending. Certificates previously marked Reused Same-Company File retain their attachments.

Document file fields in Documents use the same full-width dropzone (`<x-ui.file-dropzone>`). Each shows its accepted formats, supports the native file chooser and displays the selected filename with a remove action. The final Business Plan upload field is visible by default. Lease Details groups Primary Property Documents (Lease Contract, Tax Declaration, Real Property Tax) into a 3-column upload card row, displays Site Address, Total Lot Area (sqm), City / Municipality and Region (`Site::REGIONS`), and calculates Total Agreed Term and Remaining Period automatically from the lease dates. Both show years, months and days, including zero units. Count through the end date inclusively from the start date for the agreed term and the later of today or the start date for the remaining period. Clamp monthly anniversaries to the last available day, then count residual days. After the end date show Expired.

Document dates follow status changes in the configured compliance timezone. Removing an application document or answering No to the submission question clears its corresponding date. Saving other edits preserves existing dates.

### Lease Details

In Lease Directory, show “Site address not recorded” when the address, city and region are all blank. Keep the facility hub and the Site Location progress separate.

The shared lease summary in Lease Documents lists only active dealers, including when selecting an existing lease. Keep closed dealers in Lease Overview for history and retain their lease links and shared editing safeguards.

On a dealer linked to a shared lease, **Create a new lease** opens a confirmation before clearing the lease form. The new lease stays in the form until staff select **Save Changes** in Lease Documents. Saving links only the current dealer to the new lease. Other linked dealers keep their current lease and documents.

Lease-expiry and construction-deadline reminders use in-app notifications only for the initial release.

**Lease record.** Capture the contract, tax declaration, real property tax (RPT) document, lease-based site address, city, region, lot area in square metres, start and end dates, and initial monthly rent. Workbook regions are NCR Districts 1–4, North and South Luzon, Visayas, and North and South Mindanao. Calculate lease duration and remaining period. The company’s legal address and the site’s permit reference address serve different purposes.

The Create/Edit Dealer Lease Term forecast shows Year, Months, Lease per month, Escalation rate, and Total Lease, followed by a total for the displayed schedule. Keep all rent before the first effective increase in a single row. Start the second row on that increase and end it the day before the next lease anniversary. Then group by lease anniversary, stopping at expiry. Show only the final monthly rent and its escalation rate in each row. Calculate totals using each actual effective date. With zero escalation, use lease years throughout.

The Lease End Date picker starts the day after Lease Start Date. Escalation Start Date becomes available after both lease dates form a valid term and must fall within that term, including its start and end dates. Apply the first increase on the configured Escalation Start Date and subsequent increases on lease anniversaries. When the escalation date equals the lease start date, retain base rent for the first lease year. Use the last day of the month when an anniversary day does not exist. Apply the full annual escalation percentage to the preceding monthly rent even for partial lease years. Round the new monthly rent to cents.

Billing months are anchored to the lease start date. When an increase or the end of the lease cuts a billing month short, charge each portion by its covered days divided by the actual days in that billing month. Round each portion to cents before adding it to the row total. The lease end date counts as a covered day.

DND records each increase’s percentage and effective lease month. Count months from the lease start date and apply each percentage to the monthly rent immediately before that increase. Show the applicable rent over the lease term, including split-rate years. For a lease beginning 15 January 2026, month five of year two begins 15 May 2027. The example sheet’s 5% annual increase is illustrative.

Send in-app reminders to the site owner 6 and 3 months before the applicable expiry (the pre-termination date if set, otherwise the original end date). The reminder opens Lease Term and briefly highlights its border. A warning above the lease fields opens the decision dialog. DND can review the expiry, select Renew, Extend or End, and save the decision there. Renew requires the proposed new lease duration in whole months and Extend requires the proposed extension duration in whole months. End clears the duration and stops further reminders for that term. The daily reminder uses the closest reached milestone, once per recipient and expiry, including for completed dealer entries. An intention to renew or extend leaves reminders tied to the current term until the signed agreement and new end date are recorded. A signed renewal or extension creates a term on the same site and retains prior documents, dates, rates and increases. End keeps the term active through its end date and preserves the site and its history afterward.

DND can save renewal dates and the new signed agreement in either order after recording a renewal or extension decision. The current signed term continues to drive reminders and Permit verification while the replacement is being prepared. Tax Declaration, RPT receipt, and site plan replacements saved with the renewal become current when the new signed term takes effect. Discarding a renewal keeps the attachments from the current term. A replaced term appears under Prior Signed Lease Terms with its dates, starting rent, escalation details and document links. Existing leases keep their current records. Earlier overwritten terms are unavailable unless they were recorded separately.

### Project Plan & Billing

#### Project Plan

Choose Renovation or Ground-up construction. Gateway or the architect conducts the initial site inspection. DND uploads the inspection report and checks the confirmation when the inspection is complete. Existing records that credit Gateway or the architect show a checked confirmation and retain that attribution while saved as completed. Upload the architectural design and confirm approval below it. Keep existing approver attribution.

Bidding starts with one blank row. Once bidding is started, saving it requires a contractor name, a Site Occular Report and a Bid Proposal in every row, and exactly one awarded contractor. A contractor’s **Awarded** option becomes available when those three fields are complete and any required bid comparison is uploaded. Clearing any of them clears that contractor’s award selection. Selecting the award populates **Project Award**, where DND enters the winner’s **Total Project Cost** in pesos with up to two decimal places. Within Bidding, Retention follows Project Award. On an attempt to use a blocked Bidding control, show the existing validation banner with the missing prerequisites. Require a selected winner before cost entry, a valid project cost before percentage entry and a valid percentage for the calculated amount. Keep locked and read-only sections inactive. Its optional Percentage accepts 0.01 through 100 with up to two decimal places. Compute the read-only Retention Amount from Total Project Cost times the percentage divided by 100, rounding half up to centavos. Leave the amount blank without both inputs. Retention limits billing without changing the definitions of Not Yet Billed and Remaining Project Balance. In the Project Plan form, place Project Type, Project Start Date and Project End Date below Bidding and before Statement of Accounts. In the editable form, show the validation banner on an attempted timeline action when Bidding is incomplete, Project Type is missing before Start Date, or a valid Start Date is missing before End Date. Retention remains optional. End Date may equal Start Date. The cost is required before starting an SOA and before Project Plan completion. A single complete bidder may be awarded directly. Lock comparison upload until two contractors have names and both files. With multiple bidders, upload the shared comparison report before selecting a winner. An existing award selection stays visible when another bidder is added or the report is removed. Saving that award requires the comparison report. Unchecking a winner requires confirmation. Cancel keeps the award, and clearing it requires selecting a winner again before saving. Show project duration and remaining time under project dates, then Building Permit, SOAs and Occupancy Permit. Existing contractor comparison files remain available in the report section. Previously saved award reasons, comparison sheets and bid amounts remain on file.

**Construction milestones.** Starting construction requires the recorded contractor award plus the building permit number, permit date and uploaded permit. Started permits require a number and file. Only Building Permit requires a validity date. DND records the actual end date when work finishes and the turnover date at handover. A revised target requires a reason and preserves the original target. Use the revised date for reminders and overdue status. Send the responsible DND user an in-app reminder two calendar months before target completion, or immediately if the target is entered inside that window. Skip it when actual completion is already recorded. An unfinished project shows Overdue after its target passes, without daily notices.

Turnover follows the actual project end date and requires all punch-list items resolved. DND can record turnover while the occupancy permit is pending. Record the occupancy permit number and file for the business permit prerequisite. An uploaded plan completes its engineering discipline automatically. Below Project Turnover Date, DND answers **Are all punch-list items resolved?** with Yes or No. Yes requires completed bidding, valid SOA entries (at least one when there is a non-retention balance to bill), and a valid turnover date. Final retention billing follows the Certificate of Completion. Each inspection or design confirmation requires its corresponding uploaded file. The Certificate of Completion upload unlocks after DND completes the required Project Plan fields. These include Project Type, ordered start, end and turnover dates, a resolved punch list, the initial ocular inspection and report, architectural approval and final plans, applicable engineering plans, both permit numbers and files, the building permit validity date, and completed bidding with one award and a total project cost. A revised target requires its reason, and multiple bidders require the bid comparison evidence. Previously recorded Not applicable decisions still satisfy their disciplines. Billing has its own requirements. DND can save partial Project Plan progress and view a saved certificate while certificate uploads are locked.

Each saved contractor has a persistent ID. Renaming a bidder or removing another bidder preserves its own bid proposal and inspection report, including when two firms use identical filenames. Warn before changing an existing award or removing the awarded contractor. Warn before removing an uploaded Dealer Development file; canceling leaves the file and its workflow state unchanged.

Before adding another contractor, require the preceding contractor's name, Site Occular Report, and Bid Proposal. Highlight missing fields and explain what is needed. Existing incomplete rows remain available for correction.

The Project Plan Duration and Actual Project Duration cards stay visible before dates are recorded and show a dash for unavailable values. Actual Project Duration starts at zero and counts elapsed calendar time from the Project Start Date. It stops counting at the Project End Date, or the effective target date when the end date is unavailable, and turns red after that date. Once Project Plan is complete and its Certificate of Completion is present, show Actual Project Completion in green as the elapsed time from the Project Start Date through the certificate's saved upload date in the configured timezone, whether early or late. Show a dash if the saved upload date is unavailable or predates the start; selecting a file does not establish an upload date until it is saved.

#### Billing

Each SOA requires a date, the **SOA File** attachment, the **CV** attachment, **SOA Amount**, and **Gateway Paid** before saving. Each subsequent SOA date must be later than the previous SOA date. After the Certificate of Completion is uploaded and earlier SOAs reach the non-retention billing limit, automatically create a final retention SOA with the retention amount. Its date, SOA File, CV, and Gateway Paid are required. Project Plan completion requires the final retention SOA when retention applies and a zero remaining project balance. Enter zero as Gateway Paid for an unpaid SOA. The editor displays a blank SOA 1 when no statements have been recorded. Enter the awarded Total Project Cost to enable its fields and add more rows. Before a Certificate of Completion is uploaded, cap cumulative SOA Amounts at Total Project Cost less the rounded Retention Amount. Without retention or with an uploaded certificate the cap is Total Project Cost. A filename alone cannot release retention. Display the cap and available amount. At the retention cap, activating Add SOA shows a validation banner explaining the Project Plan and Certificate of Completion requirements without adding a row. Disable Add SOA when the full cost is billed. Allow existing rows to be corrected, and reject amounts above the balance available after other rows with the validation banner. An entirely blank set of SOA rows is treated as no billing. The **SOA File** column holds the statement, and **CV** holds the check voucher or proof of payment. Previously stored statement attachments linked to the SOA remain available. Gateway Paid must be less than or equal to the SOA Amount on the same row. The form restores the last valid value when an edit would break that limit. SOA File and CV accept PDF, PNG and JPEG files up to 10 MB and keep the previous attachment when an invalid replacement is selected. Progress billing can occur during construction. For a cumulative statement enter only the increment. The **Statement of Accounts** shows the awarded **Total Project Cost** above the table and a **Total** row for SOA Amount, Gateway Paid and Outstanding. **Not Yet Billed** is collapsed by default and equals Total Project Cost minus total SOA Amount. **Remaining Project Balance** equals Total Project Cost minus total Gateway Paid. The section displays a dash for Total Project Cost and both balances while the project cost is unset. An SOA can receive instalments. One voucher can cover several SOAs of the same contractor on the same project, allocating the payment across them and counting the payment once. After certificate acceptance, the final statement may have zero newly billed. Outstanding amounts remain on their original SOAs.

## Review (site overview)

Recommended contents for review: show the saved site information, document and milestone status, and any prerequisites blocking a specific action. Link back to the section that owns the item. For example, Billing can show that final billing is waiting for Gateway acceptance and link to the Certificate of Completion within Project Plan & Billing. Review introduces no site-wide completion or approval gate.

## Handoffs and open decisions

When DND uploads or replaces a Lease Contract, Tax Declaration, Real Property Tax (RPT) Document, Building Permit or Occupancy Permit, each active Permits & Licenses account receives one bell notification per save. The alert names the uploaded prerequisites and dealership and opens that site's Compliance checklist. Ordinary edits and filename-only entries do not trigger a receipt. The existing DND document notification and Permits & Licenses feature settings govern delivery.

The lease contract, tax declaration, RPT document, building permit and occupancy permit feed the business permit checklist. Permits & Licenses can collect other requirements in parallel. Starting the business permit application requires every applicable green item to be complete and each permitted exception resolved. Sales Support reuses the DND site address. See the system baseline for permit address comparisons, document access and downstream submission rules.

Confirm whether company-owned sites are in scope and whether the company package must go to the distributor that received the business plan. The initial defaults are network-wide DND coverage and one contractor award per project. Neither formal acceptance of the package before agreement issuance nor return delivery of the executed agreement has been confirmed. The milestone for designating the dealership itself distributor-approved also remains open.

## DND dashboard

The dashboard uses saved dealer entries, current lease terms and the officer’s session draft when present. All Activity opens the full activity list for the current search and region. Dealer Development and Deadline Tracker filter Recent Activity. Document request opens the Dealer Development list within the same search and region.

Recent Activity shows the dealer status in the activity details and the update date and time in a separate Last Updated column. Submit Documents and Receive Documents use their corresponding send and download icons.

- **Dealer Development** shows In Progress and Completed. Entries awaiting final confirmation are available through the card title, which opens all dealer development activity.
- **Deadline Tracker** shows Lease End Date and Project End Date. Lease follow-ups use the six-month reminder window and include expired terms awaiting action. A recorded End decision closes the follow-up. Project follow-ups use the latest saved target, including overdue dates and targets within two calendar months, until the actual Project End Date is recorded. The queue shows the relevant deadline and links to the working section.
- **Document request** shows **Dealer development (Sent)** for saved dealerships with both prerequisite uploads confirmed and missing documents from BIR or Permits & Licenses, and **Business Permit (Received)** for saved DND proposals with missing DND-owned files in the Compliance checklist. Each dashboard count represents affected dealerships. The dashboard shows Received requests from Permits & Licenses and Sent Requests to Permits & Licenses and BIR. Each card also shows Completed: count a dealership once when it has at least one applicable request in that direction and every requested file in that direction meets its requirement. Each substat opens the list filtered for its request type or completed direction. Counts reflect current evidence and may decrease if a file becomes unavailable.

Dealer Development rows show Dealer Information, Dealer Documents, Lease Details, and Project Plan. Renewal progress uses Not Started, In Progress and Completed. Deadlines use the compliance timezone and an expiry remains valid through its end date.

## Verification scenarios

- Create a proposed site using only the dealer name and applicant company. Open Lease Details or Project Plan & Billing while distributor work is pending. Check satellite parent rules and owner handover.
- Exercise revision, unchanged approved plans, award receipt while the final plan upload is pending, exact-version sharing, corrected financial statements and distributor isolation.
- Check mid-year rent escalation, reminders during pending renewal, term history and reminder reassignment when an owner is inactive.
- Check single-bid award, construction start prerequisites, revised targets, turnover with an outstanding occupancy permit, instalments, voucher allocations and final billing after certificate acceptance.

### DND Create / Edit Dealer lifecycle

Show Dealer Development in the top bar and the dealer name (or Create Dealer) above the form, alongside the saved reference and save action. Use the Permits split layout with four navigable cards in order: Dealer Information, Dealer Documents, Lease Details, and Project Plan. Each company document has its own heading, with a status field underneath. Pending fields name the responsible team. Available fields offer preview and download actions. BIR uploads the Financial Statement. Permits & Licenses uploads the VAT Registration, SEC Registration, and General Information Sheet. Company file notifications open the applicable files inside Dealer Documents.

The Lease Details and Project Plan lifecycle cards show **Validity** on the right. Show a dash until both dates form a valid range. Update the countdown as the dates change, using the Lease End Date or the actual Project End Date and the same display rules as the Permits validity column.

On desktop, the Dealer Development create and edit workspace places the form and lifecycle rail side by side when there is room for both. Drag the divider or focus it and use the left and right arrow keys to resize the panels within their minimum widths. The browser remembers the split for the signed-in account across refreshes and dealer records.

Record the dealership's Site Address in Lease Details. Dealer Information can be completed before the Site Address is entered. Sales Support uses the saved Lease Details address for the LTO application and renewal of DND dealers.

The lease decision records a proposed new end date for renewal or extension. An extension can be entered as whole calendar months from the current expiry, or as an exact later end date. Keep the month count blank when the selected date does not equal a whole-month anniversary. The current signed lease dates and reminders remain based on the current term until the replacement term is saved with its signed contract.

Each DND section has inline Edit, Cancel, and Save actions. Not Started and Pending sections accept input directly, including after a partial save or reopening a draft. Only a saved, Completed section starts in view mode. Saved values can be reviewed, including file previews, before editing. Save partial changes explicitly with the section's Save or Save Changes action. If saving fails, keep the current changes available for correction and retry. Cancel restores the last saved values. Validation keeps the editor open. Completing a dealer still requires the server-confirmed final save and confirmation.

Draft section saves preserve newer changes in the other sections. If the section changed since the officer opened or last saved it, inform the officer and keep their edits available for review. The completed entry editor checks all sections when saving its combined form.

Once both uploaded files and confirmations are saved, GW-CMS creates inbox requests for active BIR and Permits & Licenses accounts for their outstanding documents. The answer to Part E does not affect requests. Requests clear when either required file or confirmation is removed or the requested documents are available. Repeated saves preserve the read status for unchanged requests.
System Administrators can permanently delete saved Dealer Development applications individually or in a confirmed batch. Select all applies to the filtered directory. Deletion removes the selected sites and linked leases, project plans, permits, Business Permit submissions, and LTO applications. It removes private uploads owned by those workflows when no retained record references them. Other dealer sites, standalone LTO drafts, shared company documents, and audit history are preserved. Each deletion is audited.

When an officer follows a page navigation with unsaved changes, show Discard Changes and Save Changes. The close button returns to the form. Save exits only after the server accepts the changes. Refresh, tab closure, and browser history navigation use the browser’s unsaved-changes warning.

## DND manual notification reads

On a dealer record or in the Documents folder, acknowledge an unread company upload only after each exact file ID has been at least half visible for one continuous second in a visible tab or explicitly selected for preview or download. Accumulate views within the open page. Match lease reminders to the same dealer and displayed saved expiry. Refresh eligible reads with the bell, including items outside its ten most recent results. Never acknowledge a replacement against a stale row. Preserve explicit bell actions and workflow completion independently.

DND officers can page through the full notification history in groups of 50. Viewing a history page does not mark its items as read.

### Dealer workspace safeguards

Only system administrators see recent application audit events below the lifecycle checklist. Show the actor, action and local time for the selected application. Confirm discard of dirty edits and flag existing billing when changing awards. Keep editing actions visible while scrolling. Show building permit expiry alongside existing lease and project indicators. Flag outstanding department requests after the configured response interval using recorded request timestamps.
