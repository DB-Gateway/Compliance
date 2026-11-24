# GW-CMS Architecture

## Stack & Runtime

- **Backend:** PHP 8.2+ (XAMPP PHP 8.5), Laravel 12, Eloquent ORM, Blade templates.
- **Frontend:** Tailwind CSS 3 (`@tailwindcss/forms`), Alpine.js 3, Vite 7, native `<dialog>` helpers, checked-in Lucide SVG components.
- **Windows Compatibility:** `App\View\WindowsBladeCompiler` normalizes Blade cache path separators on Windows/XAMPP.

## Module Boundaries

- **Authentication & Security (`routes/auth.php`, `app/Http/Controllers/Auth/*`, `app/Http/Middleware/*`):**
  - Username-based authentication (`LoginRequest`, `AuthenticatedSessionController`) with rate limiting and `AuthenticateSession`.
  - Sign-Up shell (`RegisteredUserController`, `RegisterRequest`) governed by `config/compliance.php` (`registration.*`).
  - Middleware chain: `auth` -> `active` (`EnsureAccountIsActive`) -> `password.changed` (`EnsurePasswordHasBeenChanged`) -> `role:*` (`EnsureRole`).
  - Forced first-login password change (`ChangePasswordController`) and session revocation (`UserSessionRevoker`).
- **Organization Master Data (`app/Models/{Area,Brand,Branch,Department}.php`):**
  - Shared Gateway hierarchy: Areas -> Branches <-> Brands, plus Departments (including `Dealers Network Development`) and `user_branch_assignments`.
- **Compliance Workspace Shell (`DashboardController`, `ComplianceShellController`, `NotificationsController`):**
  - Role-aware dashboards (`/admin/dashboard` for System Admin, `/dashboard` for DND).
  - `/compliance` Compliance Hub shell reflecting feature-gate states from `config/compliance.php`.
  - `/dealer-network` Dealer Network directory scoped to user area (when set) or network-wide.
  - `/notifications` notification center and JSON polling endpoints ready for compliance workflow alerts.
- **Administration (`app/Http/Controllers/Admin/*`):**
  - Restricted to `role:system_admin`.
  - Manages Users (CRUD, CSV import/export, password reset), Areas & Branches, Role overview, Audit Logs, System Settings, and transactional Database Reset (`DatabaseResetService`).
- **Design System (`resources/css/{tokens,shell,ui}.css`, `public/css/login-des.css`, `resources/views/components/{ui,icons}/*`):**
  - Reuses the exact GW-IRMS visual language and `<x-ui.*>` primitive library.
