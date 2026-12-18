<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\AuditLogger;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\SalesSupport\LtoBusinessPermitDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DealerOperationalStatusController extends Controller
{
    public function update(Request $request, DealerApplication $dealerApplication, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Site::DEALER_STATUS_ACTIVE, Site::DEALER_STATUS_CLOSED])],
            'confirmed' => $request->input('status') === Site::DEALER_STATUS_CLOSED ? ['required', 'accepted'] : ['sometimes', 'accepted'],
        ]);

        DB::transaction(function () use ($request, $dealerApplication, $audit, $data): void {
            $site = Site::query()->lockForUpdate()->findOrFail($dealerApplication->site_id);
            $previous = $site->dealer_operational_status;
            if ($previous === $data['status']) {
                return;
            }
            // Company-wide uploads lock the company; serialize the closure snapshot
            // with those writes as well as with site-specific work.
            if ($site->company_id) {
                Company::query()->lockForUpdate()->findOrFail($site->company_id);
            }
            $site->paused_permit_requests = $data['status'] === Site::DEALER_STATUS_CLOSED
                ? ['version' => 1, 'captured_at' => now()->toISOString(), 'requests' => PermitDocumentRequests::forSite(
                    $site, app(GreenPrerequisiteEvaluator::class)->evaluate($site)
                ), 'lto_business_permit' => app(LtoBusinessPermitDocuments::class)->requirementsForSite($site)]
                : null;
            $site->dealer_operational_status = $data['status'];
            $site->save();
            if ($data['status'] === Site::DEALER_STATUS_ACTIVE) {
                \Illuminate\Notifications\DatabaseNotification::query()
                    ->where('type', DndSupportingDocumentNotification::class)
                    ->where('data->dealer_application_id', $dealerApplication->id)
                    ->where('data->deferred_for_closed_dealer', true)
                    ->each(function ($notification): void {
                        $payload = $notification->data;
                        unset($payload['deferred_for_closed_dealer']);
                        $notification->data = $payload;
                        $notification->save();
                    });
            }
            $audit->record(
                action: 'dealer_operational_status_changed',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Changed dealer status for {$site->operating_name}.",
                subject: $dealerApplication,
                oldValues: ['dealer_operational_status' => $previous],
                newValues: ['dealer_operational_status' => $data['status']],
                request: $request,
            );
            if ($data['status'] === Site::DEALER_STATUS_ACTIVE) {
                DB::afterCommit(fn () => app(DndFileRequestInbox::class)->refreshForDealer($dealerApplication->id));
            }
        });

        return back()->with('dealer_operational_status_feedback', 'Dealer status updated.');
    }
}
