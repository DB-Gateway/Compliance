<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LtoAccreditation;
use App\Models\LtoInventoryTask;
use App\Notifications\LtoInventoryNotification;
use App\Services\AuditLogger;
use App\Services\Inventory\UnsoldUnitPdf;
use App\Services\Inventory\UnsoldUnitWorkbook;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $rows = $enabled ? $this->queue() : collect();
        $counts = ['all' => $rows->count(), 'pending' => $rows->where('status', 'pending')->count(), 'completed' => $rows->where('status', 'completed')->count()];

        return view('inventory.dashboard', [
            'pageTitle' => 'Inventory Dashboard',
            'workspaceEnabled' => $enabled,
            'filter' => $filter,
            'counts' => $counts,
            'rows' => \App\Support\WorkflowPagination::fromRows($request, $filter === 'all' ? $rows : $rows->where('status', $filter), ['status' => $filter === 'all' ? '' : $filter], 5)->fragment('renewal-tasks'),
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
        $rows = $this->queue()->filter(fn (array $row) => (
            $filters['search'] === '' || Str::contains(
                implode(' ', [$row['reference_code'], $row['operating_name'], $row['legal_name']]),
                $filters['search'],
                ignoreCase: true,
            )
        ) && ($filters['status'] === '' || $row['status'] === $filters['status']));

        return view('inventory.tasks.index', [
            'pageTitle' => 'Unsold Units',
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    private function queue(): Collection
    {
        $today = today(config('compliance.sla.timezone'));

        return LtoAccreditation::with(['site.company', 'inventoryTasks'])->whereHas('site')
            ->where(fn ($query) => $query->dueForRenewal($today)->orWhereHas('inventoryTasks'))
            ->orderBy('expires_on')->orderBy('id')->get()
            ->flatMap(function (LtoAccreditation $record): array {
                $tasks = $record->inventoryTasks->keyBy('renewal_cycle');
                $next = $record->nextRenewalCycle();
                if ($record->isDueForRenewal() && ! $tasks->has($next)) {
                    $tasks->put($next, null);
                }

                return $tasks->sortKeysDesc()->map(fn (?LtoInventoryTask $task, int $cycle) => [
                    'id' => $record->id,
                    'url' => $this->taskUrl($record, $cycle),
                    'cycle' => $record->completed_renewal_cycle ? $cycle : null,
                    'reference_code' => $record->site->reference_code,
                    'operating_name' => $record->site->operating_name,
                    'legal_name' => $record->site->company?->legal_name,
                    'unit_count' => count($task?->units ?? []),
                    'status' => $cycle < $next || $task?->hasSignedFile() ? 'completed' : 'pending',
                ])->values()->all();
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
