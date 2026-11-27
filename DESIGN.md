# Gateway CMS Design System

Use Gateway’s navy navigation, light canvas, white panels and crimson primary actions. Build screens with the shared Blade primitives and Lucide icons. This guide records the choices a contributor needs to make. Exact token values, supported props and responsive behavior live in the linked implementation.

## Foundations

| Decision | Standard |
| --- | --- |
| Color | Use `--ui-canvas` for the workspace, `--ui-surface` for panels, `--ui-surface-subtle` for supporting surfaces and `--ui-divider` for internal boundaries. Use the ink scale for text, crimson for primary actions and cobalt for interactive accents and keyboard focus. |
| Status | Use a labeled badge and the semantic state tokens. New/review is blue, current work orange, done green, closed violet, pending neutral and danger crimson. Select the component variant for the actual state. Dashboard filter tones have their own meanings. |
| Typography | Use `--ui-font-sans` and the shared scale: page title 24px, panel title 16px, control 14px, body 13px, caption 12px. Standard mobile form controls use 16px type. Long entry screens use the scale below. |
| Surfaces | Use the shared small, medium, large and pill radii, card shadow and dialog shadow. Let panels, buttons, badges and dialogs supply their own edges, depth and focus treatment. |
| Icons | Use `<x-icons.*>` with inherited color. Give icon-only actions an accessible name that identifies the action and record. Pair status icons with visible text. |

Use the [design tokens](resources/css/tokens.css), [primitive styles](resources/css/ui.css), [Blade component library](resources/views/components/ui/) and [Lucide icons](resources/views/components/icons/) as the implementation references.

## Layout

Use the authenticated shell for navigation, the topbar and notifications. Give each screen one visible primary heading. List screens use `<x-ui.page-header>` with the title and optional meta/actions slots. Focused entry screens can put the heading in the layout’s `topbar-header` slot. Use `<x-ui.panel>` to group a task, with a heading, optional description and related actions. Keep primary actions reachable when the header or footer wraps. Authentication pages have a dedicated visual treatment. [Shell styles](resources/css/shell.css) · [Layouts](resources/views/layouts/) · [Login theme](public/css/login-des.css)

### Long data-entry forms

**Dealer Info is the reference for field spacing. Documents is the reference for grouped sections.** Lease Details applies both patterns. Reuse the shared classes so a future section inherits the same spacing at every breakpoint. [Dealer Info](resources/views/dnd/dealer-development/create.blade.php) · [Documents](resources/views/dnd/dealer-development/partials/documents-section.blade.php) · [Lease Details](resources/views/dnd/dealer-development/partials/lease-details-section.blade.php) · [Entry styles](resources/css/dealer-development.css)

| Relationship | Use |
| --- | --- |
| Between section panels | `.dd-sections` gives a 16px gap. Use the panel’s shared header, body and footer padding. |
| Between task groups inside a panel | `.dd-parts-stack` gives a 32px gap on desktop and mobile. |
| Group heading to content | `.dd-part` gives a 12px gap. Use a visible `.dd-part-title` at 17px/700. For grouped fields, put the heading outside `.dd-part-box`, which supplies 16px padding and a 14px internal gap. |
| Between peer fields | Keep peer fields in one `.dd-form-grid`: 20px between rows, 24px between columns. At 768px and below it becomes one column with a 14px gap. Specialized grids may change column count while inheriting the gutters. Preserve field order as columns collapse. |
| Labels and controls | Inside `.dd-entry-page`, use 14px field labels, 16px control text and at least 44px control height. Use the existing fluid entry and panel title styles. |
| Compact uploads | Use 14px/700 document titles and 13px secondary actions or filenames, separated by 4px. Provide at least 44px of target height for upload controls. |
| Calculated results | Place the 13px muted explanation directly above the output group with an 8px gap. Align results with their inputs and use tabular numerals for changing quantities. |

Use `<x-ui.sticky-stepper>` for navigation between available entry sections and `<x-ui.stepper>` for a record’s lifecycle. Show progress using the section’s actual state. Where drafts are supported, distinguish **Save as Draft** from the primary validated action. Use `.dd-section-footer` for Back/Cancel and save actions. Keep validation with the affected fields and preserve entered values when showing errors.

## Component choices

| Task | Component and usage |
| --- | --- |
| Submit, navigate or open a dialog | `<x-ui.button>` defaults to submit. Use `href` for a destination and `type="button"` for a local trigger. Use a secondary link for a visible Back action. |
| Enter or display a value | Pair `<x-ui.field>` with `input`, `select` or `textarea` from the same library. Match the label and control IDs, apply required state to the control and associate hints/errors through `aria-describedby`. Use `<x-ui.readonly>` for a displayed value. |
| Pick from a long directory | Reuse the searchable combobox pattern from Dealer Info. Support arrow keys, Enter, Escape, an empty search result and focus restoration after adding a record. |
| Attach a document | Use `<x-ui.file-dropzone>` for a full-width upload, the compact Lease Details pattern for parallel document slots, or `<x-ui.file-input>` for a native picker. Show accepted formats, the selected filename and an accessible removal action where supported. |
| Import or export | Use `<x-ui.import-button>` for a trigger and `<x-ui.export-button>` with the real download URL. Use `size="md"` for both in the User Management header. Defaults are compact for row actions. Use `<x-ui.export-pdf-button>` with `href` and a meaningful `reference`; supply `preview-url` only on a screen with the preview handler. |
| Display results | `<x-ui.table>` supports caption, toolbar, head, empty and pagination slots. Supply the empty state when the result set is empty. Include `data-label` on cells in stacked mobile tables. |
| Filter a list | Use `<x-ui.filter-toolbar>` with a GET action and accessible name. Bind `filter-search` and `filter-select` to current query values. Preserve relevant parameters, including the selected layout on reset. For in-place refresh, give each replaced region a stable, unique `data-filter-region`. |
| Show feedback | Use `<x-ui.badge>` for state, `<x-ui.alert>` or `<x-ui.validation-banner>` for information needing attention, and `<x-ui.toast>` for transient feedback. Use `<x-ui.submission-success>` for a submission receipt. |
| Confirm or inspect | Use `<x-ui.dialog>` with a visible title and labeled trigger. Use `<x-ui.confirm-dialog>` for destructive actions. Keep the cancel path easy to reach and return focus to the opener when dismissed. |

For dashboard totals, use `<x-ui.dashboard-cards>` with `<x-ui.dashboard-card>`. Use `dashboard-card-stack` for compact totals sharing a column, `filter-cards` for a data-driven filter group, and `dashboard-summary-card` for request-aware summaries. Cards can show a single value, Pending/Completed counts or custom substats. Preserve the active filter state when following a card or its child link. [Dashboard components](resources/views/components/ui/dashboard-cards.blade.php) · [Card styles](resources/css/dashboard-cards.css)

## Accessibility and verification

- Target WCAG 2.2 AA. Check visible keyboard focus, accessible names, labeled states and error recovery on the rendered screen. Honor reduced-motion preferences for animated feedback and programmatic scrolling.
- Check the narrow layout with the actual labels and long filenames. Keep the reading and tab order usable when grids stack. For a new data-entry section, compare its rendered gaps and insets with Dealer Info and Documents at desktop and mobile widths.
- Verify interaction states that affect the task: validation errors, disabled and read-only controls, selected files, empty results and focus after a dialog closes or a filter refreshes.
- Follow working screens for complete integration examples. [User Management and file actions](resources/views/admin/users/index.blade.php) · [Areas & Branches directories](resources/views/admin/areas-branches/index.blade.php) · [Entry interactions](resources/js/ui/dealer-development-entry.js)
