# GW-CMS Architecture

## Stack & Runtime

- **Backend:** PHP 8.2+ (XAMPP PHP 8.5), Laravel 12, Eloquent ORM, Blade templates.
- **Frontend:** Tailwind CSS 3 (`@tailwindcss/forms`), Alpine.js 3, Vite 7, native `<dialog>` helpers, checked-in Lucide SVG components.
- **Windows Compatibility:** `App\View\WindowsBladeCompiler` normalizes Blade cache path separators on Windows/XAMPP.

## Module Boundaries

- **Authentication & Security (`routes/auth.php`, `app/Http/Controllers/Auth/*`, `app/Http/Middleware/*`):**
  - Username-based authentication (`LoginRequest`, `AuthenticatedSessionController`) with rate limiting and `AuthenticateSession`.
  - Admin-only and code-seeded account provisioning (public self-registration removed per `SPEC-001` §2).
  - Middleware chain: `auth` -> `active` (`EnsureAccountIsActive`) -> `password.changed` (`EnsurePasswordHasBeenChanged`) -> `feature:*` (`EnsureComplianceFeature`) -> `role:*` (`EnsureRole`).
  - Forced first-login password change (`ChangePasswordController`) and session revocation (`UserSessionRevoker`).
- **Organization Master Data (`app/Models/{Area,Brand,Branch,Department}.php`) & Shared Compliance Foundation (`app/Models/{Company,Site}.php`):**
  - Shared Gateway hierarchy: Areas -> Branches <-> Brands, plus Departments (including `Dealers Network Development` and `Permits And Licenses`) and `user_branch_assignments`.
  - Shared relational `companies` and `sites` tables used by Permits & Licenses and future DND/Sales Support modules.
- **Compliance Workspace Shell (`DashboardController`, `ComplianceShellController`, `NotificationsController`):**
  - Role-aware dashboards (`/admin/dashboard` for System Admin, `/dashboard` for DND and live Permits & Licenses dashboard for `permits_licenses`).
  - `/compliance` Compliance Hub shell reflecting feature-gate states from `config/compliance.php`.
  - `/dealer-network` Dealer Network directory scoped to user area (when set) or network-wide.
  - `/notifications` database-backed notification center and topbar bell popup powered by Laravel `notifications` and `compliance:dispatch-permit-reminders`.
- **Permits & Licenses Module (`app/Http/Controllers/PermitsLicenses/*`, `app/Services/PermitsLicenses/*`):**
  - Feature-gated via `feature:permits_licenses` and restricted to `role:permits_licenses,system_admin` (with shared corporate document downloads available to `dnd`).
  - Corporate document versioning (`VAT Form 2303`, `SEC Registration`, `GIS`), site permit tracking, verbatim lease-vs-permit address verification (`PermitAddressComparator`), 12-item green prerequisite gate (`GreenPrerequisiteEvaluator`), DTI/CGLI/5-star Performance Bond & Site BIR OCN/TIN tracking, Business Permit lifecycle with immutable submission snapshots, private `local` disk storage (`compliance-evidence/...`), and scheduled expiry reminders (`PermitReminderDispatcher`).
- **Administration (`app/Http/Controllers/Admin/*`):**
  - Restricted to `role:system_admin`.
  - Manages Users (CRUD, CSV import/export, password reset), Areas & Branches, Role overview, Audit Logs, System Settings, and transactional Database Reset (`DatabaseResetService`).
- **Design System (`resources/css/{tokens,shell,ui}.css`, `public/css/login-des.css`, `resources/views/components/{ui,icons}/*`):**
  - Reuses the exact GW-IRMS visual language and `<x-ui.*>` primitive library.
