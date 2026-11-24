<x-app-layout :page-title="$pageTitle">
    <style>
        .settings-page {
            max-width: 1480px;
            margin: 0 auto;
        }

        .settings-eyebrow {
            margin: 0 0 6px;
            color: #f21f3a;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .settings-title {
            margin: 0;
            color: #12213d;
            font-size: 26px;
            font-weight: 800;
        }

        .settings-description {
            margin: 8px 0 22px;
            color: #6b7a90;
            font-size: 13px;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .settings-card {
            padding: 19px;
            border: 1px solid #dbe5f1;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(20, 33, 58, .04);
        }

        .settings-card h3 {
            margin: 0 0 14px;
            color: #132342;
            font-size: 15px;
            font-weight: 800;
        }

        .settings-list {
            display: grid;
            gap: 11px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .settings-list li {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            color: #68788e;
            font-size: 12px;
        }

        .settings-list strong {
            color: #233650;
            font-size: 12px;
            text-align: right;
        }

        .settings-note {
            margin-top: 20px;
            padding: 14px 16px;
            border: 1px solid #b9d8ff;
            border-radius: 9px;
            color: #2460b9;
            background: #eef6ff;
            font-size: 12px;
            line-height: 1.5;
        }

        .settings-links {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .settings-link {
            display: inline-flex;
            align-items: center;
            padding: 10px 13px;
            border: 1px solid #cbd8e8;
            border-radius: 8px;
            color: #245398;
            background: #fff;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        .settings-link:hover {
            background: #f4f8fd;
        }

        @media (max-width: 1050px) {
            .settings-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 650px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <section class="settings-page">
        <p class="settings-eyebrow">ADMINISTRATION</p>
        <h2 class="settings-title">System Settings</h2>
        <p class="settings-description">
            Active baseline configuration and pending business-rule gates for the Gateway Compliance Management System.
        </p>

        <section class="settings-grid">
            <article class="settings-card">
                <h3>Registration Shell Policy</h3>
                <ul class="settings-list">
                    <li><span>Self-Registration</span><strong>{{ ($complianceConfig['registration']['enabled'] ?? true) ? 'Enabled' : 'Disabled' }}</strong></li>
                    <li><span>Default Role</span><strong>{{ \App\Models\User::ROLES[$complianceConfig['registration']['default_role'] ?? 'dnd'] ?? 'DND' }}</strong></li>
                    <li><span>Admin Approval Gate</span><strong>{{ ($complianceConfig['registration']['require_approval'] ?? false) ? 'Required' : 'Immediate Access' }}</strong></li>
                    <li><span>Self-Signup Admin Elevation</span><strong>Blocked (Server-Enforced)</strong></li>
                </ul>
            </article>

            <article class="settings-card">
                <h3>Active Account Roles</h3>
                <ul class="settings-list">
                    <li><span>System Administrator</span><strong>Full Enterprise Control</strong></li>
                    <li><span>DND (Dealers Network Dev.)</span><strong>Compliance Workspace</strong></li>
                    <li><span>Role Storage</span><strong>Extensible String Column</strong></li>
                    <li><span>Future Roles</span><strong>Ready for Business Rules</strong></li>
                </ul>
            </article>

            <article class="settings-card">
                <h3>Account Security</h3>
                <ul class="settings-list">
                    <li><span>Sign-In Identifier</span><strong>Lowercase Unique Username</strong></li>
                    <li><span>Admin-Created Password</span><strong>Auto-generated (12 chars)</strong></li>
                    <li><span>First Login Policy</span><strong>Mandatory Password Update</strong></li>
                    <li><span>Session Security</span><strong>AuthenticateSession + Revoker</strong></li>
                </ul>
            </article>

            <article class="settings-card">
                <h3>Compliance Feature Gates</h3>
                <ul class="settings-list">
                    @foreach (($complianceConfig['features'] ?? []) as $key => $enabled)
                        <li>
                            <span>{{ ucwords(str_replace('_', ' ', $key)) }}</span>
                            <strong>{{ $enabled ? 'Enabled' : 'Pending Rules' }}</strong>
                        </li>
                    @endforeach
                </ul>
            </article>

            <article class="settings-card">
                <h3>SLA &amp; Timezone Defaults</h3>
                <ul class="settings-list">
                    <li><span>Default Response Target</span><strong>{{ $complianceConfig['sla']['default_response_hours'] ?? 24 }} hours</strong></li>
                    <li><span>Operational Timezone</span><strong>{{ $complianceConfig['sla']['timezone'] ?? 'Asia/Manila' }}</strong></li>
                    <li><span>Business Calendar Rules</span><strong>Pending Specification</strong></li>
                </ul>
            </article>

            <article class="settings-card">
                <h3>Master Data &amp; Hierarchy</h3>
                <ul class="settings-list">
                    <li><span>Areas &amp; Branches</span><strong>Gateway Master Hierarchy</strong></li>
                    <li><span>Brand Mapping</span><strong>Multi-brand Branch Assignment</strong></li>
                    <li><span>Departments</span><strong>Includes DND &amp; Corporate Units</strong></li>
                    <li><span>Database Isolation</span><strong>Dedicated CMS Database &amp; Cookie</strong></li>
                </ul>
            </article>
        </section>

        <div class="settings-note">
            Business rule switches are centralized in <code>config/compliance.php</code> and documented in <code>docs/agent/business-rules.md</code>.
            Toggle features only after their domain workflow, authorization policies, and migrations are finalized.
        </div>

        <div class="settings-links">
            <a href="{{ route('admin.users.index') }}" class="settings-link">User Management</a>
            <a href="{{ route('admin.areas-branches.index') }}" class="settings-link">Areas &amp; Branches</a>
            <a href="{{ route('admin.roles.index') }}" class="settings-link">Role Management</a>
            <a href="{{ route('admin.audit-logs.index') }}" class="settings-link">Audit Logs</a>
        </div>
    </section>
</x-app-layout>
