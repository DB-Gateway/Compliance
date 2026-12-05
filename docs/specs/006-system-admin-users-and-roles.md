# SPEC-006 — System Admin Users & Roles

**Status:** Implemented

Add **Users & Roles** to the System Admin sidebar. Open **Users** by default and keep **Roles** directly linkable. Preserve existing detail and edit URLs. Keep the sidebar item selected throughout.

## Roles and access

- Restrict pages, actions and downloads to authenticated, active System Administrators who have completed password setup. Enforce authorization and CSRF protection server-side.
- Assign one built-in role per account: System Administrator, DND, Permits & Licenses, BIR Team, or Sales Support. Support existing shared accounts.
- Default the department from the role. Validate optional area, primary branch and additional branches against organization records. Preserve omitted assignments on edit. Promotion to System Administrator clears area and branch assignments.
- Reuse existing user, assignment, session and audit data. No migration is expected.

## Account actions

| Action | Required behavior |
| --- | --- |
| Create or import | Create Active accounts with unique usernames and temporary passwords. Require a password change at first sign-in. Preserve CSV template, skipped-row details, exports and time-limited credential download. |
| Change role | Confirm the user, current and new roles, assignment changes and sign-in impact. Save together and revoke sessions and remembered access. |
| Suspend | Move Active to Suspended for a temporary hold. Revoke access and block sign-in. |
| Deactivate | Move Active or Suspended to Inactive. Revoke access and retain ownership and history. Remove permanent deletion from the UI and endpoint. |
| Reactivate | Restore Suspended or Inactive to Active. Preserve role and password-change requirements. Require fresh sign-in. |
| Reset password | Confirm the user, issue temporary credentials, invalidate recovery tokens and sessions, and require a password change. Use My Profile for the admin’s own password. |

Block self-demotion, self-suspension and self-deactivation. Preserve one active System Administrator under concurrent changes. Recheck confirmed values under lock, reject stale changes and prevent duplicate transitions. Audit the actor, account, action and changed values. Exclude secrets.

## Interface

Follow [DESIGN.md](../../DESIGN.md). Use short labels. Omit decorative headings, repeated instructions and duplicate success messages. Add explanatory text only for input requirements, consequences or recovery.

| Surface | Design |
| --- | --- |
| Filters | Use the Gateway GET filter toolbar, search and selects. Search name, username, department or role. Combine with creation month, exact role and status. Preserve the query across pagination and return navigation. Filter changes start at page one. Reset clears all filters. |
| Summary cards | On Users, show counts for all, active, suspended and inactive users within the current search, role and month. Selecting a card sets or clears the status filter. On Roles, show built-in roles, roles in use and roles without users. |
| Users table | Use the shared paginated table. Show name and username together, role, area, primary branch, labeled status, password setup and applicable row actions. Offer **Create User** for an empty directory and **Clear filters** for zero matches. |
| Roles table | Show each role’s effective workspaces, main actions and total users across all statuses. **View users** opens the exact role filter. Verify descriptions against route guards, workflow rules and feature gates. |
| Modals | Keep **Create User** primary and **Import CSV** secondary. Reuse the existing drawers. Preserve non-secret inputs and focus the first invalid field. For role changes, show **Current role → New role**. Confirm status changes and resets with the account name, consequence and action verb. Cancel preserves unsaved edits. |
| Feedback | Use one shared toast after success. Keep actionable errors, credentials and import details in persistent panels. Disable duplicate submissions and announce pending saves or filter refreshes. |
| Accessibility | Use labeled cells that stack at 640px and below. Keep filters and actions reachable at 320px. Support keyboard navigation, visible focus, modal focus containment, Escape and focus return. |

## Parallel implementation

Agree on routes, filter parameters, transition inputs and validation responses first. Prefer `gpt-6.2-sol` for all three parallel subagents. Give each a fresh context with this spec, its owned files and the shared contracts.

1. **Account workflows** (high reasoning) — authorization, concurrent transitions, session revocation, audit and account tests.
2. **Directory and catalog** (medium reasoning) — filters, role descriptions, counts and query tests.
3. **Admin interface** (medium reasoning) — navigation, Blade components, interactions and UI tests.

Start functional changes with failing tests. Coordinate shared controller edits. The lead integrates and verifies the combined workflow.

## Verification

- [x] Check admin navigation, direct URLs, downloads, forbidden mutations and workspace restrictions for all five roles.
- [x] Test creation, import, credential handoff, exports, first sign-in and password resets.
- [x] Verify combined filters, pagination, empty states and catalog counts against filtered totals.
- [x] Test transitions, revoked sessions, reactivation, stale and duplicate requests, self-protection, concurrent last-admin protection, deletion retirement and audit history.
- [x] Exercise drawers, confirmations, cancellation, validation, focus and toasts on desktop and narrow screens.
- [x] Run focused tests, the full Laravel suite on in-memory SQLite, the frontend build and relevant JavaScript tests.

Concurrency coverage exercises stale requests, revoked administrators and the last-admin guard on SQLite. Simultaneous MySQL transactions remain unverified.
