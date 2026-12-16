<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LtoRepresentativePresetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(DB::table('lto_representative_presets')->where('user_id', $request->user()->id)
            ->orderBy('representative')->get(['id', 'representative', 'designation', 'residential_address']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'representative' => ['required', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'residential_address' => ['required', 'string', 'max:300'],
        ]);
        $data = array_map('trim', $data);
        $id = DB::table('lto_representative_presets')->insertGetId($data + [
            'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['id' => $id] + $data, 201);
    }
}
