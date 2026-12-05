# SPEC-007 — System Admin Areas & Branches

## Status

Implemented.

## Summary

Add **Areas & Branches** to the System Admin sidebar using the existing GW-CMS directory. Use GW-IRMS organization records as the reference for areas, branches and brands. Show branches under the regions already defined in GW-CMS.

## Access and data

- Keep the directory and its existing management actions restricted to active System Administrators.
- Use the existing GW-CMS records. The local directories match by code across 5 areas, 105 branches, 18 brands and 103 branch-brand assignments. Preserve record IDs, assignments and the existing schema.
- Keep regional grouping in the directory. Resolve configured regions from the branch area and use the existing city mapping for broad legacy areas. Show branches without a mapped region under their stored area.

## Interface

- Keep the sidebar item selected on the directory and branch detail and edit pages.
- Group filtered results in both directory layouts. Use the configured region order and put other areas after it. Keep branch names alphabetized within each group. Omit empty groups.
- Reuse the existing filters, layout controls, tables, branch actions and dialogs.

## Verification

- Read-only checks confirmed local GW-CMS and GW-IRMS record parity. The current branches occupy eight display regions. NCR District 3 has no branches in the source roster.
- Browser checks passed in both layouts, including sidebar selection on detail and edit pages, region filtering, empty results, and keyboard access at 320px.
- The full Laravel suite passed with 219 tests and 3,040 assertions. The frontend build passed.
