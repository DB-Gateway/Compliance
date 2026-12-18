<?php

namespace App\Services\Dnd;

use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;

final class DndNotificationReads
{
    public static function forPage(User $user, string $scope): array
    {
        $directory = $scope === 'files';
        if (! $user->isDnd() || (! $directory && (! ctype_digit($scope) || (int) $scope < 1))) {
            return [];
        }

        $items = DeferredDealerNotifications::excludePaused($user->unreadNotifications())
            ->when($directory,
                fn ($query) => $query->where('type', DndSupportingDocumentNotification::class),
                fn ($query) => $query->whereIn('type', [DndSupportingDocumentNotification::class, 'dnd_lease_expiry'])
                    ->where('data->dealer_application_id', (int) $scope))
            ->get();

        $reads = [];
        foreach ($items as $item) {
            $data = $item->data;
            $read = [
                'url' => route('notifications.item-read', $item->id),
                'version' => hash('sha256', $item->getRawOriginal('data')),
            ];
            if ($item->type === 'dnd_lease_expiry') {
                // Older reminders only stored the end date in the message.
                preg_match('/lease ends on (\d{4}-\d{2}-\d{2})/', $data['message'] ?? '', $match);
                $expiry = $data['lease_end_date'] ?? $match[1] ?? null;
                if ($expiry) {
                    $reads[] = $read + ['expiry' => $expiry];
                }
            } elseif (! empty($data['document_ids'])) {
                $reads[] = $read + ['ids' => $data['document_ids']];
            }
        }

        return $reads;
    }
}
