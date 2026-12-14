<?php

namespace App\Http\Controllers\Mobile;

use App\Models\MobilePushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PushTokenController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'installation_id' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
        ]);

        MobilePushToken::query()->updateOrCreate(
            ['installation_id' => $data['installation_id']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'], 'last_seen_at' => now()],
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['installation_id' => ['required', 'string', 'max:255']]);
        MobilePushToken::query()->where('user_id', $request->user()->id)
            ->where('installation_id', $data['installation_id'])->delete();

        return response()->json(['ok' => true]);
    }
}
