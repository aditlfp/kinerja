<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\PerformanceController;
use App\Models\CheckPoint;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MobilePerformanceEditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_day_explains_when_evidence_form_is_closed(): void
    {
        [$user] = $this->evidence();
        Carbon::setTestNow('2026-12-14 09:00:00');
        try {
            $controller = app(PerformanceController::class);
            $past = $controller->day($this->request($user, 'GET', '/api/mobile/v1/performance/day', [
                'date' => '2026-12-01',
            ]))->getData(true);
            $today = $controller->day($this->request($user, 'GET', '/api/mobile/v1/performance/day', [
                'date' => '2026-12-14',
            ]))->getData(true);

            $this->assertFalse($past['can_create']);
            $this->assertSame('past', $past['form_status']);
            $this->assertStringContainsString('telah berakhir', $past['form_message']);
            $this->assertTrue($today['can_create']);
            $this->assertSame('open', $today['form_status']);
            $this->assertNull($today['form_message']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_day_revision_can_save_existing_evidence_with_messages_and_photos(): void
    {
        [$user, $item] = $this->evidence();
        $controller = app(PerformanceController::class);
        $revision = $this->revisionFromDay($controller, $user, $item->id);

        $request = $this->request($user, 'POST', "/api/mobile/v1/performance/tasks/{$item->id}", [
            'date' => '2026-12-14',
            'revision' => $revision,
            'name' => 'Bukti tes',
            'description' => 'Deskripsi baru',
        ]);

        $response = $controller->update($request, $item->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Deskripsi baru', $item->fresh()->deskripsi);
        $this->assertCount(1, $item->fresh()->images);
    }

    public function test_stale_revision_still_rejects_a_real_concurrent_change(): void
    {
        [$user, $item] = $this->evidence();
        $controller = app(PerformanceController::class);
        $revision = $this->revisionFromDay($controller, $user, $item->id);
        $item->update(['deskripsi' => 'Diubah dari tempat lain']);

        $request = $this->request($user, 'POST', "/api/mobile/v1/performance/tasks/{$item->id}", [
            'date' => '2026-12-14',
            'revision' => $revision,
            'name' => 'Bukti tes',
            'description' => 'Deskripsi baru',
        ]);

        try {
            $controller->update($request, $item->id);
            $this->fail('A stale revision must be rejected.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            $this->assertSame('Diubah dari tempat lain', $item->fresh()->deskripsi);
        }
    }

    private function revisionFromDay(PerformanceController $controller, User $user, int $itemId): string
    {
        $day = $controller->day($this->request($user, 'GET', '/api/mobile/v1/performance/day', [
            'date' => '2026-12-14',
        ]))->getData(true);
        $entry = collect($day['items'])->firstWhere('id', $itemId);
        $this->assertNotNull($entry);

        return $entry['revision'];
    }

    private function request(User $user, string $method, string $url, array $data): Request
    {
        $request = Request::create($url, $method, $data);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function evidence(): array
    {
        $divisionId = Divisi::query()->value('id') ?? 1;
        $positionId = Jabatan::query()->value('id') ?? 1;
        $user = User::create([
            'kerjasama_id' => 1,
            'devisi_id' => $divisionId,
            'jabatan_id' => $positionId,
            'name' => 'edit-test-'.uniqid(),
            'nama_lengkap' => 'Karyawan Tes',
            'image' => 'default.png',
            'email' => 'edit-test-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $checkpoint = CheckPoint::create([
            'user_id' => $user->id,
            'divisi_id' => $divisionId,
            'type_check' => 'dikerjakan',
        ]);
        $item = $checkpoint->items()->create([
            'tanggal' => '2026-12-14',
            'input_manual' => 'Bukti tes',
            'deskripsi' => 'Deskripsi awal',
            'approve_status' => 'proccess',
            'note' => 'Perlu perbaikan',
            'urutan' => 0,
        ]);
        $item->images()->create(['path' => 'existing.png', 'urutan' => 0]);
        $item->messages()->create([
            'user_id' => $user->id,
            'sender_role' => 'employee',
            'body' => 'Pesan terkait bukti',
        ]);

        return [$user, $item];
    }
}
