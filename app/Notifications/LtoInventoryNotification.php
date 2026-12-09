<?php

namespace App\Notifications;

use App\Models\LtoAccreditation;
use Illuminate\Notifications\Notification;

class LtoInventoryNotification extends Notification
{
    public function __construct(private readonly LtoAccreditation $accreditation, private readonly bool $completed) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $site = $this->accreditation->site;

        return [
            'site_id' => $site->id,
            'title' => $this->completed ? 'Signed unsold-unit document available' : 'Unsold-unit document requested',
            'message' => $site->operating_name.' · '.$site->reference_code,
            'action_url' => $this->completed
                ? route('sales-support.renewals.show', $this->accreditation).'#section-unsold-units'
                : route('inventory.tasks.show', $this->accreditation),
        ];
    }
}
