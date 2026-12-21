# SPEC-008: Linked Leases

## 1. Status

Plan in review. Implementation was stopped at the user's request. Partial code and review tests remain; increment 1 is incomplete and unapproved. The feature defaults to disabled. The live database was not migrated. Resume only on the user's instruction.

## 2. Goal

Let dealers at the same site share one lease, its documents, terms, and renewal. Keep each dealer's application, project, requests, permits, LTO work, and Active/Closed status independent.

Lease Documents includes an optional pre-termination date and Pre-termination Document. Preserve the original signed dates. A valid pre-termination date after the start and on or before the signed end is the applicable end for the Lease Directory, expiry, notifications, selection and forecast. Show both original and pre-termination total and remaining periods. Stop the forecast at the applicable end inclusive, with the full escalation percentage even in a partial year.

The Lease Directory shows the active dealers' facility hubs under the address and identifies the applicable term below the dates. Show the current monthly rate during the applicable term. Cumulative Lease Amount sums only completed billing months anchored to the lease start, at the rates in force during each month. Split a mid-month increase by covered days and round each portion to centavos. Exclude partial final months from this cumulative figure.

Renewing a lease requires a new signed lease contract and new start and end dates. The new end date must be later than both the new start date and the current expiry. Saving follows the existing shared lease revision checks and term-history workflow.

Use SPEC-002 and DESIGN.md. Reuse the existing Lease Details form, controls, file previews, confirmation dialogs, and toasts.

## 3. First Delivery: Link an Existing Lease

Implement this delivery only, then stop for review.

### User flow

1. Open **Lease Details** when creating or editing a dealer.
2. Choose **Lease Source**: **Create a new lease** (default) or **Use an existing lease**.
3. List each eligible lease once with stacked active same-hub dealer names, Facility Hub, Site Address, and Validity. Search by dealer name, reference or site address. Filter by remaining validity within or beyond six calendar months. Checking a lease replaces the previous selection. Unchecking clears selection and confirmation.
4. Select a lease and preview its address, signed dates, required documents, and linked dealers.
5. Check **I verified that this lease covers this dealer's site address.**
6. Use the existing **Save Changes** action.
7. After saving, both dealers display the same current lease and documents. The new dealer uses that lease's site address, city, and region.

Selection alone does not save. Cancel preserves the previously saved state. Confirm before replacing unsaved lease input or selected uploads.

### Required behavior

- Offer complete, unexpired leases linked to at least one active leased dealer in the requesting dealer's saved facility hub. An ongoing dealer application qualifies if its lease is complete. Disable sharing for Standalone and unset hubs. Recheck eligibility on save.
- Link to one lease record. Reuse its files and term history.
- Select **Use an existing lease** for every dealer on a saved shared lease, including the original dealer. Keep the saved ownership and edit rules unchanged.
- In Lease Overview, show active dealers first. Their Dealer Development rows open their applications and their names link directly to Lease Documents. Show closed dealers below them for reference only, with a lock, Closed badge, company, and progress. Neither the closed dealer name nor its progress row links to an application.
- A completed shared lease satisfies the new dealer's Lease Details requirements.
- Show only active dealer links in Lease Documents and the Leases table. Hide leases with no active dealer from the directory, its counts and the picker. Keep historical links, documents and shared-edit safeguards. When the original dealer closes, use a remaining eligible dealer for the picker and an active dealer for the directory.
- Allow shared lease edits from any linked dealer. Confirm that changes affect every linked dealer before saving.
- Reject stale saves and recheck permissions, address confirmation, lease completeness, and expiry on the server.
- Saving unrelated dealer sections must not change the shared lease.
- Keep file previews/downloads working in DND and authorized downstream departments.
- Deleting the original dealer must preserve the lease, its files/history, and other linked dealers. Continue removing the deleted dealer's unrelated records under existing rules.
- Closing a dealer preserves shared lease access and other dealers' independence. Lease management remains available when all linked dealers are closed.
- Reflect an incomplete lease on every linked dealer while preserving completed work.

### Data approach

Reuse `SiteLease` and its signed term history. Give each dealer one current lease reference and retain lease evidence independently of the originating dealer. Preserve existing lease/file IDs and backfill existing associations without merging records by address.

Update lease reads, saves, file access, deletion, address projections, and existing reminder destinations together. Protect shared writes inside a transaction with consistent locking and a revision check. Audit linking, address verification, and shared edits. Feature visibility must not disable protection for relationships already stored.

Review the stopped partial implementation against these requirements before retaining it. Keep the feature disabled until this delivery passes verification.

### Acceptance checks

| Check | Pass condition |
| --- | --- |
| Existing behavior | Existing dealers retain their lease details, documents, history, and normal new-lease flow. |
| Link | Dealer B links to Dealer A's eligible lease; reload shows the same lease ID and documents. |
| Shared edit | An authorized edit from either dealer updates both views and their lease address projections. |
| Invalid submission | Missing confirmation, expired/incomplete selection, unauthorized access, or stale revision fails without partial changes. |
| Independent work | Saving Dealer Information, documents, or project work does not overwrite the shared lease. |
| Deletion | Removing source Dealer A preserves Dealer B's lease, files, previews, and history. |
| Closure | Closing A leaves B independent; A can still view and manage the lease with the same save safeguards. |
| Missing evidence | A missing required document makes Lease Details incomplete for all linked dealers. |
| Design | Added controls match the existing desktop form and dialogs. |

Verify with focused SQLite tests, an isolated MariaDB migration/retention check, and a desktop browser walkthrough with screenshots. Report actual results and unresolved failures. Stop for the user's review.

## 4. Later Deliveries

The DND Lease Directory and dashboard show Active, Expiring, and Expired. Future-start leases count as Active immediately. Once a term starts, it is Expiring from six calendar months before the applicable end. Send the first DND reminder then and retain the three-month follow-up. Missing dates remain Not available. Expired leases block project work while leaving lease correction and viewing available.

| Delivery | Scope |
| --- | --- |
| 2 — Change the lease | Switch to another eligible lease or create a blank separate lease. Preserve the previous association and documents in history. |
| 3 — Complete lifecycle rules | Apply expiry/project restrictions, shared renewal behavior, and reminder recipient deduplication consistently. |
| 4 — Lease management | Add a Leases page and a DND lease workflow card using the existing list and dashboard designs. Review the UI before implementation. |

Each delivery requires a separate user instruction and ends at a review checkpoint.

## 5. Agreed Rules for the Full Feature

- One dealer has one current lease; one lease may serve multiple dealers.
- Users verify the site address. Do not introduce automatic address matching or new company/area restrictions beyond existing permissions.
- Require Lease Contract, Tax Declaration, RPT, and existing required site/term fields for completion. Preserve the existing Site Plan requirement treatment.
- An incomplete lease blocks application completion. Preserve completed work and allow project updates; add no other completeness requirement.
- An expired lease blocks all project work for shared and single-dealer leases. Viewing and lease correction/renewal remain available.
- **Expiring** begins six calendar months before the applicable end date.
- Renewal applies to every linked dealer and preserves prior signed terms.
- Changing a dealer's lease preserves the old association. A separate new lease starts blank.
- Closing or deleting one dealer preserves other dealers and the shared lease. Retain lease evidence/history even if the last linked dealer is deleted; no automatic lease purge is introduced.
- Send one expiry reminder per recipient and lease for each existing term/milestone. Continue reminders when all linked dealers are closed.
- Use existing Dealer Development permissions. Sharing grants no additional department permissions.

## 6. Later Lease Page Proposal

Use the current Gateway filter bar, table, badges, and actions.

- **Columns:** Lease / Site Address, Linked Dealers, Lease Term, Lease Status, Last Updated, Actions.
- **Filters:** Search, Lease Status, Last Updated.
- **DND card counts:** Incomplete, Valid, Expiring, Expired. Count each lease once and link each count to the matching list.

## 7. Implementation Handoff

“Implement SPEC-008 first delivery only. Review the stopped partial changes first, reuse the existing Gateway design, complete the acceptance checks, and stop for my review.”

No subagents or implementation work are started by this document update.
