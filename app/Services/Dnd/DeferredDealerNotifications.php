<?php

namespace App\Services\Dnd;

use App\Models\DealerApplication;
use App\Notifications\DndSupportingDocumentNotification;

final class DeferredDealerNotifications
{
    public static function excludePaused($query)
    {
        if (! config('compliance.features.dealer_operational_status')) {
            return $query;
        }

        return $query->where(function ($query): void {
            $query->where('type', '!=', DndSupportingDocumentNotification::class)
                ->orWhereNull('data->deferred_for_closed_dealer')
                ->orWhere('data->deferred_for_closed_dealer', false)
                ->orWhereNotIn('data->dealer_application_id', DealerApplication::query()->select('id')
                    ->whereHas('site', fn ($sites) => $sites->where('dealer_operational_status', 'closed')));
        });
    }
}
