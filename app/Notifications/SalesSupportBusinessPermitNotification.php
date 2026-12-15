<?php

namespace App\Notifications;

use App\Models\Site;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class SalesSupportBusinessPermitNotification extends Notification
{
    public const LABELS = [
        'ctc' => 'Business Permit CTC',
        'receipt' => 'Business Permit Receipt',
    ];

    /** @param non-empty-list<'ctc'|'receipt'> $documentTypes */
    public function __construct(
        private readonly Site $site,
        private readonly array $documentTypes,
        private readonly string $actionUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $labels = array_values(array_filter(array_map(
            fn (string $type) => self::LABELS[$type] ?? null,
            $this->documentTypes
        )));
        $count = count($labels);
        $files = Arr::join($labels, ', ', ' and ');

        return [
            'site_id' => $this->site->id,
            'dealer_name' => $this->site->operating_name,
            'document_types' => $this->documentTypes,
            'title' => $count === 1 ? "{$files} received" : "{$count} requested Business Permit documents received",
            'message' => Str::finish("Permits & Licenses uploaded {$files} for {$this->site->operating_name}", '.'),
            'action_url' => $this->actionUrl,
        ];
    }
}
