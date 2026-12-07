# SPEC-005: Sales Support Workspace

## Status

Initial account and workspace increment.

## Summary

Sales Support signs in to a dedicated dashboard for **New LTO Application** and **LTO Renewal** activity. The dashboard follows the DND layout with summary cards, activity type filters, and Recent Activity. The sidebar links to **LTO Accreditation**, **LTO Renewal**, **Notifications**, and **My Profile**.

## Roles & Authorization

- System Administrators provision Sales Support accounts through User Management. An environment-configured bootstrap account can also be seeded. The existing demo picker can expose that account on a local installation with demo picking enabled.
- Only active Sales Support users who have satisfied the account password requirement can open the LTO workspace. `CMS_SALES_SUPPORT_ENABLED` controls access to the dashboard and LTO pages. Notifications and profile remain available under the standard account routes.
- This increment grants no access to DND, Permits & Licenses, or Inventory records. Future cross-department access follows SPEC-001 §5 and the relevant module authorization rules.

## Workflow & State Transitions

The LTO Accreditation menu opens the New LTO Applications list. A dealership appears as Not started as soon as DND has saved an approved Business Plan upload. Select the dealership reference to start its checklist or resume a saved draft. Search matches the reference, dealership, or company. Filters cover company, current stage, and status. The current stage is the first incomplete section in checklist order. The draft is In progress until all sections are saved and Ready when preparation is complete.

The direct URL `/sales-support/lto-application/create` opens a DND dealer picker when eligible dealers are available and returns to the application list with a warning toast otherwise. A dealer is eligible after DND marks its Business Plan Approved and the associated upload is present in private storage. Sales Support can open the checklist for an eligible dealer, and the server checks eligibility again when saving the first requirement. The application uses the DND reference and shows current dealer, company, and site address information. The application row opens the same checklist with its saved requirements. The LTO Renewal page lists sites whose recorded LTO accreditation has expired or expires within the next 60 calendar days, including today and day 60. The list uses the recorded expiry date and puts the earliest expiry first. The registration endpoint supports recording prior accreditation for an existing site without a DND application. Completing New Application preparation alone does not establish an issued accreditation.

## Data Model & Migrations

The account uses the existing `users.system_role` string column with the `sales_support` role. Private New Application drafts use lto_draft_items, keyed by user, application reference, and requirement. Each row records a revision, form fields and private attachment metadata.

## UI & Design System

Use the authenticated Gateway shell and the DND dashboard's shared summary cards and Recent Activity table. The two workflow types use the same wording in the dashboard filters and corresponding pages. Preserve the shell's responsive navigation and account controls.

## Verification Checklist

- Provision and sign in as Sales Support. Confirm dashboard type filters and the role-specific navigation.
- Open both LTO pages and check their different requirements. Verify guest, other-role, temporary-password and disabled-feature behavior.
- Open the shared Notifications and My Profile pages and verify desktop and mobile navigation.

## New Application document draft

### Printable Application Form

- Export Printable PDF validates the application fields and the affiant's residential address. It capitalizes the text values except the email address, centers them in the original two-page US Legal template, and opens the shared document preview for printing or downloading. Generation leaves the checklist status and signed file unchanged.
- The PDF always marks Dealer, Car, UV, SUV, Mayor’s Permit / Business Permit, Display Center, and BIR-approved sales invoice. Reuse the representative, company name, and business address on the affidavit, with a separate field for the affiant's residence. Leave signature, oath, and notary entries blank.
- Upload Signed & Notarized Form opens a separate dialog beside export. It requires the document and confirmation that it is signed and notarized. Printable fields are optional for this upload. A successful upload completes the Application Form requirement. Existing signed drafts and their files remain readable.

Sales Support can prepare one private draft per DND dealer reference per user. A draft that already has saved requirements remains accessible if DND changes the Business Plan status or upload. Earlier standalone drafts remain accessible under their original reference. Secretary’s Certificate & IDs, Business Permit, and Photos each have one Save & Upload button. It saves selected files independently even when other requirements in that panel are missing. The panel stays In progress until all its required files are saved. MAIRDOE saves its fields. Uploading a signed form preserves any previously saved printable fields. Showroom evidence accepts multiple images. Files and draft fields persist across sessions for the owner. A stale edit must preserve the newer saved version.

An ordinary checklist panel stays editable until all its requirements are saved. A completed panel opens read-only with one Edit action. Editing exposes one Save & Upload action for document panels or Save for MAIRDOE. Staged and saved files use the DND attached-file control with preview, Replace and remove. Saving a removal reopens the requirement when its last file is removed. Each showroom image has its own preview.

Switching panels, including through the lifecycle checklist, autosaves staged checklist changes. Following a same-tab link or submitting an outside form with pending changes offers the DND save-or-discard dialog. A failed save retains the selection for retry and prevents a save-and-leave exit. Reloading or closing the browser uses its unsaved-changes warning. Printable form export and the separate confirmed signed upload keep their own actions. Completing Photos finishes preparation when all seven sections are complete. This increment does not submit to LTO or issue accreditation.
