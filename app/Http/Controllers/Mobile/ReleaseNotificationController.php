<?php

namespace App\Http\Controllers\Mobile;

use App\Services\DiscussionPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReleaseNotificationController
{
    public function __invoke(Request $request, DiscussionPushService $push): JsonResponse
    {
        $secret = (string) config('services.github_release.webhook_secret');
        $timestamp = (string) $request->header('X-Release-Timestamp', '');
        $signature = (string) $request->header('X-Release-Signature', '');
        $raw = $request->getContent();
        abort_if($secret === '' || ! ctype_digit($timestamp), 401);
        abort_if(abs(now()->timestamp - (int) $timestamp) > 300, 401);
        abort_unless(hash_equals(hash_hmac('sha256', $timestamp.'.'.$raw, $secret), $signature), 401);
        $data = $request->validate([
            'version' => ['required', 'regex:/^\d+\.\d{1,2}\.\d{1,2}$/'],
            'build_number' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:240'],
            'release_url' => ['required', 'url', 'regex:/^https:\/\/github\.com\/aditlfp\/kinerja-releases\/releases\/tag\/v\d+\.\d{1,2}\.\d{1,2}$/'],
        ]);
        $key = 'android-release-notification-'.$data['build_number'];
        abort_if(Cache::has($key), 409, 'Release notification already sent.');
        Cache::put($key, true, now()->addYear());
        $push->sendToAllDevices($data['title'], $data['body'], [
            'type' => 'app_update',
            'version' => $data['version'],
            'build_number' => (string) $data['build_number'],
            'release_url' => $data['release_url'],
        ]);
        return response()->json(['ok' => true]);
    }
}
