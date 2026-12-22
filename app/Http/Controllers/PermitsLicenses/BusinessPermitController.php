<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use App\Http\Requests\PermitsLicenses\ConfirmPermitAddressRequest;
use App\Http\Requests\PermitsLicenses\IssueBusinessPermitRequest;
use App\Http\Requests\PermitsLicenses\RecordBusinessPermitRequest;
use App\Http\Requests\PermitsLicenses\RecordPermitCtcRequest;
use App\Http\Requests\PermitsLicenses\RecordPermitReceiptRequest;
use App\Http\Requests\PermitsLicenses\StartBusinessPermitRequest;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\LtoAccreditation;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\SalesSupportBusinessPermitNotification;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitAddressComparator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BusinessPermitController extends Controller
{
    public function store(
        StartBusinessPermitRequest $request,
        Site $site,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $application = DB::transaction(function () use ($request, $site, $data, $evaluator, $audit): BusinessPermitApplication {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            abort_unless($site->isAvailableToPermits(), 404);
            $check = $evaluator->evaluateForStart($site, $data['application_type']);
            if (! $check['allowed']) {
                throw ValidationException::withMessages(['green_gate' => $check['message']])
                    ->errorBag('startBusinessPermit')
                    ->redirectTo(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits']));
            }

            if ($site->businessPermitApplications()->where('permit_year', $data['permit_year'])->exists()) {
                throw ValidationException::withMessages(['permit_year' => "Use the existing Business Permit application for {$data['permit_year']}."])
                    ->errorBag('startBusinessPermit')
                    ->redirectTo(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits']));
            }

            $application = BusinessPermitApplication::create([
                'site_id' => $site->id,
                'application_reference' => BusinessPermitApplication::nextReference((int) $data['permit_year']),
                'application_type' => $data['application_type'],
                'permit_year' => (int) $data['permit_year'],
                'status' => BusinessPermitApplication::STATUS_PREPARING,
                'started_by' => $request->user()->id,
                'started_at' => now(),
                'ctc_status' => BusinessPermitApplication::CTC_PENDING,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ]);

            $audit->log(
                $request,
                $application,
                'business_permit_started',
                "Started {$application->application_type} Business Permit application {$application->application_reference} ({$application->permit_year}) for {$site->operating_name}.",
                null,
                $application->only(['application_reference', 'application_type', 'permit_year', 'status'])
            );

            return $application;
        });

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('success', "Business Permit application {$application->application_reference} started.");
    }

    public function submit(
        Request $request,
        Site $site,
        BusinessPermitApplication $application,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        $validated = $request->validate([
            'lgu_reference_number' => ['nullable', 'string', 'max:120'],
            'submission_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $submission = DB::transaction(function () use ($request, $site, $application, $validated, $evaluator, $audit): BusinessPermitSubmission {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $application = $this->lockForTransition($application, [
                BusinessPermitApplication::STATUS_PREPARING,
                BusinessPermitApplication::STATUS_LGU_CORRECTION,
            ], 'Only applications in Preparing or LGU Correction Required status can be submitted.');
            $application->setRelation('site', $site);
            $check = $evaluator->evaluateForSubmission($application);
            if (! $check['allowed']) {
                throw ValidationException::withMessages(['business_permit' => $check['message']])
                    ->redirectTo(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits']));
            }

            $snapshot = $evaluator->buildSubmissionSnapshot($application->site, $check['evaluation']);
            $oldStatus = $application->status;
            $nextNumber = ((int) $application->submissions()->lockForUpdate()->max('submission_number')) + 1;

            $submission = BusinessPermitSubmission::create([
                'business_permit_application_id' => $application->id,
                'submission_number' => $nextNumber,
                'submitted_at' => now(),
                'submitted_by' => $request->user()->id,
                'lgu_reference_number' => filled($validated['lgu_reference_number'] ?? null)
                    ? trim((string) $validated['lgu_reference_number'])
                    : null,
                'submission_notes' => filled($validated['submission_notes'] ?? null)
                    ? trim((string) $validated['submission_notes'])
                    : null,
                'checklist_snapshot' => $snapshot,
            ]);

            $application->update([
                'status' => BusinessPermitApplication::STATUS_SUBMITTED,
            ]);

            $audit->log(
                $request,
                $application,
                $nextNumber === 1 ? 'business_permit_submitted' : 'business_permit_resubmitted',
                "Recorded submission #{$nextNumber} for Business Permit {$application->application_reference} ({$site->operating_name}).",
                ['status' => $oldStatus],
                [
                    'status' => $application->status,
                    'submission_number' => $nextNumber,
                    'lgu_reference_number' => $submission->lgu_reference_number,
                ]
            );

            return $submission;
        });

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('success', "Recorded submission #{$submission->submission_number} for {$application->application_reference} with preserved checklist snapshot.");
    }

    public function flagCorrection(
        Request $request,
        Site $site,
        BusinessPermitApplication $application,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        $validated = $request->validate([
            'lgu_correction_notes' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'lgu_correction_notes.required' => 'Describe the LGU correction requested before flagging this application.',
        ]);

        DB::transaction(function () use ($request, $site, $application, $validated, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $application = $this->lockForTransition($application, [BusinessPermitApplication::STATUS_SUBMITTED],
                'Only submitted applications can be flagged for LGU correction.');
            $latestSubmission = $application->submissions()->orderByDesc('submission_number')->lockForUpdate()->first();
            $notes = trim((string) $validated['lgu_correction_notes']);

            if ($latestSubmission) {
                $latestSubmission->update([
                    'lgu_correction_notes' => $notes,
                    'lgu_correction_flagged_at' => now(),
                    'lgu_correction_flagged_by' => $request->user()->id,
                ]);
            }

            $application->update([
                'status' => BusinessPermitApplication::STATUS_LGU_CORRECTION,
            ]);

            $audit->log(
                $request,
                $application,
                'business_permit_lgu_correction_flagged',
                "Recorded LGU correction request on {$application->application_reference} ({$site->operating_name}).",
                ['status' => BusinessPermitApplication::STATUS_SUBMITTED],
                ['status' => BusinessPermitApplication::STATUS_LGU_CORRECTION, 'lgu_correction_notes' => $notes]
            );
        });

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('warning', "Flagged {$application->application_reference} for LGU correction. Resolve items and resubmit under the same application.");
    }

    public function issue(
        IssueBusinessPermitRequest $request,
        Site $site,
        BusinessPermitApplication $application,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        $application = DB::transaction(function () use ($request, $site, $application, $comparator, $storage, $audit): BusinessPermitApplication {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $application = $this->lockForTransition($application, [BusinessPermitApplication::STATUS_SUBMITTED],
                'Only submitted applications can record an issued Business Permit.');
            $storedFile = $storage->store($request->file('permit_file'), "business-permits/site-{$site->id}/app-{$application->id}");
            $application->update($this->issuanceAttributes($request, $site, $application, $storedFile, $comparator));
            $printedExpiry = $application->confirmed_expiry_date->toDateString();

            $audit->log(
                $request,
                $application,
                'business_permit_issued',
                "Recorded issued Business Permit {$application->issued_permit_number} for {$site->operating_name} (valid until {$printedExpiry}).",
                ['status' => BusinessPermitApplication::STATUS_SUBMITTED],
                $application->only([
                    'status', 'issued_permit_number', 'issued_date', 'printed_expiry_date',
                    'confirmed_expiry_date', 'expiry_override_confirmed', 'address_check_status', 'permit_file_sha256',
                ])
            );

            return $application;
        });

        $printedExpiry = $application->confirmed_expiry_date->toDateString();
        $flashType = $application->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH ? 'warning' : 'success';
        $flashMessage = $application->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH
            ? "Business Permit {$application->issued_permit_number} issued, but address discrepancy requires confirmation. Receipt and CTC may be recorded separately."
            : "Business Permit {$application->issued_permit_number} recorded as Issued (valid until {$printedExpiry}). Receipt and CTC may be recorded separately.";

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with($flashType, $flashMessage);
    }

    private function issuanceAttributes(
        IssueBusinessPermitRequest $request,
        Site $site,
        BusinessPermitApplication $application,
        array $storedFile,
        PermitAddressComparator $comparator
    ): array {
        $data = $request->validated();
        $defaultDec31 = sprintf('%04d-12-31', $application->permit_year);
        $printedExpiry = filled($data['printed_expiry_date'] ?? null)
            ? CarbonImmutable::parse($data['printed_expiry_date'])->toDateString()
            : $defaultDec31;
        $printedAddress = $data['printed_address'] ?? null;
        $addressComparison = $printedAddress !== null ? $comparator->compare($site->lease_reference_address, $printedAddress) : null;

        return [
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'issued_permit_number' => trim($data['issued_permit_number']),
            'issued_date' => $data['issued_date'] ?? null,
            'printed_expiry_date' => $printedExpiry,
            'confirmed_expiry_date' => $printedExpiry,
            'expiry_override_confirmed' => $printedExpiry !== $defaultDec31 && (bool) ($data['expiry_override_confirmed'] ?? false),
            'permit_file_path' => $storedFile['file_path'],
            'permit_original_file_name' => $storedFile['original_file_name'],
            'permit_file_sha256' => $storedFile['file_sha256'],
            'printed_address' => $printedAddress,
            'compared_reference_address' => $addressComparison ? $site->lease_reference_address : null,
            'address_check_status' => $addressComparison['status'] ?? SitePermit::ADDRESS_NOT_APPLICABLE,
            'address_check_message' => $addressComparison['message'] ?? null,
            'address_reviewed_by' => null,
            'address_reviewed_at' => null,
            'address_review_reason' => null,
            'issued_by' => $request->user()->id,
            'issued_recorded_at' => now(),
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : $application->notes,
        ];
    }

    public function record(
        RecordBusinessPermitRequest $request,
        Site $site,
        GreenPrerequisiteEvaluator $evaluator,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $year = $request->permitYear();
        $destination = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits']);
        $storedPaths = [];
        try {
            $application = DB::transaction(function () use ($request, $site, $evaluator, $storage, $comparator, $audit, $data, $year, $destination, &$storedPaths) {
                $site = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
                $type = $site->businessPermitApplications()->where('permit_year', '<', $year)
                    ->where('status', BusinessPermitApplication::STATUS_ISSUED)->exists()
                    ? BusinessPermitApplication::TYPE_RENEWAL : BusinessPermitApplication::TYPE_NEW;
                $existing = $site->currentBusinessPermitPackage();
                $issued = $existing?->isIssued() ?? false;
                if (! $issued) {
                    $check = $evaluator->evaluateForStart($site, $type);
                    if (! $check['allowed']) {
                        throw ValidationException::withMessages(['business_permit' => $check['message']])
                            ->errorBag('recordBusinessPermit')->redirectTo($destination);
                    }
                }

                $submittedId = $data['issued_id'] ?? $data['draft_id'] ?? null;
                $removed = $data['remove_files'] ?? [];
                if ($removed && ! $submittedId) {
                    throw ValidationException::withMessages(['business_permit' => 'Reload the saved permit before removing files.'])
                        ->errorBag('recordBusinessPermit')->redirectTo($destination);
                }
                if (($submittedId !== null && (int) $submittedId !== $existing?->id)
                    || ($existing && ! $request->boolean('save_progress'))) {
                    throw ValidationException::withMessages(['business_permit' => 'Save changes through the current Business Permit form.'])
                        ->errorBag('recordBusinessPermit')->redirectTo($destination);
                }
                if ($existing) {
                    $year = $existing->permit_year;
                    $type = $existing->application_type;
                }

                $application = $existing ?? $site->businessPermitApplications()->create([
                    'application_reference' => BusinessPermitApplication::nextReference($year),
                    'application_type' => $type,
                    'permit_year' => $year,
                    'started_at' => now(),
                    'started_by' => $request->user()->id,
                ]);
                $previousHandoff = $this->salesSupportHandoffPaths($application);
                $directory = "business-permits/site-{$site->id}/app-{$application->id}";
                $permit = [
                    'file_path' => $application->permit_file_path,
                    'original_file_name' => $application->permit_original_file_name,
                    'file_sha256' => $application->permit_file_sha256,
                ];
                if ($request->hasFile('permit_file')) {
                    $permit = $storage->store($request->file('permit_file'), $directory);
                    $storedPaths[] = $permit['file_path'];
                } elseif (in_array('permit', $removed, true)) {
                    $permit = ['file_path' => null, 'original_file_name' => null, 'file_sha256' => null];
                }
                $attributes = [
                    'permit_year' => $year,
                    'application_type' => $type,
                    'issued_permit_number' => $data['issued_permit_number'] ?? null,
                    'printed_expiry_date' => $data['printed_expiry_date'] ?? null,
                    'expiry_override_confirmed' => $data['expiry_override_confirmed'],
                    'permit_file_path' => $permit['file_path'],
                    'permit_original_file_name' => $permit['original_file_name'],
                    'permit_file_sha256' => $permit['file_sha256'],
                ];
                $attributes['ctc_status'] = $data['ctc_status'];
                $attributes['receipt_number'] = $data['receipt_number'] ?? null;
                foreach (['receipt', 'ctc'] as $kind) {
                    if ($request->hasFile($kind.'_file')) {
                        $attachment = $storage->store($request->file($kind.'_file'), $directory.'/'.$kind);
                        $storedPaths[] = $attachment['file_path'];
                        $attributes[$kind.'_file_path'] = $attachment['file_path'];
                        $attributes[$kind.'_original_file_name'] = $attachment['original_file_name'];
                        $attributes[$kind.'_recorded_at'] = now();
                    } elseif (in_array($kind, $removed, true)) {
                        $attributes[$kind.'_file_path'] = $attributes[$kind.'_original_file_name'] = $attributes[$kind.'_recorded_at'] = null;
                        if ($kind === 'receipt') {
                            $attributes['receipt_number'] = null;
                        } else {
                            $attributes['ctc_status'] = BusinessPermitApplication::CTC_PENDING;
                        }
                    }
                }
                if ($data['ctc_status'] === BusinessPermitApplication::CTC_PENDING) {
                    $attributes['ctc_file_path'] = $attributes['ctc_original_file_name'] = $attributes['ctc_recorded_at'] = null;
                }
                $previousPaths = $application->only(['permit_file_path', 'receipt_file_path', 'ctc_file_path']);
                $application->fill($attributes);
                foreach ($previousPaths as $key => $path) {
                    if ($path && $path !== $application->{$key}) {
                        \App\Services\Dnd\SavedUploadCleanup::afterCommit([$path]);
                    }
                }
                if ($request->boolean('save_progress') && (! $application->issued_permit_number || ! $application->permit_file_path
                    || (filled($application->receipt_number) !== filled($application->receipt_file_path))
                    || ($application->ctc_status === BusinessPermitApplication::CTC_OBTAINED && ! $application->ctc_file_path))) {
                    if ($issued) {
                        throw ValidationException::withMessages(['business_permit' => 'Complete the permit number and any receipt or CTC file details before saving changes.'])
                            ->errorBag('recordBusinessPermit')->redirectTo($destination);
                    }
                    $application->save();
                    $audit->log($request, $application, 'business_permit_draft_saved', 'Saved Business Permit progress.');
                    return $application;
                }
                if ($issued) {
                    $application->confirmed_expiry_date = $application->printed_expiry_date ?? sprintf('%04d-12-31', $year);
                    $application->application_type = $application->getOriginal('application_type');
                    $before = array_intersect_key($application->getOriginal(), $application->getDirty());
                    $application->save();
                    $audit->log($request, $application, 'business_permit_updated', 'Updated issued Business Permit.', $before, $application->getChanges());
                    $this->notifySalesSupportOfHandoffChanges($site, $application, $previousHandoff);
                    return $application;
                }
                $attributes = array_merge($attributes, $this->issuanceAttributes($request, $site, $application, $permit, $comparator));
                $application->update($attributes);
                $audit->log($request, $application, 'business_permit_issued',
                    "Recorded Business Permit {$application->issued_permit_number} for {$site->operating_name}.",
                    null, [
                        ...$application->only(['application_reference', 'issued_permit_number', 'confirmed_expiry_date', 'address_check_status', 'permit_file_sha256', 'receipt_number', 'ctc_status']),
                        'checklist_snapshot' => $evaluator->buildSubmissionSnapshot($site, $check['evaluation']),
                    ]);

                $this->notifySalesSupportOfHandoffChanges($site, $application, $previousHandoff);

                return $application;
            });
        } catch (\Throwable $error) {
            foreach ($storedPaths as $path) {
                $storage->deleteStored($path);
            }
            if ($error instanceof ValidationException) {
                $error->errorBag('recordBusinessPermit')->redirectTo($destination);
            }
            throw $error;
        }

        return redirect($destination)->with('success', $application->isIssued() ? "Business Permit {$application->issued_permit_number} recorded." : 'Business Permit progress saved.');
    }

    private function lockForTransition(BusinessPermitApplication $application, array $allowedStatuses, string $message): BusinessPermitApplication
    {
        $current = BusinessPermitApplication::query()->lockForUpdate()->findOrFail($application->id);

        if (! in_array($current->status, $allowedStatuses, true)) {
            throw ValidationException::withMessages(['business_permit' => $message])
                ->redirectTo(route('permits-licenses.sites.show', ['site' => $current->site_id, 'tab' => 'business-permits']));
        }

        return $current;
    }

    public function confirmAddress(
        ConfirmPermitAddressRequest $request,
        Site $site,
        BusinessPermitApplication $application,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        if ($application->address_check_status !== SitePermit::ADDRESS_MATERIAL_MISMATCH) {
            return redirect()
                ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
                ->with('success', 'This Business Permit does not have a pending material address discrepancy.');
        }

        $reason = trim((string) $request->validated()['reason']);

        DB::transaction(function () use ($request, $site, $application, $reason, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $originalReference = $application->compared_reference_address;
            $application = $site->businessPermitApplications()->lockForUpdate()->findOrFail($application->id);
            $request->ensureCurrentComparison($application, $originalReference);
            $oldValues = $application->only(['address_check_status', 'address_reviewed_by', 'address_review_reason']);

            $application->update([
                'address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE,
                'address_reviewed_by' => $request->user()->id,
                'address_reviewed_at' => now(),
                'address_review_reason' => $reason,
            ]);

            $audit->log(
                $request,
                $application,
                'business_permit_address_confirmed',
                "Confirmed same-site address override on Business Permit {$application->issued_permit_number} ({$site->operating_name}).",
                $oldValues,
                $application->only(['address_check_status', 'address_reviewed_by', 'address_review_reason'])
            );
        });

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('success', 'Confirmed same-site address on issued Business Permit.');
    }

    public function recordReceipt(
        RecordPermitReceiptRequest $request,
        Site $site,
        BusinessPermitApplication $application,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        if (! $application->isIssued()) {
            return redirect()
                ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
                ->withErrors(['business_permit' => 'Record Business Permit issuance before uploading its official receipt.']);
        }

        $data = $request->validated();
        $storedFile = $storage->store(
            $request->file('receipt_file'),
            "business-permits/site-{$site->id}/app-{$application->id}/receipt"
        );

        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(fn () => \Illuminate\Support\Facades\Storage::disk('local')->delete($storedFile['file_path']));
        }

        try {
        DB::transaction(function () use ($request, $site, $application, $data, $storedFile, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $application->refresh();
            $oldValues = $application->only(['receipt_number', 'receipt_file_path']);
            \App\Services\Dnd\SavedUploadCleanup::afterCommit([$application->receipt_file_path]);

            $application->update([
                'receipt_number' => trim($data['receipt_number']),
                'receipt_file_path' => $storedFile['file_path'],
                'receipt_original_file_name' => $storedFile['original_file_name'],
                'receipt_recorded_at' => now(),
            ]);

            $audit->log(
                $request,
                $application,
                'business_permit_receipt_recorded',
                "Recorded official receipt {$application->receipt_number} for {$application->application_reference} ({$site->operating_name}).",
                $oldValues,
                $application->only(['receipt_number', 'receipt_original_file_name'])
            );
        });

        } catch (\Throwable $error) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($storedFile['file_path']);
            throw $error;
        }

        if ($application->hasReceipt()) {
            $this->notifySalesSupport($site, ['receipt']);
        }

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('success', "Official receipt {$application->receipt_number} recorded.");
    }

    public function recordCtc(
        RecordPermitCtcRequest $request,
        Site $site,
        BusinessPermitApplication $application,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        if (! $application->isIssued()) {
            return redirect()
                ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
                ->withErrors(['business_permit' => 'Record Business Permit issuance before updating Certified True Copy (CTC) status.']);
        }

        $data = $request->validated();
        $storedFile = $request->hasFile('ctc_file')
            ? $storage->store(
                $request->file('ctc_file'),
                "business-permits/site-{$site->id}/app-{$application->id}/ctc"
            )
            : null;

        if ($storedFile !== null && DB::transactionLevel() > 0) {
            DB::afterRollBack(fn () => \Illuminate\Support\Facades\Storage::disk('local')->delete($storedFile['file_path']));
        }

        try {
        DB::transaction(function () use ($request, $site, $application, $data, $storedFile, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $application->refresh();
            $oldValues = $application->only(['ctc_status', 'ctc_file_path']);

            $attributes = [
                'ctc_status' => $data['ctc_status'],
            ];

            if ($data['ctc_status'] === BusinessPermitApplication::CTC_OBTAINED && $storedFile !== null) {
                $attributes['ctc_file_path'] = $storedFile['file_path'];
                $attributes['ctc_original_file_name'] = $storedFile['original_file_name'];
                $attributes['ctc_recorded_at'] = now();
            } elseif ($data['ctc_status'] === BusinessPermitApplication::CTC_PENDING) {
                $attributes['ctc_file_path'] = null;
                $attributes['ctc_original_file_name'] = null;
                $attributes['ctc_recorded_at'] = null;
            }

            $application->update($attributes);

            if ($application->wasChanged('ctc_file_path')) {
                \App\Services\Dnd\SavedUploadCleanup::afterCommit([$oldValues['ctc_file_path']]);
            }

            $audit->log(
                $request,
                $application,
                'business_permit_ctc_updated',
                "Updated Certified True Copy (CTC) status to {$application->ctc_status} for {$application->application_reference} ({$site->operating_name}).",
                $oldValues,
                $application->only(['ctc_status', 'ctc_original_file_name'])
            );
        });

        } catch (\Throwable $error) {
            if ($storedFile !== null) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($storedFile['file_path']);
            }
            throw $error;
        }

        if ($storedFile !== null && $application->hasCtc()) {
            $this->notifySalesSupport($site, ['ctc']);
        }

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits'])
            ->with('success', 'Certified True Copy (CTC) status updated.');
    }

    public function downloadFile(
        Request $request,
        Site $site,
        BusinessPermitApplication $application,
        string $fileType,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        abort_unless((int) $application->site_id === (int) $site->id, 404);

        [$path, $name] = match ($fileType) {
            'permit' => [$application->permit_file_path, $application->permit_original_file_name],
            'receipt' => [$application->receipt_file_path, $application->receipt_original_file_name],
            'ctc' => [$application->ctc_file_path, $application->ctc_original_file_name],
            default => abort(404),
        };

        abort_unless(filled($path) && filled($name), 404);

        if ($request->user()->isDnd()) {
            abort_unless($site->latestIssuedBusinessPermit()?->is($application)
                && $application->getAttribute($fileType.'_file_sha256') !== CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256, 404);
        }

        return $request->boolean('preview')
            ? $storage->inline((string) $path, (string) $name)
            : $storage->download((string) $path, (string) $name);
    }

    /** @return array<string, string> */
    private function salesSupportHandoffPaths(BusinessPermitApplication $application): array
    {
        if (! $application->hasValidIssuedPermit()) {
            return [];
        }

        $paths = [];
        if ($application->hasCtc() && PermitComplianceStorage::hasFile($application->ctc_file_path)) {
            $paths['ctc'] = $application->ctc_file_path;
        }
        if ($application->hasReceipt() && PermitComplianceStorage::hasFile($application->receipt_file_path)) {
            $paths['receipt'] = $application->receipt_file_path;
        }

        return $paths;
    }

    /** @param array<string, string> $previousHandoff */
    private function notifySalesSupportOfHandoffChanges(Site $site, BusinessPermitApplication $application, array $previousHandoff): void
    {
        if (! $site->latestIssuedBusinessPermit()?->is($application)) {
            return;
        }

        $changed = array_diff_assoc($this->salesSupportHandoffPaths($application), $previousHandoff);
        $this->notifySalesSupport($site, array_keys($changed));
    }

    /** @param list<'ctc'|'receipt'> $documentTypes */
    private function notifySalesSupport(Site $site, array $documentTypes): void
    {
        if ($documentTypes === [] || ! config('compliance.features.sales_support')) {
            return;
        }

        $recipients = User::query()
            ->where('system_role', User::ROLE_SALES_SUPPORT)
            ->where('account_status', User::STATUS_ACTIVE)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $accreditation = LtoAccreditation::dueForRenewal(today(config('compliance.sla.timezone')))
            ->where('site_id', $site->id)
            ->first();

        if ($accreditation) {
            $actionUrl = route('sales-support.renewals.show', $accreditation).'#section-business-permit';
        } elseif ($site->dealerApplication?->hasApprovedBusinessPlan()) {
            $actionUrl = route('sales-support.applications.create', ['dealer' => $site->dealerApplication->reference_code]).'#section-business-permit';
        } else {
            $actionUrl = route('sales-support.applications.index');
        }

        Notification::send($recipients, new SalesSupportBusinessPermitNotification($site, $documentTypes, $actionUrl));
    }
}
