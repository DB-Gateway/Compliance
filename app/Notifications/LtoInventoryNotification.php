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
            'title' => $this->completed ? 'Signed unsold-unit document available' : 'Unsold-unit document requested',
            'message' => $site->operating_name.' · '.$site->reference_code,
            'action_url' => $this->completed
                ? route('sales-support.renewals.show', $parameters).'#section-unsold-units'
                : route('inventory.tasks.show', $parameters),
        ];
    }
}
