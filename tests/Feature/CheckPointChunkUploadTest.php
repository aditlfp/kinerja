<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckPointChunkUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_chunks_with_multipart_string_totals_are_accepted_consistently(): void
    {
        $this->actingAs(User::factory()->create());
        $uploadId = (string) Str::uuid();

        $this->post(route('checkpoint-upload.chunk'), [
            'upload_id' => $uploadId,
            'chunk' => 0,
            'total' => '2',
            'file' => UploadedFile::fake()->create('proof.jpg', 1, 'image/jpeg'),
        ])->assertOk();

        $this->post(route('checkpoint-upload.chunk'), [
            'upload_id' => $uploadId,
            'chunk' => 1,
            'total' => '2',
            'file' => UploadedFile::fake()->create('proof.jpg', 1, 'image/jpeg'),
        ])->assertOk();
    }

    public function test_complete_rejects_missing_chunks(): void
    {
        $this->actingAs(User::factory()->create());
        $uploadId = (string) Str::uuid();

        $this->post(route('checkpoint-upload.chunk'), [
            'upload_id' => $uploadId,
            'chunk' => 0,
            'total' => 2,
            'file' => UploadedFile::fake()->create('proof.jpg', 1, 'image/jpeg'),
        ])->assertOk();

        $this->post(route('checkpoint-upload.complete'), [
            'upload_id' => $uploadId,
        ])->assertStatus(422)->assertSee('Upload belum lengkap.');
    }

    public function test_chunk_index_cannot_reach_total(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('checkpoint-upload.chunk'), [
            'upload_id' => (string) Str::uuid(),
            'chunk' => 2,
            'total' => 2,
            'file' => UploadedFile::fake()->create('proof.jpg', 1, 'image/jpeg'),
        ])->assertStatus(422)->assertSee('Chunk tidak valid.');
    }
}
