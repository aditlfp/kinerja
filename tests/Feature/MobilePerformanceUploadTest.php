<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CheckPointImageUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobilePerformanceUploadTest extends TestCase
{
    public function test_photo_chunk_upload_returns_a_user_scoped_token(): void
    {
        Storage::fake('local');
        $this->withoutMiddleware();
        $user = new User;
        $user->forceFill(['id' => 4321]);
        $this->be($user);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII=');

        $id = $this->postJson('/api/mobile/v1/performance/uploads/start', [
            'name' => 'bukti.png', 'size' => strlen($png),
        ])->assertOk()->json('upload_id');
        $this->post('/api/mobile/v1/performance/uploads/chunk', [
            'upload_id' => $id,
            'chunk' => 0,
            'file' => UploadedFile::fake()->createWithContent('part.bin', $png),
        ], ['Accept' => 'application/json'])->assertOk();
        $token = $this->postJson('/api/mobile/v1/performance/uploads/complete', [
            'upload_id' => $id,
        ])->assertOk()->json('token');

        $meta = "checkpoint-complete/4321/{$token}.json";
        Storage::disk('local')->assertExists($meta);
        $details = json_decode(Storage::disk('local')->get($meta), true);
        $this->assertSame(strlen($png), $details['size']);
        $this->assertSame('upload.png', $details['name']);
        $this->assertSame($png, file_get_contents($details['path']));

        Storage::fake('public');
        $uploader = app(CheckPointImageUploader::class);
        $stored = $uploader->storeToken($token, 4321, false);
        Storage::disk('public')->assertExists("images/{$stored}");
        Storage::disk('local')->assertExists($meta);
        $uploader->discardToken($token, 4321);
        Storage::disk('local')->assertMissing($meta);
    }
}
