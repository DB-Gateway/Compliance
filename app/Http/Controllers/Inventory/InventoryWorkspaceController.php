<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LtoAccreditation;
use App\Models\LtoInventoryTask;
use App\Models\Site;
use App\Notifications\LtoInventoryNotification;
use App\Services\AuditLogger;
use App\Services\Inventory\UnsoldUnitPdf;
use App\Services\Inventory\UnsoldUnitWorkbook;
use App\Support\DirectorySearch;
use App\Support\WorkflowPagination;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InventoryWorkspaceController extends Controller
{
    private const EMPTY_MESSAGES = [
        'all' => 'No renewal unsold-unit tasks yet.',
        'pending' => 'No pending renewal tasks.',
        'completed' => 'No completed renewal tasks yet.',
    ];

    public function dashboard(Request $request): View
    {
        $status = $request->query('status');
        $filter = is_string($status) && isset(self::EMPTY_MESSAGES[$status]) ? $status : 'all';
        $enabled = (bool) config('compliance.features.inventory');
        $rows = $enabled ? $this->queueQuery()->get()->map($this->queueStatus(...)) : collect();
        $counts = ['all' => $rows->count(), 'pending' => $rows->where('status', 'pending')->count(), 'completed' => $rows->where('status', 'completed')->count()];

        $page = WorkflowPagination::fromRows($request, $filter === 'all' ? $rows : $rows->where('status', $filter), [
            'status' => $filter === 'all' ? '' : $filter,
        ], 5)->fragment('renewal-tasks');
        $this->formatQueuePage($page);

        return view('inventory.dashboard', [
            'pageTitle' => 'Inventory Dashboard',
            'workspaceEnabled' => $enabled,
            'filter' => $filter,
            'counts' => $counts,
            'rows' => $page,
            'emptyMessage' => self::EMPTY_MESSAGES[$filter],
        ]);
    }

    public function tasks(Request $request): View
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $filters = [
            'search' => is_string($search) ? trim($search) : '',
            'status' => in_array($status, ['pending', 'completed'], true) ? $status : '',
        ];
        $query = $this->queueQuery($filters['search']);
        if ($filters['status'] === '') {
            $page = WorkflowPagination::fromQuery($query, $filters)->through($this->queueStatus(...));
        } else {
            // Signed tasks count as complete only while their file exists.
            $query->when($filters['status'] === 'pending',
                fn (Builder $rows) => $rows->whereColumn('renewal_cycle', '>', 'completed_renewal_cycle'),
                fn (Builder $rows) => $rows->where(fn (Builder $candidates) => $candidates
                    ->whereColumn('renewal_cycle', '<=', 'completed_renewal_cycle')
                    ->orWhere(fn (Builder $signed) => $signed->whereNotNull('completed_at')->whereNotNull('signed_path'))));
            $page = WorkflowPagination::fromRows($request, $query->get()->map($this->queueStatus(...))
                ->where('status', $filters['status']), $filters);
        }
        $this->formatQueuePage($page);

        return view('inventory.tasks.index', [
            'pageTitle' => 'Unsold Units',
            'filters' => $filters,
            'rows' => $page,
        ]);
    }

    private function queueQuery(string $search = ''): Builder
    {
        $cutoff = today(config('compliance.sla.timezone'))->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS)->toDateString();
        $sites = Site::query()->select(['id', 'company_id', 'reference_code', 'operating_name'])->toBase();
        $base = DB::table('lto_accreditations')
            ->joinSub($sites, 'directory_sites', 'directory_sites.id', '=', 'lto_accreditations.site_id')
            ->leftJoin('companies', 'companies.id', '=', 'directory_sites.company_id')
            ->select(['lto_accreditations.id', 'expires_on', 'completed_renewal_cycle',
                'directory_sites.reference_code', 'directory_sites.operating_name', 'companies.legal_name']);
        if ($search !== '') {
            DirectorySearch::contains($base, ['directory_sites.reference_code', 'directory_sites.operating_name', 'companies.legal_name'], $search);
        }

        $persisted = (clone $base)->join('lto_inventory_tasks as task', 'task.lto_accreditation_id', '=', 'lto_accreditations.id')
            ->addSelect(['task.id as task_id', 'task.renewal_cycle', 'task.completed_at', 'task.signed_path']);
        $upcoming = $base->where('expires_on', '<=', $cutoff)
            ->whereNotExists(fn (Builder $tasks) => $tasks->from('lto_inventory_tasks as task')
                ->whereColumn('task.lto_accreditation_id', 'lto_accreditations.id')
                ->whereRaw('task.renewal_cycle = lto_accreditations.completed_renewal_cycle + 1'))
            ->selectRaw('NULL AS task_id, completed_renewal_cycle + 1 AS renewal_cycle, NULL AS completed_at, NULL AS signed_path');

        return DB::query()->fromSub($persisted->unionAll($upcoming), 'inventory_queue')
            ->orderBy('expires_on')->orderBy('id')->orderByDesc('renewal_cycle');
    }

    private function queueStatus(object $row): array
    {
        $complete = $row->renewal_cycle <= $row->completed_renewal_cycle
            || ($row->completed_at && $row->signed_path && Storage::disk('local')->fileExists($row->signed_path));

        return (array) $row + ['status' => $complete ? 'completed' : 'pending'];
    }

    private function formatQueuePage(LengthAwarePaginator $page): void
    {
        $taskIds = $page->getCollection()->pluck('task_id')->filter()->all();
        $length = DB::connection()->getDriverName() === 'sqlite' ? 'json_array_length' : 'JSON_LENGTH';
        $counts = $taskIds === [] ? collect() : LtoInventoryTask::whereKey($taskIds)
            ->select('id')->selectRaw("COALESCE({$length}(units), 0) AS unit_count")->pluck('unit_count', 'id');
        $page->through(function (array $row) use ($counts): array {
            $cycle = $row['renewal_cycle'];

            return $row + [
                'url' => route('inventory.tasks.show', [
                    'accreditation' => $row['id'],
                    ...($cycle > 1 || $row['completed_renewal_cycle'] ? ['cycle' => $cycle] : []),
                ]),
                'cycle' => $row['completed_renewal_cycle'] ? $cycle : null,
                'unit_count' => (int) $counts->get($row['task_id'], 0),
            ];
        });
    }

    public function show(Request $request, LtoAccreditation $accreditation): View
    {
        $default = $accreditation->defaultRenewalCycle($accreditation->inventoryTask($accreditation->nextRenewalCycle())->exists());
        $cycle = $this->requestedCycle($request, $accreditation, $default);
        $task = $this->availableTask($accreditation, $cycle);

        return view('inventory.tasks.show', [
            'accreditation' => $accreditation->load('site.company'),
            'task' => $task,
            'hasSignedFile' => $task->hasSignedFile(),
            'historicalTask' => $cycle < $accreditation->nextRenewalCycle(),
            'taskParameters' => ['accreditation' => $accreditation, ...($cycle > 1 ? ['cycle' => $cycle] : [])],
            'headers' => UnsoldUnitWorkbook::HEADERS,
            'maxUnits' => UnsoldUnitWorkbook::MAX_UNITS,
        ]);
    }

    public function save(Request $request, LtoAccreditation $accreditation): RedirectResponse
    {
        $cycle = $this->requestedCycle($request, $accreditation);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'submitter_name' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/'],
            'designation' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/'],
            'units' => ['sometimes', 'array', 'max:'.UnsoldUnitWorkbook::MAX_UNITS],
            'units.*' => ['array:'.implode(',', array_keys(UnsoldUnitWorkbook::HEADERS))],
            'units.*.*' => ['nullable', 'string', 'max:60', 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);
        $units = [];
        $seen = [];
        foreach ($data['units'] ?? [] as $index => $row) {
            $unit = array_replace(array_fill_keys(array_keys(UnsoldUnitWorkbook::HEADERS), ''), array_map(fn ($value) => trim($value ?? ''), $row));
            if (! array_filter($unit, fn ($value) => $value !== '')) {
                continue;
            }
            $key = strtoupper($unit['chassis_number']);
            if ($key === '' || isset($seen[$key])) {
                throw ValidationException::withMessages(["units.{$index}.chassis_number" => $key === ''
                    ? 'Enter a chassis number for row '.($index + 1).'.'
                    : 'Row '.($index + 1).' repeats a chassis number.']);
            }
            $units[] = $unit;
            $seen[$key] = true;
        }

        $this->update($accreditation, $cycle, $data['version'], function (LtoInventoryTask $task) use ($units, $data): void {
            $task->fill([
                'units' => $units,
                'submitter_name' => $data['submitter_name'] ?? null,
                'designation' => $data['designation'] ?? null,
            ]);
            if ($task->isDirty()) {
                $task->version++;
                $task->save();
                $this->audit('lto_inventory_saved', 'Saved the unsold-unit worksheet.', $task);
            }
        });

        return redirect($this->taskUrl($accreditation, $cycle))->with('success', 'Unsold-unit worksheet saved.');
    }

    public function import(Request $request, LtoAccreditation $accreditation, UnsoldUnitWorkbook $workbook): RedirectResponse
    {
        $cycle = $this->requestedCycle($request, $accreditation);
        $this->availableTask($accreditation, $cycle);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'workbook' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:5120'],
        ]);
        [$rows, $skipped] = $workbook->read($data['workbook']->getPathname());

        $imported = $this->update($accreditation, $cycle, $data['version'], function (LtoInventoryTask $task) use ($rows, &$skipped): int {
            $units = $task->units ?? [];
            $seen = array_fill_keys(array_map(fn ($unit) => strtoupper($unit['chassis_number']), $units), true);
            $imported = 0;
            foreach ($rows as $number => $unit) {
                $key = strtoupper($unit['chassis_number']);
                if (isset($seen[$key])) {
                    $skipped[$number] = 'Chassis number already listed.';
                } elseif (count($units) >= UnsoldUnitWorkbook::MAX_UNITS) {
                    $skipped[$number] = 'The worksheet has reached its vehicle limit.';
                } else {
                    $units[] = $unit;
                    $seen[$key] = true;
                    $imported++;
                }
            }
            if ($imported > 0) {
                $task->update(['units' => $units, 'version' => $task->version + 1]);
                $this->audit('lto_inventory_imported', "Imported {$imported} unsold-unit rows.", $task);
            }

            return $imported;
        });
        ksort($skipped);

        return redirect($this->taskUrl($accreditation, $cycle))->with('success', "{$imported} vehicle rows imported.")
            ->with('skippedRows', $skipped);
    }

    public function export(Request $request, LtoAccreditation $accreditation, UnsoldUnitPdf $pdf): Response
    {
        $cycle = $this->requestedCycle($request, $accreditation);
        $version = $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];
        $contents = $this->update($accreditation, $cycle, $version, function (LtoInventoryTask $task) use ($pdf): string {
            $signerErrors = array_filter([
                'submitter_name' => blank($task->submitter_name) ? 'Enter the submitter name before exporting.' : null,
                'designation' => blank($task->designation) ? 'Enter the designation before exporting.' : null,
            ]);
            if ($signerErrors !== []) {
                throw ValidationException::withMessages($signerErrors);
            }
            $contents = $pdf->generate($task);
            $task->update(['exported_version' => $task->version]);

            return $contents;
        });

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Unsold-Units-'.Str::slug($accreditation->site->reference_code).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function upload(Request $request, LtoAccreditation $accreditation): RedirectResponse
    {
        $cycle = $this->requestedCycle($request, $accreditation);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'signed_pdf' => ['required', 'file', 'extensions:pdf', 'mimes:pdf', 'max:10240'],
            'signed_confirmation' => ['accepted'],
        ]);
        $disk = Storage::disk('local');
        $path = null;
        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(function () use ($disk, &$path): void {
                if ($path) {
                    $disk->delete($path);
                }
            });
        }
        try {
            $this->update($accreditation, $cycle, $data['version'], function (LtoInventoryTask $task, bool $historical) use ($request, $accreditation, $data, $disk, &$path): void {
                if ($task->exported_version !== $task->version) {
                    throw ValidationException::withMessages(['signed_pdf' => 'Export the current worksheet before uploading the signed PDF.']);
                }
                $file = $data['signed_pdf'];
                $path = $disk->putFile("compliance-evidence/lto-inventory/{$accreditation->id}", $file);
                if (! $path) {
                    throw ValidationException::withMessages(['signed_pdf' => 'The file could not be stored. Please try again.']);
                }
                $task->update([
                    'signed_path' => $path,
                    'signed_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, ''),
                    ...($historical ? [] : ['completed_by' => $request->user()->id, 'completed_at' => now()]),
                ]);
                if ($historical) {
                    $this->audit('lto_inventory_signed_file_restored', 'Restored the signed unsold-unit PDF for a completed renewal.', $task);

                    return;
                }
                $this->audit('lto_inventory_completed', 'Uploaded the signed unsold-unit PDF.', $task);
                $requester = $task->requester;
                if ($requester?->isSalesSupport() && $requester->isActive()) {
                    $requester->notify(new LtoInventoryNotification($accreditation, $task->renewal_cycle, completed: true));
                }
            }, allowHistoricalFileRestore: true);
        } catch (Throwable $error) {
            if ($path) {
                $disk->delete($path);
            }
            throw $error;
        }

        return redirect($this->taskUrl($accreditation, $cycle))->with('success', 'Signed PDF uploaded. Sales Support can now view the completed document.');
    }

    public function file(Request $request, LtoAccreditation $accreditation): StreamedResponse
    {
        return $this->availableTask($accreditation, $this->requestedCycle($request, $accreditation))
            ->signedResponse($request->boolean('preview'));
    }

    private function availableTask(LtoAccreditation $accreditation, int $cycle): LtoInventoryTask
    {
        abort_unless($accreditation->site, 404);
        $task = $accreditation->inventoryTask($cycle)->first();
        abort_unless($task || ($cycle === $accreditation->nextRenewalCycle() && $accreditation->isDueForRenewal()), 404);

        return $task ?? $accreditation->inventoryTask($cycle)->make(['renewal_cycle' => $cycle]);
    }

    private function update(LtoAccreditation $accreditation, int $cycle, int $version, Closure $change, bool $allowHistoricalFileRestore = false): mixed
    {
        return DB::transaction(function () use ($accreditation, $cycle, $version, $change, $allowHistoricalFileRestore) {
            $site = \App\Models\Site::query()->lockForUpdate()->findOrFail($accreditation->site_id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing inventory requests.');
            $locked = LtoAccreditation::whereKey($accreditation->id)->lockForUpdate()->firstOrFail();
            $historical = $cycle < $locked->nextRenewalCycle();
            abort_if($historical && ! $allowHistoricalFileRestore, 409, 'This renewal cycle has closed. Open the current task.');
            $task = $this->availableTask($locked, $cycle);
            abort_if($historical && ! $task->completed_at, 409, 'Only a previously signed worksheet can be restored.');
            $task->version ??= 0;
            abort_if($task->hasSignedFile(), 409, 'This task is already completed.');
            abort_if($task->version !== $version, 409, 'This worksheet has changed. Reload to see the latest version.');

            return $change($task, $historical);
        });
    }

    private function requestedCycle(Request $request, LtoAccreditation $accreditation, int $default = 1): int
    {
        $cycle = filter_var($request->query('cycle', $default), FILTER_VALIDATE_INT);
        abort_unless($cycle >= 1 && $cycle <= $accreditation->nextRenewalCycle(), 404);

        return $cycle;
    }

    private function taskUrl(LtoAccreditation $accreditation, int $cycle): string
    {
        return route('inventory.tasks.show', [
            'accreditation' => $accreditation,
            ...($cycle > 1 || $accreditation->completed_renewal_cycle ? ['cycle' => $cycle] : []),
        ]);
    }

    private function audit(string $action, string $description, LtoInventoryTask $task): void
    {
        app(AuditLogger::class)->record($action, AuditLog::MODULE_SALES_SUPPORT, $description, $task);
    }
}
