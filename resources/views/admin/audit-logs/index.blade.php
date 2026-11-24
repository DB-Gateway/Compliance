<x-app-layout :page-title="$pageTitle">
    <style>
        .audit-page {
            max-width: 1480px;
            margin: 0 auto;
        }

        .audit-eyebrow {
            margin: 0 0 6px;
            color: #f21f3a;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .audit-title {
            margin: 0;
            color: #12213d;
            font-size: 26px;
            font-weight: 800;
        }

        .audit-description {
            margin: 8px 0 20px;
            color: #6b7a90;
            font-size: 13px;
        }

        .audit-toolbar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 16px;
            padding: 14px;
            border: 1px solid #dbe5f1;
            border-radius: 10px;
            background: #fff;
        }

        .audit-search {
            flex: 1;
            min-width: 180px;
            height: 40px;
            padding: 0 12px;
            border: 1px solid #cbd8e8;
            border-radius: 7px;
            color: #24354e;
            font-size: 13px;
        }

        .audit-button {
            height: 40px;
            padding: 0 15px;
            border: 0;
            border-radius: 7px;
            background: #246bfd;
            color: #fff;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
        }

        .audit-reset {
            display: inline-flex;
            align-items: center;
            height: 40px;
            padding: 0 14px;
            border: 1px solid #cbd8e8;
            border-radius: 7px;
            color: #3f536e;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        .audit-table-wrap {
            overflow-x: auto;
            border: 1px solid #dbe5f1;
            border-radius: 10px;
            background: #fff;
        }

        .audit-table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .audit-table th {
            padding: 13px 14px;
            border-bottom: 1px solid #e7edf5;
            color: #657895;
            background: #f8fafc;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .4px;
            text-align: left;
            text-transform: uppercase;
        }

        .audit-table td {
            padding: 14px;
            border-bottom: 1px solid #edf1f6;
            color: #33455f;
            font-size: 13px;
            vertical-align: top;
        }

        .audit-table tr:last-child td {
            border-bottom: 0;
        }

        .audit-user {
            color: #132342;
            font-weight: 800;
        }

        .audit-muted {
            margin-top: 3px;
            color: #8290a4;
            font-size: 11px;
        }

        .audit-action {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 6px;
            background: #edf4ff;
            color: #2167d9;
            font-size: 11px;
            font-weight: 800;
        }

        .audit-empty {
            padding: 45px 20px;
            color: #8290a4;
            font-size: 13px;
            text-align: center;
        }

        .audit-pagination {
            margin-top: 16px;
        }

        @media (max-width: 650px) {
            .audit-toolbar {
                align-items: stretch;
                flex-direction: column;
            }
        }
    </style>

    <section class="audit-page" data-filter-region="results">
        <p class="audit-eyebrow">ADMINISTRATION</p>
        <h2 class="audit-title">Audit Logs</h2>
        <p class="audit-description">
            Review recorded system activities and administrative actions across the Compliance Management System.
        </p>

        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="audit-toolbar">
            <input type="text" name="search" class="audit-search" value="{{ request('search') }}"
                placeholder="Search activity, user, or description...">
            @if ($hasCreatedAt)
                <x-ui.input name="month" type="month" aria-label="Audit event month" :value="$month" />
            @endif

            <button type="submit" class="audit-button">Search</button>

            @if (request()->filled('search') || $month)
                <a href="{{ route('admin.audit-logs.index') }}" class="audit-reset">Reset</a>
            @endif
        </form>

        <section class="audit-table-wrap">
            @if ($logs->count())
                <table class="audit-table">
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>User</th>
                            <th>Activity</th>
                            <th>Details</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td>
                                    @if (data_get($log, 'created_at'))
                                        {{ \Carbon\Carbon::parse(data_get($log, 'created_at'))->format('M d, Y h:i A') }}
                                    @else
                                        —
                                    @endif
                                </td>

                                <td>
                                    <div class="audit-user">
                                        {{ data_get($log, 'user_name') ?: 'System / Unknown User' }}
                                    </div>

                                    @if (data_get($log, 'user_username'))
                                        <div class="audit-muted">{{ data_get($log, 'user_username') }}</div>
                                    @endif
                                </td>

                                <td>
                                    <span class="audit-action">
                                        {{ data_get($log, 'action') ?: 'System Activity' }}
                                    </span>
                                </td>

                                <td>
                                    {{ data_get($log, 'description') ?: data_get($log, 'module') ?: '—' }}
                                </td>

                                <td>{{ data_get($log, 'ip_address') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="audit-empty">
                    No audit log entries found.
                </div>
            @endif
        </section>

        @if ($logs->hasPages())
            <div class="audit-pagination">
                {{ $logs->links() }}
            </div>
        @endif
    </section>
</x-app-layout>
