<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PushDeviceController extends Controller
{
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'fcm_token' => ['required', 'string', 'max:4096'],
            'previous_fcm_token' => ['sometimes', 'required', 'string', 'max:4096'],
        ]);

        $userId = $request->user()->getKey();
        DB::transaction(function () use ($userId, $data): void {
            PushDevice::register($userId, $data['fcm_token']);

            $previousToken = $data['previous_fcm_token'] ?? null;
            if ($previousToken !== null && $previousToken !== $data['fcm_token']) {
                PushDevice::unregister($userId, $previousToken);
            }
        }, attempts: 3);

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $data = $request->validate(['fcm_token' => ['required', 'string', 'max:4096']]);
        PushDevice::unregister($request->user()->getKey(), $data['fcm_token']);

        return response()->noContent();
    }
}
