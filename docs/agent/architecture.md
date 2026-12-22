# GW-CMS Architecture

## Workflow Map

For a visible field, start with the exact label and the workspace. For example, `rg -n -F "Project Type" resources/views/dnd/dealer-development` finds the edit and completed views. Open only the relevant match and follow its component or handler when needed.

For a page, action, or cross-account handoff, query the live route map from the repository root. Use `C:\xampp\php\php.exe` in place of `php` when PHP is absent from `PATH`.

```powershell
php tools/workflow-map.php lto-renewal sales_support
php tools/workflow-map.php /inventory/renewal-tasks/42 inventory
```

The command reads the current checkout's Laravel routes on every run and prints the verb, URL pattern, route name, middleware role and feature gates, and exact handler file and line. A browser URL or path starting with `/` finds routes for that path. Use a workflow term without the leading slash to find related routes. Omit the role for shared handoffs. Run with no arguments for the current role keys. Results are capped at 20 unless you pass `--all`. Role filters describe route middleware. Confirm controller policies, feature flags, and record scope when debugging access.

### Workspace starting points

View paths are relative to `resources/views/`. Use the table to scope a label search, then search `tests/Feature` and `tests/js` for the route name, field key, or behavior. These are starting points for the current workflows. The route command also discovers new registered web routes automatically.

In requests, **DND acc** means DND, **Permit acc** or **Permit page** means Permits & Licenses, and **Sale Support acc** means Sales Support. Scope **renewal** to the account in context. **LTO renewal** starts in Sales Support. For Unsold Units handoffs, also check Inventory Renewal Tasks.

| Account | Workflows | Blade search scope | Focused tests |
| --- | --- | --- | --- |
| System Administrator | Dashboard, users and roles, areas and branches, audit logs, settings and database reset | `admin/`, `dashboard.blade.php` | `AdminManagementTest`, `AdminUserDirectoryTest`, `BranchAdministrationTest`, `AuditLogsTest` |
| DND | Dashboard and deadline tracker, dealer intake and drafts, bidding and award, project plan and SOAs, lease details, document requests and completed dossier | `dnd/`, `dashboard.blade.php` | `DndDashboardTest`, `DealerDevelopmentCreateTest`, `DealerDevelopmentCompletedTest`, `DndEvidenceHistoryTest` |
| Permits & Licenses | Dashboard, dealer compliance, site and business permits, prerequisites, corporate and company documents, renewals | `permits-licenses/` | `tests/Feature/PermitsLicenses/` |
| BIR | Dashboard, DND supporting documents and financial statements | `bir/`, `dnd/dashboard-workflow.blade.php` | `BirTeamAndSupportingDocumentsTest` |
| Sales Support | Dashboard, LTO applications and renewals, company documents | `sales-support/`, `permits-licenses/prototype/company-documents/` | `SalesSupportWorkspaceTest`, `LtoRenewalTest`, `SalesSupportDocumentsTest` |
| Inventory | Dashboard, LTO renewal tasks, Unsold Units import, PDF and signed upload | `inventory/`, `sales-support/renewals/partials/` | `InventoryAccountTest`, `LtoInventoryWorkflowTest` |
| Shared and guest | Sign-in and password flows, profile, notifications, Compliance Hub and Dealer Network | `auth/`, `profile/`, `notifications/`, `layouts/`, `compliance/` | `tests/Feature/Auth/`, `ProfileTest`, `ShellAccessTest` |

For workflows without a page, search `routes/console.php` for the Artisan command or schedule and follow its service. For cross-account history or notifications, trace both the sending and receiving routes and their tests.

### Graphify dependency lookup

Start with a single lookup. Use the label search for fields and the workflow map for routes and account access. For an impact question about a known PHP symbol, group Graphify's caller locations by file using PowerShell 7:

```powershell
pwsh -NoProfile -File .\tools\graphify-callers.ps1 'app/Services/Dnd/CompletedDealerDossier.php::.siteFileMeta()' -Depth 1
```

Use `-Depth 1` for direct callers. Increase the depth when the task needs upstream callers. Open only the relevant source and test locations. For a narrow lookup in a known file, use a scoped `rg` search. Use targeted source search to check coverage when an impact question depends on finding every caller, especially for Laravel container-resolved calls. If the graph is stale, refresh it before tracing:

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
& $graphify update .
```

For the first build, run `& $graphify extract . --code-only`. The generated index is in `graphify-out/`. If Graphify is unavailable or an important call is missing from the graph, use targeted source search. See the [Graphify benchmark](graphify-benchmark.md) for output size, latency, and caller coverage in GW-CMS.

For a cheaper first lookup, prefer the terse CLI commands `def`, `callers`, `callees`, `tests`, and `outline`. They print file and line only. Do not load `graph.json` or `GRAPH_REPORT.md` into the chat. The combined lookup, skill, and reply rules are in the [token-saving workflow](token-saving.md). Windows PowerShell can run the grouped caller helper when `pwsh` is absent.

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
