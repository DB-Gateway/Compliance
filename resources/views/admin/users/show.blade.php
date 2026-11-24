<x-app-layout :page-title="$pageTitle">
    <style>
        .user-detail-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; margin-bottom: 20px; }
        .detail-eyebrow { margin: 0 0 6px; color: #f21f3a; font-size: 11px; font-weight: 800; letter-spacing: 1px; }
        .detail-title { margin: 0; color: #14213a; font-size: 25px; font-weight: 800; }
        .detail-subtitle { margin: 8px 0 0; color: #718096; font-size: 14px; }
        .detail-actions { display: flex; gap: 10px; }
        .detail-button { display: inline-flex; align-items: center; justify-content: center; border: 1px solid #d7dee8; border-radius: 8px; padding: 10px 14px; color: #41536a; background: #fff; font-size: 13px; font-weight: 800; text-decoration: none; }
        .detail-button-primary { border-color: #246bfd; color: #fff; background: #246bfd; }
        .detail-card { overflow: hidden; border: 1px solid #e3eaf2; border-radius: 12px; background: #fff; }
        .detail-card-head { display: flex; align-items: center; gap: 14px; padding: 20px; border-bottom: 1px solid #edf0f4; }
        .detail-avatar { width: 52px; height: 52px; display: grid; place-items: center; border-radius: 50%; color: #fff; background: #143352; font-size: 18px; font-weight: 800; }
        .detail-name { margin: 0; color: #17263e; font-size: 19px; font-weight: 800; }
        .detail-email { margin: 5px 0 0; color: #718096; font-size: 13px; }
        .detail-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1px; background: #edf0f4; }
        .detail-item { min-height: 96px; padding: 17px 20px; background: #fff; }
        .detail-label { color: #718096; font-size: 11px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; }
        .detail-value { margin: 9px 0 0; color: #20324b; font-size: 14px; font-weight: 700; }
        .detail-status { display: inline-flex; border-radius: 999px; padding: 5px 9px; font-size: 11px; font-weight: 800; }
        .detail-status-active { color: #16723b; background: #e5f8ec; }
        .detail-status-other { color: #9a6700; background: #fff5d7; }
        @media (max-width: 800px) { .user-detail-header { flex-direction: column; } .detail-grid { grid-template-columns: 1fr; } }
    </style>

    <section class="user-detail-header">
        <div>
            <p class="detail-eyebrow">USER MANAGEMENT</p>
            <h2 class="detail-title">User Details</h2>
            <p class="detail-subtitle">Review account information, access scope, and password setup status.</p>
        </div>

        <div class="detail-actions">
            <a class="detail-button" href="{{ route('admin.users.index') }}">← Back</a>
            <a class="detail-button detail-button-primary" href="{{ route('admin.users.edit', $managedUser) }}">Edit User</a>
        </div>
    </section>

    <section class="detail-card">
        <div class="detail-card-head">
            <div class="detail-avatar">{{ strtoupper(substr($managedUser->name, 0, 1)) }}</div>
            <div>
                <h3 class="detail-name">{{ $managedUser->name }}</h3>
                <p class="detail-email">{{ $managedUser->username }}</p>
            </div>
        </div>

        <div class="detail-grid">
            <div class="detail-item">
                <div class="detail-label">Role</div>
                <p class="detail-value">{{ $managedUser->role_display_name }}</p>
            </div>

            <div class="detail-item">
                <div class="detail-label">Department</div>
                <p class="detail-value">{{ $managedUser->department ?: 'Not Set' }}</p>
            </div>

            <div class="detail-item">
                <div class="detail-label">Account Status</div>
                <p class="detail-value">
                    <span class="detail-status {{ $managedUser->account_status === 'active' ? 'detail-status-active' : 'detail-status-other' }}">
                        {{ ucfirst($managedUser->account_status) }}
                    </span>
                </p>
            </div>

            <div class="detail-item">
                <div class="detail-label">Assigned Area</div>
                <p class="detail-value">
                    {{ $managedUser->isSystemAdministrator() ? 'All Areas' : ($managedUser->area?->name ?? 'All Areas / Network-wide') }}
                </p>
            </div>

            <div class="detail-item">
                <div class="detail-label">Primary Branch</div>
                <p class="detail-value">
                    {{ $managedUser->isSystemAdministrator() ? 'All Branches' : ($managedUser->branch?->name ?? 'Not Set') }}
                </p>
            </div>

            <div class="detail-item">
                <div class="detail-label">Password Setup</div>
                <p class="detail-value">
                    {{ $managedUser->must_change_password ? 'Password change required' : 'Password setup completed' }}
                </p>
            </div>
        </div>
    </section>
</x-app-layout>
