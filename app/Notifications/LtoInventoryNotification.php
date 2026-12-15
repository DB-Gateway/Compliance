<?php

namespace App\Notifications;

use App\Models\LtoAccreditation;
use Illuminate\Notifications\Notification;

class LtoInventoryNotification extends Notification
{
    public function __construct(private readonly LtoAccreditation $accreditation, private readonly int $cycle, private readonly bool $completed) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $site = $this->accreditation->site;
        $parameters = ['accreditation' => $this->accreditation, 'cycle' => $this->cycle];

        return [
            'site_id' => $site->id,
            'dealer_name' => $site->operating_name,
            'renewal_cycle' => $this->cycle,
            'request_response' => $this->completed,
            ...self::notificationSummary($this->completed, $this->cycle),
            'action_url' => $this->completed
                ? route('sales-support.renewals.show', $parameters).'#section-unsold-units'
                : route('inventory.tasks.show', $parameters),
        ];
    }

    public static function notificationSummary(bool $completed, ?int $cycle): array
    {
        $renewal = $cycle ? " for LTO renewal cycle {$cycle}" : ' for LTO renewal';

        return [
            'title' => $completed ? 'Signed unsold-unit document received' : 'Unsold-unit document requested by Sales Support',
            'message' => $completed
                ? "Inventory returned the signed document{$renewal}."
                : "Prepare the unsold-unit document{$renewal}.",
        ];
    }
}
