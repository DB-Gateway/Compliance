<x-app-layout :page-title="$pageTitle">
    <style>
        .audit-page {
            max-width: 1480px;
            margin: 0 auto;
        }

        .audit-description {
            margin: 8px 0 20px;
            color: #6b7a90;
            font-size: 13px;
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
            padding: 12px 16px;
            border-bottom: 1px solid #e7edf5;
            color: #657895;
            background: #f8fafc;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .45px;
            text-align: left;
            text-transform: uppercase;
        }

        .audit-table td {
            padding: 13px 16px;
            border-bottom: 1px solid #edf1f6;
            color: #33455f;
            font-size: 12.5px;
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
            padding: 36px 20px;
            color: #8290a4;
            font-size: 13px;
            text-align: center;
        }

        .audit-pagination {
            margin-top: 16px;
        }
    </style>

    <section class="audit-page" data-filter-region="results">
        <x-ui.page-header eyebrow="Administration" title="Audit Logs" />
        <p class="audit-description">
            Review recorded system activities and administrative actions across the Compliance Management System.
        </p>

        <x-ui.panel class="mb-4">
            <x-ui.filter-toolbar :action="route('admin.audit-logs.index')"
                :reset-url="($search !== '' || $month) ? route('admin.audit-logs.index') : null"
                aria-label="Filter audit logs">
                <x-ui.filter-search id="audit-search" label="Search Audit Logs" :value="$search"
                    placeholder="Search activity, user, or description…" />
                @if ($hasCreatedAt)
                    <x-ui.field label="Audit Event Month" for="audit-month">
                        <x-ui.input id="audit-month" name="month" type="month" :value="$month" />
                    </x-ui.field>
                @endif
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <section class="audit-table-wrap">
            @if ($logs->count())
                <table class="audit-table">
                    <thead>
                        <tr>
                            <th>Date &amp; Time ({{ $auditTimezone }})</th>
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
                                        @php($timestamp = \Illuminate\Support\Carbon::parse(data_get($log, 'created_at'), 'UTC')->setTimezone($auditTimezone))
                                        <time datetime="{{ $timestamp->toIso8601String() }}">{{ $timestamp->format('M d, Y h:i A') }}</time>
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
