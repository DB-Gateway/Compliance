# Gateway CMS — Design System & UI Specification (`DESIGN.md`)

> **Project:** Gateway Compliance Management System (GW-CMS)  
> **Framework:** Laravel 12, Blade UI Components (`<x-ui.*>`), Tailwind CSS v3, Alpine.js, Vanilla JS  
> **Baseline:** Inherited canonically from GW-IRMS (`tokens.css`, `shell.css`, `ui.css`, `login-des.css`)

---

## 1. Design Principles

- **Operational Clarity:** Clean high-contrast neutral canvases (`#F5F6F8`), Gateway Navy (`#0B2447` / `#07152A`) navigation surfaces, Gateway Crimson (`#B42338`) primary calls to action, and Cobalt Blue (`#246BFD`) interactive focus states.
- **Role-Driven Visibility:** Interfaces adapt strictly to authenticated roles (`system_admin`, `dnd`, and future compliance roles) without disabled noise.
- **Progressive Enhancement:** Fast server-rendered Blade views backed by native `<dialog>` primitives (`resources/js/ui/dialog.js`) and lightweight Alpine.js interactions.
- **WCAG 2.2 AA Accessibility:** High contrast, visible focus rings (`--ui-focus-outline`), keyboard navigation, and ARIA attributes across auth, shell, forms, tables, and dialogs.

## 2. Design Tokens (`resources/css/tokens.css`)

- **Navy Surfaces:** `--ui-navy-950` (`#03111E`), `--ui-navy-900` (`#07152A`), `--ui-navy-800` (`#0B2447`), `--ui-navy-700` (`#143352`)
- **Brand Crimson:** `--ui-crimson-500` (`#B42338`), `--ui-crimson-600` (`#A51D32`), `--ui-crimson-700` (`#8F1B2C`), `--ui-crimson-soft` (`#FFF1F2`)
- **Interactive Cobalt:** `--ui-cobalt-600` (`#246BFD`), `--ui-cobalt-700` (`#1457DB`), `--ui-cobalt-soft` (`#EEF4FF`)
- **Semantic Statuses:** `new` (`#174EA6`), `review` (`#174EA6`), `current` (`#A14812`), `done` (`#08713A`), `closed` (`#6D28D9`), `pending` (`#526174`), `danger` (`#B42338`)

## 3. UI Primitive Library (`<x-ui.*>`)

Located in `resources/views/components/ui/`:
- **Actions & Feedback:** `<x-ui.button>`, `<x-ui.back-button>`, `<x-ui.badge>`, `<x-ui.alert>`, `<x-ui.toast>`, `<x-ui.validation-banner>`
- **Form Controls:** `<x-ui.field>`, `<x-ui.input>`, `<x-ui.select>`, `<x-ui.textarea>`, `<x-ui.file-input>`, `<x-ui.readonly>`, `<x-ui.submission-token>`
- **Layout & Data:** `<x-ui.page-header>`, `<x-ui.panel>`, `<x-ui.table>`, `<x-ui.dashboard-card>`, `<x-ui.dashboard-summary-card>`, `<x-ui.filter-cards>`, `<x-ui.stepper>`
- **Dialogs:** `<x-ui.dialog>`, `<x-ui.confirm-dialog>`, `<x-ui.submission-success>`, `<x-ui.notification-modal>`

## 4. Iconography (`<x-icons.*>`)

Located in `resources/views/components/icons/` (Lucide SVG components with upstream license). Always pair with visible text or an accessible label.

## 5. Authentication Surfaces (`public/css/login-des.css`)

Both `auth/login.blade.php` and `auth/register.blade.php` share the Gateway dark animated ambient-beam shell, Gateway circular brand orb, crimson border glow, high-contrast inputs with Lucide icons, and accessible password visibility toggles.

## 6. Application Shell (`resources/css/shell.css`)

- Sticky 258px collapsible navy sidebar (`gateway-cms-sidebar-collapsed` storage key) with mobile off-canvas drawer below `640px`.
- 66px white topbar with notifications bell dropdown and user avatar/role link to My Profile.
