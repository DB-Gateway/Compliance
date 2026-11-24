# Gateway Compliance Management System (GW-CMS)

Laravel application shell for the **Gateway Compliance Management System**, scaffolded on the same stack, architecture, and Gateway design system as **GW-IRMS**. It currently provides **System Administrator** and **DND (Dealers Network Development)** accounts, the Gateway login and sign-up shell, the navy sidebar shell, full `<x-ui.*>` / `<x-icons.*>` design system, organization master data, and administration tools—with compliance business rules structured cleanly for upcoming domain specs.

## Stack

| Layer | Version |
|---|---|
| PHP | ^8.2 (XAMPP PHP 8.5) |
| Laravel | 12 (Breeze 2, Blade) |
| Frontend | Tailwind CSS 3 + `@tailwindcss/forms`, Alpine.js 3, Axios, Vite 7, Lucide SVG Icons |
| Database | MySQL (XAMPP) – `gateway_cms` |
| Tests / Tooling | PHPUnit 11 (in-memory SQLite), Laravel Pint, Laravel Pail, `concurrently` |

## What Is Included

- **Gateway Login & Sign-Up Shell**:
  - Animated dark Gateway login page (`public/css/login-des.css`) with lowercase unique username authentication, password visibility toggle, remember me, forgot/reset password, and local-only Demo Accounts quick-fill panel.
  - Matching Gateway Sign Up shell (`GET /register`, `POST /register`) scoped to allowed registration roles (currently `dnd`), never permitting self-registration as `system_admin`, with configurable approval and feature-enable switches in `config/compliance.php`.
- **Accounts & Security Rules**:
  - Active roles: `system_admin` (**System Administrator**) and `dnd` (**DND (Dealers Network Development)**), stored in an extensible `string(50)` column so additional compliance roles can be added without schema changes.
  - Forced first-login password change (`must_change_password` + `password.changed` middleware).
  - Account status enforcement (`active`, `inactive`, `suspended`) via `active` middleware and login checks.
  - Session security (`AuthenticateSession` + `UserSessionRevoker` on password updates/resets).
- **Gateway Application Shell & Design System**:
  - Collapsible navy sidebar (`resources/views/layouts/app.blade.php` + `layouts/navigation.blade.php`), mobile drawer, topbar notifications shell, and user profile menu.
  - Full canonical design tokens (`resources/css/tokens.css`), shell/dashboard styles (`resources/css/shell.css`), `<x-ui.*>` component primitives (`resources/css/ui.css`, `resources/views/components/ui/`), and 30+ Lucide SVG components (`resources/views/components/icons/`).
- **Workspaces & Administration**:
  - Role-routed Dashboards (`/admin/dashboard` for System Admin, `/dashboard` for DND), Compliance Hub shell (`/compliance`), Dealer Network directory (`/dealer-network`), Notifications shell (`/notifications`), and My Profile (`/profile`).
  - System Admin modules: User Management (CRUD, CSV import/export, password reset), Areas & Branches, Role Management, Audit Logs, System Settings, and Reset Database recovery modal.
- **Organization Master Data**:
  - Areas, Brands, Branches (with branch heads), and Departments (including `Dealers Network Development`) seeded from Gateway master data.

## First-Time Setup

```powershell
cd C:\xampp\htdocs\GW-CMS
composer install
npm install
copy .env.example .env          # skip if .env already exists
php artisan key:generate
# Set CMS_ADMIN_BOOTSTRAP_PASSWORD and CMS_DND_BOOTSTRAP_PASSWORD in .env
# Create the MySQL database `gateway_cms`
php artisan migrate --seed
php artisan storage:link
npm run build
```

## Running Locally

```powershell
php artisan view:cache
php artisan serve --host=127.0.0.1 --port=8007
```

Open `http://127.0.0.1:8007`. GW-CMS uses port `8007` and cookie `gw_cms_session` so it runs cleanly alongside GW-GDC (`8005`) and GW-IRMS (`8006`).

For hot reload + queue + log tail:

```powershell
composer dev
```

## Default Accounts (Seeded via `.env` bootstrap passwords)

| Role | Username | Email | Department | First-Login Password Change |
|---|---|---|---|---|
| **System Administrator** | `admin` | `admin@gateway.ph` | Information Technology Department | Required (`must_change_password = true`) |
| **DND (Dealers Network Development)** | `dnd` | `dnd@gateway.ph` | Dealers Network Development | Ready (`must_change_password = false`) |

## Business Rules & Extension Points

Upcoming Compliance Management business rules are intentionally separated into:
- `config/compliance.php` — registration shell toggles, role metadata, SLA defaults, and feature gates (`compliance_audits`, `dealer_checklists`, `corrective_actions`, `workflow_notifications`, `document_exports`).
- `docs/agent/business-rules.md` — active baseline rules and pending domain rule slots.
- `docs/specs/_template.md` — specification template for upcoming compliance increments.

## Tests & Code Style

```powershell
php artisan test        # runs against in-memory SQLite (MySQL untouched)
vendor\bin\pint --test
```
