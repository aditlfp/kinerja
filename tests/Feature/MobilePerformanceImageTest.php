<?php

namespace Tests\Feature;

use App\Models\CheckPoint;
use App\Http\Controllers\Mobile\PerformanceController;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MobilePerformanceImageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_can_read_photo_but_other_employee_cannot(): void
    {
        Storage::fake('public');
        $divisionId = Divisi::query()->value('id') ?? 1;
        $positionId = Jabatan::query()->value('id') ?? 1;
        $owner = $this->employee('owner', $divisionId, $positionId);
        $other = $this->employee('other', $divisionId, $positionId);
        $batch = CheckPoint::create([
            'user_id' => $owner->id,
            'divisi_id' => $divisionId,
            'type_check' => 'dikerjakan',
        ]);
        $item = $batch->items()->create([
            'tanggal' => '2026-12-14',
            'input_manual' => 'Bukti tes',
            'approve_status' => 'proccess',
            'urutan' => 0,
        ]);
        $image = $item->images()->create(['path' => 'test.png', 'urutan' => 0]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII=');
        Storage::disk('public')->put('images/test.png', $png);

        $request = Request::create("/api/mobile/v1/performance/images/{$image->id}");
        $request->setUserResolver(fn () => $owner);
        $controller = app(PerformanceController::class);
        $response = $controller->image($request, $image);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('image/png', $response->headers->get('Content-Type'));

        $request->setUserResolver(fn () => $other);
        try {
            $controller->image($request, $image);
            $this->fail('Other employee should not read the image.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }

    private function employee(string $name, int $divisionId, int $positionId): User
    {
        return User::create([
            'kerjasama_id' => 1,
            'devisi_id' => $divisionId,
            'jabatan_id' => $positionId,
            'name' => 'image-test-'.$name.uniqid(),
            'nama_lengkap' => 'Karyawan Tes',
            'image' => 'default.png',
            'email' => 'image-test-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
    }
}
