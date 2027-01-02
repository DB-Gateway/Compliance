# Gateway CMS Design System

Use this guide for CMS screens in Codex and Antigravity. Start with the task, find its reference below, then check the rendered result in the target account. Preserve the record identity, current state and next available action in that order. Prefer familiar words, visible labels and stable positions over extra controls or explanatory text.

**Scope.** The standards below describe existing patterns and their intended use. A reference applies only to the aspect named. The [audit](#dnd-audit) lists exceptions and proposals awaiting approval. Permissions, state transitions, required evidence and save semantics belong to the [workflow specs](docs/specs/) and handlers. Never infer a rule from a disabled button or a demo count.

## Sources and conventions

- [App styles](resources/css/app.css) load [tokens](resources/css/tokens.css), [shell](resources/css/shell.css), [dashboard cards](resources/css/dashboard-cards.css), [primitives](resources/css/ui.css) and workflow styles before the Tailwind directives. Check specificity, layers and utilities. In particular, [Permits styles](resources/css/permits-workspace.css) also target DND after [Dealer Development styles](resources/css/dealer-development.css).
- A component name such as `field` means `<x-ui.field>` in [resources/views/components/ui/](resources/views/components/ui/) with filename `field.blade.php`. Use the component's props and slots before adding utilities. Use checked-in [Lucide icons](resources/views/components/icons/) as `<x-icons.*>`. Inherit color, hide decorative SVGs and name the interactive element.
- [App JS](resources/js/app.js) registers Alpine handlers and shared interactions. Keep state in the owning scope, use `x-cloak` for initially hidden controls and unique IDs for repeated fields, descriptions and dialogs. Share repeated fixes at the primitive. Keep workflow grids and specialized actions local.

## Visual identity

Values are CSS defaults. Rem equivalents below assume a 16px root. Use the named tokens in implementation.

| Role | Existing tokens and use |
| --- | --- |
| Shell and surfaces | Navy navigation, light `--ui-canvas` #f5f6f8, white `--ui-surface` #ffffff, grouped `--ui-surface-subtle` #f8fafc. Use `--ui-border` #dce6f2 for edges and `--ui-divider` #e8eef6 within groups. |
| Text | `--ui-ink-strong` #0b2447 for headings, `--ui-ink` #1d2b41 for values, `--ui-ink-muted` #526482 for supporting text. Keep instructions near the relevant field. |
| Actions | Primary `--ui-crimson-500` #b42338 with white text, hover `--ui-crimson-700` #8f1b2c. Inline actions use `--ui-cobalt-700` #1457db. `--ui-focus-outline` #246bfd is distinct from the translucent `--ui-focus-ring`. |
| Shape and depth | `--ui-radius-sm` 6px, `--ui-radius-md` 8px, `--ui-radius-lg` 12px, `--ui-radius-pill` 999px. Use `--ui-shadow-card` on panels and `--ui-shadow-dialog` for modal layers. Separate nested content with space or a divider. |

### Typography and spacing

Use Inter-first `--ui-font-sans`. The `--ui-type-` scale is `page-title` 1.5rem (24px), `panel-title` 1rem (16px), `control` 0.875rem (14px), `body` 0.8125rem (13px) and `caption` 0.75rem (12px). Shell titles have their own sizing. At 1440px the DND dealer and lease topbar headings rendered at 19px/800, Documents Directory at 24px/800. Preserve each heading's context.

| Context | Layout and type |
| --- | --- |
| Shared fields | Label 12px/700, line height 1.35, 6px bottom margin. Controls 14px, line height 1.45, minimum height 40px, 8px 11px padding, 7px radius. |
| Dealer Information | `.dd-dealer-form .ui-field-label` renders at 12px/600, line height 1.4, 4px bottom margin. Main entry controls have a 38px minimum in the Permits workspace rules despite the earlier 44px entry rule. Preserve this density separately from the shared default. |
| Entry grid | `.dd-sections` gap 16px. `.dd-form-grid` has two columns and 20px row / 24px column gaps. `.dd-dealer-info-grid` inside Dealer Information overrides the row gap to 16px. The co-applied `.pl-permit-grid-2` sets 10px / 14px gaps before that row override. |
| Documents, lease and project groups | `.dd-parts-stack` starts at 32px, but `.pl-permits-main` sets it to zero. Non-project peers use a divider with 14px margin and 14px padding above. `.dd-project-layout` uses `clamp(1.25rem, 2vw, 2rem)`. Use `.dd-part-head` for heading and actions, `h3.dd-part-title` at 16px/600 and line height 1.35 in the dealer form. `.dd-part-box` has 16px padding and subtle fill. Flat groups remove padding and border. Keep group labels associated even when visually hidden. |

## Navigation and page structure

Use [app](resources/views/layouts/app.blade.php) and [navigation](resources/views/layouts/navigation.blade.php) for the sidebar, topbar, profile and notifications. Match the active route with `is-active` and `aria-current="page"`. Keep the parent workspace recognizable on detail screens. Make drawer open, close and focus return keyboard accessible.

Use `page-header` for a content title with optional meta/actions or the layout's `topbar-header` for workspace identity. Provide one primary heading and a visible task name. Avoid repeating a visible title. Use `panel` for one related task. Keep record name, status and primary action together and secondary actions close to their scope.

## Components

### Actions, inputs and editing

| Purpose | Reference and behavior |
| --- | --- |
| Main and supporting actions | `button` defaults to primary, md and submit. Use `href` for destinations, `type="button"` for local triggers, secondary or ghost for support and danger for destructive confirmation. Give one action per group primary emphasis. Sizes sm/md/lg pair minimum heights 32/40/44px with 11.5/12.5/13.5px bold labels. |
| Interaction states | Keep the label stable on hover and press. Shared button focus uses a 3px outline offset 2px. Disabled styling uses 0.55 opacity. Prevent activation in logic too, especially for links. Explain actionable prerequisites. Use pressed state only for toggles. Keep a pending action in place, show its ongoing verb and guard repeat activation until completion or recovery. |
| Inputs | Pair `field` with `input`, `select` or `textarea`. Match `for` and ID, set required on field and control, connect rendered `-hint` and `-error` IDs with `aria-describedby`, and mark invalid controls. Base input background moves from subtle to #f1f5f9 on hover and white on focus. DND main inputs use white. Use `readonly` for display or native readonly where copying matters. DND read-only and disabled fields use subtle tint. Preserve their different keyboard behavior. |
| Searchable choices | Follow Dealer Information's visible search, clear, list and no-match states. Arrow keys move the highlight, Enter chooses and Escape closes. Keep typed search distinct from the selected value. See the active-option gap below. Use ordinary selects for short fixed choices. |
| Field actions | Use `.dd-inline-action-link` beside the label, 13px bold text with 13px leading icon and 4px gap. Add uses plus, Modify pencil, Remove muted circle-minus with `.dd-remove-facility-option` where applicable. Keep the field in the accessible name. Group Add Document and Remove Document before the section status. |
| Record actions | [Section actions](resources/views/dnd/dealer-development/partials/section-actions.blade.php) show Edit for saved values and Cancel with the applicable save action while editing. Use `.ui-sticky-section-actions` (alias `.dd-sticky-section-actions` in `resources/css/ui.css`) for non-modal page/section bars so buttons stay pinned at the bottom (`position: sticky; bottom: 0; z-index: 4; border-top: 1px solid var(--ui-divider); background: var(--ui-surface)`) with `scroll-margin-bottom: 76px` on form controls. Use natural button width (no `w-40`): Edit `variant="secondary"` `size="md"` with 15px leading pencil icon, Cancel `variant="secondary"` `size="sm"` with no icon, Save `variant="primary"` `size="sm"` with no icon (`Save` / `Save Changes` / `Saving…`, or `Save & Upload` for upload-only actions). Modal and dialog footers stay unchanged. |
| Core primitives | `<x-ui.dropdown-menu>` uses native `popover="auto"` + `popovertarget` with CSS anchor positioning (`@supports (position-area: block-end)`) and a compact `beforetoggle` fallback in `resources/js/ui/primitives.js`. `<x-ui.tabs>` provides `role="tablist"`/`role="tab"`, `aria-selected`, roving `tabindex`, `underline` and `pill` variants, forced-colors-safe `border-block-end` indicator, and arrow/`Home`/`End` keyboard handling. `<x-ui.checkbox>` uses `accent-color: var(--ui-crimson-500)` with `for`/`id` association, `aria-invalid`, and `aria-describedby` hint/error wiring. `<x-ui.dialog>` supports `drawer` (`drawer` prop or `variant="drawer"`, sizes `sm`/`md`/`lg`/`xl`) and `overscroll-behavior: contain` on `.ui-dialog` and `.ui-dialog::backdrop` to prevent background page scroll. |
| Cross-module layout & feedback | `<x-ui.dealer-overview>` standardizes record/site overview headers (`title`, `headingTag`, `reference`, `classification`, `company`, `location`, and `leading`/`chips`/`actions`/`metaActions` slots). `<x-ui.activity-toolbar>` standardizes dashboard Recent Activity headings, filter link tabs, and View All links. `<x-ui.lifecycle-rail>` standardizes checklist/progress rails with named progressbar and `footer` slot. `<x-ui.resizable-workspace>` pairs main workspace content, `<x-ui.workspace-divider>`, and a `rail` slot with `data-panel-width-key` persistence. `<x-ui.empty-state>` and `<x-ui.table-empty-state>` provide unified empty-state markup (with optional `colspan`, `icon`, and reset action). `<x-ui.flash-alerts>`, `<x-ui.form-errors>`, and `<x-ui.feedback-toast>` unify session alerts/toasts, error-bag rendering, and Alpine progress/status toasts. `<x-ui.document-preview-dialog>` promotes the shared `companyDocumentPreview` modal (`xl` dialog, PDF/image preview, print/download). `<x-ui.date-range-filter>` wraps `directoryRange`, `filter-select`, custom `Edit` trigger, hidden range inputs, and a teleported `<x-ui.dialog>` range picker. |

### Lists, activity and reports

- **Dashboard.** Use `dashboard-cards`, `dashboard-card` and optionally `dashboard-card-stack` above Recent Activity. Keep the [Permits dashboard](resources/views/permits-licenses/dashboard.blade.php) composition. Follow [DND activity](resources/views/dnd/dashboard-workflow.blade.php) for linked totals, scoped subcounts and `branch-progress`. Use separate links for list and filtered destinations. Match counts to destination scope, show real zeroes and identify the current activity link. These are navigation links, even when styled as tabs.
- **Filters.** Follow [LTO Renewal](resources/views/sales-support/renewals/index.blade.php) for labeled `filter-search`, then `filter-select` controls with leading icons inside `filter-toolbar`. Use Apply Filters and Reset for new equivalent lists. GET reflects applied values in the URL. Reset clears criteria while retaining relevant view preferences. Keep the query on no matches and provide a reset path. Distinguish an empty directory with its available first action.
- **Refresh.** [Page filters](resources/js/ui/page-filters.js) enhance eligible requests in uniquely named `data-filter-region` containers. Rows stay visible with `aria-busy` while pending. Superseded requests abort. Success replaces matching regions, updates history and attempts focus recovery. Failure falls back to navigation or history reload. Keep ordinary GET links and forms functional.
- **Tables.** Use `table` with caption, headings, toolbar, empty and pagination slots as applicable. Align comparable amounts, dates and counts. Keep a real record link even on a clickable row. Row activation must ignore checkboxes, menus and file actions. Use `sortable-column` for supported columns and `sort-inputs` to carry sort through filters. The active header has `aria-sort`, the link names the next order and sorting drops page. Keep criteria through pagination.
- **Folder browser.** [Documents Directory](resources/views/dnd/documents/index.blade.php) uses breadcrumbs, scoped search, grouping, pressed sort buttons and grid/list views. Preserve folder context and layout when navigating. Immediate sort and section changes are specific to browsing. Keep unavailable files distinct from empty folders.
- **Reports.** [Dealer selection preview](resources/views/dnd/dealer-development/partials/directory-export-dialog.blade.php) lists selected records and format, focuses Cancel and disables export without selection. Keep this Excel flow separate from `export-button` for Download Template, `import-button` for Import File and `export-pdf-button` for PDF. Preserve red file actions with matching icons. Use one import chooser, preserve state on cancel and show file or row errors. Use the wired PDF preview or authorized download.

### Progress, disclosures and dialogs

Follow the [lifecycle rail](resources/views/dnd/dealer-development/partials/lifecycle-rail.blade.php) for long entry forms. Pair percentage with section counts, a named progressbar and textual states. Use `aria-current="step"` for location. Active, incomplete and locked have different meanings. Keep target headings and errors clear of sticky controls. Keep the incomplete section’s native Section checklist collapsed initially and route checklist actions to their fields. Reserve `stepper` and `sticky-stepper` for screens using those layouts.

Use native details/summary or `disclosure-body` with an expanded-state trigger, controlled region and matching initial state. Keep collapsed controls out of tab order. Shared disclosure timing is 250ms open and 200ms close, with a rotating chevron. Respect reduced motion for transitions and scroll. Preserve the [Permits checklist](resources/views/permits-licenses/sites/partials/permits-lifecycle-rail.blade.php) grouping, counts, validity and links without inline Replace.

Use `dialog` and [native dialog helpers](resources/js/ui/dialog.js) for focused tasks, `confirm-dialog` for consequential decisions. Give the dialog a visible title and labeled close control. State the consequence and name the outcome. Focus the useful first input or safe Cancel, keep Tab inside, support Escape and return focus to the opener. Backdrop dismissal is opt-in. Route dismissal through existing unsaved-change handling.

### Documents and history

Use `file-dropzone` with the field's accepted formats, size guidance and document-specific name. Match the [Secretary Certificate or Board Resolution](resources/views/dnd/dealer-development/partials/documents-section.blade.php) full row with `replaceable` and `dd-dealer-document-upload`. For fields beside dates, follow [Building Permit](resources/views/dnd/dealer-development/partials/project-plan-section.blade.php) with `dd-project-upload`, compact, full false and inline icon actions.

Offer keyboard file selection alongside drop. Show the chosen filename, applicable View, Replace and Remove actions, and adjacent validation. Cancelling replacement keeps the prior file. Distinguish local selection, pending save, saved evidence and failed save. Show a percentage only with measured progress. Keep permitted preview/download actions in locked states. Follow [dispatch history](resources/views/dnd/dealer-development/partials/dispatch-history.blade.php) for dated groups and version-specific download names.

Use one `file-preview-dialog` (`uploadedFilePreviewDialog`) per page. Follow the Business Plan preview in [entry JS](resources/js/ui/dealer-development-entry.js) or saved-file [directory JS](resources/js/ui/dnd-documents.js). Supply `uploadedFilePreview`, `canPrintUploadedFile` and the close, print and download handlers defined by the [dialog](resources/views/components/ui/file-preview-dialog.blade.php). Keep filename, PDF/image display, unsupported-format fallback and applicable Cancel, Print and Download actions. Use supplied authorized URLs.

### Feedback and error handling

- **Status.** Use `badge` with text. Variants new/review are blue, in-progress orange, done green, closed violet, pending neutral and danger crimson. Pass the supported variant separately from the visible label. Use `document-request-preview` for grouped requests. Pending shows outstanding count, completed keeps the request label.
- **Validation.** Pair `<x-ui.field-error>` (`12px` / `500`, single short action-first sentence) with `<x-ui.validation-banner>` (`12.5px` / `600`) or persistent `alert` when section/prerequisite attention is required. Name the problem, correction and retry action. Reveal the affected section, keep `aria-invalid="false"` until invalid, link `aria-describedby` while visible, and preserve inputs. Show success only after confirmation. Use `submission-success` for a receipt where applicable.
- **Transient feedback.** In the entry feedback area, stack independently dismissible `workflow-toast-card` messages with outcome, icon and brief context. Dealer entry pauses dismissal on hover or focus and uses 7 seconds, 10 for warnings. Keep essential recovery instructions inline. These timings apply to entry feedback only.
### Request notification summaries

Follow the signed-in account's perspective in the [popup](resources/views/layouts/notifications-popup.blade.php) and [inbox](resources/views/notifications/index.blade.php). Received Requests name the requesting team and documents or count. Sent Requests identify requested documents received or updated and the responding team. Include dealer and elapsed time. General uploads belong to Document Updates. Preserve unread text or accessible state alongside visual cues.

## Responsive design and accessibility

Follow [desktop scope](AGENTS.md#desktop-ui). For authorized narrow layouts, check both sides of 768px and 640px. The base `.dd-form-grid` alone becomes one column with a 14px gap at 768px and below. Specialized grids can retain columns. At 640px and below the shell uses a drawer, standard controls use 16px text and stacked tables need `data-label` on cells. Keep comparison scrolling inside the table, preserve reading order and allow long names to wrap or expose full text by keyboard.

Target WCAG 2.2 AA. Check rendered contrast of at least 4.5:1 for ordinary text and 3:1 for qualifying large text and essential control or state indicators. Avoid color-only meaning. Check pointer targets against 24×24 CSS px including applicable spacing exceptions. Keep focus visible through menus, sticky areas, validation and refresh. Test 200% text resizing and adjusted text spacing without loss of actions or content.

## Preferred DND references

| Task | Reuse this aspect |
| --- | --- |
| [Dealer Development](resources/views/dnd/dealer-development/index.blade.php) | Sort links, selection, report preview and separation of Submit Documents from Receive Documents. |
| [Lease Directory](resources/views/dnd/leases/index.blade.php) | Labeled filters, record links, amount columns, textual statuses and filtered-empty copy. |
| [Dealer Information](resources/views/dnd/dealer-development/create.blade.php) | Label alignment, adjacent actions, record context and lifecycle rail. Create, edit and completed views share this template through [renderEntryForm](app/Http/Controllers/Dnd/DealerDevelopmentController.php). Check the active mode before copying controls. |
| [Lease section](resources/views/dnd/dealer-development/partials/lease-details-section.blade.php) | Combine field grids and document groups. Keep calculation explanations with results and align changing numbers. |
| [Directory file actions](resources/views/dnd/documents/file-actions.blade.php) | Separate named Preview and Download controls with 15px icons and independent row behavior. |

## DND audit

**Working-tree review, 22 December 2026.** Shared components, explicit status text, scoped links and reusable previews are strengths. The main weaknesses are competing CSS defaults, small dense text and inconsistent keyboard recovery. The checklist below proposes changes only. No correction or visual refresh is approved by this audit.

### Corrections awaiting approval

| Priority | Location and impact | Proposed correction and reference |
| --- | --- | --- |
| High | [Company picker](resources/views/dnd/dealer-development/create.blade.php) and [entry handler](resources/js/ui/dealer-development-entry.js). Arrow navigation changes the highlight while focus stays in search without an active descendant. Users may hear only the saved selection. | Keep the existing combobox and listbox. Give options stable IDs, bind the highlighted option through `aria-activedescendant` and clear it on close. Verify spoken results and selection. |
| High | [Project Plan](resources/views/dnd/dealer-development/partials/project-plan-section.blade.php) and [entry CSS](resources/css/dealer-development.css). Contractor table content extends beyond the viewport. Create measured 564px document width at 320 and 375px, 826px at 768px. | Contain comparison overflow at the table like a scrollable table wrapper. Check keyboard reach and eliminate page-level horizontal scroll. |
| High | [Dealer filters](resources/views/dnd/dealer-development/index.blade.php). At 375px the 302px toolbar contained 940px of content. Apply and Reset were beyond the visible area. Stacked rows also compress progress labels. | Restore wrapping from `filter-toolbar`, keep actions visible and give `branch-progress` a full row when needed. Check selection and status cells with long labels. |
| Medium | [Sortable column](resources/views/components/ui/sortable-column.blade.php) and [refresh](resources/js/ui/page-filters.js). Sorting Dealer & Company moved focus to a div. The matching key includes the changing accessible label. | Match by stable column identity and retain the updated spoken direction. Test consecutive keyboard sorts and Back. |
| Medium | [Shared controls](resources/css/ui.css) and [entry overrides](resources/css/permits-workspace.css). #cbd5e1 input edges against white are about 1.5:1. White-on-white fields depend on this weak edge. Add actions measured 20px tall. | Use an existing stronger edge where required to identify the field, following the editable Permits treatment. Check target spacing and enlarge hit areas where needed without moving the labels. |
| Medium | Dashboard, dealer and lease tables rendered 10px/800 headings. Dense progress and uppercase text are hard to scan. | Trial caption-size headings and more room for status text in the shared table. Compare at 200% with the same rows before adoption. |
| Medium | [Entry JS](resources/js/ui/dealer-development-entry.js) checks reduced motion on section navigation but several error paths force smooth scrolling. | Reuse the section navigation motion check for validation scroll and verify focus below sticky actions. |
| Low | [Entry](resources/views/dnd/dealer-development/create.blade.php) and [directory](resources/views/dnd/documents/create-company-dialog.blade.php) have separate company creation surfaces. Shared filter actions also vary between Filter, Apply and Apply Filters. | Compare field and error markup for extraction behind `field` and `dialog`. Keep separate submit handlers. Align wording only for equivalent lists. |

### Optional refinements awaiting approval

- [ ] **Low** — Compare 14px routine text and 16px sustained instructions with current shared typography for older readers. Preserve the refined 12px/600 entry labels pending review.
- [ ] **Low** — Review supporting download emphasis beside primary actions. Keep existing red file actions until a shared variant is approved.

### Verification boundary

Chrome demo checks covered dashboard, dealer and lease lists, Documents Directory and create at 1440, 768, 375 and 320px. Checked Pending navigation, sorting, edit opening, lease no-match/reset, folder drill-down, company picker keys and Create dialog Escape/focus return. Opened Compliance Hub, Dealer Network, Notifications and My Profile at desktop. One lease visit returned HTTP 500, then passed on retry. Cause unresolved.

No completed record was available on the dashboard. Completed and linked modes, conditional sections, history, uploads, file preview, save/discard, validation failures, timed feedback, report generation and cross-account handoffs lack end-to-end verification. No separate DND analytics builder was identified. Screen-reader output, zoom, text spacing, reduced motion and full contrast coverage remain unverified.

## Frontend verification checklist

- [ ] Compare the target role with the named reference. Check actual computed styles, active navigation, hierarchy, long names and sticky boundaries.
- [ ] Follow the task by keyboard. Verify accessible names, focus return, Escape, pressed/expanded/current states, disabled explanations and target spacing.
- [ ] Exercise populated, empty, no-match, busy, invalid, failed, retry, saved and read-only states where supported. Check duplicate activation, unsaved edits and cancelled file replacement.
- [ ] Trace card counts to filtered results, sort, paginate, reset and navigate Back. Confirm row actions stay independent and request wording matches each account.
- [ ] Check contrast, zoom, text spacing and reduced motion. Capture desktop evidence and any requested narrow widths. Report unverified states separately.
