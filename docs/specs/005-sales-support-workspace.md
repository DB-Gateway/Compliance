# SPEC-005: Sales Support Workspace

## Status

Initial account and workspace increment.

## Summary

Sales Support signs in to a dedicated dashboard for **New LTO Application** and **LTO Renewal** activity. The dashboard follows the DND layout with summary cards, activity type filters, and Recent Activity. The sidebar links to **LTO Accreditation**, **LTO Renewal**, **Documents**, **Notifications**, and **My Profile**.

## Roles & Authorization

- System Administrators provision Sales Support accounts through User Management. An environment-configured bootstrap account can also be seeded. The existing demo picker can expose that account on a local installation with demo picking enabled.
- Only active Sales Support users who have satisfied the account password requirement can open the workspace. `CMS_SALES_SUPPORT_ENABLED` controls access to the dashboard, LTO pages, and Documents. Notifications and profile remain available under the standard account routes.
- Sales Support accesses DND dealer and Permits data through the existing LTO handoffs. Changes to cross-department access follow SPEC-001 §5 and the relevant module authorization rules.

## Workflow & State Transitions

The LTO Application menu opens the application list. A dealership appears as Not started once DND has uploaded and confirmed the Notice of Award. Once the Permits & Licenses compliance checklist unlocks the Business Permit, the outstanding Business Permit CTC and receipt appear as Business Permit for LTO (Sent) in Sales Support and Business Permit for LTO (Received) in Permits & Licenses. If the checklist becomes incomplete, the request is hidden until it is unlocked again. Select the dealership reference to start its checklist or resume a saved draft. Search matches the reference, dealership, or company. Filters cover dealer, company, current stage, status, and progress. The list sorts by Last Updated, newest first by default, with a header control to reverse the order across all filtered pages. The current stage is the first incomplete section in checklist order. The draft is In progress until all sections are saved and Ready when preparation is complete.

The New LTO Application lifecycle shows 98% when all five preparation sections are complete and the final accreditation document is awaiting save. It reaches 100% when Sales Support saves that document.

The application form offers an authorized-representative preset for Corazon G. Ortega and lets a Sales Support user save additional presets for their account. Selecting a preset fills the representative, designation, and residential address; the values remain editable on the form. Uploaded application and renewal documents use the Dealer Development document controls and display the recorded upload time, or the stored file's modification time for older uploads.

The LTO Application accreditation panel shows Document History under the certificate upload. Replacing a certificate records its filename and validity end date. The history labels previous uploads Superseded or Expired using the Manila date and updates after save. Updating the validity date without uploading a replacement leaves history as recorded.

The Sales Support dashboard links the LTO Application and LTO Renewal cards to their respective lists. Each card counts Pending and Completed records using the same rules as the list’s Progress filter. An application is Completed after the final accreditation file is saved. A renewal is Completed when its lifecycle reports the final accreditation step complete. An active accreditation is available for renewal before the expiry alert window and is included in the renewal counts.

The Deadline Tracker card displays Expiring and Expired accreditation counts, each linking to the corresponding renewal list filter.

The Receive Documents card counts open Business Permit requests to Permits & Licenses and explicitly notified unsold-unit requests to Inventory. Completed counts each dealership once when all its applicable current requests are complete. Pending and Completed substats filter Recent Activity to their matching document work items; a missing file reopens the corresponding request. Inventory requests follow the currently displayed renewal cycle.

The LTO Renewal list filters by dealer and displays the same expiry labels in its Status filter and column. Up to date covers dates beyond the 60-day alert window. Expiring Soon includes today through day 60. Expired covers dates before today.

When dealer operational status is enabled, the daily scheduler sends active Sales Support accounts one LTO expiry notification per accreditation and recorded expiry date once it enters the 60-day window, including already expired accreditations. This notification continues when a dealer is closed. A changed expiry date can produce a new notification for the new term.

The Applications and Renewals lists and the dashboard's Recent Activity show 25 rows per page. Filter changes start on page one, and page links preserve the active filters.

The direct URL `/sales-support/lto-application/create` opens a DND dealer picker when eligible dealers are available and returns to the application list with a warning toast otherwise. A dealer is eligible after DND uploads and confirms the Notice of Award. The approved Business Plan and confirmed award uploads must be present in private storage. Sales Support can open the checklist for an eligible dealer, and the server checks eligibility again when saving the first requirement. The application uses the DND reference and shows current dealer, company, and site address information. The application row opens the same checklist with its saved requirements. The LTO Renewal page lists recorded LTO accreditations. Sales Support can open and save a renewal before the 60-day alert window. Started renewals appear in dashboard activity, while the expiry alert counts still use the 60-day window. The list uses the recorded expiry date and puts the earliest expiry first. The registration endpoint supports recording prior accreditation for an existing site without a DND application. Completing New Application preparation alone does not establish an issued accreditation.

For DND dealers, the LTO application and renewal checklists and printable forms use the saved **Site Address** from DND Lease Details. The address stays blank until DND saves it. Renewals for existing operating sites use their recorded site reference address, with the registered company address as a fallback.

## Data Model & Migrations

The account uses the existing `users.system_role` string column with the `sales_support` role. Private New Application drafts use lto_draft_items, keyed by user, application reference, and requirement. Each row records a revision, form fields and private attachment metadata.

## UI & Design System

The desktop LTO application and renewal forms have a resizable divider beside the lifecycle rail. The browser saves one split for the signed-in account across both forms and their records.

Use the authenticated Gateway shell and the DND dashboard's shared summary cards and Recent Activity table. The two workflow types use the same wording in the dashboard filters and corresponding pages. Preserve the shell's responsive navigation and account controls.

The LTO Application and Renewal checklists use the Permits & Licenses desktop rail width and validity column. LTO Accreditation shows a dash until its certificate and validity date are saved, then shows the remaining validity and the saved date on hover. Each renewal cycle shows its own certificate validity. Completed renewal history shows the date with the archived certificate.

An issued renewal stays completed when the current municipal permit changes or expires. Its Business Permit evidence comes from the renewal’s archive when available. Certificate corrections on the latest eligible issued cycle use that cycle’s recorded issuance and still require an available certificate. A new cycle checks current prerequisites before issuance.

## Company Documents

The read-only Sales Support directory uses the same company records, company folder names, Grid/List control, and preview dialog as Permits & Licenses. Each company has a direct folder URL, including companies that have no files for the signed-in user.

Company folders group the signed-in user's saved LTO Application and LTO Renewal attachments by checklist type, including uploaded accreditation certificates. Applications resolve through the dealer's site and renewals through the accreditation's site. Standalone drafts without a site remain available through their original application workflow. The folder also shows the business permit CTC and receipt already available through Sales Support's LTO checklists for that company's eligible or started applications and recorded accreditations.

Company folders show 25 files per page in Grid and List. Search and category filters apply to the whole folder and start on the first results page. Changing the layout keeps the current file page.

Both pages use the Sales Support feature gate and account middleware. File actions use the existing checklist and permit handoff endpoints, including the draft owner's revision check. Other corporate documents and department files require a separate sharing decision. Attachment updates continue through their owning workflow.

## Verification Checklist

- The LTO Application and LTO Renewal tables show Dealer Status independently of LTO progress. **Export Report** downloads the selected rows on the current page as CSV, including their references.

- Provision and sign in as Sales Support. Confirm dashboard type filters and the role-specific navigation.
- At desktop width, open all five company folders from Documents. Check the breadcrumb, search, persistent Grid/List view, empty folders, and authorized preview and download.
- Verify that other users' LTO attachments and unrelated department files are absent and that existing role and file checks still apply.
- Open both LTO pages and check their different requirements. Verify guest, other-role, temporary-password and disabled-feature behavior.
- Open the shared Notifications and My Profile pages and verify desktop and mobile navigation.

## New Application document draft

### Printable Application Form

- Export Printable PDF validates the application fields and the affiant's residential address. It capitalizes the text values except the email address, centers them in the original two-page US Legal template, and opens the shared document preview for printing or downloading. Generation leaves the checklist status and signed file unchanged.
- The PDF always marks Dealer, Car, UV, SUV, Mayor’s Permit / Business Permit, Display Center, and BIR-approved sales invoice. Reuse the representative, company name, and business address on the affidavit, with a separate field for the affiant's residence. Leave signature, oath, and notary entries blank.
- Upload Signed & Notarized Form opens a separate dialog beside export. It requires the document and confirmation that it is signed and notarized. Printable fields are optional for this upload. A successful upload completes the Application Form requirement. Existing signed drafts and their files remain readable.

Renewal signed uploads use the same verification and manual approval flow as new applications. The renewal export includes its own form marker and printable fields. On a match, the upload fills the renewal form from the document and retains the dealership’s recorded business name and address. Unreadable or mismatched uploads require explicit manual approval before saving.

The Renewal Application Form exports Form No. 03 and its Affidavit of Compliance through the same preview. The business name and address come from the recorded site. The entered designation appears on both pages, including in the affidavit’s statement of the representative’s role. The export uses the saved form date or the current local compliance date when none is saved. The export marks Dealer, Car, UV, and SUV. Under General Requirements, it checks the Mayor’s Permit, notarized Affidavit of Compliance, and annual estimate and inventory rows. The sub-dealer and miscellaneous requirements, signatures, and notarization lines remain blank.

The final LTO Accreditation panel shows the current accreditation number as read-only alongside the new validity date and renewed certificate upload. Printing and uploading the signed renewal form are available independently of this panel. Sales Support can save the renewed certificate and its validity after all four prerequisite sections are complete, including the current Business Permit CTC and receipt. The server checks the same prerequisites on every final panel save. Saving updates the recorded expiry, retains the prior expiry with the renewal record and in the audit trail, and keeps the original application evidence. Corrections to the original application after renewal affect its own evidence and never replace the effective renewal. Renewal checklist uploads and Inventory tasks belong to one cycle. The next cycle starts with a fresh checklist when the effective accreditation reaches the notice window, or earlier when Sales Support opens and saves the next renewal. Prior-cycle evidence remains available in renewal history. The renewal list uses the New LTO Applications progress design and shows the five renewal lifecycle steps in order. Its saved progress also feeds the dashboard. The final accreditation step shows Locked until all four prerequisite sections are complete.

Sales Support can prepare one private draft per DND dealer reference per user. A draft that already has saved requirements remains accessible if DND changes the Business Plan status or upload. Earlier standalone drafts remain accessible under their original reference. The application combines the Secretary’s Certificate, both IDs, Invoice and Inspection Certificate in one Documents & IDs panel and lifecycle step. Documents & IDs and Photos each have one Save & Upload button. It saves selected files independently even when other requirements in that panel are missing. The panel stays In progress until all its required files are saved. The MAIRDOE panel shows and saves the account number. Saving that number preserves any creation date recorded on an earlier draft. Uploading a signed form preserves any previously saved printable fields. Showroom evidence accepts multiple images. Files and draft fields persist across sessions for the owner. A stale edit must preserve the newer saved version.

The Business Permit panel uses the DND department-owned document rows. The CTC and receipt show “Waiting for Permits & Licenses Team to upload” when they have no file, or a filename with preview, download and the applicable status when available. LTO Accreditation, Secretary’s Certificate & IDs, and Photos use the DND upload and attached-file controls.

An uploaded checklist requirement is complete only while its required file is available in private storage. Missing attachments reopen the requirement and can be reuploaded through the editable checklist. Saving accreditation requires available evidence. A newly completed renewal retains copies of the exact Business Permit CTC and receipt used. The draft owner can access those copies in the corresponding renewal history. Renewals completed before this change do not acquire an evidence snapshot from a later permit.

An ordinary checklist panel stays editable until all its requirements are saved. A completed panel opens read-only with one Edit action. Editing exposes one Save & Upload action for document panels or Save for MAIRDOE. Staged and saved files use the DND attached-file control with preview, Replace and remove. Saving a removal reopens the requirement when its last file is removed. Each showroom image has its own preview.

Switching panels, including through the lifecycle checklist, autosaves staged checklist changes. Following a same-tab link or submitting an outside form with pending changes offers the DND save-or-discard dialog. A failed save retains the selection for retry and prevents a save-and-leave exit. Reloading or closing the browser uses its unsaved-changes warning. Printable form export and the separate confirmed signed upload keep their own actions. Completing Photos finishes preparation when all five sections are complete. This increment does not submit to LTO or issue accreditation.

### Inventory unsold-unit handoff

Eligible renewals appear in the shared Inventory queue. Sales Support can notify Inventory from the renewal checklist. The desktop worksheet uses an A4-sized panel with Save Changes at the top and tinted inputs for the four vehicle columns and signer details. Table placeholders appear in the first row after the last entered vehicle. Each populated row requires a unique chassis number. Name and Designation are required for export. Field errors appear beside the inputs, with toast feedback for validation, save, import, and upload. Inventory can merge an XLSX import by chassis number. Export PDF opens the shared document preview for printing or downloading the supplied legal-size LTO form. Its signature line is completed after export.

Saving or exporting preserves the pending status. Only uploading the signed PDF completes the task, including a signed empty inventory declaration. Completed Inventory tasks show a read-only summary with the total unsold units, submitter, designation, and actions to view and download the signed document. The signed PDF is private and available in its renewal cycle. If a signed PDF is missing from storage, Inventory can upload it again. Restoring an archived PDF preserves its worksheet and original completion details. Sales Support cannot complete renewal while that cycle's signed evidence is unavailable. Inventory requests, completions, and restorations are audited.
