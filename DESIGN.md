# Gateway CMS Design System

## Overview

Gateway’s navy navigation frames a light workspace with white panels and crimson primary actions. On a compliance screen, a user should be able to identify the record or task, read its current state, and find the next available action. Give those elements visual priority. Use the same label, component and interaction when the same task appears in another module.

Start with the shared Blade component and its supported variants. If several screens need the same refinement, make it in the shared primitive. Keep workflow-specific treatments, such as the Dealer Development entry grid, scoped to that workflow. Exact values and component APIs live in the [design tokens](resources/css/tokens.css), [primitive styles](resources/css/ui.css) and [Blade component library](resources/views/components/ui/).

The current implementation remains the reference for existing screens. The typography and visual refinements below are the direction for future updates; some shared components still use smaller sizes or different treatments. Adopt these improvements through shared tokens and primitives when that work is in scope, and check the affected desktop screens before applying them broadly.

## Colors

| Role | Application |
| --- | --- |
| Workspace | Use `--ui-canvas` behind content, `--ui-surface` for white panels, `--ui-surface-subtle` for supporting groups and `--ui-divider` for boundaries within a panel. Let the shell supply the navy navigation and its active item treatment. |
| Text | Use `--ui-ink-strong` for headings, `--ui-ink` for values and `--ui-ink-muted` for hints or metadata. Keep required instructions as legible as the fields they explain. |
| Actions and focus | Use the crimson primary button for the main action in a task group. Use cobalt for inline actions and keyboard focus. A focused control must stay identifiable even when its row is already selected or its value is invalid. |
| Workflow status | Use a labeled badge and its semantic variant. New or under review is blue, work in progress orange, completed green, closed violet, pending neutral and danger crimson. Keep the actual status in text, including where two states share a color. Dashboard filter tones identify categories within their own component. |

## Typography

Use the Inter-first `--ui-font-sans` stack throughout the authenticated workspace. The current shared tokens use a 24px page title, 16px panel title, 14px form control, 13px body and 12px caption; some components use smaller text. Standard inputs, selects and textareas use 16px type at 640px and below.

For future shared typography updates, use these desktop roles as starting points and verify them in dense tables and long forms:

| Role | Recommended size and use |
| --- | --- |
| Page title | 24px, prominent without overpowering the record or task. |
| Panel and group title | 16px, with a consistent semibold or bold weight. |
| Paragraphs and important instructions | 16px for sustained reading and requirements. Use comfortable line spacing, around 1.5 for paragraphs. |
| Labels, controls, table content and routine secondary text | Around 14px; keep labels, validation and instructions easy to read alongside the values they describe. |
| Compact badges and table headings | Aim for 12–14px, using the larger end when space permits. Keep status labels and headings legible; prefer sentence case for new headings. |
| Brief, nonessential metadata | 12px may be used sparingly. Do not use it for instructions needed to complete a task. |

These sizes are usability targets, not WCAG minimum font sizes. Use a small set of sizes and weights; avoid relying on all caps, extra-bold text, or color alone to create hierarchy. Keep button labels and filenames readable rather than shrinking them to fit. Use relative units in shared typography tokens where practical.

Use headings to name the task or field group. Add a subtitle when it explains a requirement, consequence or next step. Keep explanatory copy near the shared panel subtitle’s maximum width (`70ch`). Align comparable counts, dates and amounts in tables.

Check normal text against its rendered background at a contrast ratio of at least 4.5:1; qualifying large text needs at least 3:1. Verify muted text, badges, links and feedback on their actual surfaces. Test text resizing to 200% and user-adjusted text spacing without losing content or functionality; do not make fixed heights or clipping a barrier to reading.

## Layout

Use the authenticated shell for navigation, the topbar and notifications. Give each screen one visible primary heading. List screens use `<x-ui.page-header>` with the title and optional meta/actions slots. Focused entry screens can put the heading in the layout’s `topbar-header` slot. Use `<x-ui.panel>` to group a task, with a heading, optional description and related actions. Keep primary actions reachable when the header or footer wraps. Authentication pages have a dedicated visual treatment. [Shell styles](resources/css/shell.css) · [Layouts](resources/views/layouts/) · [Login theme](public/css/login-des.css)

On a directory page, place search and filters above the results and record-specific actions on their row. On a detail page, put the record identity and current state together, then group the fields people review together. At 640px and below the shell uses a menu drawer and standard stacked tables display a label beside each value. For a table that needs side-by-side comparison, keep horizontal scrolling inside its table wrapper. [Permits directory](resources/views/permits-licenses/prototype/dealer-compliance/index.blade.php) · [Table primitive](resources/views/components/ui/table.blade.php)

Use consistent spacing to make related content easy to scan: start with 8px between closely related items, 16px for common panel and field separation, and 24–32px between distinct task groups. Use the existing workflow spacing where it already provides this hierarchy. Keep desktop tables and forms compact enough for real work while leaving room for readable text, focus indicators and validation. Give important names and filenames room to wrap; where truncation is necessary, provide a keyboard-accessible way to read the full value.

### Long data-entry forms

**Dealer Info is the reference for field spacing. Documents is the reference for grouped sections.** Lease Details applies both patterns. Reuse the shared classes so a future section inherits the same spacing at every breakpoint. [Dealer Info](resources/views/dnd/dealer-development/create.blade.php) · [Documents](resources/views/dnd/dealer-development/partials/documents-section.blade.php) · [Lease Details](resources/views/dnd/dealer-development/partials/lease-details-section.blade.php) · [Entry styles](resources/css/dealer-development.css)

| Relationship | Use |
| --- | --- |
| Between section panels | `.dd-sections` gives a 16px gap. Use the panel’s shared header, body and footer padding. |
| Between task groups inside a panel | `.dd-parts-stack` gives a 32px gap on desktop and mobile. |
| Group heading to content | Use a visible `<h3 class="dd-part-title">` for each peer group inside a Dealer Development panel. The shared style uses the 16px panel-title size, weight 700, 1.35 line height, and `--ui-ink-strong`. Use sentence or title case as written. Wrap the heading and any group actions in `.dd-part-head`. Keep the heading above the content so `.dd-part` supplies the 12px gap. For boxed fields, `.dd-part-box` supplies 16px padding and a 14px internal gap. |
| Between peer fields | Keep peer fields in one `.dd-form-grid`: 20px between rows, 24px between columns. At 768px and below it becomes one column with a 14px gap. Specialized grids may change column count while inheriting the gutters. Preserve field order as columns collapse. |
| Labels and controls | Inside `.dd-entry-page`, use the shared field label and responsive control sizes with at least 44px control height. The entry heading uses the shell topbar size and panel headings use the shared panel title size. |
| Compact uploads | The current pattern uses 14px/700 document titles and 13px secondary actions or filenames, separated by 4px. When updating shared typography, follow the recommended readable text roles. Provide at least 44px of target height for upload controls. |
| Calculated results | Place the explanation directly above the output group with an 8px gap. The current pattern uses 13px muted text; follow the recommended text roles when updating it. Align results with their inputs and use tabular numerals for changing quantities. |

Use `<x-ui.sticky-stepper>` for navigation between available entry sections and `<x-ui.stepper>` for a record’s lifecycle. Show progress using the section’s actual state. Where drafts are supported, distinguish **Save as Draft** from the primary validated action. Use `.dd-section-footer` for Back/Cancel and save actions. Keep validation with the affected fields and preserve entered values when showing errors.

Apply `.dd-part-title` consistently across Documents, Lease Details, and Project Plan. Keep each heading’s ID paired with its group’s `aria-labelledby` where the group uses one. [Project Plan](resources/views/dnd/dealer-development/partials/project-plan-section.blade.php)

Use `.dd-part-box` for grouped fields and uploads across these sections. The box uses `--ui-surface-subtle` for its tint. Fields and empty upload controls use the white `--ui-surface` inside the box, with the shared focus, validation, and upload states. Put grids inside the box so they retain their responsive layout. [Entry styles](resources/css/dealer-development.css)

## Elevation & Depth

Panels and tables use `--ui-shadow-card` to separate the white surface from the canvas. Keep card shadows subtle; use spacing, a divider, a border or the subtle group background to show relationships within a panel. Avoid unnecessary nesting of bordered or tinted boxes. Reserve `--ui-shadow-dialog` and the dialog backdrop for a layer that takes focus. Open pickers and menus where their contents and focus outline remain visible at the edge of a panel.

## Shapes

Use the shared silhouettes to distinguish actions from state at a glance. A compact button uses the small radius (6px), a standard button the medium radius (8px), panels and dialogs the large radius (12px), and status badges the pill radius. Form controls and upload zones inherit their own component edges. Use Lucide icons from `<x-icons.*>` with inherited color. Give icon-only actions an accessible name that identifies the action and record. Pair status icons with visible text. [Lucide icons](resources/views/components/icons/)

## Components

In an action group, give the next task one primary button. Use a secondary or ghost button for supporting actions, and the danger variant for a destructive confirmation. Keep crimson as the Gateway primary-action color and avoid competing primary actions in the same group. The existing file-action components use their established red treatment; if that shared standard is revised, consider a secondary treatment for supporting downloads and review its use across screens. Label buttons with the outcome, such as **Save Changes** or **Register Company**. Keep those labels consistent in headers, dialogs and footers.

| Task | Component and usage |
| --- | --- |
| Submit, navigate or open a dialog | `<x-ui.button>` defaults to submit. Use `href` for a destination and `type="button"` for a local trigger. Use a secondary link for a visible Back action. |
| Enter or display a value | Pair `<x-ui.field>` with `input`, `select` or `textarea` from the same library. Match the label and control IDs, apply required state to the control and associate hints/errors through `aria-describedby`. Use `<x-ui.readonly>` for a displayed value. |
| Pick from a long directory | Reuse the searchable combobox pattern from Dealer Info. Support arrow keys, Enter, Escape, an empty search result and focus restoration after adding a record. |
| Attach a document | Choose the full-row or small [document upload field](#document-upload-fields). |
| Preview an uploaded file | Use [`<x-ui.file-preview-dialog>`](#uploaded-file-preview) (`uploadedFilePreviewDialog`), as used for the Final Business Plan in DND Dealer Documents. |
| Edit or save a record | Use the [record action standard](#record-and-file-actions) for **Edit**, **Cancel**, and **Save Changes**. |
| Import or export | Use the [file action standard](#record-and-file-actions) for **Download Template**, **Import File**, and PDF export. |
| Display results | `<x-ui.table>` supports caption, toolbar, head, empty and pagination slots. Use readable column headings, consistent row actions and aligned dates or amounts. Keep the applied filters and result count clear where available. Supply the empty state when the result set is empty. Include `data-label` on cells in stacked mobile tables. |
| Filter a list | Use the [Sales Support LTO Renewal filter bar](#list-filters) as the standard. |
| Show feedback | Use [status badges](#status-badges) for state, the [DND toast pattern](#toast-notifications) for transient feedback, and `<x-ui.submission-success>` for a submission receipt. |
| Confirm or inspect | Use `<x-ui.dialog>` with a visible title and labeled trigger. Use `<x-ui.confirm-dialog>` for destructive actions. Keep the cancel path easy to reach and return focus to the opener when dismissed. Use the shared compact header with a centered title and a large close control in the upper-right corner. Confirmation copy states the consequence and labels the action by its outcome. |

### Dashboards and summary cards

Use the **Permits & Licenses Dashboard** as the standard across accounts. Place the summary cards above **Recent Activity**. Use `<x-ui.dashboard-cards>` with `<x-ui.dashboard-card>` for the card grid, icons, and linked counts. Choose the metrics and labels that match the account's workflow, such as Pending/Completed counts or document-request totals. Each count should match the destination list under the same scope and filters. [Permits dashboard](resources/views/permits-licenses/dashboard.blade.php) · [Recent Activity](resources/views/permits-licenses/dashboard-activity.blade.php)

Use `dashboard-card-stack` for compact totals sharing a column.

**Behavior.** Link the summary card to its full list and link each subcount to its own filtered results. Keep Recent Activity filters and tabs reflected in the displayed rows and counts. Show zero for a valid empty count and show an empty message when the activity view has no matching records.

### Document upload fields

Both designs use `<x-ui.file-dropzone>`. Supply the field's own accepted formats, validation, and available actions.

- **Full row.** Use the **Secretary Certificate or Board Resolution** field in **DND → Dealer Documents** for a standalone document row. It uses `replaceable` and `dd-dealer-document-upload`. [Full-row reference](resources/views/dnd/dealer-development/partials/documents-section.blade.php#L211)
- **Small.** Use **Building Permit** in **DND → Project Plan → Government Permits & Engineering Disciplines** for an upload alongside other fields. Follow the permit dropzone in the `$permit` loop, including `replaceable`, `inline-icon-actions`, `dd-project-upload`, `:compact="true"`, and `:full="false"`. Use its **Upload File** and **View file** labels and retain an accessible document-specific name. [Small-field reference](resources/views/dnd/dealer-development/partials/project-plan-section.blade.php#L480)

**Behavior.** Selecting a valid file shows the attached state. Preview opens the shared uploaded-file dialog. Replace opens the picker again and keeps the current file if the picker is cancelled. Remove clears the selected file where the workflow allows it. Keep saved evidence available until its replacement is saved successfully. Show file validation beside the field, including the accepted formats or size limit when relevant. In locked or read-only states, show the file and any permitted preview or download actions. Follow the owning screen's save and authorization rules. [Shared dropzone](resources/views/components/ui/file-dropzone.blade.php)

### Uploaded file preview

The **Final Business Plan** preview in **DND → Dealer Development → Dealer Documents** is the standard for uploaded file previews across accounts. Render `<x-ui.file-preview-dialog>` once per page with its existing `uploadedFilePreviewDialog` ID. Use its filename header, PDF or image preview, fallback for other formats, and **Cancel**, **Print**, and **Download** actions. [Shared dialog](resources/views/components/ui/file-preview-dialog.blade.php) · [Final Business Plan field](resources/views/dnd/dealer-development/partials/documents-section.blade.php)

Wire preview triggers in the page's Alpine scope. Supply the dialog's `uploadedFilePreview` state, `canPrintUploadedFile`, and the `closeUploadedFileModal`, `printUploadedFile`, and `downloadUploadedFile` handlers. Use the screen's authorized file URLs for saved files. The DND entry uses `openUploadedFileModal` with its upload registry, and the completed dossier uses `openFileGroup` with saved file metadata. [DND entry wiring](resources/js/ui/dealer-development-entry.js) · [Completed dossier wiring](resources/js/ui/dealer-development-completed.js)

### Input field actions

Use Dealer Information's Facility Classification row as the reference for managing input choices. Place compact, borderless text buttons to the right of the label, centered with a 4px gap. Use the body font in bold, a 13px leading icon, visible keyboard focus and a soft hover background. Use cobalt plus for Add, cobalt pencil for Modify, and muted circle-minus for Remove. Give short labels a field-specific accessible name. Reuse `dd-inline-action-link` and `dd-remove-facility-option` in Dealer Development.

Group Add Document and Remove Document with the same treatment before the section status badge. Keep file upload, preview, replacement and download controls under the document upload standard. Keep record editing and dialog confirmation buttons under the record action standard.

### Record and file actions

Use `<x-ui.button>` for primary **Save Changes** with `<x-icons.save>` in the icon slot, secondary **Cancel**, and secondary **Edit** with `<x-icons.pencil>`. The standard edit action group contains these actions. Use workflow-specific draft actions only where the workflow requires them.

Use the existing red **Download Template** and **Import File** buttons with their download and upload icons. Use `<x-ui.export-button>` for the template link, `<x-ui.import-button>` to open the file chooser, and `<x-ui.export-pdf-button>` for PDF export. The standard shows the import trigger alone for file selection and uses the PDF export action for preview when the screen supports it. Omit the standalone **Worksheet file** picker and **Preview PDF** button from this pattern.

**Button behavior.** Give native buttons a visible keyboard focus state. Use links for navigation and downloads, `type="button"` for local actions, and submit buttons for form submissions. Give icon-only buttons an accessible name. Disable actions when their prerequisites are missing and explain the prerequisite nearby when the user can resolve it.

**Record actions.** Edit opens the current values in an editable state. Cancel discards the current unsaved edits and restores the last saved values. Save Changes runs validation and shows **Saving…** while pending. Follow the shared [interaction states](#interaction-states-and-copy) and show success after the save completes. [DND section actions](resources/views/dnd/dealer-development/partials/section-actions.blade.php)

**File actions.** Download Template downloads the current import template. Import File opens the file chooser. Cancelling it leaves the form as it was. Validate the selected file before accepting it and show specific file or row errors. PDF export opens the preview where a preview handler is wired and uses the authorized download link otherwise. [PDF export component](resources/views/components/ui/export-pdf-button.blade.php)

### Document request badges

Use `<x-ui.document-request-preview>` for sent and received requests. Completed badges show only the request label. Pending badges keep the outstanding file count.

### Request notification summaries

Use the same direction as the signed-in user's request list. A request that needs action appears under **Received Requests**. Name the requested document or document count and the team asking for it. A response to a request the user sent appears under **Sent Requests**. Say which requested documents were received or updated and identify the team that provided them. Include the dealer and elapsed time in the notification summary. General uploads without a request appear under **Document Updates**.

| Request sender | Recipient | Requested work |
| --- | --- | --- |
| DND | Permits & Licenses | VAT Form 2303, SEC Registration, and GIS for Dealer Development |
| DND | BIR | Financial Statement for Dealer Development |
| Permits & Licenses | DND | Supporting files for the Business Permit checklist |
| Sales Support | Permits & Licenses | Business Permit CTC and receipt for the LTO workflow |
| Sales Support | Inventory | Signed unsold-unit document for the LTO renewal cycle |

### Toast notifications

Use the shared workflow toast card for transient feedback. Lead with a short outcome, add one line of context or the next action, and identify success, information, or warning with both an icon and color. Stack consecutive toasts and allow each to be dismissed independently. Dealer Development toasts stay visible for seven seconds, or ten seconds for warnings. Hover or keyboard focus pauses dismissal. Use inline alerts or validation for feedback that needs to stay visible. [Workflow toast card](resources/views/components/ui/workflow-toast-card.blade.php)

### Status badges

Use the existing `<x-ui.badge>` implementation as the standard for workflow and deadline statuses across accounts. Keep each workflow's implemented status labels and state rules. Use the shared semantic variant that represents the actual state, and show the status in text wherever the badge appears. Use the same label and variant when displaying the same workflow state in a list, detail page, or dashboard. Reserve badges for meaningful states and keep ordinary metadata as text so important statuses remain easy to scan. [Shared status badge](resources/views/components/ui/badge.blade.php)

### Compliance checklist

Use the **Permits → Compliance checklist** as the standard. Keep its progress count and bar, grouped requirements, status indicators, document links, and validity labels. Omit **Replace** from checklist rows. [Permits checklist](resources/views/permits-licenses/sites/partials/permits-lifecycle-rail.blade.php)

### List filters

The **Sales Support → LTO Renewal** filter bar is the standard for list filters across accounts. Place a shared panel above the results with `<x-ui.filter-toolbar>`, a labeled search field first, and the screen's labeled filter selects next. Use the shared `filter-search` and `filter-select` components with leading icons and the existing active-value highlight. Put the primary **Apply Filters** and secondary **Reset** actions after the fields. [Sales Support LTO Renewal filter bar](resources/views/sales-support/renewals/index.blade.php)

**Behavior.** Apply Filters submits the selected values with a GET action. Bind the controls to the current query so refresh, pagination, and returning to the list preserve the applied filters. Reset clears the filter values and preserves relevant settings such as the selected layout. For in-place refresh, give each replaced region a stable, unique `data-filter-region` and retain the current results if the request fails. [Filter interactions](resources/js/ui/page-filters.js)

### Interaction states and copy

| Situation | What the user should see or be able to do |
| --- | --- |
| A directory is empty | Name the missing records and offer the available first action. When filters produce zero matches, keep the query visible and provide a way to clear or change it. |
| A save or filter refresh is pending | Keep the triggering control in place. For a save, show a specific label such as **Registering…** and prevent repeat submissions while it is pending. For a filter refresh, keep the current rows visible and mark the changing region with `aria-busy`. [Filter interactions](resources/js/ui/page-filters.js) |
| Validation or a request fails | Use `<x-ui.alert>` or `<x-ui.validation-banner>` for feedback that needs attention. Name the affected field and the correction. Keep the user's entries. For a request failure, say which action failed and offer retry when available. Keep information needed for recovery visible until the user can act. |
| An action is unavailable | If a prerequisite blocks progress, explain it beside the action. For a value the user can inspect but cannot edit, use the read-only treatment. |
| A state changes | Use brief feedback on the affected control or region. Shared buttons and inputs transition in about 150–160ms. Respect reduced motion for transitions and scrolling, and make the final state clear immediately. |
| An in-page panel expands | Use the shared disclosure body for natural-height movement and a subtle fade. Its Lucide down chevron rotates 180°. Opening takes 250ms and closing takes 200ms. Reduced motion applies the final state immediately. |

## Do's and Don'ts

- **Review the rendered task at desktop widths.** Check that long dealer names and filenames keep actions, errors, and focused controls reachable. Compare new entry sections with Dealer Info and Documents for spacing and alignment. When narrow-width verification is requested, check the 768px entry-grid change, the 640px shell and table change, and a 320px viewport. [Desktop frontend scope](AGENTS.md#desktop-frontend)
- **Complete the task by keyboard.** Follow the visible focus indicator through the form, open and dismiss a picker or dialog, and check where focus lands after dismissal or a filter refresh. Keep reading and tab order meaningful when columns collapse.
- **Check the states the task can reach.** Include populated, empty, filtered-empty, pending, invalid, read-only, disabled and successful states where applicable. Target WCAG 2.2 AA. Check text and control contrast, accessible names and labeled states on the rendered backgrounds. Verify 200% text resizing and user-adjusted text spacing on representative desktop screens, including tables, dialogs and long filenames.
- **Avoid page-specific copies of shared controls.** Check the implementation references before introducing a new color, font size or component variant. Use working screens to verify integration. [User Management and file actions](resources/views/admin/users/index.blade.php) · [Areas & Branches directories](resources/views/admin/areas-branches/index.blade.php) · [Entry interactions](resources/js/ui/dealer-development-entry.js)
