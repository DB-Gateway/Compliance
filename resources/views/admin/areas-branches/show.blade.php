<x-app-layout>
    <style>
        .branch-page {
            padding: 22px 28px 28px;
        }

        .branch-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }

        .branch-eyebrow {
            margin: 0 0 5px;
            color: #f51b3f;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.3px;
        }

        .branch-title {
            margin: 0;
            color: #0a2449;
            font-size: 24px;
            font-weight: 800;
        }

        .branch-subtitle {
            margin: 6px 0 0;
            color: #61759a;
            font-size: 12px;
        }

        .branch-header-actions,
        .branch-footer-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
        }

        .branch-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 35px;
            padding: 8px 12px;
            border: 0;
            border-radius: 7px;
            background: #246bfd;
            color: #ffffff;
            cursor: pointer;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        .branch-button:hover {
            background: #1457db;
        }

        .branch-button-secondary {
            border: 1px solid #cfdbea;
            background: #ffffff;
            color: #304b70;
        }

        .branch-button-secondary:hover {
            background: #f7f9fc;
        }

        .branch-button-danger {
            background: #e53950;
        }

        .branch-button-danger:hover {
            background: #c8273d;
        }

        .branch-alert {
            margin-bottom: 14px;
            padding: 11px 13px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
        }

        .branch-alert-success {
            border: 1px solid #a8e0bd;
            background: #edfdf3;
            color: #14733c;
        }

        .branch-card {
            overflow: hidden;
            border: 1px solid #dce5f2;
            border-radius: 10px;
            background: #ffffff;
        }

        .branch-card-header {
            padding: 13px 16px;
            border-bottom: 1px solid #e6edf5;
            color: #0a2449;
            font-size: 14px;
            font-weight: 800;
        }

        .branch-details-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0;
        }

        .branch-detail {
            min-height: 72px;
            padding: 14px 16px;
            border-right: 1px solid #e6edf5;
            border-bottom: 1px solid #e6edf5;
        }

        .branch-detail:nth-child(even) {
            border-right: 0;
        }

        .branch-detail-label {
            margin-bottom: 6px;
            color: #7183a1;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .5px;
            text-transform: uppercase;
        }

        .branch-detail-value {
            color: #17365f;
            font-size: 13px;
            font-weight: 700;
        }

        .branch-brand-badge,
        .branch-status-badge {
            display: inline-block;
            margin: 2px 4px 2px 0;
            padding: 4px 8px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 800;
        }

        .branch-brand-badge {
            background: #eaf1ff;
            color: #1c5fd4;
        }

        .branch-status-active {
            background: #e6f9ec;
            color: #14823b;
        }

        .branch-status-inactive {
            background: #feecec;
            color: #ca2e2e;
        }

        .branch-users {
            padding: 14px 16px;
        }

        .branch-users-empty {
            color: #7183a1;
            font-size: 12px;
        }

        .branch-user-row {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 9px 0;
            border-bottom: 1px solid #edf1f6;
        }

        .branch-user-row:last-child {
            border-bottom: 0;
        }

        .branch-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 29px;
            height: 29px;
            border-radius: 50%;
            background: #16436d;
            color: #ffffff;
            font-size: 11px;
            font-weight: 800;
        }

        .branch-user-name {
            color: #17365f;
            font-size: 12px;
            font-weight: 800;
        }

        .branch-user-email {
            margin-top: 2px;
            color: #7183a1;
            font-size: 10px;
        }

        .branch-footer-actions {
            margin-top: 16px;
        }

        @media (max-width: 700px) {
            .branch-page {
                padding: 18px 14px;
            }

            .branch-header {
                flex-direction: column;
            }

            .branch-header-actions {
                justify-content: flex-start;
            }

            .branch-details-grid {
                grid-template-columns: 1fr;
            }

            .branch-detail,
            .branch-detail:nth-child(even) {
                border-right: 0;
            }
        }
    </style>

    <div class="branch-page">
        <div class="branch-header">
            <div>
                <p class="branch-eyebrow">BRANCH MASTER DATA</p>
                <h1 class="branch-title">{{ $branch->name }}</h1>
                <p class="branch-subtitle">
                    Branch code: {{ $branch->code }}
                </p>
            </div>

            <div class="branch-header-actions">
                <a class="concern-button secondary branch-button branch-button-secondary" href="{{ route('admin.areas-branches.index') }}">
                    ← Back to Branches
                </a>

                <a class="branch-button" href="{{ route('admin.branches.edit', $branch) }}">
                    Edit Branch
                </a>
            </div>
        </div>

        @if (session('success'))
        <div class="branch-alert branch-alert-success">
            {{ session('success') }}
        </div>
        @endif

        <section class="branch-card">
            <div class="branch-card-header">Branch Information</div>

            <div class="branch-details-grid">
                <div class="branch-detail">
                    <div class="branch-detail-label">Branch Name</div>
                    <div class="branch-detail-value">{{ $branch->name }}</div>
                </div>

                <div class="branch-detail">
                    <div class="branch-detail-label">Branch Code</div>
                    <div class="branch-detail-value">{{ $branch->code }}</div>
                </div>

                <div class="branch-detail">
                    <div class="branch-detail-label">Assigned Area</div>
                    <div class="branch-detail-value">
                        {{ $branch->area?->name ?? 'Not assigned' }}
                    </div>
                </div>

                <div class="branch-detail">
                    <div class="branch-detail-label">Status</div>
                    <div class="branch-detail-value">
                        <span
                            class="branch-status-badge {{ $branch->is_active ? 'branch-status-active' : 'branch-status-inactive' }}">
                            {{ $branch->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>

                <div class="branch-detail" style="grid-column: 1 / -1; border-right: 0;">
                    <div class="branch-detail-label">Brand / Brands</div>
                    <div class="branch-detail-value">
                        @forelse ($branch->brands as $brand)
                        <span class="branch-brand-badge">{{ $brand->name }}</span>
                        @empty
                        No brand assigned.
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="branch-card" style="margin-top: 16px;">
            <div class="branch-card-header">Primary Users Assigned to this Branch</div>

            <div class="branch-users">
                @forelse ($branch->primaryUsers as $user)
                <div class="branch-user-row">
                    <span class="branch-avatar">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>

                    <div>
                        <div class="branch-user-name">{{ $user->name }}</div>
                        <div class="branch-user-email">{{ $user->username }}</div>
                    </div>
                </div>
                @empty
                <div class="branch-users-empty">
                    No primary user is assigned to this branch yet.
                </div>
                @endforelse
            </div>
        </section>

        <div class="branch-footer-actions">
            <form method="POST" action="{{ route('admin.branches.destroy', $branch) }}"
                onsubmit="return confirm('Delete {{ $branch->name }}? This cannot be undone.');">
                @csrf
                @method('DELETE')

                <button class="branch-button branch-button-danger" type="submit">
                    Delete Branch
                </button>
            </form>
        </div>
    </div>
</x-app-layout>
