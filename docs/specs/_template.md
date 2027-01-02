# SPEC-XXX: <Feature Title>

## 1. Status
Draft | In Review | Approved | Implemented | Verified
- Updated: YYYY-MM-DD
- Updates / Supersedes: <canonical spec or doc path, e.g. `docs/agent/business-rules.md`, `DESIGN.md`, or None>
- Canonical rules merged: Yes | No | N/A

## 2. Summary
- Business problem and purpose.
- Expected outcome.
- Relevant business requirement or source reference.

## 3. Scope
### In Scope
- Functionality included in this implementation.

### Out of Scope
- Functionality and existing behavior that must remain unchanged.

## 4. Business Rules
- BR-001: Define the required business behavior.
- BR-002: Define conditions, restrictions, and exceptions.
- BR-003: Define validation and failure handling.

Do not introduce unapproved business rules or policies.

## 5. Roles & Authorization
- Who can create, view, update, approve, or delete records.
- Area, branch, company, and brand visibility boundaries.
- Record ownership and access restrictions.
- Unauthorized actions and expected responses.

## 6. Workflow & State Transitions
- Initial and terminal states.
- Allowed and prohibited transitions.
- Transition triggers and prerequisites.
- Concurrency and transaction requirements.
- Audit trail requirements.
- Exception and failure handling.

## 7. Data Model & Migrations
- New or modified tables and columns.
- Relationships, foreign keys, indexes, and constraints.
- Existing data compatibility and backfill requirements.
- Migration and rollback safety.

## 8. Dependencies & Impact
- Affected modules, routes, services, and components.
- Downstream consumers of modified data or behavior.
- Existing functionality that must remain compatible.
- External dependencies, if applicable.

## 9. UI & Design System
- Blade views and existing `<x-ui.*>` / `<x-icons.*>` components.
- User interactions and validation feedback.
- Loading, empty, error, and success states.
- Responsive behavior and accessibility requirements.
- Approved prototype reference, if available.
- Mocked interactions or data states requiring production integration.

Follow the existing design system and reusable components.

## 10. Acceptance Criteria
- AC-001: Given [condition], when [action], then [expected outcome].
- AC-002: Given [condition], when [action], then [expected outcome].
- AC-003: Given [invalid condition], when [action], then [expected rejection].

Reference the applicable business rules.

## Implementation Slices
Break multi-file work into thin, verifiable slices so the main agent or subagents can execute without overlapping edits.
- [ ] Slice 1: <short goal> — Files: `<path>`, `<path>` — Verify: `<targeted test/command>`
- [ ] Slice 2: <short goal> — Files: `<path>` — Verify: `<targeted test/command>`

## 11. Verification Checklist

### Tier 1 — Automated Tests
- [ ] Acceptance criteria mapped to PHPUnit tests.
- [ ] Business rules and validation tested.
- [ ] Authorization and negative scenarios tested.
- [ ] Existing regression tests executed.

### Tier 2 — Database Verification
- [ ] Migrations verified against an isolated MariaDB database.
- [ ] Constraints and relationships verified.
- [ ] Transaction and concurrency behavior verified, where applicable.
- [ ] Existing data compatibility verified.

### Tier 3 — Browser Verification
- [ ] End-to-end user workflow verified.
- [ ] Role-specific interactions verified.
- [ ] Desktop responsiveness verified.
- [ ] UI states and validation feedback verified.

### Canonical Sync (Delta Merge-Back)
- [ ] Settled rule/UI/workflow deltas folded back into canonical spec or docs (`docs/agent/business-rules.md`, `DESIGN.md`, etc.), or marked N/A.
- [ ] `docs/specs/README.md` status and date updated.

## 12. Open Questions & Decisions
- Unresolved business requirements.
- Assumptions requiring approval.
- Approved decisions and their rationale.
- Implementation blockers.

## 13. Completion Evidence
- Implementation summary:
- Tests executed and results:
- Browser verification results:
- Known limitations:
- Remaining issues:
