# GW-CMS Specs Index

Source of truth for intended product behavior and approved technical plans. Use [_template.md](_template.md) for new workflows.

## Spec Table

| ID | Spec | Status | Updated | Notes |
|---|---|---|---|---|
| 001 | [001-compliance-workflows-v0.3.md](001-compliance-workflows-v0.3.md) | In review (baseline) | 2026-12-22 | Core v0.3 requirements baseline (`2026-11-27`) |
| 002 | [002-dnd-workflow.md](002-dnd-workflow.md) | In review | 2026-12-26 | Large (50.8 KB); candidate to split by track when next revised |
| 003 | [003-permits-licenses-workflow.md](003-permits-licenses-workflow.md) | Approved — Implementing | 2026-12-22 | Permits & Licenses account and compliance workflow |
| 004 | [004-company-documents-workspace.md](004-company-documents-workspace.md) | Reviewed (planning complete) | 2026-12-16 | Implementation, verification, and release acceptance pending |
| 005 | [005-sales-support-workspace.md](005-sales-support-workspace.md) | Initial increment | 2026-12-22 | Sales Support workspace |
| 006 | [006-system-admin-users-and-roles.md](006-system-admin-users-and-roles.md) | Implemented | 2026-12-05 | System Admin users and roles |
| 007 | [007-system-admin-areas-and-branches.md](007-system-admin-areas-and-branches.md) | Implemented | 2026-12-05 | System Admin areas and branches |
| 008 | [008-linked-leases.md](008-linked-leases.md) | Paused (plan in review) | 2026-12-21 | Implementation stopped; feature defaults disabled |
| 009 | [009-dnd-document-directory.md](009-dnd-document-directory.md) | No status header | 2026-12-26 | Add standard status header on next edit |
| 010 | [010-permits-document-directory.md](010-permits-document-directory.md) | Implemented — Verified (Tier 3 pending) | 2026-12-26 | Desktop browser walkthrough pending |
| 011 | [011-sales-support-document-directory.md](011-sales-support-document-directory.md) | Implemented — Verified | 2026-12-28 | Automated, Pint, build, and desktop browser verified |
| 012 | [012-dnd-reports.md](012-dnd-reports.md) | Implemented (Tier 3 pending) | 2026-12-29 | Tier 1 & 2 verified; desktop browser walkthrough pending |
| 013 | [013-frontend-component-modernization.md](013-frontend-component-modernization.md) | Implemented — Verified | 2027-01-02 | Sticky Edit/Save/Cancel & core `<x-ui.*>` primitives (Admin Tier 3 needs Admin sign-in) |
| 014 | [014-cross-module-ui-components.md](014-cross-module-ui-components.md) | Draft | 2027-01-02 | Cross-module layout, feedback & form components |
| 015 | [015-shared-frontend-js-helpers.md](015-shared-frontend-js-helpers.md) | Draft | 2027-01-02 | Shared domain-free frontend JS helpers |
| 016 | [016-tablet-layout-and-native-css-polish.md](016-tablet-layout-and-native-css-polish.md) | Draft | 2027-01-02 | Expands scope beyond desktop-only (`AGENTS.md`); requires approval |

## Working Convention

- **Small fix / single-file tweak:** Direct prompt; no new spec file.
- **Medium / multi-file change:** Define acceptance criteria and `Implementation Slices` (files + verify command) before delegating to subagents.
- **Large / cross-module workflow:** Create a new spec from [_template.md](_template.md). After verification, fold settled rule deltas back into canonical docs (`docs/agent/business-rules.md`, `DESIGN.md`, or owning spec) and update this table.
- **Legacy headers:** Backfill `## 1. Status` metadata on `001`–`007` and `009` only when next editing those files.
