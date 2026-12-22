<?php

namespace App\Services\Dnd;

use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;

final class DndNotificationReads
{
    /** @return array{version: string, reads: ?array} */
    public static function snapshot(User $user, string $scope, ?string $knownVersion = null): array
    {
        $directory = $scope === 'files';
        if (! $user->isDnd() || (! $directory && (! ctype_digit($scope) || (int) $scope < 1))) {
            return ['version' => '', 'reads' => []];
        }

        $items = DeferredDealerNotifications::excludePaused($user->unreadNotifications())
            ->when($directory,
                fn ($query) => $query->where('type', DndSupportingDocumentNotification::class),
                fn ($query) => $query->whereIn('type', [DndSupportingDocumentNotification::class, 'dnd_lease_expiry'])
                    ->where('data->dealer_application_id', (int) $scope))
            ->get(['id', 'type', 'data']);

        $fingerprint = hash_init('sha256');
        foreach ($items->sortBy('id') as $item) {
            hash_update($fingerprint, $item->id."\0".$item->type."\0".$item->getRawOriginal('data')."\0");
        }
        $version = hash_final($fingerprint);
        if ($version === $knownVersion) {
            return ['version' => $version, 'reads' => null];
        }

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

        return ['version' => $version, 'reads' => $reads];
    }
}
