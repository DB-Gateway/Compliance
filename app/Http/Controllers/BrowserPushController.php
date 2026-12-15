<?php

namespace App\Http\Controllers;

use App\Models\BrowserPushSubscription;
use App\Models\User;
use App\Services\BrowserPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BrowserPushController extends Controller
{
    public const SESSION_DEVICE = 'browser_push_endpoint';

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'resume' => ['sometimes', 'boolean'],
            'endpoint' => ['exclude_unless:enabled,true', 'required', 'string', 'max:2048'],
            'keys.p256dh' => ['exclude_unless:enabled,true', 'required', 'regex:/^B[A-Za-z0-9_-]{86}$/D'],
            'keys.auth' => ['exclude_unless:enabled,true', 'required', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);
        $enabled = $request->boolean('enabled');
        $userId = $request->user()->id;
        $endpointHash = null;

        if ($enabled) {
            abort_unless(BrowserPush::configured(), 503);
            if (! BrowserPush::validEndpoint($data['endpoint'])) {
                throw ValidationException::withMessages(['endpoint' => 'This browser push service is unsupported.']);
            }
            $endpointHash = hash('sha256', $data['endpoint']);
        }

        DB::transaction(function () use ($userId, $enabled, $endpointHash, $data, $request): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            abort_if($request->boolean('resume') && (! $enabled || ! $user->desktop_notifications), 409);
            $user->forceFill(['desktop_notifications' => $enabled])->save();

            if (! $enabled) {
                BrowserPushSubscription::where('user_id', $userId)->delete();

                return;
            }

            $previousEndpoint = $request->session()->get(self::SESSION_DEVICE);
            if ($previousEndpoint && $previousEndpoint !== $endpointHash) {
                BrowserPushSubscription::where('user_id', $userId)->where('endpoint_hash', $previousEndpoint)->delete();
            }

            $old = BrowserPushSubscription::where('endpoint_hash', $endpointHash)->lockForUpdate()->first();
            if ($old && (int) $old->user_id !== (int) $userId) {
                $old->delete();
            }
            BrowserPushSubscription::updateOrCreate(['endpoint_hash' => $endpointHash], [
                'user_id' => $userId,
                'subscription' => ['endpoint' => $data['endpoint'], 'keys' => $data['keys'], 'contentEncoding' => 'aes128gcm'],
            ]);
        }, 3);

        if ($endpointHash) {
            $request->session()->put(self::SESSION_DEVICE, $endpointHash);
        } else {
            $request->session()->forget(self::SESSION_DEVICE);
        }

        return response()->json(['enabled' => $enabled]);
    }
}
