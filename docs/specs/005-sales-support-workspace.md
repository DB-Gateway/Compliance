# SPEC-005: Sales Support Workspace

## Status

Initial account and workspace increment.

## Summary

Sales Support signs in to a dedicated dashboard for **New LTO Application** and **LTO Renewal** activity. The dashboard follows the DND layout with summary cards, activity type filters, and Recent Activity. The sidebar links to **LTO Application**, **LTO Renewal**, **Notifications**, and **My Profile**.

## Roles & Authorization

- System Administrators provision Sales Support accounts through User Management. An environment-configured bootstrap account can also be seeded. The existing demo picker can expose that account on a local installation with demo picking enabled.
- Only active Sales Support users who have satisfied the account password requirement can open the LTO workspace. `CMS_SALES_SUPPORT_ENABLED` controls access to the dashboard and LTO pages. Notifications and profile remain available under the standard account routes.
- This increment grants no access to DND, Permits & Licenses, or Inventory records. Future cross-department access follows SPEC-001 §5 and the relevant module authorization rules.

## Workflow & State Transitions

The two LTO menu pages summarize the respective preparation requirements from SPEC-001 §5. This increment establishes navigation and the activity panel's empty states. LTO records and their lifecycle, form exports, document and Inventory handoffs, and workflow-generated alerts are outside this increment.

## Data Model & Migrations

The account uses the existing `users.system_role` string column with the `sales_support` role. No schema changes are needed.

## UI & Design System

Use the authenticated Gateway shell and the DND dashboard's shared summary cards and Recent Activity table. The two workflow types use the same wording in the dashboard filters and corresponding pages. Preserve the shell's responsive navigation and account controls.

## Verification Checklist

- Provision and sign in as Sales Support. Confirm dashboard type filters and the role-specific navigation.
- Open both LTO pages and check their different requirements. Verify guest, other-role, temporary-password and disabled-feature behavior.
- Open the shared Notifications and My Profile pages and verify desktop and mobile navigation.
