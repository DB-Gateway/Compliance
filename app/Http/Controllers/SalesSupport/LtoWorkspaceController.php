<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\SalesSupport\LtoPrintableApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\View\View;

class LtoWorkspaceController extends Controller
{
    private const LEGACY_DEALERSHIP = [
        'operating_name' => 'Gateway Motors Cebu South',
        'legal_name' => 'Gateway Fairviews Motor Corp.',
        'company_code' => 'legacy',
        'reference_code' => LtoDraftItem::REFERENCE,
        'facility_classification' => '3S Dealership',
        'address' => 'Lot 4, South Road Properties, Brgy. Mambaling, Cebu City, 6000 Cebu',
    ];

    private const EMPTY_MESSAGES = [
        'all' => 'No LTO activity yet.',
        'applications' => 'No new LTO applications yet.',
        'renewals' => 'No LTO renewals yet.',
        'expiring' => 'No expiring accreditations on record.',
        'expired' => 'No expired accreditations on record.',
    ];

    public function dashboard(Request $request): View
    {
        $activity = $request->query('activity');
        $filter = is_string($activity) && isset(self::EMPTY_MESSAGES[$activity]) ? $activity : 'all';
        $enabled = config('compliance.features.sales_support');
        $today = today(config('compliance.sla.timezone'));
        $counts = $enabled ? LtoAccreditation::dueForRenewal($today)
            ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN expires_on < ? THEN 1 END) AS expired', [$today->toDateString()])
            ->first() : null;

        return view('sales-support.dashboard', [
            'pageTitle' => 'Sales Support Dashboard',
            'workspaceEnabled' => $enabled,
            'expiringCount' => (int) $counts?->total - (int) $counts?->expired,
            'expiredCount' => (int) $counts?->expired,
            'filter' => $filter,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    public function applications(Request $request): View
    {
        $drafts = $this->drafts($request)->latest('updated_at')
            ->get(['reference', 'item_key', 'updated_at'])->groupBy('reference');
        $dealers = DealerApplication::with('site.company')->whereIn('reference_code', $drafts->keys())
            ->get()->keyBy('reference_code');
        $sections = collect(LtoDraftItem::sections());

        $applications = $drafts->map(function ($saved, $reference) use ($dealers, $sections) {
            $savedKeys = $saved->pluck('item_key');
            $pending = $sections->reject(
                fn ($section) => collect($section['items'])->pluck('key')->diff($savedKeys)->isEmpty()
            );

            return [
                ...$this->dealership($reference, $dealers->get($reference)),
                'stage' => $pending->keys()->first(),
                'status' => $pending->isEmpty() ? 'ready' : 'in-progress',
                'completed_sections' => $sections->count() - $pending->count(),
                'total_sections' => $sections->count(),
                'updated_at' => $saved->first()->updated_at->timezone('Asia/Manila'),
            ];
        });

        foreach ($this->eligibleDealers($drafts->keys()) as $dealer) {
            $applications->put($dealer->reference_code, [
                ...$this->dealership($dealer->reference_code, $dealer),
                'stage' => $sections->keys()->first(),
                'status' => 'not-started',
                'completed_sections' => 0,
                'total_sections' => $sections->count(),
                'updated_at' => $dealer->updated_at->timezone('Asia/Manila'),
            ]);
        }
        $applications = $applications->sortByDesc('updated_at');

        $options = [
            'company' => $applications->pluck('legal_name', 'company_code')->filter()->sort()->all(),
            'stage' => $sections->map(fn ($section) => $section['title'])->all(),
            'status' => ['not-started' => 'Not started', 'in-progress' => 'In progress', 'ready' => 'Ready'],
        ];
        $search = $request->query('search');
        $filters = ['search' => is_string($search) ? trim($search) : ''];
        foreach ($options as $name => $choices) {
            $value = $request->query($name);
            $filters[$name] = is_string($value) && isset($choices[$value]) ? $value : '';
        }

        return view('sales-support.applications.index', [
            'pageTitle' => 'New LTO Applications',
            'filters' => $filters,
            'options' => $options,
            'hasApplications' => $applications->isNotEmpty(),
            'applications' => $applications->filter(fn ($application) =>
                ($filters['search'] === '' || Str::contains(implode(' ', [
                    $application['reference_code'], $application['operating_name'], $application['legal_name'],
                ]), $filters['search'], ignoreCase: true))
                && in_array($filters['company'], ['', $application['company_code']], true)
                && in_array($filters['stage'], ['', $application['stage']], true)
                && in_array($filters['status'], ['', $application['status']], true)
            ),
        ]);
    }

    public function createApplication(Request $request): View|RedirectResponse
    {
        if ($request->query('dealer') === null) {
            $started = $this->drafts($request)->distinct()->pluck('reference');
            $dealers = $this->eligibleDealers($started);
            if ($dealers->isEmpty()) {
                return redirect()->route('sales-support.applications.index', $request->only('search', 'company', 'stage', 'status'))
                    ->with('lto_create_blocked', true);
            }

            return view('sales-support.applications.select-dealer', [
                'dealers' => $dealers->sortBy(fn (DealerApplication $dealer) => $dealer->site->operating_name),
            ]);
        }

        $reference = $this->reference($request);
        $saved = $this->drafts($request)->where('reference', $reference)->get();
        $dealer = DealerApplication::with(['site.company', 'bpFile'])->where('reference_code', $reference)->first();
        if ($saved->isEmpty()) {
            $this->ensureEligible($dealer);
        }

        return view('sales-support.applications.create', [
            'pageTitle' => 'New LTO Application',
            'sections' => LtoDraftItem::sections(),
            'fields' => LtoDraftItem::FIELDS,
            'saved' => $saved->mapWithKeys(fn ($row) => [$row->item_key => $row->presentation()]),
            'autoDate' => now('Asia/Manila')->toDateString(),
            'dealership' => $this->dealership($reference, $dealer),
        ]);
    }

    private function dealership(string $reference, ?DealerApplication $dealer): array
    {
        if ($reference === LtoDraftItem::REFERENCE) {
            return self::LEGACY_DEALERSHIP;
        }
        $site = $dealer?->site;

        return [
            'reference_code' => $reference,
            'operating_name' => $site?->operating_name ?? 'DND dealer unavailable',
            'company_code' => (string) $site?->company_id,
            'legal_name' => $site?->company?->legal_name ?? '',
            'facility_classification' => $site?->facility_classification,
            'address' => $site?->lease_reference_address ?: $dealer?->proposed_location,
        ];
    }

    private function reference(Request $request): string
    {
        $reference = $request->query('dealer', LtoDraftItem::REFERENCE);
        abort_unless(is_string($reference) && $reference !== '' && strlen($reference) <= 40, 404);

        return strtoupper($reference);
    }

    private function drafts(Request $request): Builder
    {
        return LtoDraftItem::where('user_id', $request->user()->id);
    }

    private function eligibleDealers(Collection $started): Collection
    {
        return DealerApplication::with(['site.company', 'bpFile'])
            ->where('bp_status', 'approved')->whereNotNull('bp_file_id')
            ->whereNotIn('reference_code', $started)->get()
            ->filter(fn (DealerApplication $dealer) => $dealer->site && $dealer->hasApprovedBusinessPlan());
    }

    private function ensureEligible(?DealerApplication $dealer): void
    {
        abort_unless($dealer?->site && $dealer->hasApprovedBusinessPlan(),
            403, 'An approved Business Plan upload is required to start an LTO application.');
    }

    public function printableForm(Request $request, LtoPrintableApplication $pdf): Response
    {
        $reference = $this->reference($request);
        $started = $this->drafts($request)->where('reference', $reference)->exists();
        $dealer = $reference === LtoDraftItem::REFERENCE ? null
            : DealerApplication::where('reference_code', $reference)->first();
        if (! $started) {
            $this->ensureEligible($dealer);
        } elseif ($reference !== LtoDraftItem::REFERENCE) {
            abort_unless($dealer, 403, 'The linked dealer is unavailable.');
        }

        $details = $request->validate(LtoDraftItem::fieldRules('signed-form', forPrint: true))['fields'];

        return response($pdf->generate($details), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="LTO-New-Application-'.Str::slug($reference).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function save(Request $request, string $item): JsonResponse
    {
        $section = collect(LtoDraftItem::sections())->search(fn ($section) => collect($section['items'])->contains('key', $item));
        abort_if($section === false, 404);
        $reference = $this->reference($request);
        $draft = $this->drafts($request)->where('reference', $reference);
        if (! $draft->exists()) {
            $this->ensureEligible(DealerApplication::where('reference_code', $reference)->first());
        }
        $allowsUpload = LtoDraftItem::allowsUpload($item);
        if ($item === 'signed-form' && is_string($request->input('fields'))) {
            $request->merge(['fields' => json_decode($request->input('fields'), true)]);
        }
        $rules = [
            'version' => 'required|integer|min:0',
            'attachments' => $allowsUpload
                ? ['sometimes', 'array', 'list', 'min:1', $item === 'showroom' ? 'max:20' : 'max:1']
                : ['prohibited'],
            'attachments.*' => ['required', 'file', 'max:10240', $section === 'photos' ? 'mimes:jpg,jpeg,png' : 'mimes:pdf,jpg,jpeg,png'],
            ...LtoDraftItem::fieldRules($item),
        ];
        $data = $request->validate($rules);
        if ($item === 'signed-form') {
            $data['fields'] = LtoDraftItem::capitalizeFormFields($data['fields']);
        }
        $disk = Storage::disk('local');
        $uploaded = [];
        $replaced = [];
        try {
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('sales-support/lto/'.$request->user()->id, 'local');
                abort_unless($path, 503, 'Upload storage is unavailable.');
                $uploaded[] = ['path' => $path, 'name' => $file->getClientOriginalName()];
            }
            $row = DB::transaction(function () use ($request, $reference, $draft, $item, $allowsUpload, $data, $uploaded, &$replaced) {
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                // Existing dealer-linked drafts also need to serialize writes with dealer deletion.
                $dealer = $reference === LtoDraftItem::REFERENCE ? null
                    : DealerApplication::where('reference_code', $reference)->lockForUpdate()->first();
                if (! $draft->exists()) {
                    $this->ensureEligible($dealer);
                } elseif ($reference !== LtoDraftItem::REFERENCE) {
                    abort_unless($dealer, 403, 'The linked dealer is unavailable.');
                }
                $row = (clone $draft)->firstOrNew(['item_key' => $item]);
                abort_if((int) $row->version !== (int) $data['version'], 409, 'This item changed. Reload to see the saved version.');
                if ($allowsUpload && ! $uploaded && ! $row->exists) {
                    throw ValidationException::withMessages(['attachments' => 'Choose a file before saving.']);
                }
                $replaced = $uploaded ? ($row->files ?? []) : [];
                $row->fill([
                    'user_id' => $request->user()->id, 'reference' => $reference,
                    'fields' => $data['fields'] ?? [], 'files' => $uploaded ?: ($row->files ?? []),
                    'version' => (int) $row->version + 1,
                ])->save();
                app(AuditLogger::class)->record(
                    action: 'lto_item_saved',
                    module: AuditLog::MODULE_SALES_SUPPORT,
                    description: "Saved LTO application requirement ({$item}).",
                    subject: $row,
                    newValues: ['item' => $item, 'version' => $row->version],
                    request: $request,
                );

                return $row;
            });
        } catch (\Throwable $error) {
            $disk->delete(array_column($uploaded, 'path'));
            throw $error;
        }
        $disk->delete(array_column($replaced, 'path'));

        return response()->json($row->presentation());
    }

    public function file(Request $request, string $item, int $index): StreamedResponse
    {
        $row = $this->drafts($request)->where('reference', $this->reference($request))->where('item_key', $item)->firstOrFail();
        $file = $row->files[$index] ?? null;
        abort_unless($file && $request->integer('version') === $row->version, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->fileExists($file['path']), 404);

        return $disk->response($file['path'], $file['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('preview') ? 'inline' : 'attachment');
    }

    public function renewals(Request $request): View
    {
        $today = today(config('compliance.sla.timezone'));
        $search = $request->query('search');
        $status = $request->query('status');
        $filters = [
            'search' => is_string($search) ? trim($search) : '',
            'status' => in_array($status, ['expired', 'expiring'], true) ? $status : '',
        ];
        $accreditations = LtoAccreditation::dueForRenewal($today)
            ->with('site.company')
            ->when($filters['status'] === 'expired', fn ($query) => $query->where('expires_on', '<', $today->toDateString()))
            ->when($filters['status'] === 'expiring', fn ($query) => $query->where('expires_on', '>=', $today->toDateString()))
            ->orderBy('expires_on')->orderBy('id')->get();
        $rows = $accreditations->map(fn (LtoAccreditation $accreditation) => [
            'reference_code' => $accreditation->site->reference_code,
            'operating_name' => $accreditation->site->operating_name,
            'legal_name' => $accreditation->site->company?->legal_name,
            'accreditation_number' => $accreditation->accreditation_number,
            'expires_on' => $accreditation->expires_on,
            'status' => $accreditation->expires_on->toDateString() < $today->toDateString() ? 'expired' : 'expiring',
        ]);
        if ($filters['search'] !== '') {
            $rows = $rows->filter(fn ($row) => Str::contains(implode(' ', [
                $row['operating_name'], $row['reference_code'], $row['legal_name'], $row['accreditation_number'],
            ]), $filters['search'], ignoreCase: true));
        }

        return view('sales-support.renewals.index', [
            'pageTitle' => 'LTO Renewal',
            'rows' => $rows,
            'filters' => $filters,
        ]);
    }

    public function storeAccreditation(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'integer'],
            'accreditation_number' => ['nullable', 'string', 'max:120'],
            'expires_on' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($data, $request, $audit) {
            $site = Site::lockForUpdate()->find($data['site_id']);
            if (! $site) {
                throw ValidationException::withMessages(['site_id' => 'Select an available dealership.']);
            }
            if (LtoAccreditation::where('site_id', $site->id)->exists()) {
                throw ValidationException::withMessages(['site_id' => 'An accreditation is already recorded for this dealership.']);
            }

            $accreditation = LtoAccreditation::create($data);
            $audit->record(
                action: 'lto_accreditation_recorded',
                module: AuditLog::MODULE_SALES_SUPPORT,
                description: "Recorded prior LTO accreditation for {$site->reference_code}.",
                subject: $accreditation,
                newValues: $data,
                request: $request,
            );
        }, 3);

        return redirect()->route('sales-support.renewals.index')->with('success', 'Accreditation recorded.');
    }
}
