# Gateway CMS Design System

## Overview

Gateway Compliance Management System (GW-CMS) uses the Gateway design system. A navy navigation rail frames a light workspace. White panels group records and controls, crimson identifies primary actions, and labeled badges communicate state. Blade renders the page on the server. Alpine.js and small JavaScript controllers handle transient feedback, dialogs and in-place filtering.

| Source | What it defines |
| --- | --- |
| `resources/css/tokens.css` | Shared `--ui-*` colors, font stack, corner radii and shadows |
| `resources/css/shell.css` | Authenticated navigation, topbar, notification popup, toast and dashboard metrics |
| `resources/css/ui.css` and `resources/views/components/ui/` | Primitive styles and their Blade contracts. The template determines which props and slots render. |
| `resources/css/app.css`, `tailwind.config.js`, `postcss.config.js`, `vite.config.js` | Vite bundles the CSS entry and `resources/js/app.js`. CSS imports tokens, shell and UI, then includes Tailwind v3 base, components and utilities. Tailwind extends the sans family and enables the forms plugin. |
| `resources/views/layouts/`, `resources/views/auth/` and `public/css/login-des.css` | App and guest layouts, status overrides, and the standalone login and registration theme |
| `resources/js/ui/` and page Blade templates | Shared dialog, copy and filtering behavior. The owning views supply local styles and scripts for drawers, forms and directories. |

Role visibility follows the authenticated account. System administrators see administration links. DND users see Dealer Network. Both have the Compliance Hub, Notifications and My Profile. Pending modules display their readiness and remain gated through `config/compliance.php`. Server-side authorization, account checks and validation remain authoritative.

## Colors

### Shared palette

All names start with `--ui-`. Grouped entries share a prefix, so `navy-950 / 900` denotes `--ui-navy-950` and `--ui-navy-900`. Values follow the same order.

| Tokens | Values | Use |
| --- | --- | --- |
| `navy-950 / 900 / 800 / 700` | `#03111E / #07152A / #0B2447 / #143352` | Brand surfaces, dark actions and strong contrast |
| `ink / ink-strong / ink-muted / ink-subtle` | `#1D2B41 / #0B2447 / #526482 / #64748B` | Body, titles, supporting copy and hints |
| `crimson-500 / 600 / 700 / soft / border` | `#B42338 / #A51D32 / #8F1B2C / #FFF1F2 / #F3CBD0` | Primary actions, eyebrows, hover and soft-danger treatments |
| `cobalt-600 / 700 / soft` | `#246BFD / #1457DB / #EEF4FF` | Interactive accents and selected filters |
| `focus-outline / focus-ring` | `#246BFD / rgba(36,107,253,0.24)` | Outlined actions and field focus halos |
| `canvas / surface / surface-subtle` | `#F5F6F8 / #FFFFFF / #F8FAFC` | Page, panel and secondary surfaces |
| `border / border-strong / divider` | `#DCE6F2 / #CFDCEB / #E8EEF6` | Panel edges, control outlines and internal separators |
| `input-filled-bg / input-filled-border` | `#F8FAFC / #CBD5E1` | Filled control at rest |
| `input-filled-hover-bg / input-filled-hover-border / input-filled-focus-bg` | `#F1F5F9 / #94A3B8 / #FFFFFF` | Filled control on hover and focus |

### Semantic states

The foreground token is `--ui-status-{state}`. The other columns use its `-bg`, `-accent` and `-border` suffixes where defined. Badge borders have their own translucent CSS values.

| State | Foreground | Background | Accent / border | Badge variants |
| --- | --- | --- | --- | --- |
| New | `#174EA6` | `#E8F0FF` | — | `new`, `open`, `submitted`, `info` |
| Review | `#174EA6` | `#E8F0FF` | `#246BFD / #BFDBFE` | `review`, `under-review`, `assigned` |
| Current | `#A14812` | `#FFEADB` | `#D97706 / #FED7AA` | `in-progress`, `active-work` |
| Done | `#08713A` | `#E3F5E9` | `#16A34A / #BBF7D0` | `done`, `resolved`, `accomplished`, `active`, `success` |
| Closed | `#6D28D9` | `#EDE9FE` | `#7C3AED / #DDD6FE` | `closed`, `archived` |
| Pending | `#526174` | `#EDF1F5` | — | `pending`, `cancelled`, `inactive`, `neutral` |
| Danger | `#B42338` | `#FFF1F2` | — | `danger`, `denied`, `overdue`, `error`, `brand` |

### Surface-specific colors

- **Shell.** The sidebar gradient runs from `#07152A` through `#061326` to `#081629`. The active link is `#E51E26` with white text. Dashboard metric stripes use crimson for Open Audits, amber for In Progress, green for Compliant, violet for Active Branches and red for Overdue Items.
- **Login and registration.** Graphite `#0B0F1A / #111827 / #1A2033`, fog `#F5F6F8` and slate `#8A94A6 / #4B5563` frame the form. Gateway red `#E31C3D` accents focus and submit, with `#C4162F` on button hover. The beams use red and `#2F6FED` blue. Success and error accents use `#1D9E75` and `#DC2B2B`.
- **Guest layout.** Password recovery, reset and required password change use the guest layout's local navy `#03111E / #081C2D`, red `#F21F3A`, light text `#F7FAFC` and muted `#B9C4D2`. Email verification and password confirmation use Tailwind utility markup within that same layout.

## Typography

The app body and UI primitives use `--ui-font-sans` (`Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif`). Login and registration explicitly request Inter weights 400–800 and fall back to Arial and Helvetica. The app layout relies on available fonts. Tailwind's `font-sans` utility starts with Figtree.

| Element | Implemented type |
| --- | --- |
| Page title and eyebrow | Title 24px/800, line-height 1.2. Eyebrow 10px/800, uppercase, 1px tracking. |
| Panel and dialog titles | Panel 16px/800, dialog 17px/800. Supporting text 13px and 12.5px respectively. |
| Navigation and dashboard | Menu links 14px/500, active 700. Metric labels 12px/600 and values 29px/800 on desktop. |
| Forms and actions | Field labels 12px/700, controls 13px, hints and errors 11.5px. Medium buttons 12.5px/700. |
| Table and badge | Column headings 10px/800 uppercase, cells 12.5px, reference links 12.5px/800 monospace. Badges 11px/800 or 10px small. |
| Login and registration | Both templates render a 10px/800 uppercase brand kicker with 0.14em tracking, followed by 13px intro text. Labels are 11px/700 and inputs 12px/500. |

## Layout

### Application shell

- The sticky sidebar is 258px wide and `100dvh` tall. It contains the circular Gateway emblem, wordmark, grouped scrollable menu and bottom logout action. Desktop collapse produces a 76px icon rail. The toggle persists the choice under `gateway-cms-sidebar-collapsed` and updates its accessible name and expanded state.
- The white topbar has a **66px minimum height**. The bell and My Profile link sit on the right. A 38px circular photo falls back to the user's initial. At 1180px and below, long names and roles truncate.
- At **640px and below**, the sidebar becomes a fixed drawer up to `min(258px, 85vw)` wide. Opening it focuses the first menu link and makes the main area inert. Closing via the toggle, backdrop or Escape returns focus to the menu button. The topbar hides the role. Page padding changes from `10px 20px` to `10px 16px 20px`.

### Page composition and responsiveness

| Surface | Existing layout |
| --- | --- |
| Header and panels | Page title and action group wrap with a 16px gap and 20px bottom margin. Panel headers use `10px 15px` padding, bodies 20px and footers `14px 20px`. At ≤640px, headers and footers use `14px 16px` and bodies 16px. Compact footers use 8px vertical padding. |
| Dashboard and Compliance Hub | Dashboard metrics use a 16px gap and 5 columns, then 3 at ≤1150px, 2 at ≤640px and 1 at ≤420px. Activity, quick links and module readiness follow. The Hub uses a 1400px wrapper and auto-fit module panels with a 290px column minimum. |
| Directories | Both directories cap at 1600px. Areas & Branches offers a stacked-capable table or region panels in 1, 2 (`lg`) or 3 (`2xl`) columns. Dealer Network uses auto-fit summary cards and directory columns based on **container** width, moving from 1 to 2 at 38rem and to 3 at 57rem. |
| Administration and profile | Roles, settings and audit logs cap at 1480px. Role cards stack at ≤850px. Settings uses 3, 2 (≤1050px) or 1 (≤650px) columns. The audit table keeps an 850px minimum width in a horizontal scroller. Profile caps at 980px, with a 16px-gap two-column form that stacks at ≤640px. Notifications cap at 1120px. |
| Authentication | Login and registration center cards up to 390px and 440px wide with a 13px form gap and 46px input shells. At ≤480px padding and orb size shrink. At heights ≤680px and widths ≥481px the card aligns toward the top. Guest password cards cap at 440px, use 52px controls and reduce padding at ≤520px. |

## Elevation & Depth

| Surface | Treatment |
| --- | --- |
| Panel and table | 1px border and `--ui-shadow-card` (`0 8px 22px rgba(13,39,77,0.04)`). Dividers separate headers, bodies and footers. |
| Metric card | At rest, `0 4px 16px rgba(13,39,77,0.03)`. Hover and keyboard focus lift the card 2px, deepen its shadow and turn its border crimson. |
| Mobile navigation and notifications | Backdrop, drawer and menu button use z-index 30, 31 and 32. The bell panel uses 200 and the top-right toast 300. On mobile the bell panel is fixed 64px from the top. |
| Native dialog | `--ui-shadow-dialog` is `0 24px 60px rgba(3,17,30,0.32)`. The modal backdrop uses `rgba(3,17,30,0.68)` with 3px blur. |
| Login and registration | Static diagonal beams sit behind a translucent gradient card with a thin red edge, 14px backdrop blur, a deep shadow and subtle red glow. The white brand orb and submit button lift 1px on hover. |

Buttons transition over 160ms and ordinary inputs over 150ms. Reduced-motion rules remove transitions from shared buttons, inputs, selects and textareas, suppress submenu motion, and shorten login transitions. These rules cover specific selectors.

## Shapes

- `--ui-radius-sm` **6px** for small buttons and dialog close controls. `--ui-radius-md` **8px** for regular buttons, alerts and file inputs. `--ui-radius-lg` **12px** for panels, table shells and native dialogs. `--ui-radius-pill` **999px** for text badges.
- Text controls and read-only values use **7px** corners. Metric cards use **11px** corners and a **5px** top stripe. Panel icons sit in **34px** squares with **9px** corners. Avatars, 6px badge dots and 28px step markers are circular.
- Login and registration cards use **15px** corners and an **82px** circular orb on desktop. Guest password cards use **16px** corners. User Management's full-height right drawers have square corners.

## Components

### Actions and forms

| Blade primitive | Contract |
| --- | --- |
| `<x-ui.button>` | Defaults to a primary submit button. An `href` renders an anchor. Variants are `primary`/`crimson`, `navy`, `success`, `secondary`/`outline`, `danger`, `soft-danger` and `ghost`. Sizes `sm`, `md` and `lg` have minimum heights of 32/40/44px. Supports `block`, `icon-only`, `icon` and `trailing` slots. Disabled styling uses 0.55 opacity. Keyboard focus uses a 3px cobalt outline with a 2px offset. |
| `<x-ui.back-button>` | Compatibility template with no rendered markup. User and branch detail pages supply explicit secondary links such as “Back to Users”. |
| `<x-ui.export-button>` | Shared export link with compact crimson row-action styling, the small `soft-danger` button and a 13px Lucide download icon. Pass the export URL as `href` and the visible action text in the slot. User Management uses “Export Users” for its CSV download. |
| `<x-ui.import-button>` | Import trigger with the same compact crimson styling as export and a 13px Lucide upload icon with an upward arrow. Pass the visible label in the slot and use `data-dialog-open`, `aria-controls` and `aria-haspopup="dialog"` when opening an import dialog. User Management uses “Import Users” to open its CSV import drawer. |
| `<x-ui.export-pdf-button>` | Uses the shared export link with the visible “PDF” label. Pass the CMS export URL as `href` and the report name or record identifier as `reference` for a label such as “Export PDF for November Audit Summary”. |
| `<x-ui.field>` | Wraps the label, control, optional hint and first validation error. `full` spans a grid row. `required` adds an asterisk and screen-reader text. Give the control its own `required` attribute. Match label and control IDs and pass `aria-describedby` for hint/error IDs where applicable. |
| `<x-ui.input>`, `<x-ui.select>`, `<x-ui.textarea>` | Full-width controls with 40px minimum height, `8px 11px` padding and a cobalt border/3px halo on focus. Select has an inset chevron. Textarea starts at 92px and resizes vertically. `invalid` or a matching Laravel error bag sets `aria-invalid` and the crimson error treatment. |
| `<x-ui.file-input>`, `<x-ui.readonly>` | Native file picker with dashed border and keyboard outline. Read-only values render as non-editable text blocks. Apply `filled` or `variant="filled"` per field/control or panel, or use the existing `ui-form-filled` and `ui-fields-filled` containers. |
| `<x-ui.submission-token>` | Hidden UUID input that reuses a valid previous submission token after validation. |

The User Management header uses `size="md"` on both file actions for a 32px minimum height and 15px icons. The default `sm` size is the compact row action.

### Structure, data and filters

- **`<x-ui.page-header>`** renders an optional eyebrow, an `h1` and the `meta` and `actions` slots. **`<x-ui.panel>`** renders a section with a title (`h2`–`h4`), optional subtitle, icon, actions, custom header and footer. `flush` selects the flush body class. `footer-class` accepts the compact footer treatment.
- **`<x-ui.table>`** accepts a screen-reader caption, `toolbar`, `head`, row content, `empty` and `pagination`. Supply the empty slot conditionally. The default `stacked` mode visually hides the header at ≤640px and pairs each cell with its `data-label`. Other modes retain the horizontal overflow wrapper.
- **`<x-ui.dashboard-card>`** supports static or linked cards, an icon, tone, value, hint, small/active states and optional substat links or children. **`<x-ui.filter-cards>`** composes these from filter maps, preserves specified query parameters and clears a selected filter when activated again. **`<x-ui.dashboard-summary-card>`** is the inherited ticket-filter wrapper. See the implementation differences below before using these on CMS pages.
- **`<x-ui.stepper>`** renders a horizontally scrollable, labeled sequence. Steps can have subtitles. Earlier steps have checkmarks and the current step has `aria-current="step"`. The app layout includes `layouts/status-colors.blade.php` after the main content to apply inherited step and badge aliases, including orange for current work, blue for current under-review and green for done.

**Filter toolbar.** Place `<x-ui.filter-toolbar>` in a table's `toolbar` slot or a standalone panel. Pass the list URL as `action` and an accessible form name as `aria-label`. The wrapping GET form accepts controls in its default slot. Submit defaults to “Search”. Set `submit-label` to override it. A `reset-url` adds the secondary Reset link and can retain the selected layout.

| Control | Binding | Empty state |
| --- | --- | --- |
| `<x-ui.filter-search>` | Unique `id`, visible `label`, current `value`, optional icon and placeholder. Default name is `search`. | Empty input |
| `<x-ui.filter-select>` | Unique `id`, visible `label`, `name`, `value`, `options` keyed by query value, `all-label`. Optional icon and `highlighted` selection. | Area/region (`area_id` or `region`), brand (`brand_id`) and branch (`branch_id`) use “All areas”, “All regions”, “All brands” or “All branches” as appropriate. |
| Other inputs | Compose a field and control, e.g. `type="month"` on the user and audit lists. | Bind to the server's current filter. |

Enclose the form and results in uniquely named `data-filter-region` elements for in-place updates. `page-filters.js` handles same-page GET submissions, query links and browser history. It cancels superseded requests, marks regions busy, announces updates and restores focus to a matching control or the replacement region. A failed fetch or mismatched region set falls back to full navigation.

### Feedback and overlays

| Blade primitive | Contract |
| --- | --- |
| `<x-ui.badge>` | Text pill with optional decorative dot, medium or small. Uses the state aliases in Colors. Unknown variants fall back to neutral styling. |
| `<x-ui.alert>`, `<x-ui.validation-banner>` | Alerts support title, slot or message list, optional dismissal and a 4px leading border. Info and success use `role="status"`. Warning and error/danger use `role="alert"`. The inline validation banner also uses `role="alert"`. Its optional form binding focuses the first invalid field. |
| `<x-ui.toast>`, `<x-ui.submission-success>` | Polite, atomic status toast with an accessible dismiss button. Alpine hides it after 5000ms by default, pauses on hover or focus, and restarts the timer on exit. Submission success wraps the toast with a title, optional reference and assignment or intro text. |
| `<x-ui.dialog>` | Native dialog with `sm/md/lg/xl` width caps of 440/520/740/900px, 32px total viewport clearance and a scrollable body. Supports default, success, danger and info headers, icon/header/footer slots and title/description ARIA links. `data-dialog-open` targets an ID, `data-dialog-close` closes the nearest dialog, and `open` requests auto-open on page load. `dismissible` controls the close button and backdrop click. |
| `<x-ui.confirm-dialog>`, `<x-ui.notification-modal>` | Confirmation composes a small dialog, message, secondary Cancel and a danger confirm action by default. The inherited notification dialog composes an unread badge, item list, empty state and footer actions. The CMS topbar uses its own popup. |

### Icons and local interactions

- **Iconography.** Use the licensed Lucide Blade components in `resources/views/components/icons/`. SVGs share a 24×24 viewBox, no fill, 2-unit `currentColor` strokes and rounded caps and joins. Most default to 18×18px. Copy, external-link and filter default to 16×16px. The SVGs are decorative (`aria-hidden`, `focusable="false"`). Give the containing action visible text or an accessible name.
- **Shell notifications.** The bell toggles a named panel, updates `aria-expanded`, refreshes on open and closes on outside click or Escape. Escape restores focus to the bell. The unread count caps visually at `99+`. The current CMS controller supplies zero unread and an empty list.
- **Authentication.** Login and registration use native inputs with inset icons. Their eye buttons update the input type, icon, accessible label and `aria-pressed`. The local demo-account picker fills the form and focuses Sign In. At ≥1024px it sits beside the centered login card.
- **Administration and profile.** Named validation bags reopen the relevant create/import dialog after a server error. Closing a user drawer restores focus to its opener. Account creation and CSV import use right drawers capped at 41rem and 35rem. The user form filters primary branches by area and enhances the additional-branch multiselect with synchronized checkboxes, Select All and Clear All. Profile previews a selected photo and uses Alpine to dismiss the password “Saved.” message after two seconds.
- **Other reusable Blade components.** The top-level `resources/views/components/` directory retains the Tailwind primary/secondary/danger buttons, label/input/error/status components, nav links, application logo and submission-success wrapper. Its Alpine dropdown uses outside-click dismissal and a 200ms/75ms enter/leave transition. Its named modal handles open/close events, Tab cycling, Escape, backdrop dismissal and body scroll locking. The shared native dialog/copy controller also supports `data-copy-text` with a temporary “Copied!” label.

### Documented and implemented differences

| Earlier description or apparent API | Current source behavior |
| --- | --- |
| Mobile drawer below 640px and a 66px topbar | Both the CSS and the layout script include 640px in the mobile range. The topbar sets a minimum height. |
| Animated authentication beams | `login-des.css` positions and rotates static gradient lines. Hover and focus transitions apply to controls and the orb. |
| Cobalt focus across auth and shell, WCAG 2.2 AA accessibility | AA is the project's accessibility target. Login uses red field focus and a fog-colored submit outline. Dashboard metrics use a crimson border and lift on focus. The admin reset dialog's password visibility toggle has `tabindex="-1"`. Source inspection alone cannot establish conformance. |
| Back button listed as an action and submission success listed under dialogs | `back-button.blade.php` renders nothing. `ui/submission-success.blade.php` delegates to a toast, despite the modal styles retained in `ui.css`. |
| Header props and slots suggest optional copy | The page header accepts `subtitle`, `backUrl` and `backLabel` without rendering them. Profile passes a subtitle. Dealer Network supplies a `badge` slot that the header does not consume. The panel accepts `eyebrow` in its header condition but emits no eyebrow text. |
| Inherited cards and notification modal listed in the library | The live dashboard uses `.dashboard-metric-card`. The shared stylesheets have no `.branch-card` or `.branch-summary` rules for the inherited card family. The summary wrapper references an absent `App\Services\TicketListFilters`. The notification modal defaults to an undefined `requests.notifications` route. The CMS popup links to `notifications.index`. |

## Do's and Don'ts

| Do | Don't |
| --- | --- |
| Compose CMS screens from existing Blade primitives, Gateway assets and role-appropriate actions. | Introduce another palette, icon family or navigation pattern for the same task. |
| Pair status colors with meaningful text. Name icon-only actions for the specific record and retain visible keyboard focus. | Rely on a colored dot, icon or placeholder alone to convey meaning. |
| Use anchors for destinations and `type="button"` for non-submitting triggers. Keep server-side validation, CSRF and authorization on mutations. | Treat hidden navigation, disabled styling or client validation as an access check. |
| Preserve field IDs, error-bag names, descriptions, table captions and mobile cell labels. | Drop context when a table stacks, a dialog reopens or a filter refresh replaces the results. |

## Use Case

**PDF export.** Use the PDF wrapper wherever a GW-CMS screen has a PDF export URL. It inherits the appearance of `<x-ui.export-button>`. Add `preview-url` on pages with a CMS preview dialog that handles `data-pdf-preview-trigger` and `data-pdf-preview-url`. The export URL remains the link destination for direct access.

```blade
<x-ui.export-pdf-button :href="$pdfExportUrl" :reference="$recordReference" />
```

**Areas & Branches** shows how the pieces work together in `resources/views/admin/areas-branches/index.blade.php`. The page header holds creation actions. A panel groups the filters and layout switch. The selected layout uses a navy button with `aria-current`. Applying filters shows the result count and labeled badges. Reset clears the filters and retains the layout. Vertical mode uses a captioned table with labeled row actions. Horizontal mode groups linked branch rows into region panels. A destructive action opens a named danger dialog with Cancel focused.

**User Management** uses the same GET toolbar inside the table's `toolbar` slot. This excerpt shows the search control. The full page also includes a month field, pagination and an empty state.

```blade
<x-ui.filter-toolbar :action="route('admin.users.index')" :reset-url="route('admin.users.index')"
    aria-label="Filter user accounts">
    <x-ui.filter-search id="user-search" label="Search Users" :value="request('search')" />
</x-ui.filter-toolbar>
```
