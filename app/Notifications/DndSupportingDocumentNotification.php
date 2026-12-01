<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class DndSupportingDocumentNotification extends Notification
{
    public function __construct(
        private readonly CorporateDocument $document,
        private readonly Company $company,
        private readonly DealerApplication $application,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $label = match ($this->document->document_type) {
            CorporateDocument::TYPE_VAT_2303 => 'VAT Form 2303',
            CorporateDocument::TYPE_GIS => 'GIS',
            default => $this->document->typeLabel(),
        };
        $team = $this->document->document_type === CorporateDocument::TYPE_FINANCIAL_STATEMENT ? 'BIR' : 'Permits & Licenses';
        $isUpdate = $this->document->version_number > 1;
        $action = $isUpdate ? 'uploaded a new version' : 'added this file';

        return [
            'title' => $label.($isUpdate ? ' updated' : ' available'),
            'message' => Str::finish("{$team} {$action} for {$this->company->legal_name}", '.'),
            'action_url' => route('dnd.dealer-development.edit', [
                'dealerApplication' => $this->application,
                'section' => 'documents',
            ]).'#part-d-other-documents',
        ];
    }
}
