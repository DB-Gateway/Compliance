<?php

namespace App\Notifications;

use App\Models\Site;
use App\Models\SitePermit;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class BusinessPermitFilesReceived extends Notification
{
    public function __construct(private readonly Site $site, private readonly array $permitTypes) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $labels = array_map(fn (string $type) => SitePermit::TYPES[$type], $this->permitTypes);
        $count = count($labels);
        $files = Arr::join($labels, ', ', ' and ');

        return [
            'document_types' => $this->permitTypes,
            'site_id' => $this->site->id,
            'dealer_name' => $this->site->operating_name,
            'title' => $count === 1 ? "{$files} received" : "{$count} requested Business Permit documents received",
            'message' => Str::finish("DND uploaded {$files} for {$this->site->operating_name}", '.'),
            'action_url' => route('permits-licenses.sites.show', ['site' => $this->site, 'tab' => 'permits', 'section' => 'business-permit']),
        ];
    }
}
