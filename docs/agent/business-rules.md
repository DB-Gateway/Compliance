# GW-CMS Business Rules

This document records **active baseline shell rules** and marks **pending compliance business rules** to be finalized before activating compliance modules.

---

## 1. Active Baseline Rules (Implemented in Shell)

### 1.1 Accounts & Roles
- Accounts sign in with a unique lowercase `username` (`3–40` chars, `[a-z0-9][a-z0-9._-]*`).
- Active roles currently enabled:
  - `system_admin` — **System Administrator** (full access to all areas, branches, user management, master data, audit logs, system settings, and transactional database reset).
  - `dnd` — **DND (Dealers Network Development)** (access to Compliance Dashboard, Compliance Hub, Dealer Network directory, Notifications, and Profile; denied `/admin/*` with HTTP 403).
- `users.system_role` is stored as `string(50)` (not SQL `ENUM`) so additional compliance roles can be introduced later without schema migrations.

### 1.2 Sign-Up Shell Rules (`config/compliance.php`)
- Controlled by `compliance.registration.enabled` (default `true` in shell).
- Self-registration only accepts roles listed in `compliance.registration.allowed_roles` (currently `['dnd']`). Attempts to self-register as `system_admin` are rejected server-side.
- When `compliance.registration.require_approval` is `false` (current shell default), new DND accounts are created `active` and signed in immediately.
- When `compliance.registration.require_approval` is `true`, new accounts are created `inactive` and redirected to login with a pending-approval status notice until activated by a System Administrator.
- Every self-registration records an `audit_logs` entry (`action = user_registered`, `module = Authentication`).

### 1.3 Account Security & Lifecycle
- Inactive or suspended accounts cannot log in and are immediately logged out on their next request by `EnsureAccountIsActive`.
- Admin-created accounts and admin password resets generate a 12-character temporary password and set `must_change_password = true`, forcing a password change on first login before accessing the app shell.
- Password changes and resets revoke other active sessions (`UserSessionRevoker`).
- The last active System Administrator cannot be demoted, deactivated, suspended, or deleted, including through profile deletion. Another active administrator must remain.
- Administrative account creation, imports, edits, password resets, and deletions record the actor and safe before/after account values in the same database transaction. Passwords, password hashes, and remember tokens are excluded. Self-deletions retain the username in the audit description even after the actor's foreign key is cleared.
- CSV imports skip rows with excess columns, unknown area or primary branch codes, or a primary branch outside the specified area. The import summary identifies skipped rows and valid rows continue to import. For DND accounts, a primary branch without an area code supplies its own area, and leaving both codes blank creates a network-wide account.
- CSV imports generate a unique temporary password for each new account. The import summary provides a 15-minute credentials download in the importing browser session. Accounts still using legacy shared import credentials require an individual password reset.
- Administrators change their own password in My Profile. The administrative reset action is for other accounts.
- Recovery email can be set from User Management. Self-service reset email requires a delivery-capable mailer.
- Moving a branch updates the assigned area of its primary users. Branch deletion is blocked while any primary or additional assignment exists.
- Branch edits preserve contact details omitted from the submitted form; explicitly submitted empty values clear the corresponding details.
- Database Reset clears designated compliance files and records the operation while preserving users, master data, and previous audit history.

---

## 2. Pending Business Rules (Set Up for Later)

> All features below are gated off in `config/compliance.php` (`compliance.features.*`) until stakeholder rules are approved.

### 2.1 Additional Compliance Roles & Access Scopes *(Pending)*
- Define whether Dealer/Branch Users, Compliance Officers, Auditors, Area Heads, or Executive Approvers will be added.
- Define branch-level vs. area-level vs. brand-level visibility rules for DND and future roles.

### 2.2 Compliance Audits & Checklists *(Pending)*
- Define audit categories, checklist templates, scoring/weighting rules, compliance ratings, and review cadences (monthly/quarterly/annual).
- Define attachment requirements (allowed MIME types, max file sizes, private disk storage, retention rules).

### 2.3 Findings, Corrective Actions (CAPA) & Approval Workflows *(Pending)*
- Define the exact state machine (e.g., Draft -> Scheduled -> In Progress -> Finding Issued -> Remediation Submitted -> Verified -> Closed).
- Define who can issue findings, submit evidence, request revisions, grant extensions, and close records.

### 2.4 SLA Timelines, Notifications & Escalations *(Pending)*
- Define business-day vs. elapsed-hour SLA calculations (`Asia/Manila`).
- Define notification triggers, recipients, escalation thresholds, and email vs. in-app delivery rules.

### 2.5 Reporting, Exports & Data Retention *(Pending)*
- Define official compliance scorecard/report PDF or spreadsheet formats and digital signature requirements.
- Define audit log coverage, record deletion restrictions, and retention periods before enabling live compliance transactions.
