<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckPointMessageController;
use App\Http\Controllers\Mobile\PerformanceController;
use App\Models\CheckPoint;
use App\Models\CheckPointMessage;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MobilePerformanceReadReceiptTest extends TestCase
{
    use DatabaseTransactions;

    public function test_management_open_marks_employee_reply_read_and_mobile_thread_exposes_it(): void
    {
        $divisionId = Divisi::query()->value('id') ?? 1;
        $owner = $this->user('STAFF', $divisionId);
        $manager = $this->user('DIREKSI', $divisionId);
        $other = $this->user('STAFF', $divisionId);
        $checkpoint = CheckPoint::create([
            'user_id' => $owner->id,
            'divisi_id' => $divisionId,
            'type_check' => 'dikerjakan',
        ]);
        $item = $checkpoint->items()->create([
            'tanggal' => '2026-12-14',
            'input_manual' => 'Bukti tes',
            'approve_status' => 'proccess',
            'urutan' => 0,
        ]);
        $message = $item->messages()->create([
            'user_id' => $owner->id,
            'sender_role' => CheckPointMessage::ROLE_EMPLOYEE,
            'requires_confirmation' => false,
            'body' => 'Balasan karyawan',
        ]);

        $mobile = app(PerformanceController::class);
        $threadRequest = Request::create("/api/mobile/v1/performance/tasks/{$item->id}/thread");
        $threadRequest->setUserResolver(fn () => $owner);
        $before = $mobile->thread($threadRequest, $item->id)->getData(true);
        $this->assertFalse($before['messages'][0]['read']);

        $readRequest = Request::create("/checkpoint-item/{$item->id}/messages/read", 'POST');
        $readRequest->setUserResolver(fn () => $other);
        try {
            app(CheckPointMessageController::class)->read($readRequest, $item);
            $this->fail('Another employee must not stamp the message.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }

        $readRequest->setUserResolver(fn () => $manager);
        $result = app(CheckPointMessageController::class)->read($readRequest, $item);
        $this->assertSame(1, $result->getData(true)['management_read']);
        $this->assertNotNull($message->fresh()->management_read_at);
        $this->assertSame(0, app(CheckPointMessageController::class)
            ->read($readRequest, $item)->getData(true)['management_read']);

        $after = $mobile->thread($threadRequest, $item->id)->getData(true);
        $this->assertTrue($after['messages'][0]['read']);
    }

    private function user(string $code, int $divisionId): User
    {
        $position = Jabatan::create([
            'divisi_id' => $divisionId,
            'code_jabatan' => $code,
            'type_jabatan' => 'read-receipt-test',
            'name_jabatan' => 'read-receipt-' . uniqid(),
        ]);

        return User::create([
            'kerjasama_id' => 1,
            'devisi_id' => $divisionId,
            'jabatan_id' => $position->id,
            'name' => 'receipt-' . uniqid(),
            'nama_lengkap' => 'Pengguna Tes',
            'image' => 'default.png',
            'email' => 'receipt-' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
        ]);
    }
}
