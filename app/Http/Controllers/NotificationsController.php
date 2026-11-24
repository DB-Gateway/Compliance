<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationsController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'pageTitle' => 'Notifications',
            'notifications' => collect(),
            'workflowNotificationsEnabled' => (bool) config('compliance.features.workflow_notifications', false),
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => 0,
            'notifications' => [],
            'unread_notifications' => [],
        ]);
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'unread' => 0]);
        }

        return back()->with('status', 'All notifications marked as read.');
    }
}
