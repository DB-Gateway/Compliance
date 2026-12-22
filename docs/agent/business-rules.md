# GW-CMS Business Rules

This document records **active baseline rules** and marks **pending compliance business rules** to be finalized before activating remaining compliance modules.

---

## 1. Active Baseline Rules

### 1.1 Accounts & Roles
- Accounts sign in with a unique lowercase `username` (`3–40` chars, `[a-z0-9][a-z0-9._-]*`).
- Active roles currently enabled:
  - `system_admin` — **System Administrator** (full access to all areas, branches, user management, master data, audit logs, system settings, Permits & Licenses oversight, and transactional database reset).
  - `dnd` — **DND (Dealers Network Development)** (access to Compliance Dashboard, Compliance Hub, Dealer Development, Dealer Network directory, read/download access to corporate VAT/SEC/GIS files, Notifications, and Profile; denied `/admin/*` and Permits & Licenses management routes with HTTP 403).
  - `permits_licenses` — **Permits & Licenses** (network-wide access to the Permits & Licenses Dashboard, Corporate Documents repository for VAT Form 2303 / SEC / GIS, Site Permits & Green Prerequisite Gate, Permit Address Verification, Business Permit Applications, Notifications, and Profile; denied `/admin/*` and `/dnd/*` with HTTP 403).
- `users.system_role` is stored as `string(50)` (not SQL `ENUM`) so additional compliance roles can be introduced later without schema migrations.

### 1.2 Account Provisioning Policy (Admin-Only)
- Public self-registration (`/register`) is removed per `SPEC-001` §2.
- Accounts are created exclusively by System Administrators via User Management (single create or CSV import) or via bootstrap code seeders (`AdminUserSeeder`, `DndUserSeeder`, `PermitsLicensesUserSeeder`).
- Every account holds exactly one `system_role`.

### 1.3 Account Security & Lifecycle
- Inactive or suspended accounts cannot log in and are immediately logged out on their next request by `EnsureAccountIsActive`.
- Admin-created accounts and admin password resets generate a 12-character temporary password and set `must_change_password = true`, forcing a password change on first login before accessing the app shell.
- Password changes and resets revoke other active sessions (`UserSessionRevoker`).
- The last active System Administrator cannot be demoted, deactivated, suspended, or deleted, including through profile deletion. Another active administrator must remain.
- Administrative account creation, imports, edits, password resets, and deletions record the actor and safe before/after account values in the same database transaction. Passwords, password hashes, and remember tokens are excluded. Self-deletions retain the username in the audit description even after the actor's foreign key is cleared.
- CSV imports skip rows with excess columns, unknown area or primary branch codes, or a primary branch outside the specified area. The import summary identifies skipped rows and valid rows continue to import. Leaving area and branch codes blank creates a network-wide account.
- CSV imports generate a unique temporary password for each new account. The import summary provides a 15-minute credentials download in the importing browser session. Accounts still using legacy shared import credentials require an individual password reset.
- Administrators change their own password in My Profile. The administrative reset action is for other accounts.
- Recovery email can be set from User Management. Self-service reset email requires a delivery-capable mailer.
- Moving a branch updates the assigned area of its primary users. Branch deletion is blocked while any primary or additional assignment exists.
- Branch edits preserve contact details omitted from the submitted form; explicitly submitted empty values clear the corresponding details.
- System Admin menu → Reset Data starts with an unchecked list of reset categories. The administrator can select individual categories or use Select all and Clear all. After password verification, the review dialog lists the selected categories and submits a single-use confirmation valid for five minutes. The session binds the confirmation to the reviewed categories.
- Reset Data works by account workspace across all users. Dealer Development removes applications, shared leases and their signed-term history and documents, projects, DND uploads and Documents Directory storage items and files. Legacy company folder names remain. Permits & Licenses removes permit decisions, permits, submissions, reminders and evidence. Shared site records remain while another workspace needs them, including when a site is linked to a lease owned by another site. Company Documents, Notifications & Reminders and Legacy Files remain separate. Accounts, companies, organization data, reference sequences and audit history are protected.
- Selected record deletions and an audit entry listing the categories commit together. File cleanup uses a saved list of affected paths and preserves files referenced by retained records. Pending cleanup for an earlier reset is retried before another reset can start.
- System Administrators can clear Audit Logs. The administrator chooses all eligible entries or a retention period of 1, 3, 6, or 12 months, verifies their password, and reviews the scope and eligible entry count before confirming. For month-based cleanup the cutoff is midnight in the operational time zone on the date that many months ago. Month-based cleanup retains entries at or after the cutoff and entries without a date. Database reset and audit cleanup events are retained for recovery and accountability. The five-minute, single-use confirmation is bound to the reviewed scope and highest eligible log ID. Deletion and its audit entry commit together.
- LTO (Sales Support) clears accreditations, all drafts including standalone drafts, renewal snapshots and uploads. Inventory independently clears tasks, worksheets and signed PDFs. Block an LTO reset with outstanding or completed Inventory tasks unless Inventory is selected. Block a Dealer Development reset with linked application drafts unless LTO is selected. Never silently expand the reviewed scope.
- Dealer Operations selects all four workspaces. Select all also removes company documents, notifications and legacy data. Delete unreferenced files in the selected upload folders and preserve evidence used by retained records.

### 1.4 Permits & Licenses Compliance Rules (`SPEC-003`)
- Controlled by `compliance.features.permits_licenses` (`CMS_PERMITS_LICENSES_ENABLED`, default `true`) via `EnsureComplianceFeature` middleware.
- Corporate documents (`vat_2303`, `sec_registration`, `gis`) are maintained per legal company with version history on private `local` storage (`compliance-evidence/...`); DND and System Administrators have read/download access.
- Site-location permits compare printed permit addresses verbatim against the site's lease reference address: spacing-only differences produce a nonblocking notice, an omitted 4-digit postal code produces a nonblocking warning, and material discrepancies hold the item `Pending` until any active Permits & Licenses user (or System Admin) confirms same-site with a recorded reason or uploads a corrected permit.
- Starting a Business Permit application requires every applicable green prerequisite to be valid and address-cleared, and every permitted exception explicitly marked `Not applicable` with a recorded reason; blank items block starting. Lease Contract, Tax Declaration, RPT, and BFP FSIC are never waivable (leased sites in v1).
- Submissions re-verify live document validity (blocking submission while retaining the application if an item expired during preparation) and store immutable snapshots including LGU resubmission history. Issued permits default expiry to December 31 of the permit year unless a differing printed expiry date is explicitly confirmed; Receipt and CTC are tracked separately to govern LTO readiness.
- Daily scheduled command `compliance:dispatch-permit-reminders` (`Asia/Manila`) sends deduplicated in-app notifications (2-month prompt for BFP, Sanitary, DTI, CGLI, Performance Bond, and Business Permit; 6-month initial + 2-month follow-up for PCO Accreditation) to all active Permits & Licenses accounts.

---

## 2. Pending Business Rules (Set Up for Later)

> Remaining compliance modules stay gated off in `config/compliance.php` (`compliance.features.*`) until stakeholder rules are approved.

### 2.1 Additional Compliance Roles & Access Scopes *(Pending)*
- Provision remaining `SPEC-001` roles: BIR, Sales Support, Inventory, and Distributor (plus deferred Operations and Brand Head).
- Finalize company-owned site ownership proof and address substitution rules.

### 2.2 Compliance Audits & Checklists *(Pending)*
- Define audit categories, checklist templates, scoring/weighting rules, compliance ratings, and review cadences (monthly/quarterly/annual).

### 2.3 Findings, Corrective Actions (CAPA) & Approval Workflows *(Pending)*
- Define the exact state machine and approval transitions.

### 2.4 Reporting, Exports & Data Retention *(Pending)*
- Define official compliance scorecard/report PDF or spreadsheet formats, LTO exact-template mappings, and retention rules.
