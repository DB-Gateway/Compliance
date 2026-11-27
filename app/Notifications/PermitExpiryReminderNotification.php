<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PermitExpiryReminderNotification extends Notification
{
    use Queueable;

    /**
     * @param  array{
     *     title: string,
     *     message: string,
     *     site_id: int,
     *     site_name: string,
     *     permit_type: string,
     *     permit_label: string,
     *     reminder_window: string,
     *     expiry_date: string,
     *     severity: string,
     *     action_url: string
     * }  $payload
     */
    public function __construct(public readonly array $payload) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }
}
