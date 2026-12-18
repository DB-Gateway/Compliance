<?php

namespace App\Services;

use App\Models\BrowserPushSubscription;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\User;
use App\Notifications\LtoInventoryNotification;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\DeferredDealerNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class BrowserPush
{
    public static function configured(): bool
    {
        return filled(config('browser-push.subject'))
            && filled(config('browser-push.publicKey'))
            && filled(config('browser-push.privateKey'));
    }

    public static function validEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443)
            || empty($parts['path']) || str_contains($endpoint, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $endpoint)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', 'wns.windows.com'], true)
            || preg_match('/^[a-z0-9-]+\.notify\.windows\.com$/D', $host) === 1;
    }

    public function dispatch(DndFileRequestInbox $fileRequests, ?WebPush $client = null): int
    {
        if (! self::configured()) {
            return 0;
        }

        $client ??= new WebPush(['VAPID' => config('browser-push')], ['TTL' => 3600], 5, ['allow_redirects' => false]);
        $client->setReuseVAPIDHeaders(true);
        $sent = 0;
        $oldest = now()->subDay();
        // Keep deliveries bounded to the period eligible for retry.
        DB::table('browser_push_deliveries')->where('notification_created_at', '<', $oldest)->delete();

        BrowserPushSubscription::query()->with('user')
            ->whereHas('user', fn ($users) => $users->where('desktop_notifications', true)
                ->where('account_status', User::STATUS_ACTIVE)->where('must_change_password', false))
            ->eachById(function (BrowserPushSubscription $device) use ($fileRequests, $client, &$sent, $oldest): void {
                $user = $device->user;
                $items = DeferredDealerNotifications::excludePaused($user->unreadNotifications())
                    ->where('notifications.created_at', '>', $device->created_at)
                    ->where('notifications.created_at', '>=', $oldest)
                    ->when(! $fileRequests->canReceiveRequests($user), fn ($query) => $query->where('type', '!=', DndFileRequestInbox::TYPE))
                    ->when(config('compliance.features.dealer_operational_status'), fn ($query) => $query->where(function ($query): void {
                        $query->where('type', '!=', DndFileRequestInbox::TYPE)
                            ->orWhereNotIn('data->dealer_application_id', DealerApplication::query()
                                ->select('id')->whereHas('site', fn ($sites) => $sites->where('dealer_operational_status', 'closed')));
                    }))
                    ->when(config('compliance.features.dealer_operational_status'), fn ($query) => $query->where(function ($query): void {
                        $query->where('type', '!=', LtoInventoryNotification::class)
                            ->orWhere('data->request_response', true)
                            ->orWhere('data->action_url', 'like', '%#section-unsold-units%')
                            ->orWhereNotIn('data->site_id', Site::query()->select('id')->where('dealer_operational_status', 'closed'));
                    }))
                    ->whereNotExists(fn ($deliveries) => $deliveries->selectRaw('1')->from('browser_push_deliveries')
                        ->where('subscription_id', $device->id)
                        ->whereColumn('notification_id', 'notifications.id')
                        ->whereColumn('notification_created_at', 'notifications.created_at'))
                    ->limit(100)->get(['id', 'created_at']);

                if ($items->isEmpty()) {
                    return;
                }

                try {
                    $subscription = $device->subscription;
                    if (! self::validEndpoint($subscription['endpoint'])) {
                        $device->delete();

                        return;
                    }
                    // The worker shows a generic message. Dealer and company details stay in the inbox.
                    $report = $client->sendOneNotification(Subscription::create($subscription), '{}');
                    if ($report->isSubscriptionExpired()) {
                        $device->delete();
                    } elseif ($report->isSuccess()) {
                        DB::table('browser_push_deliveries')->upsert($items->map(fn ($item) => [
                            'subscription_id' => $device->id,
                            'notification_id' => $item->id,
                            'notification_created_at' => $item->created_at,
                        ])->all(), ['subscription_id', 'notification_id'], ['notification_created_at']);
                        $sent++;
                    }
                } catch (Throwable $error) {
                    Log::warning('Desktop notification delivery failed.', ['subscription_id' => $device->id, 'error_type' => $error::class]);
                }
            });

        return $sent;
    }
}
