<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\DndReportBulkPack;
use App\Models\DndReportExportJob;
use App\Models\DndReportPreset;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Dnd\ComplianceReportAggregator;
use App\Services\Dnd\ComplianceReportDataset;
use App\Services\Dnd\ComplianceReportPdfExporter;
use App\Services\Dnd\ComplianceReportXlsxExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function __construct(
        private readonly ComplianceReportDataset $dataset,
        private readonly ComplianceReportAggregator $aggregator,
        private readonly ComplianceReportXlsxExporter $xlsxExporter,
        private readonly ComplianceReportPdfExporter $pdfExporter,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $today = $this->dataset->asOf();
        $canViewHistoryUi = $user->isSystemAdministrator()
            || (bool) config('compliance.features.dnd_reports_history_ui_for_dnd', false);

        return view('dnd.reports.index', [
            'bootstrap' => $this->buildBootstrapPayload($user, $canViewHistoryUi),
            'canViewHistoryUi' => $canViewHistoryUi,
            'canManageSharedPresets' => $user->isSystemAdministrator(),
            'asOf' => $today->format('M j, Y'),
        ]);
    }

    public function dataset(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewHistoryUi = $user->isSystemAdministrator()
            || (bool) config('compliance.features.dnd_reports_history_ui_for_dnd', false);

        return response()->json($this->buildBootstrapPayload($user, $canViewHistoryUi));
    }

    public function storePreset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', 'string', 'in:personal,shared'],
            'config' => ['required', 'array'],
        ]);

        Gate::authorize('create', [DndReportPreset::class, $validated['scope']]);

        $cleanConfig = $this->aggregator->validateConfig($validated['config'], requireSections: true);

        $preset = DndReportPreset::create([
            'owner_user_id' => $request->user()->id,
            'scope' => $validated['scope'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'schema_version' => (int) ($cleanConfig['schemaVersion'] ?? 1),
            'config_json' => $cleanConfig,
        ]);

        $this->auditLogger->record(
            'dnd_report_preset.created',
            'DND',
            "Created DND report preset \"{$preset->name}\" ({$preset->scope}).",
            $preset,
            null,
            ['name' => $preset->name, 'scope' => $preset->scope],
            $request,
        );

        return response()->json([
            'preset' => $this->serializePreset($preset, $cleanConfig),
        ], 201);
    }

    public function updatePreset(Request $request, DndReportPreset $preset): JsonResponse
    {
        Gate::authorize('update', $preset);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', 'string', 'in:personal,shared'],
            'config' => ['required', 'array'],
        ]);

        Gate::authorize('create', [DndReportPreset::class, $validated['scope']]);

        $cleanConfig = $this->aggregator->validateConfig($validated['config'], requireSections: true);

        $old = ['name' => $preset->name, 'scope' => $preset->scope];
        $preset->update([
            'scope' => $validated['scope'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'schema_version' => (int) ($cleanConfig['schemaVersion'] ?? 1),
            'config_json' => $cleanConfig,
        ]);

        $this->auditLogger->record(
            'dnd_report_preset.updated',
            'DND',
            "Updated DND report preset \"{$preset->name}\" ({$preset->scope}).",
            $preset,
            $old,
            ['name' => $preset->name, 'scope' => $preset->scope],
            $request,
        );

        return response()->json([
            'preset' => $this->serializePreset($preset->fresh(), $cleanConfig),
        ]);
    }

    public function destroyPreset(Request $request, DndReportPreset $preset): JsonResponse
    {
        Gate::authorize('delete', $preset);

        $old = ['name' => $preset->name, 'scope' => $preset->scope];
        $preset->delete();

        $this->auditLogger->record(
            'dnd_report_preset.deleted',
            'DND',
            "Deleted DND report preset \"{$old['name']}\".",
            null,
            $old,
            null,
            $request,
        );

        return response()->json(['deleted' => true]);
    }

    public function storeBulkPack(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', 'string', 'in:personal,shared'],
            'config' => ['required', 'array'],
        ]);

        Gate::authorize('create', [DndReportBulkPack::class, $validated['scope']]);

        $cleanConfig = $this->aggregator->validateConfig($validated['config'], requireSections: true);

        $bulkPack = DndReportBulkPack::create([
            'owner_user_id' => $request->user()->id,
            'scope' => $validated['scope'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'schema_version' => (int) ($cleanConfig['schemaVersion'] ?? 1),
            'config_json' => $cleanConfig,
        ]);

        $this->auditLogger->record(
            'dnd_report_bulk_pack.created',
            'DND',
            "Created DND report bulk pack \"{$bulkPack->name}\" ({$bulkPack->scope}).",
            $bulkPack,
            null,
            ['name' => $bulkPack->name, 'scope' => $bulkPack->scope],
            $request,
        );

        return response()->json([
            'bulkPack' => $this->serializeBulkPack($bulkPack, $cleanConfig),
        ], 201);
    }

    public function updateBulkPack(Request $request, DndReportBulkPack $bulkPack): JsonResponse
    {
        Gate::authorize('update', $bulkPack);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', 'string', 'in:personal,shared'],
            'config' => ['required', 'array'],
        ]);

        Gate::authorize('create', [DndReportBulkPack::class, $validated['scope']]);

        $cleanConfig = $this->aggregator->validateConfig($validated['config'], requireSections: true);

        $old = ['name' => $bulkPack->name, 'scope' => $bulkPack->scope];
        $bulkPack->update([
            'scope' => $validated['scope'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'schema_version' => (int) ($cleanConfig['schemaVersion'] ?? 1),
            'config_json' => $cleanConfig,
        ]);

        $this->auditLogger->record(
            'dnd_report_bulk_pack.updated',
            'DND',
            "Updated DND report bulk pack \"{$bulkPack->name}\" ({$bulkPack->scope}).",
            $bulkPack,
            $old,
            ['name' => $bulkPack->name, 'scope' => $bulkPack->scope],
            $request,
        );

        return response()->json([
            'bulkPack' => $this->serializeBulkPack($bulkPack->fresh(), $cleanConfig),
        ]);
    }

    public function destroyBulkPack(Request $request, DndReportBulkPack $bulkPack): JsonResponse
    {
        Gate::authorize('delete', $bulkPack);

        $old = ['name' => $bulkPack->name, 'scope' => $bulkPack->scope];
        $bulkPack->delete();

        $this->auditLogger->record(
            'dnd_report_bulk_pack.deleted',
            'DND',
            "Deleted DND report bulk pack \"{$old['name']}\".",
            null,
            $old,
            null,
            $request,
        );

        return response()->json(['deleted' => true]);
    }

    public function export(Request $request): JsonResponse
    {
        Gate::authorize('create', DndReportExportJob::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'format' => ['required', 'string', 'in:pdf,xlsx'],
            'orientation' => ['nullable', 'string', 'in:landscape,portrait'],
            'oneSheetPerSection' => ['nullable', 'boolean'],
            'includeSummarySheet' => ['nullable', 'boolean'],
            'globalFilters' => ['nullable', 'array'],
            'globalFilterLogic' => ['nullable', 'string', 'in:AND,OR'],
            'sections' => ['required', 'array', 'min:1'],
        ]);

        $cleanConfig = $this->aggregator->validateConfig([
            'globalFilters' => $validated['globalFilters'] ?? [],
            'globalFilterLogic' => $validated['globalFilterLogic'] ?? 'AND',
            'sections' => $validated['sections'],
        ], requireSections: true);

        $exportConfig = array_merge($cleanConfig, [
            'orientation' => $validated['orientation'] ?? 'landscape',
            'oneSheetPerSection' => (bool) ($validated['oneSheetPerSection'] ?? true),
            'includeSummarySheet' => (bool) ($validated['includeSummarySheet'] ?? true),
        ]);

        $today = $this->dataset->asOf();
        $rows = $this->dataset->rows($today);
        $matchedRows = $this->aggregator->filterRows(
            $rows,
            $cleanConfig['globalFilters'] ?? [],
            $cleanConfig['globalFilterLogic'] ?? 'AND',
        );

        $format = $validated['format'];
        $title = $validated['title'];
        $slug = Str::slug($title) ?: 'dnd-report';
        $fileName = "{$slug}-{$today->toDateString()}.{$format}";
        $storagePath = 'dnd-reports/exports/'.Str::uuid().'.'.$format;

        try {
            $binary = $format === DndReportExportJob::FORMAT_XLSX
                ? $this->xlsxExporter->export($title, $today, $rows, $exportConfig)
                : $this->pdfExporter->export($title, $today, $rows, $exportConfig);

            if (! Storage::disk('local')->put($storagePath, $binary)) {
                throw new \RuntimeException('Failed to write export file to private storage.');
            }

            $job = DndReportExportJob::create([
                'requested_by' => $request->user()->id,
                'title' => $title,
                'format' => $format,
                'status' => DndReportExportJob::STATUS_COMPLETED,
                'section_count' => count($cleanConfig['sections']),
                'row_count' => count($matchedRows),
                'file_name' => $fileName,
                'file_path' => $storagePath,
                'file_size' => strlen($binary),
                'options_json' => [
                    'orientation' => $exportConfig['orientation'],
                    'oneSheetPerSection' => $exportConfig['oneSheetPerSection'],
                    'includeSummarySheet' => $exportConfig['includeSummarySheet'],
                ],
                'expires_at' => now()->addDays(DndReportExportJob::RETENTION_DAYS),
            ]);

            $this->auditLogger->record(
                'dnd_report.exported',
                'DND',
                "Exported DND report \"{$title}\" as ".strtoupper($format).'.',
                $job,
                null,
                [
                    'format' => $format,
                    'section_count' => $job->section_count,
                    'row_count' => $job->row_count,
                ],
                $request,
            );

            return response()->json([
                'job' => $this->serializeJob($job->load('requester:id,name')),
            ], 201);
        } catch (\Throwable $e) {
            $failedJob = DndReportExportJob::create([
                'requested_by' => $request->user()->id,
                'title' => $title,
                'format' => $format,
                'status' => DndReportExportJob::STATUS_FAILED,
                'section_count' => count($cleanConfig['sections']),
                'row_count' => count($matchedRows),
                'options_json' => [
                    'orientation' => $exportConfig['orientation'],
                    'oneSheetPerSection' => $exportConfig['oneSheetPerSection'],
                    'includeSummarySheet' => $exportConfig['includeSummarySheet'],
                ],
                'error_message' => Str::limit($e->getMessage(), 500),
            ]);

            $this->auditLogger->record(
                'dnd_report.export_failed',
                'DND',
                "Failed to export DND report \"{$title}\" as ".strtoupper($format).'.',
                $failedJob,
                null,
                ['format' => $format, 'error' => $failedJob->error_message],
                $request,
            );

            return response()->json([
                'message' => 'Failed to generate report export.',
                'job' => $this->serializeJob($failedJob->load('requester:id,name')),
            ], 500);
        }
    }

    public function history(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DndReportExportJob::class);

        /** @var User $user */
        $user = $request->user();
        $perPage = max(1, min(50, (int) $request->integer('perPage', 20)));

        $query = DndReportExportJob::query()
            ->with('requester:id,name')
            ->latest('id');

        if (! $user->isSystemAdministrator()) {
            $query->where('requested_by', $user->id);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'jobs' => collect($paginator->items())->map(fn (DndReportExportJob $job): array => $this->serializeJob($job))->values(),
            'meta' => [
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
            ],
        ]);
    }

    public function download(Request $request, DndReportExportJob $exportJob): StreamedResponse
    {
        Gate::authorize('download', $exportJob);

        $disk = Storage::disk('local');
        if ($exportJob->status !== DndReportExportJob::STATUS_COMPLETED
            || ! $exportJob->file_path
            || ! $disk->exists($exportJob->file_path)) {
            abort(404, 'Report export file not found or expired.');
        }

        $this->auditLogger->record(
            'dnd_report.downloaded',
            'DND',
            "Downloaded DND report export \"{$exportJob->title}\".",
            $exportJob,
            null,
            ['format' => $exportJob->format, 'file_name' => $exportJob->file_name],
            $request,
        );

        $fileName = $exportJob->file_name ?: "dnd-report.{$exportJob->format}";
        $mime = $exportJob->format === DndReportExportJob::FORMAT_XLSX
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'application/pdf';

        return $disk->download($exportJob->file_path, $fileName, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBootstrapPayload(User $user, bool $canViewHistoryUi): array
    {
        $today = $this->dataset->asOf();
        $warnings = [];

        $presets = DndReportPreset::query()
            ->visibleTo($user)
            ->orderBy('scope')
            ->orderBy('name')
            ->get()
            ->map(function (DndReportPreset $preset) use (&$warnings): array {
                $sanitized = $this->aggregator->sanitizeConfig($preset->config_json ?? []);
                array_push($warnings, ...$sanitized['warnings']);

                return $this->serializePreset($preset, $sanitized['config']);
            })
            ->values()
            ->all();

        $bulkPacks = DndReportBulkPack::query()
            ->visibleTo($user)
            ->orderBy('scope')
            ->orderBy('name')
            ->get()
            ->map(function (DndReportBulkPack $bulkPack) use (&$warnings): array {
                $sanitized = $this->aggregator->sanitizeConfig($bulkPack->config_json ?? []);
                array_push($warnings, ...$sanitized['warnings']);

                return $this->serializeBulkPack($bulkPack, $sanitized['config']);
            })
            ->values()
            ->all();

        return [
            'asOf' => $today->toDateString(),
            'timezone' => (string) config('compliance.sla.timezone', 'Asia/Manila'),
            'features' => [
                'dealerOperationalStatus' => (bool) config('compliance.features.dealer_operational_status', false),
                'historyUi' => $canViewHistoryUi,
            ],
            'permissions' => [
                'canManageSharedPresets' => $user->isSystemAdministrator(),
                'canViewAllExportHistory' => $user->isSystemAdministrator(),
            ],
            'urls' => [
                'dataset' => route('dnd.dealer-development.reports.dataset'),
                'presetsStore' => route('dnd.dealer-development.reports.presets.store'),
                'presetsBase' => url('/dnd/dealer-development/reports/presets'),
                'bulkPacksStore' => route('dnd.dealer-development.reports.bulk-packs.store'),
                'bulkPacksBase' => url('/dnd/dealer-development/reports/bulk-packs'),
                'export' => route('dnd.dealer-development.reports.export'),
                'history' => route('dnd.dealer-development.reports.history'),
            ],
            'rows' => $this->dataset->rows($today),
            'presets' => $presets,
            'bulkPacks' => $bulkPacks,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $configOverride
     * @return array<string, mixed>
     */
    private function serializePreset(DndReportPreset $preset, ?array $configOverride = null): array
    {
        return [
            'id' => $preset->id,
            'ownerUserId' => $preset->owner_user_id,
            'scope' => $preset->scope,
            'name' => $preset->name,
            'description' => $preset->description,
            'schemaVersion' => $preset->schema_version,
            'config' => $configOverride ?? $preset->config_json,
            'updatedAt' => $preset->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $configOverride
     * @return array<string, mixed>
     */
    private function serializeBulkPack(DndReportBulkPack $bulkPack, ?array $configOverride = null): array
    {
        return [
            'id' => $bulkPack->id,
            'ownerUserId' => $bulkPack->owner_user_id,
            'scope' => $bulkPack->scope,
            'name' => $bulkPack->name,
            'description' => $bulkPack->description,
            'schemaVersion' => $bulkPack->schema_version,
            'config' => $configOverride ?? $bulkPack->config_json,
            'updatedAt' => $bulkPack->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeJob(DndReportExportJob $job): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'format' => $job->format,
            'status' => $job->status,
            'fileName' => $job->file_name,
            'fileSize' => $job->file_size,
            'sectionCount' => $job->section_count,
            'rowCount' => $job->row_count,
            'createdAt' => $job->created_at?->toIso8601String(),
            'requestedBy' => $job->requester?->name,
            'downloadUrl' => $job->status === DndReportExportJob::STATUS_COMPLETED
                ? route('dnd.dealer-development.reports.exports.download', $job)
                : null,
        ];
    }
}
