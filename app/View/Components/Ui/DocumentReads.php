<?php

namespace App\View\Components\Ui;

use App\Notifications\BusinessPermitFilesReceived;
use App\Notifications\DndSupportingDocumentNotification;
use App\Notifications\LtoInventoryNotification;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\Dnd\DndFileRequestInbox;
use Illuminate\View\Component;
use Illuminate\View\View;

class DocumentReads extends Component
{
    public function __construct(
        private readonly string $section,
        private readonly ?int $record,
        private readonly ?int $cycle = null,
    ) {}

    public function render(): View|string
    {
        $user = auth()->user();
        if (! $this->record || ! $user) {
            return '';
        }

        [$type, $key, $target] = match ($this->section) {
            'supporting' => [DndFileRequestInbox::TYPE, 'dealer_application_id', '#supporting-other-docs-upload'],
            'corporate' => [DndSupportingDocumentNotification::class, 'dealer_application_id', '#part-d-other-documents'],
            'handoff' => [BusinessPermitFilesReceived::class, 'site_id', '#section-business-permit'],
            'permit' => [SalesSupportBusinessPermitNotification::class, 'site_id', '#section-business-permit'],
            'inventory' => [LtoInventoryNotification::class, 'site_id', '#inventory-task'],
            'signed' => [LtoInventoryNotification::class, 'site_id', '#section-unsold-units'],
        };
        if ($type === DndFileRequestInbox::TYPE && ! app(DndFileRequestInbox::class)->canReceiveRequests($user)) {
            return '';
        }

        $notices = $user->unreadNotifications()->where('type', $type)->where("data->{$key}", $this->record)
            ->when($this->cycle !== null, fn ($query) => $query->where('data->renewal_cycle', $this->cycle))
            ->get();
        $reads = [];
        foreach ($notices as $notice) {
            $data = $notice->data;
            if ($type === LtoInventoryNotification::class) {
                $response = $data['request_response'] ?? str_contains($data['action_url'] ?? '', '#section-unsold-units');
                if ($response !== ($this->section === 'signed')) {
                    continue;
                }
            }
            $selectors = [];
            foreach ($data['document_types'] ?? [] as $document) {
                if (! preg_match('/^[a-z0-9_-]+$/iD', $document)) {
                    continue;
                }
                if ($this->section === 'corporate') {
                    $selectors[] = $target.' [data-corporate-doc="'.$document.'"].has-file';
                } elseif ($this->section === 'handoff') {
                    $selectors[] = '#rail-doc-'.$document.' button[aria-label]';
                } elseif ($this->section === 'permit') {
                    $selectors[] = $target.' [data-business-permit-doc="business_permit_'.$document.'"] .has-file';
                }
            }
            $reads[] = [
                'url' => route('notifications.item-read', $notice->id),
                'selector' => $selectors ? implode(', ', $selectors) : $target,
                'version' => hash('sha256', $notice->getRawOriginal('data')),
            ];
        }

        return view('components.ui.document-reads', compact('reads'));
    }
}
