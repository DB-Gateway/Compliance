<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\LeaseReminders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationsController extends Controller
{
    public function index(Request $request, DndFileRequestInbox $fileRequests, LeaseReminders $leases): View
    {
        $user = $request->user();
        $fileRequests->refresh($user);
        $leases->dispatch($user);
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        $notifications = $user->notifications()
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (DatabaseNotification $item) => $this->formatNotification($item, $timezone));

        return view('notifications.index', [
            'pageTitle' => 'Notifications',
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
            'workflowNotificationsEnabled' => $user->hasRole(User::ROLE_DND, User::ROLE_PERMITS_LICENSES, User::ROLE_BIR)
                ? (config('compliance.features.permits_licenses', true) && config('compliance.features.dnd_document_notifications', true))
                    || ($user->isDnd() ? config('compliance.features.dnd_lease_reminders') : config('compliance.features.workflow_notifications', true))
                : (bool) config('compliance.features.workflow_notifications', true),
        ]);
    }

    public function count(Request $request, DndFileRequestInbox $fileRequests, LeaseReminders $leases): JsonResponse
    {
        $user = $request->user();
        $fileRequests->refresh($user);
        $leases->dispatch($user);
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        $recent = $user->notifications()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (DatabaseNotification $item) => $this->formatNotification($item, $timezone))
            ->values();

        $unread = $user->unreadNotifications()->count();

        return response()->json([
            'unread' => $unread,
            'notifications' => $recent,
            'unread_notifications' => $recent->where('is_unread', true)->values(),
        ]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse|RedirectResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return redirect()->to($this->actionUrl($notification));
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'unread' => 0]);
        }

        return back()->with('status', 'All notifications marked as read.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNotification(DatabaseNotification $notification, string $timezone): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'title' => (string) ($data['title'] ?? 'Compliance Notification'),
            'message' => (string) ($data['message'] ?? ''),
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
