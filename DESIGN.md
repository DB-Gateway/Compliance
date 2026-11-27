# Gateway CMS Design System

## Overview

Gateway Compliance Management System (GW-CMS) uses the Gateway design system. A navy navigation rail frames a light workspace. White panels group records and controls, crimson identifies primary actions, and labeled badges communicate state. Blade renders the page on the server. Alpine.js and small JavaScript controllers handle transient feedback, dialogs and in-place filtering.

| Source | What it defines |
| --- | --- |
| `resources/css/tokens.css` | Shared `--ui-*` colors, `--ui-type-*` typography scale, font stack, corner radii and shadows |
| `resources/css/shell.css` | Authenticated navigation, topbar (including optional leading page header slot), notification popup and toast styles |
| `resources/css/dashboard-cards.css` | Modular `.branch-summary` grid, `.branch-card` tones, substats, dropdown menus and compact stacks |
| `resources/css/ui.css` and `resources/views/components/ui/` | Primitive styles and their Blade contracts. The template determines which props and slots render. |
| `resources/css/dealer-development.css` | Shared sticky horizontal stepper (`.ui-sticky-stepper*`), searchable combobox (`.ui-combobox*`), multi-section entry layout (`.dd-entry-page`), document sub-parts, `<x-ui.file-dropzone>`, repository list, confirmation bar, floating status toast and Dealer Development index table styles |
| `resources/css/app.css`, `tailwind.config.js`, `postcss.config.js`, `vite.config.js` | Vite bundles the CSS entry and `resources/js/app.js`. CSS imports tokens, shell, dashboard cards, UI and dealer-development styles, then includes Tailwind v3 base, components and utilities. Tailwind extends the sans family and enables the forms plugin. |
| `resources/views/layouts/`, `resources/views/auth/` and `public/css/login-des.css` | App and guest layouts, status overrides, and the standalone login theme |
| `resources/js/ui/` and page Blade templates | Shared dialog, copy, filtering and multi-section entry (`dealer-development-entry.js`) behavior. The owning views supply local styles and scripts for drawers, forms and directories. |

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
| `input-bg / input-border` (`input-filled-bg / input-filled-border`) | `#F8FAFC / #CBD5E1` | Default subtle tinted control at rest for clear distinction on white panels |
| `input-hover-bg / input-hover-border / input-focus-bg` (`input-filled-hover-* / input-filled-focus-bg`) | `#F1F5F9 / #94A3B8 / #FFFFFF` | Default control on hover and crisp white lift on focus |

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
- **Login.** Graphite `#0B0F1A / #111827 / #1A2033`, fog `#F5F6F8` and slate `#8A94A6 / #4B5563` frame the form. Gateway red `#E31C3D` accents focus and submit, with `#C4162F` on button hover. The beams use red and `#2F6FED` blue. Success and error accents use `#1D9E75` and `#DC2B2B`.
- **Guest layout.** Password recovery, reset and required password change use the guest layout's local navy `#03111E / #081C2D`, red `#F21F3A`, light text `#F7FAFC` and muted `#B9C4D2`. Email verification and password confirmation use Tailwind utility markup within that same layout.
- **Multi-section entry states.** Active section panels border in `#BFD4F2` with a soft cobalt shadow (`rgba(36,107,253,0.08)`). Completed sections and attached file dropzones shift to green (`--ui-status-done-border` / `#86EFAC` step connector / `#F3FBF6` dropzone fill). Incomplete or needs-attention steps and panels use amber (`#FFFBEB` fill, `#FDE68A` border, `#B45309` ink, `#D97706` icon, `#FEF3C7` hover, `#FCD34D` connector). Idle file dropzones accent their circular icon with `--ui-crimson-soft` / `--ui-crimson-500` and hover to a crimson dashed edge on `#FFFAFA`.

## Typography

The app body and UI primitives use `--ui-font-sans` (`Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif`). Shared scale tokens in `resources/css/tokens.css` anchor standard screens: `--ui-type-page-title` (`1.5rem` / 24px), `--ui-type-panel-title` (`1rem` / 16px), `--ui-type-control` (`0.875rem` / 14px), `--ui-type-body` (`0.8125rem` / 13px) and `--ui-type-caption` (`0.75rem` / 12px). The login page explicitly requests Inter weights 400–800 and falls back to Arial and Helvetica. The app layout relies on available fonts. Tailwind's `font-sans` utility starts with Figtree.

| Element | Implemented type |
| --- | --- |
| Page title, topbar and eyebrow | Page title `--ui-type-page-title` (24px/800, line-height 1.2). Standard topbar title (`.gateway-topbar-title`) 19px/800 (16px at ≤640px). Eyebrow 10px/800, uppercase, 1px tracking. |
| Panel and dialog titles | Panel `--ui-type-panel-title` (16px/800, line-height 1.3) with `--ui-type-body` (13px, line-height 1.5, `max-width: 70ch`) subtitles. Dialog 17px/800 with 12.5px supporting text. |
| Navigation and dashboard | Menu links 14px/500, active 700. Metric labels 12px/600 and values 29px/800 on desktop. |
| Forms and actions | Field labels `--ui-type-caption` (12px/700), standard controls `--ui-type-control` (14px; 16px at ≤640px to prevent mobile auto-zoom), hints and errors `--ui-type-caption` (12px). Medium buttons 12.5px/700. |
| Multi-section entry forms (`.dd-entry-page`) | Elevated readability scale for sustained data entry: fluid topbar title (`.dd-entry-title`) `clamp(1.375rem, 1rem + 1.3vw, 2rem)` (22–32px/800, line-height 1.15, `-0.025em` tracking); fluid panel title `clamp(1.125rem, 1rem + 0.5vw, 1.375rem)` (18–22px/800, line-height 1.25); sentence/title-case sub-part titles (`.dd-part-title`) 17px/700; field labels and panel subtitles 14px (`--ui-type-control`); controls 16px (`1rem`, line-height 1.5) with 44px minimum height; stepper text and inline field actions 13px (`--ui-type-body`); dropzone title 16px/700 with 14px format hint and attached-file chip. |
| Table and badge | Column headings 10px/800 uppercase, cells 12.5px, reference links 12.5px/800 monospace. Badges 11px/800 or 10px small. |
| Login | The template renders a 10px/800 uppercase brand kicker with 0.14em tracking, followed by 13px intro text. Labels are 11px/700 and inputs 12px/500. |

## Layout

### Application shell

- The sticky sidebar is 258px wide and `100dvh` tall. It contains the circular Gateway emblem, wordmark, grouped scrollable menu and bottom logout action. Desktop collapse produces a 76px icon rail. The toggle persists the choice under `gateway-cms-sidebar-collapsed` and updates its accessible name and expanded state.
- The white topbar has a **66px minimum height** and `0 20px` horizontal padding. Pages can render their primary `<h1>` inside `<x-slot:topbar-header>` (`.gateway-topbar-leading`, `margin-right: auto`), eliminating redundant in-page headers and breadcrumb rows on focused workflow screens. The bell and My Profile link sit on the right. A 38px circular photo falls back to the user's initial. At 1180px and below, long names and roles truncate.
- At **640px and below**, the sidebar becomes a fixed drawer up to `min(258px, 85vw)` wide. Opening it focuses the first menu link and makes the main area inert. Closing via the toggle, backdrop or Escape returns focus to the menu button. Topbar padding shifts to `0 18px 0 66px` to clear the fixed menu button and hides the role; on `.dd-entry-title` entry screens, topbar gap tightens to 8px and `.gateway-user-info` becomes `sr-only` so the title, bell and avatar remain unobstructed. Page padding changes from `16px 20px 24px` to `12px 16px 20px`.

### Page composition and responsiveness

| Surface | Existing layout |
| --- | --- |
| Header and panels | Page title and action group wrap with a 16px gap and 20px bottom margin when `<x-ui.page-header>` is used. Panel headers use `12px 20px` padding (12px gap), bodies 20px and footers `14px 20px`. At ≤640px, headers and footers use `14px 16px` and bodies 16px. Compact footers use 8px vertical padding. |
| Multi-section entry forms | Capped at `1120px` centered with `36px` bottom padding (`.dd-entry-page`). Places `<x-ui.sticky-stepper>` (`16px` bottom margin) above a `16px`-gap vertical stack of section panels (`.dd-sections`) anchored with `scroll-margin-top: 116px` (`128px` at ≤768px). Field grids (`.dd-form-grid`, `.dd-part-grid-2`) use 2 equal columns with a `20px 24px` gap and stack to 1 column at ≤768px (`14px` gap on `.dd-form-grid`). Grouped document sub-parts (`.dd-parts-stack`) use a `32px` gap and `16px`-padded bordered sub-boxes (`.dd-part-box`). Split section footers anchor Cancel/Back left and `Save as Draft` + primary Save right. At ≤640px, entry panel headers stack vertically and footers flip to `column-reverse` with full-width stretched buttons so primary actions stay above Cancel/Back. Unimplemented later phases appear in a compact informational `Upcoming` panel rather than empty form cards. |
| Dashboard and Compliance Hub | Modular dashboard cards (`.branch-summary` / `<x-ui.dashboard-cards>`) use a 12px gap and 1–5 configurable columns (4 by default), moving to 2 columns at ≤1000px (for 3–5 column grids) and 1 column at ≤640px. Compact stacked columns (`.branch-summary-stack`) share the 12px gap. The Hub uses a 1400px wrapper and auto-fit module panels with a 290px column minimum. |
| Directories | Both directories cap at 1600px. Areas & Branches offers a stacked-capable table or region panels in 1, 2 (`lg`) or 3 (`2xl`) columns. Dealer Network uses auto-fit summary cards and directory columns based on **container** width, moving from 1 to 2 at 38rem and to 3 at 57rem. |
| Administration and profile | Roles, settings and audit logs cap at 1480px. Role cards stack at ≤850px. Settings uses 3, 2 (≤1050px) or 1 (≤650px) columns. The audit table keeps an 850px minimum width in a horizontal scroller. Profile caps at 980px, with a 16px-gap two-column form that stacks at ≤640px. Notifications cap at 1120px. |
| Authentication | The login page centers a card up to 390px wide with a 13px form gap and 46px input shells. At ≤480px padding and orb size shrink. At heights ≤680px and widths ≥481px the card aligns toward the top. Guest password cards cap at 440px, use 52px controls and reduce padding at ≤520px. |

## Elevation & Depth

| Surface | Treatment |
| --- | --- |
| Panel and table | 1px border and `--ui-shadow-card` (`0 8px 22px rgba(13,39,77,0.04)`). Dividers separate headers, bodies and footers. Entry section panels (`.dd-section-panel`) set `overflow: visible` with matched inner header/footer corner radii so combobox menus never clip; active sections elevate with `#BFD4F2` border and `0 8px 24px rgba(36,107,253,0.08)`. |
| Sticky stepper | Sticks at `top: 0` (`z-index: 20`) inside a canvas-to-transparent fade wrapper. Uses `rgba(255,255,255,0.98)`, `8px` backdrop blur and `0 4px 16px rgba(11,36,71,0.05)` at rest, deepening when stuck (`.is-stuck`) to `--ui-border-strong` and `0 10px 26px rgba(11,36,71,0.10)`. |
| Combobox menu | Floats `5px` below the input at `z-index: 40` with `--ui-border-strong` and `0 14px 30px rgba(11,36,71,0.12)`. Scrollable option list caps at `220px` above a subtle pinned action footer. |
| Dashboard card | At rest, `0 4px 12px rgba(11,36,71,0.04)` with a 4px top accent stripe and subtle corner circle watermark. Linked cards lift 2px and deepen to `0 5px 16px rgba(11,36,71,0.12)` on hover or focus-within (lift is suppressed on static cards and inside `[data-filter-region]`). Active cards tint their surface with an 8% accent mix and 2px focus ring. Substat dropdown menus float at z-index 30 with `0 10px 24px rgba(11,36,71,0.14)`. |
| Mobile navigation and notifications | Backdrop, drawer and menu button use z-index 30, 31 and 32. The bell panel uses 200 and top-right / entry bottom-right toasts (`.gw-notification-toast`, `.dd-toast-stack`) use 300. Entry floating toasts pair a 4px semantic left border with `0 12px 28px rgba(11,36,71,0.14)`. On mobile the bell panel is fixed 64px from the top. |
| Native dialog | `--ui-shadow-dialog` is `0 24px 60px rgba(3,17,30,0.32)`. The modal backdrop uses `rgba(3,17,30,0.68)` with 3px blur. |
| Login | Static diagonal beams sit behind a translucent gradient card with a thin red edge, 14px backdrop blur, a deep shadow and subtle red glow. The white brand orb and submit button lift 1px on hover. |

Buttons transition over 160ms and ordinary inputs over 150ms. Reduced-motion rules remove transitions from shared buttons, inputs, selects, textareas, dashboard cards (plus hover lift), sticky stepper elements and entry section panels, suppress submenu motion, shorten login transitions, and switch programmatic section scrolling from `smooth` to `auto`. These rules cover specific selectors.

## Shapes

- `--ui-radius-sm` **6px** for small buttons, inline action links, combobox options and dialog close controls. `--ui-radius-md` **8px** for regular buttons, alerts, stepper pills, combobox menus, file inputs, `<x-ui.file-dropzone>` frames and floating entry toasts. `--ui-radius-lg` **12px** for panels, table shells, `<x-ui.sticky-stepper>` cards and native dialogs. `--ui-radius-pill` **999px** for text badges, progress bars, stepper connectors and attached-file chips.
- Text controls and read-only values use **7px** corners. Entry sub-part boxes (`.dd-part-box`), corporate repository lists (`.dd-repo-list`) and inline confirmation bars (`.dd-dispatch-bar`) use **10px** corners. File dropzones use a **1.5px dashed** frame (`112px` minimum height) with a **34px** circular icon badge; repository checklist indicators use **24px** circles. Stepper progress tracks are **6px** tall (`120px` wide on desktop, `92px` at ≤768px) and step connectors are **2px** tall.
- Dashboard cards use **14px** corners and a **4px** top accent stripe; compact stacked cards keep **14px** corners with tighter padding (`9px 12px`) and **32px** icons. Panel and dashboard card icons sit in **34px** squares with **9px** corners. Substat rows use **8px** corners with **9px** circular status dots, and substat dropdown menus use **10px** corners. Avatars, 6px badge dots and 28px step markers are circular.
- The login card uses **15px** corners and an **82px** circular orb on desktop. Guest password cards use **16px** corners. User Management's full-height right drawers have square corners.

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
| `<x-ui.input>`, `<x-ui.select>`, `<x-ui.textarea>` | Full-width controls with 40px minimum height (`44px` and `16px` font inside `.dd-entry-page`), `8px 11px` padding, `14px` (`--ui-type-control`, rising to `16px` at ≤640px) text, and a default subtle slate background tint (`--ui-input-bg: #F8FAFC`, border `#CBD5E1`) to distinguish fields cleanly on white panels. Hover deepens to `#F1F5F9` / `#94A3B8`; focus lifts to crisp `#FFFFFF` with a cobalt border and 3px focus halo. Select uses `height: auto` with an inset chevron. Textarea starts at 92px and resizes vertically. `invalid` or a matching Laravel error bag sets `aria-invalid` and the `#FFFAFB` crimson error treatment. Pass `variant="surface"` if a pure white background is needed on an already tinted container (`filled` / `variant="filled"` remains supported as a backward-compatible alias). |
| `<x-ui.file-dropzone>` | Canonical full-width (`ui-field ui-field-full`) dashed document upload zone (`min-height: 112px`, `20px 24px` padding) for multi-section entry and compliance document forms. Props: `id`, `title`, `model` (Alpine filename binding), `accept`, `formats`. Uses an invisible full-bleed `<input type="file">` linked via `aria-labelledby` and `aria-describedby`. Displays a 34px circular crimson `upload` icon at rest, shifts to green `circle-check` on `#F3FBF6` when attached, and renders a pill-shaped file chip (`.dd-dropzone-file-row`) with `paperclip` icon, wrapped filename and a 44px-tall accessible crimson **Remove** button that clears the input and restores focus. Use uniformly for all uploads in an entry form instead of ad-hoc inline browse inputs. |
| `<x-ui.file-input>`, `<x-ui.readonly>` | Compact native file picker with dashed border and keyboard outline for simple dialogs/drawers (prefer `<x-ui.file-dropzone>` on full document workflows). Read-only values render as non-editable subtle-tinted text blocks. Container-level `ui-form-filled` and `ui-fields-filled` wrappers remain supported alongside the default tinted input surface. |
| Searchable combobox (`.ui-combobox`) | Directory picker pattern for growing master lists (e.g., Registered Companies). Pairs a label-row inline action link (`.dd-field-label-row` + `.dd-inline-action-link`) with a `role="combobox"` input (leading `search` icon, trailing clear `x` and rotating `chevron-down` controls) and a floating `role="listbox"` menu supporting `ArrowUp`/`ArrowDown`/`Enter`/`Escape`, two-line option rows (bold name + truncated subtitle + checkmark), empty search state, and a pinned dashed cobalt footer button (`.ui-combobox-add-btn`) that opens an info `<x-ui.dialog>` pre-filled with the unmatched query and auto-selects the saved record. |
| `<x-ui.submission-token>` | Hidden UUID input that reuses a valid previous submission token after validation. |

The User Management header uses `size="md"` on both file actions for a 32px minimum height and 15px icons. The default `sm` size is the compact row action.

### Structure, data and filters

- **`<x-ui.page-header>`** renders an optional eyebrow, an `h1` and the `meta` and `actions` slots. **`<x-ui.panel>`** renders a section with a title (`h2`–`h4`), optional subtitle, icon, actions, custom header and footer. `flush` selects the flush body class. `footer-class` accepts the compact footer treatment.
- **`<x-ui.table>`** accepts a screen-reader caption, `toolbar`, `head`, row content, `empty` and `pagination`. Supply the empty slot conditionally. The default `stacked` mode visually hides the header at ≤640px and pairs each cell with its `data-label`. Other modes retain the horizontal overflow wrapper.
- **`<x-ui.dashboard-cards>`**, **`<x-ui.dashboard-card>`**, **`<x-ui.dashboard-card-stack>`**, **`<x-ui.filter-cards>`** and **`<x-ui.dashboard-summary-card>`** implement the modular dashboard summary card family imported from IRMS (styled by `resources/css/dashboard-cards.css`). See **Dashboard cards** below for contracts, tones, substat states and defaults.
- **`<x-ui.stepper>`** renders a static, horizontally scrollable lifecycle progress bar for record detail views. Steps can have subtitles. Earlier steps have checkmarks and the current step has `aria-current="step"`. The app layout includes `layouts/status-colors.blade.php` after the main content to apply inherited step and badge aliases, including orange for current work, blue for current under-review and green for done.
- **`<x-ui.sticky-stepper>`** renders the interactive, scroll-synced section navigator for multi-section entry forms (styled in `resources/css/dealer-development.css`). See **Multi-section entry and document forms** below for contracts, step states and interaction rules.

**Filter toolbar.** Place `<x-ui.filter-toolbar>` in a table's `toolbar` slot or a standalone panel. Pass the list URL as `action` and an accessible form name as `aria-label`. The wrapping GET form accepts controls in its default slot. Submit defaults to “Search”. Set `submit-label` to override it. A `reset-url` adds the secondary Reset link and can retain the selected layout.

| Control | Binding | Empty state |
| --- | --- | --- |
| `<x-ui.filter-search>` | Unique `id`, visible `label`, current `value`, optional icon and placeholder. Default name is `search`. | Empty input |
| `<x-ui.filter-select>` | Unique `id`, visible `label`, `name`, `value`, `options` keyed by query value, `all-label`. Optional icon and `highlighted` selection. | Area/region (`area_id` or `region`), brand (`brand_id`) and branch (`branch_id`) use “All areas”, “All regions”, “All brands” or “All branches” as appropriate. |
| Other inputs | Compose a field and control, e.g. `type="month"` on the user and audit lists. | Bind to the server's current filter. |

Enclose the form and results in uniquely named `data-filter-region` elements for in-place updates. `page-filters.js` handles same-page GET submissions, query links and browser history. It cancels superseded requests, marks regions busy, announces updates and restores focus to a matching control or the replacement region. A failed fetch or mismatched region set falls back to full navigation.

**Dashboard cards.** Use the modular card primitives consistently across dashboards and list summaries.

| Blade primitive | Contract |
| --- | --- |
| `<x-ui.dashboard-cards>` | Responsive `.branch-summary` grid container. Accepts `columns` (`1`–`5`, default `4`) and `aria-label` (default `"Dashboard summary"`). Wraps any mix of cards and card stacks. |
| `<x-ui.dashboard-card>` | Single `.branch-card` supporting `title`, optional `href` (omitted renders a static card), `value` (30px tabular total, 24px when `small`), `hint`, `icon` (Lucide icon in `components/icons/`, safely falls back to `inbox`), `tone`, `small`, `active`, `heading-tag` (`h2`–`h4`, default `h2`), `substats`, `pending` and `completed`. |
| `<x-ui.dashboard-card-stack>` | Renders `.branch-summary-stack` inside a single grid column to stack two (or more) compact `<x-ui.dashboard-card :small="true" />` totals vertically. |
| `<x-ui.filter-cards>` | Data-driven wrapper around `<x-ui.dashboard-cards>` that builds query links on `route`, preserves `preserve` params, toggles active filters off when clicked again, generates default `Pending` / `Completed` substats (`status-key`, default `'status'`), resolves substat `children` menus and supports stacked columns via `'stack' => [...]`. |
| `<x-ui.dashboard-summary-card>` | Request-aware wrapper around `<x-ui.dashboard-card>` backed by `App\Services\ListFilters`. Preserves active list filters (`month`, `area_id`, `branch_id`, `brand_id`), detects active card/substat/child query states, toggles active filters back to reset and supports the default `Pending` / `Completed` substats. |

- **Default substats (`Pending` and `Completed`).** Whenever a dashboard card omits both `value` and `substats` (or passes `pending` / `completed` props), it renders two default substat pills: **Pending** (`state-pending`) and **Completed** (`state-completed`), defaulting to count `0`. Pass scalar counts (`:pending="3" :completed="7"`) or arrays (`['count' => 3, 'href' => ..., 'active' => ..., 'children' => [...], 'menu_label' => ...]`). Pass a custom `substats` array to override them (for example, `under_review`, `in_progress`, `resolved`, `closed`), or pass `:substats="[]"` to opt out on a hint-only card.
- **Substat dropdown menus.** Adding a non-empty `children` list to any substat adds `has-substat-menu` to the card and renders a hover/focus-within `.branch-substat-menu` (`role="menu"` / `role="menuitem"`) with optional item counts and active states.
- **Card tones.** `request` / `review` / `submitted` / `new` / `info` (cobalt blue), `all` / `concern` / `pending` / `warning` (amber), `progress` / `current` (orange), `completed` / `resolved` / `done` / `success` (green), `closed` (violet), `danger` / `overdue` / `error` (crimson) and `neutral` (slate).
- **Substat states.** `pending` (amber), `under_review` / `for_assessment` / `review` (blue), `in_progress` / `current` (orange), `for_revision` / `overdue` / `danger` (crimson), `resolved` / `completed` / `compliant` / `done` (green), `closed` (violet) and `neutral` / `cancelled` (slate).

**Multi-section entry and document forms.** Extracted from Dealer Development's `Create New Entry` screen (`resources/views/dnd/dealer-development/create.blade.php` and `partials/documents-section.blade.php`), use these patterns consistently across progressive compliance entry forms.

| Pattern / primitive | Contract and UX behavior |
| --- | --- |
| Topbar `<h1>` header | Place `<h1 class="gateway-topbar-title dd-entry-title">...</h1>` in `<x-slot:topbar-header>`. Omit redundant page headers, breadcrumb trails and generic page subtitles so the sticky stepper and first section panel sit immediately in view. |
| `<x-ui.sticky-stepper>` | Props: `steps` (`id`, `label`, `anchor`, `status`), `initial-completion` (0–100), `initial-completed-count`, `initial-active-id`, `aria-label`, `alpine-controlled` (default `true`). Top row shows the active section label, `X of N available sections completed` and an accessible `role="progressbar"` fill bar (cobalt in progress, green `.is-complete` at 100%). Step pills pair state color with Lucide icons: `pending` (`circle`), `active` (`circle-dot`, `aria-current="step"`), `completed` (`circle-check`) and `incomplete` (`triangle-alert`), plus `is-current-ring` when viewing an already completed or incomplete section. |
| Section panels & upcoming scope | Render each implemented section inside `<x-ui.panel class="dd-section-anchor dd-section-panel">` with a leading icon and a compact status badge (`Step X of N`, `Incomplete` / `Needs Attention`, or `Completed`) in `actions`. List unimplemented future phases in a quiet informational `Upcoming` panel at the bottom rather than empty stub cards or dead stepper anchors. |
| Sub-parts & conditional inputs | Group multi-part document sections with `.dd-parts-stack` (`32px` gap), `.dd-part-head` (17px/700 sentence/title-case `.dd-part-title` + optional soft-cobalt `.dd-template-btn` utility trigger) and `.dd-part-box` (`10px` radius, `16px` padding). Use a collapsible `<details>` block for `Remaining document requirements` when incomplete. Pair status `<x-ui.select>` fields with an `aria-live="polite"` guidance/error line, read-only auto-stamped status dates (derived server-side in `Asia/Manila`), and conditional `<x-ui.file-dropzone>` reveals (`x-show` + `x-cloak`) when an upload applies only after a milestone (or when a file is already attached). Omit decorative `ui-field-hint` copy on self-explanatory fields. |
| Verified repository list & confirmation bar | Render read-only synced documents inside `.dd-repo-list` / `.dd-repo-row` (24px green `circle-check` badge, bold title + maintainer subtitle, `On File` badge and compact cobalt `.dd-view-pdf-btn` opening a read-only `<x-ui.dialog>`). Use `.dd-dispatch-bar` (subtle surface, `10px` radius) for inline yes/no confirmations paired with radio options (`.dd-radio-label`) and a conditional read-only date input (`.dd-dispatch-date`, `148px` desktop / `100%` at ≤768px). Use `.dd-template-preview` inside a `size="lg"` info `<x-ui.dialog>` for live-interpolated template drafts. |
| Split footer, validation & exit guard | Inside `<x-ui.panel>` footer, `.dd-section-footer` anchors `Cancel` or `Back to ...` left and pairs secondary `Save as Draft` (`save` icon) with crimson primary `Save & Continue` (trailing `arrow-right`) or `Save [Section]` right. `Save as Draft` clears errors and saves partial progress asynchronously with an info toast. `Save & Continue` validates the active section client- and server-side (`422`), renders `.ui-validation-banner` + per-field `role="alert"` messages, focuses the first invalid control, and advances smoothly to `next_section` on success. Clicking `Cancel` when dirty opens a `size="sm"` danger `<x-ui.dialog>` (`Keep Editing` vs `Leave Page`). |

### Feedback and overlays

| Blade primitive | Contract |
| --- | --- |
| `<x-ui.badge>` | Text pill with optional decorative dot, medium or small. Uses the state aliases in Colors. Unknown variants fall back to neutral styling. |
| `<x-ui.alert>`, `<x-ui.validation-banner>` | Alerts support title, slot or message list, optional dismissal and a 4px leading border. Info and success use `role="status"`. Warning and error/danger use `role="alert"`. The inline validation banner also uses `role="alert"`. Its optional form binding focuses the first invalid field. |
| `<x-ui.toast>`, `<x-ui.submission-success>` | Polite, atomic status toast with an accessible dismiss button. Alpine hides it after 5000ms by default, pauses on hover or focus, and restarts the timer on exit. Submission success wraps the toast with a title, optional reference and assignment or intro text. |
| `<x-ui.dialog>` | Native dialog with `sm/md/lg/xl` width caps of 440/520/740/900px, 32px total viewport clearance and a scrollable body. Supports default, success, danger and info headers, icon/header/footer slots and title/description ARIA links. `data-dialog-open` targets an ID, `data-dialog-close` closes the nearest dialog, and `open` requests auto-open on page load. `dismissible` controls the close button and backdrop click. |
| `<x-ui.confirm-dialog>`, `<x-ui.notification-modal>` | Confirmation composes a small dialog, message, secondary Cancel and a danger confirm action by default. The inherited notification dialog composes an unread badge, item list, empty state and footer actions. The CMS topbar uses its own popup. |

### Icons and local interactions

- **Iconography.** Use the licensed Lucide Blade components in `resources/views/components/icons/` (including workflow and form icons such as `award`, `briefcase`, `building-2`, `chevron-down`, `circle`, `circle-dot`, `clipboard-check`, `file-text`, `save` and `x`). SVGs share a 24×24 viewBox, no fill, 2-unit `currentColor` strokes and rounded caps and joins. Most default to 18×18px. Copy, external-link and filter default to 16×16px. The SVGs are decorative (`aria-hidden`, `focusable="false"`). Give the containing action visible text or an accessible name.
- **Multi-section entry (`resources/js/ui/dealer-development-entry.js`).** Registers the `dealerDevelopmentEntry` Alpine controller for scroll-spy section tracking, sticky elevation toggling (`.is-stuck`), programmatic section navigation honoring `prefers-reduced-motion`, searchable combobox filtering/keyboard navigation/outside-click commit, asynchronous inline company creation with auto-selection, Manila-timezone status-date auto-stamping, draft vs. continue validation, dirty-state exit confirmation and bottom-right status toasts (4500ms auto-dismiss).
- **Shell notifications.** The bell toggles a named panel, updates `aria-expanded`, refreshes on open and closes on outside click or Escape. Escape restores focus to the bell. The unread count caps visually at `99+`. The current CMS controller supplies zero unread and an empty list.
- **Authentication.** The login page uses native inputs with inset icons. Its password toggle updates the input type, icon, accessible label and `aria-pressed`. The local demo-account picker fills the form and focuses Sign In. At ≥1024px it sits beside the centered login card.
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
| Inherited notification modal listed in the library | The notification modal defaults to an undefined `requests.notifications` route. The CMS popup links to `notifications.index`. |

## Do's and Don'ts

| Do | Don't |
| --- | --- |
| Compose CMS screens from existing Blade primitives, Gateway assets and role-appropriate actions. | Introduce another palette, icon family or navigation pattern for the same task. |
| Pair status colors with meaningful text. Name icon-only actions for the specific record and retain visible keyboard focus. | Rely on a colored dot, icon or placeholder alone to convey meaning. |
| Use anchors for destinations and `type="button"` for non-submitting triggers. Keep server-side validation, CSRF and authorization on mutations. | Treat hidden navigation, disabled styling or client validation as an access check. |
| Preserve field IDs, error-bag names, descriptions, table captions and mobile cell labels. | Drop context when a table stacks, a dialog reopens or a filter refresh replaces the results. |
| Place workflow `<h1>` titles in `<x-slot:topbar-header>`, use `<x-ui.sticky-stepper>` for multi-section forms, elevate entry controls to `16px` / `44px`, and standardize uploads on `<x-ui.file-dropzone>`. | Add redundant page headers, breadcrumb trails, decorative field hints, mixed inline-browse/dropzone uploads, or empty stub cards and dead stepper links for unimplemented phases. |
| Separate non-blocking `Save as Draft` from section-validated `Save & Continue`, auto-stamp read-only status dates server-side, and guard dirty exits with a danger dialog. | Block early draft saves on downstream sections, let users manually edit system-stamped status dates, or silently discard unsaved edits on Cancel. |

## Use Case

**Multi-section entry (`Create New Entry`).** Reference `resources/views/dnd/dealer-development/create.blade.php` and `partials/documents-section.blade.php` for progressive compliance entry screens: topbar `<h1>`, `<x-ui.sticky-stepper>`, two-column `.dd-form-grid`, uniform `<x-ui.file-dropzone>`, split `.dd-section-footer` actions and a quiet `Upcoming` panel for unimplemented phases.

```blade
<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title dd-entry-title">Create New Entry</h1>
    </x-slot:topbar-header>

    <div class="dd-entry-page" x-data="dealerDevelopmentEntry(@js($alpineConfig))">
        <x-ui.sticky-stepper
            :steps="$steps"
            :initial-completion="$initialCompletion"
            :initial-completed-count="$initialCompletedCount"
            initial-active-id="dealer-information"
            aria-label="Entry sections"
        />

        <div class="dd-sections">
            <x-ui.panel id="section-dealer-information" data-dd-section="dealer-information"
                class="dd-section-anchor dd-section-panel" title="Dealer Information">
                <x-slot:icon><x-icons.building-2 width="18" height="18" /></x-slot:icon>
                <x-slot:actions>
                    <x-ui.badge variant="info" size="sm" :dot="true">Step 1 of {{ count($steps) }}</x-ui.badge>
                </x-slot:actions>

                <div class="dd-form-grid">
                    {{-- Required 2-column fields (.ui-field-full for full-width combobox or dropzone) --}}
                    <x-ui.file-dropzone
                        id="final_plan_file"
                        title="Upload Final Business Plan"
                        model="documents.business_plan.final_plan_file"
                        accept=".pdf,.ppt,.pptx,.xlsx,.doc,.docx"
                        formats="PDF, PowerPoint, Excel or Word"
                    />
                </div>

                <x-slot:footer>
                    <div class="dd-section-footer">
                        <x-ui.button type="button" variant="secondary" x-on:click="handleCancel()">Cancel</x-ui.button>
                        <div class="dd-section-footer-right">
                            <x-ui.button type="button" variant="secondary" x-on:click="submitSection('draft')">
                                <x-slot:icon><x-icons.save width="15" height="15" /></x-slot:icon>
                                <span>Save as Draft</span>
                            </x-ui.button>
                            <x-ui.button type="submit" variant="primary">
                                <span>Save &amp; Continue</span>
                                <x-slot:trailing><x-icons.arrow-right width="15" height="15" /></x-slot:trailing>
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:footer>
            </x-ui.panel>
        </div>
    </div>
</x-app-layout>
```

**Dashboard cards.** Compose summary rows from `<x-ui.dashboard-cards>`, `<x-ui.dashboard-card>` and `<x-ui.dashboard-card-stack>` (or pass the same structure declaratively to `<x-ui.filter-cards>`). Substat cards default to `Pending` and `Completed`, accept optional dropdown `children` for stage/owner breakdowns, and pair cleanly with a stacked compact totals column.

```blade
<x-ui.dashboard-cards :columns="4" aria-label="Compliance summary">
    <x-ui.dashboard-card
        title="All Active Items"
        :href="route('dashboard', ['status' => 'pending'])"
        :value="$counts['active']"
        icon="inbox"
        tone="all"
    />

    <x-ui.dashboard-card
        title="Branch Audits"
        :href="route('dashboard', ['type' => 'audit'])"
        icon="clipboard-list"
        tone="request"
        :pending="[
            'count' => $counts['audits_pending'],
            'href' => route('dashboard', ['type' => 'audit', 'status' => 'pending']),
            'menu_label' => 'Filter Pending by stage',
            'children' => $auditStageOptions,
        ]"
        :completed="[
            'count' => $counts['audits_completed'],
            'href' => route('dashboard', ['type' => 'audit', 'status' => 'completed']),
        ]"
    />

    <x-ui.dashboard-card
        title="Findings"
        :href="route('dashboard', ['type' => 'finding'])"
        icon="message-square"
        tone="concern"
        :pending="$counts['findings_pending']"
        :completed="$counts['findings_completed']"
    />

    <x-ui.dashboard-card-stack>
        <x-ui.dashboard-card title="Total Audits" :value="$counts['audits_total']" icon="copy" tone="request" :small="true" />
        <x-ui.dashboard-card title="Total Findings" :value="$counts['findings_total']" icon="copy" tone="concern" :small="true" />
    </x-ui.dashboard-card-stack>
</x-ui.dashboard-cards>
```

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
