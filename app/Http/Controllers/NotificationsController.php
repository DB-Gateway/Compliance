<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Notifications\DndSupportingDocumentNotification;
use App\Notifications\LtoInventoryNotification;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\Dnd\DeferredDealerNotifications;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\DndNotificationReads;
use App\Support\WorkflowPagination;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NotificationsController extends Controller
{
    public function __construct(private DndFileRequestInbox $fileRequests) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $inbox = $this->visibleNotifications($user);
        $canFilterUnread = $user->hasRole(User::ROLE_DND, User::ROLE_PERMITS_LICENSES);
        $status = $request->string('status')->toString();
        if ($request->boolean('unread') || $status === 'unread') {
            $status = 'unread';
        } elseif ($status === 'read') {
            $status = 'read';
        } else {
            $status = 'all';
        }
        $unreadOnly = $status === 'unread';
        $search = trim($request->string('search')->toString());
        $category = trim($request->string('category')->toString());
        $period = $request->string('received')->toString();
        $periodOptions = [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            'month' => 'This month',
            'last_month' => 'Last month',
            'custom' => 'Custom range',
        ];
        if (! isset($periodOptions[$period])) {
            $period = '';
        }
        $from = $request->string('received_from')->toString();
        $to = $request->string('received_to')->toString();
        if ($period === 'custom' && validator(['from' => $from, 'to' => $to], [
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ])->fails()) {
            $period = '';
        }
        if ($period !== 'custom') {
            $from = $to = '';
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $day = Carbon::now($timezone)->startOfDay();
        [$rangeStart, $rangeEnd] = match ($period) {
            'today' => [$day, $day->copy()->addDay()],
            'yesterday' => [$day->copy()->subDay(), $day],
            '7d' => [$day->copy()->subDays(6), $day->copy()->addDay()],
            '30d' => [$day->copy()->subDays(29), $day->copy()->addDay()],
            'month' => [$day->copy()->startOfMonth(), $day->copy()->addMonthNoOverflow()->startOfMonth()],
            'last_month' => [$day->copy()->subMonthNoOverflow()->startOfMonth(), $day->copy()->startOfMonth()],
            'custom' => [Carbon::parse($from, $timezone)->startOfDay(), Carbon::parse($to, $timezone)->startOfDay()->addDay()],
            default => [null, null],
        };

        $hasActiveFilter = $status !== 'all' || $search !== '' || $category !== '' || $period !== '';

        $totalCount = (clone $inbox)->count();
        $unreadCount = (clone $inbox)->whereNull('read_at')->count();
        $readCount = max(0, $totalCount - $unreadCount);

        $queryParams = array_filter([
            'status' => $status !== 'all' ? $status : null,
            'unread' => $status === 'unread' ? 1 : null,
            'search' => $search !== '' ? $search : null,
            'category' => $category !== '' ? $category : null,
            'received' => $period !== '' ? $period : null,
            'received_from' => $from !== '' ? $from : null,
            'received_to' => $to !== '' ? $to : null,
        ], fn ($value) => $value !== null);

        $allCategories = $this->formattedNotifications((clone $inbox)->latest()->orderByDesc('id')->limit(300)->get())
            ->pluck('category')
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $categoryOptions = $allCategories->mapWithKeys(fn (string $label) => [$label => $label])->all();

        $ordered = (clone $inbox)->latest()->orderByDesc('id');
        if ($status === 'unread') {
            $ordered->whereNull('read_at');
        } elseif ($status === 'read') {
            $ordered->whereNotNull('read_at');
        }
        if ($rangeStart !== null && $rangeEnd !== null) {
            $appTz = config('app.timezone', 'UTC');
            $ordered->where('created_at', '>=', $rangeStart->copy()->timezone($appTz))
                ->where('created_at', '<', $rangeEnd->copy()->timezone($appTz));
        }

        if ($search !== '' || $category !== '') {
            $filtered = $this->formattedNotifications($ordered->get())
                ->when($category !== '', fn (Collection $items) => $items->where('category', $category))
                ->when($search !== '', function (Collection $items) use ($search): Collection {
                    return $items->filter(fn (array $item) => Str::contains(
                        implode(' ', [$item['title'], $item['message'], (string) $item['dealer_name'], $item['category']]),
                        $search,
                        ignoreCase: true,
                    ));
                })
                ->values();

            $pages = WorkflowPagination::fromRows($request, $filtered, $queryParams, 50);
            $notifications = $pages->getCollection();
        } else {
            $pages = $ordered->paginate(50)->appends($queryParams);
            $notifications = $this->formattedNotifications($pages->getCollection());
        }

        return view('notifications.index', [
            'pageTitle' => 'Notifications',
            'notifications' => $notifications,
            'pages' => $pages,
            'canFilterUnread' => $canFilterUnread,
            'unreadOnly' => $unreadOnly,
            'filters' => [
                'status' => $status,
                'search' => $search,
                'category' => $category,
                'received' => $period,
                'received_from' => $from,
                'received_to' => $to,
            ],
            'receivedOptions' => $periodOptions,
            'hasActiveFilter' => $hasActiveFilter,
            'categoryOptions' => $categoryOptions,
            'totalCount' => $totalCount,
            'unreadCount' => $unreadCount,
            'readCount' => $readCount,
            'workflowNotificationsEnabled' => $user->hasRole(User::ROLE_DND, User::ROLE_PERMITS_LICENSES, User::ROLE_BIR)
                ? (config('compliance.features.permits_licenses', true) && config('compliance.features.dnd_document_notifications', true))
                    || ($user->isDnd() ? config('compliance.features.dnd_lease_reminders') : config('compliance.features.workflow_notifications', true))
                : (bool) config('compliance.features.workflow_notifications', true),
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        $user = $request->user();
        $inbox = $this->visibleNotifications($user);
        $recent = $this->formattedNotifications((clone $inbox)->latest()->limit(10)->get());

        $unread = $inbox->whereNull('read_at')->count();
        $knownVersion = $request->query('dnd_read_version');
        $reads = DndNotificationReads::snapshot($user, (string) $request->string('dnd_record'),
            is_string($knownVersion) ? $knownVersion : null);

        return response()->json([
            'unread' => $unread,
            'dnd_reads' => $reads['reads'],
            'dnd_read_version' => $reads['version'],
            'notifications' => $recent,
            'unread_notifications' => $recent->where('is_unread', true)->values(),
        ]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse|RedirectResponse
    {
        $notification = $this->visibleNotifications($request->user())
            ->whereKey($notificationId)
            ->firstOrFail();

        if ($notification->read_at === null) {
            // A reopened request can reuse the same inbox ID while an older page is still open.
            if ($request->has('document_version')) {
                $data = $notification->getRawOriginal('data');
                abort_unless(hash_equals(hash('sha256', $data), (string) $request->string('document_version')), 409);
                $this->visibleNotifications($request->user())->whereKey($notificationId)
                    ->whereNull('read_at')->where('data', $data)->update(['read_at' => now()]);
            } else {
                $notification->markAsRead();
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread' => $this->visibleNotifications($request->user())->whereNull('read_at')->count(),
            ]);
        }

        return redirect()->to($this->actionUrl($notification));
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $this->visibleNotifications($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'unread' => 0]);
        }

        return back()->with('status', 'All notifications marked as read.');
    }

    private function visibleNotifications(User $user): MorphMany
    {
        return DeferredDealerNotifications::excludePaused($user->notifications()->when(! $this->fileRequests->canReceiveRequests($user),
            fn ($inbox) => $inbox->where('type', '!=', DndFileRequestInbox::TYPE)));
    }

    private function formattedNotifications(Collection $notifications): Collection
    {
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $legacy = $notifications->filter(fn (DatabaseNotification $item) => blank($item->data['dealer_name'] ?? $item->data['site_name'] ?? null));
        $siteIds = $legacy->pluck('data.site_id')->filter()->unique();
        $siteNames = $siteIds->isEmpty() ? collect() : Site::query()->whereIntegerInRaw('id', $siteIds)->pluck('operating_name', 'id');
        $applicationIds = $legacy->whereIn('type', [DndSupportingDocumentNotification::class, DndFileRequestInbox::TYPE, 'dnd_lease_expiry'])
            ->pluck('data.dealer_application_id')->filter()->unique();
        $applicationNames = $applicationIds->isEmpty() ? collect() : DealerApplication::query()
            ->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->whereIntegerInRaw('dealer_applications.id', $applicationIds)
            ->pluck('sites.operating_name', 'dealer_applications.id');

        $legacyResponseIds = $notifications->where('type', DndSupportingDocumentNotification::class)
            ->filter(fn ($item) => ! array_key_exists('request_response', $item->data))
            ->pluck('data.dealer_application_id')->filter()->unique();
        $requested = $legacyResponseIds->isEmpty() ? collect() : DealerApplication::query()
            ->whereIntegerInRaw('id', $legacyResponseIds)
            ->with(['bpFile:id,site_id,file_path', 'noaFile:id,site_id,file_path'])
            ->get(['id', 'site_id', 'bp_status', 'bp_file_id', 'noa_status', 'noa_file_id'])
            ->mapWithKeys(fn (DealerApplication $entry) => [$entry->id => $entry->canRequestCompanyDocuments()]);
        $legacyCompanyIds = $notifications->where('type', DndFileRequestInbox::TYPE)
            ->filter(fn ($item) => blank($item->data['company_name'] ?? null))
            ->pluck('data.company_id')->filter()->unique();
        $companyNames = $legacyCompanyIds->isEmpty() ? collect() : Company::query()
            ->whereIntegerInRaw('id', $legacyCompanyIds)->pluck('legal_name', 'id');

        $ownershipCandidates = $notifications->filter(fn (DatabaseNotification $item) => $this->needsOwnershipContext($item->data));
        $tenureSiteIds = $ownershipCandidates->pluck('data.site_id')->filter()->unique();
        $siteTenures = $tenureSiteIds->isEmpty() ? collect() : Site::query()
            ->whereIntegerInRaw('id', $tenureSiteIds)->pluck('property_tenure', 'id');
        $tenureAppIds = $ownershipCandidates->pluck('data.dealer_application_id')->filter()->unique();
        $applicationTenures = $tenureAppIds->isEmpty() ? collect() : DealerApplication::query()
            ->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->whereIntegerInRaw('dealer_applications.id', $tenureAppIds)
            ->pluck('sites.property_tenure', 'dealer_applications.id');

        return $notifications->map(function (DatabaseNotification $item) use ($timezone, $siteNames, $applicationNames, $requested, $companyNames, $siteTenures, $applicationTenures): array {
            $name = $item->data['dealer_name'] ?? $item->data['site_name'] ?? null;
            if (! filled($name)) {
                $name = $siteNames->get($item->data['site_id'] ?? null) ?? $applicationNames->get($item->data['dealer_application_id'] ?? null);
            }

            $data = $item->data;
            $requestResponse = $data['request_response'] ?? $requested->get($data['dealer_application_id'] ?? null, false);
            $companyName = $data['company_name'] ?? $companyNames->get($data['company_id'] ?? null);
            $tenure = $this->needsOwnershipContext($data)
                ? ($siteTenures->get($data['site_id'] ?? null) ?? $applicationTenures->get($data['dealer_application_id'] ?? null))
                : null;

            return $this->formatNotification($item, $timezone, is_string($name) ? $name : null, $requestResponse, $companyName, is_string($tenure) ? $tenure : null);
        });
    }

    private function needsOwnershipContext(array $data): bool
    {
        $text = ($data['title'] ?? '').' '.($data['message'] ?? '');

        return (bool) preg_match('/\b(tax declaration|real property tax|rpt|lease contract)\b/i', $text);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNotification(DatabaseNotification $notification, string $timezone, ?string $dealerName, bool $requestResponse, ?string $companyName, ?string $propertyTenure = null): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $createdAt = $notification->created_at;
        $summary = $this->notificationSummary($notification->type, $data, $requestResponse, $companyName);
        if ($propertyTenure !== null && $summary['message'] !== '' && ! preg_match('/\b(owned|leased)\s+facility\b/i', $summary['message'])) {
            $ownershipLabel = $propertyTenure === Site::TENURE_OWNED ? 'Owned facility' : 'Leased facility';
            $trimmed = rtrim($summary['message']);
            $summary['message'] = str_ends_with($trimmed, '.')
                ? substr($trimmed, 0, -1)." ({$ownershipLabel})."
                : "{$trimmed} ({$ownershipLabel})";
        }
        $user = request()->user();
        if ($user->isPermitsLicenses() || $user->isSalesSupport()) {
            $summary['category'] = match ($summary['category']) {
                'Received Requests' => 'Submit Documents',
                'Sent Requests' => 'Receive Documents',
                default => $summary['category'],
            };
        }

        return [
            'id' => $notification->id,
            ...$summary,
            'dealer_name' => $dealerName,
            'severity' => (string) ($data['severity'] ?? 'info'),
            'action_url' => $this->actionUrl($notification),
            'read_url' => route('notifications.item-read', $notification->id),
            'is_unread' => $notification->read_at === null,
            'read_at' => $createdAt ? $notification->read_at?->timezone($timezone)->format('M d, Y g:i A') : null,
            'created_at_human' => $createdAt?->timezone($timezone)->format('M d, Y g:i A') ?? '',
            'created_at_iso' => $createdAt?->toIso8601String(),
            'created_at_relative' => $this->relativeTime($createdAt),
            'group_label' => $this->groupLabel($createdAt, $timezone),
        ];
    }

    private function groupLabel(?\DateTimeInterface $date, string $timezone): string
    {
        if (! $date) {
            return 'Older';
        }

        $local = Carbon::instance($date)->timezone($timezone);
        $today = Carbon::now($timezone)->startOfDay();

        return match (true) {
            $local->greaterThanOrEqualTo($today) => 'Today',
            $local->greaterThanOrEqualTo($today->copy()->subDay()) => 'Yesterday',
            $local->greaterThanOrEqualTo($today->copy()->subDays(6)) => 'Earlier this week',
            default => 'Older',
        };
    }

    private function notificationSummary(string $type, array $data, bool $requestResponse, ?string $companyName): array
    {
        $title = (string) ($data['title'] ?? 'Compliance Notification');
        $message = (string) ($data['message'] ?? '');
        $category = 'Compliance';

        switch ($type) {
            case DndSupportingDocumentNotification::class:
                $category = $requestResponse ? 'Sent Requests' : 'Document Updates';
                if ($requestResponse) {
                    $title = DndSupportingDocumentNotification::requestResponseTitle($title);
                }
                break;
            case DndFileRequestInbox::TYPE:
                $category = 'Received Requests';
                if (! empty($data['file_types'])) {
                    ['title' => $title, 'message' => $message] = DndFileRequestInbox::notificationSummary($data['file_types'], $companyName);
                }
                break;
            case BusinessPermitFilesReceived::class:
                $category = 'Sent Requests';
                $title = preg_replace('/^(\d+) Business Permit files received$/', '$1 requested Business Permit documents received', $title);
                break;
            case SalesSupportBusinessPermitNotification::class:
                $category = 'Sent Requests';
                if (Str::endsWith($title, ' available')) {
                    $title = Str::chopEnd($title, ' available').' received';
                    $title = preg_replace('/^(\d+) Business Permit documents received$/', '$1 requested Business Permit documents received', $title);
                }
                break;
            case LtoInventoryNotification::class:
                $completed = $data['request_response'] ?? str_contains($data['action_url'] ?? '', '#section-unsold-units');
                $category = $completed ? 'Sent Requests' : 'Received Requests';
                ['title' => $title, 'message' => $message] = LtoInventoryNotification::notificationSummary($completed, $data['renewal_cycle'] ?? null);
                break;
            case 'dnd_lease_expiry':
                $category = 'Lease deadline';
                break;
            case 'lto_expiry':
                $category = 'LTO deadline';
                break;
        }

        return compact('title', 'message', 'category');
    }

    private function relativeTime(?\DateTimeInterface $date): string
    {
        if (! $date) {
            return '';
        }

        $seconds = max(0, now()->timestamp - $date->getTimestamp());

        return match (true) {
            $seconds < 60 => 'Just now',
            $seconds < 3600 => intdiv($seconds, 60).' min ago',
            $seconds < 86400 => intdiv($seconds, 3600).' hr ago',
            $seconds < 604800 => intdiv($seconds, 86400).' d ago',
            default => $date->format('M j, Y'),
        };
    }

    private function actionUrl(DatabaseNotification $notification): string
    {
        $parts = parse_url((string) ($notification->data['action_url'] ?? ''));
        $path = $parts['path'] ?? '';
        if (! str_starts_with($path, '/')) {
            return route('notifications.index');
        }

        // Notification destinations belong to this app. Keep the reader's session host.
        return request()->getSchemeAndHttpHost().$path
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }
}
