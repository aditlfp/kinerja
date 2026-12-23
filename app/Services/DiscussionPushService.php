<?php

namespace App\Services;

use App\Models\MobilePushToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class DiscussionPushService
{
    /** @param iterable<User> $recipients */
    public function send(iterable $recipients, string $title, string $body, int $itemId, int $checkpointId): void
    {
        $this->sendMessage($recipients, $title, $body, [
            'type' => 'performance_discussion',
            'item_id' => (string) $itemId,
            'checkpoint_id' => (string) $checkpointId,
        ]);
    }

    /** @param iterable<User> $recipients
     *  @param array<string, string> $data
     */
    public function sendMessage(iterable $recipients, string $title, string $body, array $data): void
    {
        $project = config('services.firebase.project_id');
        $path = config('services.firebase.service_account_path');
        if (! is_string($project) || $project === '' || ! is_string($path) || ! is_file($path)) {
            return;
        }

        $ids = collect($recipients)->pluck('id')->unique()->all();
        if ($ids === []) return;

        try {
            $accessToken = $this->accessToken($path);
            foreach (MobilePushToken::query()->whereIn('user_id', $ids)->cursor() as $device) {
                try {
                    $response = Http::withToken($accessToken)->timeout(4)->post(
                        'https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send',
                        ['message' => [
                            'fid' => $device->installation_id,
                            'notification' => ['title' => $title, 'body' => $body],
                            'data' => $data,
                            'android' => $this->androidOptions($data),
                        ]],
                    );
                    if ($response->successful()) continue;
                    $details = $response->json('error.details', []);
                    $invalid = collect(is_array($details) ? $details : [])
                        ->contains(fn ($detail) => is_array($detail)
                            && ($detail['errorCode'] ?? null) === 'UNREGISTERED');
                    if ($invalid) {
                        $device->delete();
                    } else {
                        Log::warning('FCM discussion push failed', ['status' => $response->status()]);
                    }
                } catch (Throwable $error) {
                    Log::warning('FCM discussion push request failed', ['error' => $error->getMessage()]);
                }
            }
        } catch (Throwable $error) {
            Log::warning('FCM discussion push setup failed', ['error' => $error->getMessage()]);
        }
    }

    /** @param array<string, string> $data */
    public function sendToAllDevices(string $title, string $body, array $data): void
    {
        $project = config('services.firebase.project_id');
        $path = config('services.firebase.service_account_path');
        if (! is_string($project) || $project === '' || ! is_string($path) || ! is_file($path)) {
            Log::warning('FCM release notification skipped because Firebase is not configured.');
            return;
        }

        try {
            $accessToken = $this->accessToken($path);
            foreach (MobilePushToken::query()->cursor() as $device) {
                try {
                    $response = Http::withToken($accessToken)->timeout(4)->post(
                        'https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send',
                        ['message' => [
                            'fid' => $device->installation_id,
                            'notification' => ['title' => $title, 'body' => $body],
                            'data' => $data,
                            'android' => $this->androidOptions($data),
                        ]],
                    );
                    if ($response->successful()) continue;
                    $details = $response->json('error.details', []);
                    $invalid = collect(is_array($details) ? $details : [])
                        ->contains(fn ($detail) => is_array($detail)
                            && ($detail['errorCode'] ?? null) === 'UNREGISTERED');
                    if ($invalid) $device->delete();
                    else Log::warning('FCM release push failed', ['status' => $response->status()]);
                } catch (Throwable $error) {
                    Log::warning('FCM release push request failed', ['error' => $error->getMessage()]);
                }
            }
        } catch (Throwable $error) {
            Log::warning('FCM release push setup failed', ['error' => $error->getMessage()]);
        }
    }

    private function androidOptions(array $data): array
    {
        // Timed attendance and proof reminders are delivered locally by Android.
        $options = ['priority' => 'high'];
        $notification = match ($data['type'] ?? null) {
            'app_update' => ['kinerja_update_v1', 'custom_sound_update', 'kinerja_update'],
            'work_order' => ['kinerja_order_v1', 'custom_sound_perintah_kerja', 'order_'.$data['work_order_id']],
            'performance_discussion' => ['kinerja_discussion_v1', 'custom_sound_diskusi',
                'discussion_'.$data['checkpoint_id'].'_'.$data['item_id']],
            default => null,
        };
        if ($notification !== null) {
            [$channel, $sound, $tag] = $notification;
            $options['notification'] = ['channel_id' => $channel, 'sound' => $sound, 'tag' => $tag];
        }

        return $options;
    }

    private function accessToken(string $path): string
    {
        return Cache::remember('firebase-discussion-oauth-'.hash('sha256', $path), now()->addMinutes(50), function () use ($path): string {
            $credentials = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $email = $credentials['client_email'] ?? null;
            $key = $credentials['private_key'] ?? null;
            if (! is_string($email) || ! is_string($key)) {
                throw new \RuntimeException('Firebase service account is incomplete.');
            }
            $now = time();
            $encode = static fn (array $value): string => rtrim(strtr(base64_encode(json_encode($value, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
            $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
                'iss' => $email,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]);
            if (! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('Firebase service account signing failed.');
            }
            $assertion = $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
            $response = Http::asForm()->timeout(4)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new \RuntimeException('Firebase OAuth token request failed.');
            }
            return $response->json('access_token');
        });
    }
}
