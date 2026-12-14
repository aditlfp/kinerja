<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Services\CheckPointSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PerformanceUploadController extends Controller
{
    private const CHUNK_BYTES = 1024 * 1024;

    public function start(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'size' => 'required|integer|min:1|max:'.CheckPointSyncService::MAX_UPLOAD_BYTES,
        ]);
        $userId = (int) $request->user()->id;
        $this->cleanup($userId);
        $id = (string) Str::uuid();
        $directory = "checkpoint-chunks/{$userId}/{$id}";
        Storage::disk('local')->put("{$directory}/meta.json", json_encode([
            'name' => basename($data['name']),
            'size' => (int) $data['size'],
            'total' => (int) ceil($data['size'] / self::CHUNK_BYTES),
        ], JSON_THROW_ON_ERROR));

        return response()->json(['upload_id' => $id]);
    }

    public function chunk(Request $request)
    {
        $data = $request->validate([
            'upload_id' => 'required|uuid',
            'chunk' => 'required|integer|min:0|max:19',
            'file' => 'required|file|max:1024',
        ]);
        $directory = $this->directory((int) $request->user()->id, $data['upload_id']);
        $meta = $this->metadata($directory);
        $index = (int) $data['chunk'];
        abort_if($index >= $meta['total'], 422, 'Chunk tidak valid.');
        $expected = min(self::CHUNK_BYTES, $meta['size'] - $index * self::CHUNK_BYTES);
        abort_if($request->file('file')->getSize() !== $expected, 422, 'Ukuran chunk tidak sesuai.');
        Storage::disk('local')->putFileAs($directory, $request->file('file'), "{$index}.part");

        return response()->json(['ok' => true, 'chunk' => $index]);
    }

    public function complete(Request $request)
    {
        $data = $request->validate(['upload_id' => 'required|uuid']);
        $userId = (int) $request->user()->id;
        $directory = $this->directory($userId, $data['upload_id']);
        $disk = Storage::disk('local');
        $meta = $this->metadata($directory);
        $assembled = $disk->path("{$directory}/assembled.upload");
        $output = fopen($assembled, 'wb');
        try {
            for ($i = 0; $i < $meta['total']; $i++) {
                $part = "{$directory}/{$i}.part";
                abort_unless($disk->exists($part), 422, 'Chunk belum lengkap.');
                $input = fopen($disk->path($part), 'rb');
                stream_copy_to_stream($input, $output);
                fclose($input);
            }
        } finally {
            fclose($output);
        }
        abort_unless(filesize($assembled) === $meta['size'], 422, 'Ukuran foto tidak sesuai.');
        $mime = @getimagesize($assembled)['mime'] ?? null;
        $extension = match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/webp' => 'webp', 'image/gif' => 'gif',
            default => null,
        };
        abort_unless($extension, 422, 'File harus berupa foto JPG, PNG, WEBP, atau GIF.');
        $token = (string) Str::uuid();
        $complete = "checkpoint-complete/{$userId}/{$token}.upload";
        $disk->move("{$directory}/assembled.upload", $complete);
        $disk->put("checkpoint-complete/{$userId}/{$token}.json", json_encode([
            'path' => $disk->path($complete),
            'name' => "upload.{$extension}",
            'size' => $meta['size'],
        ], JSON_THROW_ON_ERROR));
        $disk->deleteDirectory($directory);

        return response()->json(['token' => $token]);
    }

    private function directory(int $userId, string $id): string
    {
        return "checkpoint-chunks/{$userId}/{$id}";
    }

    private function metadata(string $directory): array
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists("{$directory}/meta.json"), 422, 'Upload tidak ditemukan.');
        $meta = json_decode($disk->get("{$directory}/meta.json"), true);
        abort_unless(is_array($meta) && isset($meta['total'], $meta['size']), 422, 'Upload tidak valid.');

        return $meta;
    }

    private function cleanup(int $userId): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subHours(6)->timestamp;
        foreach ($disk->directories("checkpoint-chunks/{$userId}") as $directory) {
            $files = $disk->files($directory);
            if ($files && max(array_map($disk->lastModified(...), $files)) < $cutoff) {
                $disk->deleteDirectory($directory);
            }
        }
        foreach ($disk->files("checkpoint-complete/{$userId}") as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
