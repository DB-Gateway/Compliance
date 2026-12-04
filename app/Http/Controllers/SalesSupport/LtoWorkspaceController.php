<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LtoDraftItem;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class LtoWorkspaceController extends Controller
{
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

        return view('sales-support.dashboard', [
            'pageTitle' => 'Sales Support Dashboard',
            'workspaceEnabled' => config('compliance.features.sales_support'),
            'filter' => $filter,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    public function applications(Request $request): View
    {
        return view('sales-support.applications.index', [
            'pageTitle' => 'New LTO Application',
            'sections' => LtoDraftItem::sections(),
            'fields' => LtoDraftItem::FIELDS,
            'saved' => $this->draft($request)->get()->mapWithKeys(fn ($row) => [$row->item_key => $row->presentation()]),
            'autoDate' => now('Asia/Manila')->toDateString(),
            'dealership' => [
                'operating_name' => 'Gateway Motors Cebu South',
                'legal_name' => 'Gateway Fairviews Motor Corp.',
                'reference_code' => LtoDraftItem::REFERENCE,
                'facility_classification' => '3S Dealership',
                'location' => 'Cebu City, Central Visayas',
                'address' => 'Lot 4, South Road Properties, Brgy. Mambaling, Cebu City, 6000 Cebu',
            ],
        ]);
    }

    private function draft(Request $request): Builder
    {
        return LtoDraftItem::where('user_id', $request->user()->id)->where('reference', LtoDraftItem::REFERENCE);
    }

    public function save(Request $request, string $item): JsonResponse
    {
        $section = collect(LtoDraftItem::sections())->search(fn ($section) => collect($section['items'])->contains('key', $item));
        abort_if($section === false, 404);
        $fieldRules = LtoDraftItem::FIELDS[$item] ?? [];
        $rules = [
            'version' => 'required|integer|min:0',
            'attachments' => ['sometimes', 'array', 'list', 'min:1', $item === 'showroom' ? 'max:20' : 'max:1'],
            'attachments.*' => ['required', 'file', 'max:10240', $section === 'photos' ? 'mimes:jpg,jpeg,png' : 'mimes:pdf,jpg,jpeg,png'],
            'fields' => $fieldRules ? 'required|array:'.implode(',', array_keys($fieldRules)) : 'prohibited',
        ];
        foreach ($fieldRules as $key => [, $rule]) {
            $rules['fields.'.$key] = $rule;
        }
        $data = $request->validate($rules);
        $disk = Storage::disk('local');
        $uploaded = [];
        $replaced = [];
        try {
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('sales-support/lto/'.$request->user()->id, 'local');
                abort_unless($path, 503, 'Upload storage is unavailable.');
                $uploaded[] = ['path' => $path, 'name' => $file->getClientOriginalName()];
            }
            $row = DB::transaction(function () use ($request, $item, $data, $uploaded, &$replaced) {
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $row = $this->draft($request)->firstOrNew(['item_key' => $item]);
                abort_if((int) $row->version !== (int) $data['version'], 409, 'This item changed. Reload to see the saved version.');
                if (! $uploaded && ! $row->exists) {
                    throw ValidationException::withMessages(['attachments' => 'Choose a file before saving.']);
                }
                $replaced = $uploaded ? ($row->files ?? []) : [];
                $row->fill([
                    'user_id' => $request->user()->id, 'reference' => LtoDraftItem::REFERENCE,
                    'fields' => $data['fields'] ?? [], 'files' => $uploaded ?: $row->files,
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
        $row = $this->draft($request)->where('item_key', $item)->firstOrFail();
        $file = $row->files[$index] ?? null;
        abort_unless($file && $request->integer('version') === $row->version, 404);

        return Storage::disk('local')->response($file['path'], $file['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('preview') ? 'inline' : 'attachment');
    }

    public function renewals(): View
    {
        return view('sales-support.requirements', [
            'pageTitle' => 'LTO Renewal',
            'requirements' => [
                'Prior accreditation number and expiry date, if available',
                'Signed and notarized renewal form',
                'Notarized Secretary’s Certificate and supporting IDs',
                'Valid Business Permit, Certified True Copy, and receipt',
                'Inventory’s completed unsold-unit list or confirmation of no unsold units',
            ],
        ]);
    }
}
