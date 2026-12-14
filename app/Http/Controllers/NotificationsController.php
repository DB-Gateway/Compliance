<?php

namespace App\Http\Controllers;

use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\Dnd\DndFileRequestInbox;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class NotificationsController extends Controller
{
    public function __construct(private DndFileRequestInbox $fileRequests) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $inbox = $this->visibleNotifications($user);
        $notifications = $this->formattedNotifications((clone $inbox)->latest()->limit(50)->get());

        return view('notifications.index', [
            'pageTitle' => 'Notifications',
            'notifications' => $notifications,
            'unreadCount' => $inbox->whereNull('read_at')->count(),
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

        return response()->json([
            'unread' => $unread,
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
            $notification->markAsRead();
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
        return $user->notifications()->when(! $this->fileRequests->canReceiveRequests($user),
            fn ($inbox) => $inbox->where('type', '!=', DndFileRequestInbox::TYPE));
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

        return $notifications->map(function (DatabaseNotification $item) use ($timezone, $siteNames, $applicationNames): array {
            $name = $item->data['dealer_name'] ?? $item->data['site_name'] ?? null;
            if (! filled($name)) {
                $name = $siteNames->get($item->data['site_id'] ?? null) ?? $applicationNames->get($item->data['dealer_application_id'] ?? null);
            }

            return $this->formatNotification($item, $timezone, is_string($name) ? $name : null);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNotification(DatabaseNotification $notification, string $timezone, ?string $dealerName): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'title' => (string) ($data['title'] ?? 'Compliance Notification'),
            'message' => (string) ($data['message'] ?? ''),
            'dealer_name' => $dealerName,
            'severity' => (string) ($data['severity'] ?? 'info'),
            'action_url' => $this->actionUrl($notification),
            'read_url' => route('notifications.item-read', $notification->id),
            'is_unread' => $notification->read_at === null,
            'read_at' => $notification->read_at?->timezone($timezone)->format('M d, Y g:i A'),
            'created_at_human' => $notification->created_at?->timezone($timezone)->format('M d, Y g:i A') ?? '',
        ];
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
