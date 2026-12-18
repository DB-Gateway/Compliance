<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class DndSupportingDocumentNotification extends Notification
{
    /** @param non-empty-list<CorporateDocument> $documents */
    public function __construct(
        private readonly array $documents,
        private readonly Company $company,
        private readonly DealerApplication $application,
        private readonly bool $deferredForClosedDealer = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $document = $this->documents[0];
        $uploader = $document->uploader;
        $team = $uploader?->isBir() ? 'BIR' : $uploader?->role_display_name;
        $isUpdate = $document->version_number > 1;
        $title = $this->label($document).($isUpdate ? ' updated' : ' available');
        $action = $isUpdate ? 'uploaded a new version' : 'added this file';

        $count = count($this->documents);
        if ($count > 1) {
            $added = [];
            $updated = [];
            foreach ($this->documents as $document) {
                if ($document->version_number > 1) {
                    $updated[] = $this->label($document);
                } else {
                    $added[] = $this->label($document);
                }
            }

            $status = match (true) {
                $updated === [] => 'ready to review',
                $added === [] => 'updated',
                default => 'uploaded',
            };
            $title = "{$count} company documents {$status}";
            $changes = [];
            if ($added !== []) {
                $changes[] = 'added '.Arr::join($added, ', ', ' and ');
            }
            if ($updated !== []) {
                $changes[] = 'updated '.Arr::join($updated, ', ', ' and ');
            }
            $action = implode(' and ', $changes);
        }

        $documentTypes = array_values(array_unique(array_map(
            fn (CorporateDocument $doc) => $doc->document_type,
            $this->documents
        )));
        $requestResponse = $this->application->canRequestCompanyDocuments();

        return [
            'dealer_application_id' => $this->application->id,
            ...($this->deferredForClosedDealer ? ['deferred_for_closed_dealer' => true] : []),
            'dealer_name' => $this->application->site?->operating_name,
            'document_ids' => array_column($this->documents, 'id'),
            'document_types' => $documentTypes,
            'request_response' => $requestResponse,
            'title' => $requestResponse ? self::requestResponseTitle($title) : $title,
            'message' => Str::finish("{$team} {$action} for {$this->company->legal_name}", '.'),
            'action_url' => route('dnd.dealer-development.edit', [
                'dealerApplication' => $this->application,
                'section' => 'corporate-documents',
                'highlight' => implode(',', $documentTypes),
            ]).'#part-d-other-documents',
        ];
    }

    public static function requestResponseTitle(string $title): string
    {
        if (preg_match('/^(\d+) company documents (updated|uploaded|available|ready to review)$/D', $title, $parts)) {
            $status = match ($parts[2]) {
                'updated' => 'updated',
                'uploaded' => 'submitted',
                default => 'received',
            };

            return $parts[1].' requested documents '.$status;
        }

        return Str::endsWith($title, ' available') ? Str::chopEnd($title, ' available').' received' : $title;
    }

    private function label(CorporateDocument $document): string
    {
        return match ($document->document_type) {
            CorporateDocument::TYPE_VAT_2303 => 'VAT Form 2303',
            CorporateDocument::TYPE_GIS => 'GIS',
            default => $document->typeLabel(),
        };
    }
}
