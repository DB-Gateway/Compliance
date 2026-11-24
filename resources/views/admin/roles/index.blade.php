<x-app-layout :page-title="$pageTitle">
    <style>
        .admin-page {
            max-width: 1480px;
            margin: 0 auto;
        }

        .admin-eyebrow {
            margin: 0 0 6px;
            color: #f21f3a;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .admin-title {
            margin: 0;
            color: #12213d;
            font-size: 26px;
            font-weight: 800;
        }

        .admin-description {
            margin: 8px 0 22px;
            color: #6b7a90;
            font-size: 13px;
        }

        .role-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .role-card {
            padding: 20px;
            border: 1px solid #dbe5f1;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(20, 33, 58, .04);
        }

        .role-card-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 14px;
        }

        .role-name {
            margin: 0;
            color: #132342;
            font-size: 16px;
            font-weight: 800;
        }

        .role-scope {
            margin: 6px 0 0;
            color: #6d7e95;
            font-size: 12px;
        }

        .role-count {
            min-width: 72px;
            padding: 7px 9px;
            border-radius: 8px;
            background: #edf4ff;
            color: #2167d9;
            font-size: 12px;
            font-weight: 800;
            text-align: center;
        }

        .permission-list {
            display: grid;
            gap: 9px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .permission-list li {
            display: flex;
            gap: 8px;
            color: #40516a;
            font-size: 13px;
            line-height: 1.4;
        }

        .permission-list li::before {
            content: "✓";
            color: #16a34a;
            font-weight: 900;
        }

        .page-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .primary-link {
            display: inline-flex;
            align-items: center;
            padding: 10px 14px;
            border-radius: 8px;
            background: #246bfd;
            color: #fff;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        @media (max-width: 850px) {
            .role-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <section class="admin-page">
        <p class="admin-eyebrow">ADMINISTRATION</p>
        <h2 class="admin-title">Role Management</h2>
        <p class="admin-description">
            Active roles configured in the Compliance Management System. Additional roles can be added in <code>App\Models\User::ROLES</code> and <code>config/compliance.php</code> without a schema migration.
        </p>

        <section class="role-grid">
            @foreach ($roles as $role)
                <article class="role-card">
                    <div class="role-card-head">
                        <div>
                            <h3 class="role-name">{{ $role['name'] }}</h3>
                            <p class="role-scope">{{ $role['scope'] }}</p>
                        </div>

                        <span class="role-count">
                            {{ $counts[$role['key']] ?? 0 }} User(s)
                        </span>
                    </div>

                    <ul class="permission-list">
                        @foreach ($role['permissions'] as $permission)
                            <li>{{ $permission }}</li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </section>

        <div class="page-actions">
            <a href="{{ route('admin.users.index') }}" class="primary-link">
                Manage User Accounts
            </a>
        </div>
    </section>
</x-app-layout>
