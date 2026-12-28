<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LtoRepresentativePresetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            DB::table('lto_representative_presets')
                ->where('user_id', $request->user()->id)
                ->orderBy('representative')
                ->get(['id', 'representative', 'designation', 'residential_address'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePreset($request);
        $this->ensureUniqueName($request->user()->id, $data['representative']);

        $id = DB::table('lto_representative_presets')->insertGetId($data + [
            'user_id' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id] + $data, 201);
    }

    public function update(Request $request, int $preset): JsonResponse
    {
        $existing = DB::table('lto_representative_presets')
            ->where('id', $preset)
            ->where('user_id', $request->user()->id)
            ->first();
        abort_unless($existing !== null, 404);

        $data = $this->validatePreset($request);
        $this->ensureUniqueName($request->user()->id, $data['representative'], ignoreId: $preset);

        DB::table('lto_representative_presets')
            ->where('id', $preset)
            ->where('user_id', $request->user()->id)
            ->update($data + ['updated_at' => now()]);

        return response()->json(['id' => $preset] + $data);
    }

    public function destroy(Request $request, int $preset): JsonResponse
    {
        $deleted = DB::table('lto_representative_presets')
            ->where('id', $preset)
            ->where('user_id', $request->user()->id)
            ->delete();
        abort_unless($deleted > 0, 404);

        return response()->json(['deleted' => [$preset]]);
    }

    public function destroyMany(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $ownedIds = DB::table('lto_representative_presets')
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ownedIds !== []) {
            DB::table('lto_representative_presets')
                ->where('user_id', $request->user()->id)
                ->whereIn('id', $ownedIds)
                ->delete();
        }

        return response()->json(['deleted' => $ownedIds]);
    }

    /** @return array{representative: string, designation: string, residential_address: string} */
    private function validatePreset(Request $request): array
    {
        $data = $request->validate([
            'representative' => ['required', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'residential_address' => ['required', 'string', 'max:300'],
        ]);

        return array_map('trim', $data);
    }

    private function ensureUniqueName(int $userId, string $name, ?int $ignoreId = null): void
    {
        $exists = DB::table('lto_representative_presets')
            ->where('user_id', $userId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereRaw('LOWER(representative) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'representative' => 'A representative preset with this name already exists.',
            ]);
        }
    }
}
