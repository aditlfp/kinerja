<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckPointMessageController;
use App\Http\Controllers\Mobile\PushTokenController;
use App\Models\CheckPoint;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\MobilePushToken;
use App\Models\User;
use App\Services\DiscussionPushService;
use App\Services\WeeklyPerformancePushService;
use App\Services\WorkOrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class MobileDiscussionPushTest extends TestCase
{
    use DatabaseTransactions;

    public function test_installation_registration_is_owned_by_the_current_user(): void
    {
        $first = $this->user('STAFF');
        $second = $this->user('STAFF');
        $controller = app(PushTokenController::class);
        $this->assertSame(200, $controller->store($this->request($first, ['installation_id' => 'test-installation', 'platform' => 'android']))->status());
        $this->assertSame($first->id, MobilePushToken::where('installation_id', 'test-installation')->firstOrFail()->user_id);

        $controller->store($this->request($second, ['installation_id' => 'test-installation', 'platform' => 'android']));
        $this->assertSame($second->id, MobilePushToken::where('installation_id', 'test-installation')->firstOrFail()->user_id);
        $controller->destroy($this->request($first, ['installation_id' => 'test-installation'], 'DELETE'));
        $this->assertSame(1, MobilePushToken::where('installation_id', 'test-installation')->count());
        $controller->destroy($this->request($second, ['installation_id' => 'test-installation'], 'DELETE'));
        $this->assertSame(0, MobilePushToken::where('installation_id', 'test-installation')->count());
    }

    public function test_messages_push_to_the_opposite_side_only(): void
    {
        Notification::fake();
        $owner = $this->user('STAFF');
        $reviewer = $this->user('DIREKSI');
        $checkpoint = CheckPoint::create(['user_id' => $owner->id, 'divisi_id' => $owner->devisi_id, 'type_check' => 'dikerjakan']);
        $item = $checkpoint->items()->create(['tanggal' => '2026-12-14', 'input_manual' => 'Bukti tes', 'approve_status' => 'proccess', 'urutan' => 0]);
        $calls = [];
        $push = Mockery::mock(DiscussionPushService::class);
        $push->shouldReceive('send')->twice()->andReturnUsing(function ($recipients, $title, $body, $itemId, $checkpointId) use (&$calls): void {
            $calls[] = ['ids' => collect($recipients)->pluck('id')->all(), 'item' => $itemId, 'checkpoint' => $checkpointId];
        });
        app()->instance(DiscussionPushService::class, $push);
        $controller = app(CheckPointMessageController::class);

        $controller->store($this->request($owner, ['body' => 'Balasan karyawan']), $item);
        $controller->store($this->request($reviewer, ['body' => 'Balasan atasan']), $item);
        $this->assertSame([], $calls);
        app()->terminate();

        $this->assertContains($reviewer->id, $calls[0]['ids']);
        $this->assertNotContains($owner->id, $calls[0]['ids']);
        $this->assertSame([$owner->id], $calls[1]['ids']);
        $this->assertSame($item->id, $calls[1]['item']);
        $this->assertSame($checkpoint->id, $calls[1]['checkpoint']);
    }

    public function test_fcm_http_v1_targets_the_registered_installation(): void
    {
        $user = $this->user('STAFF');
        MobilePushToken::create([
            'user_id' => $user->id,
            'installation_id' => 'installation-for-test',
            'platform' => 'android',
            'last_seen_at' => now(),
        ]);
        $path = tempnam(sys_get_temp_dir(), 'fcm-test-');
        file_put_contents($path, '{}');
        $this->beforeApplicationDestroyed(fn () => unlink($path));
        config()->set('services.firebase.project_id', 'test-project');
        config()->set('services.firebase.service_account_path', $path);
        Cache::put('firebase-discussion-oauth-'.hash('sha256', $path), 'test-access-token', now()->addMinutes(5));
        Http::fake([
            'fcm.googleapis.com/*' => Http::response(['name' => 'message-1']),
        ]);

        app(DiscussionPushService::class)->send([$user], 'Pesan baru', 'Ada balasan', 12, 34);

        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send'
            && $request['message']['fid'] === 'installation-for-test'
            && $request['message']['data']['item_id'] === '12'
            && $request['message']['data']['checkpoint_id'] === '34'
            && $request->hasHeader('Authorization', 'Bearer test-access-token'));
    }

    public function test_work_order_sends_push_after_response(): void
    {
        Notification::fake();
        $creator = $this->user('DIREKSI');
        $employee = $this->user('STAFF');
        $calls = [];
        $push = Mockery::mock(DiscussionPushService::class);
        $push->shouldReceive('sendMessage')->once()->andReturnUsing(function ($users, $title, $body, $data) use (&$calls): void {
            $calls[] = compact('users', 'title', 'body', 'data');
        });
        app()->instance(DiscussionPushService::class, $push);

        $order = app(WorkOrderService::class)->store([
            'user_id' => $employee->id,
            'tanggal' => '2026-12-18',
            'deskripsi' => 'Periksa area depan',
        ], $creator);
        $this->assertSame([], $calls);
        app()->terminate();
        $this->assertSame([$employee->id], collect($calls[0]['users'])->pluck('id')->all());
        $this->assertSame('work_order', $calls[0]['data']['type']);
        $this->assertSame((string) $order->id, $calls[0]['data']['work_order_id']);
    }

    public function test_weekly_push_lists_only_missing_weekdays_and_skips_completed_week(): void
    {
        MobilePushToken::query()->delete();
        $employee = $this->user('STAFF');
        MobilePushToken::create(['user_id' => $employee->id, 'installation_id' => 'weekly-test',
            'platform' => 'android', 'last_seen_at' => now()]);
        $batch = CheckPoint::create(['user_id' => $employee->id, 'divisi_id' => $employee->devisi_id,
            'type_check' => 'dikerjakan']);
        foreach (['2026-12-14', '2026-12-15', '2026-12-17'] as $date) {
            $batch->items()->create(['tanggal' => $date, 'input_manual' => 'Tes', 'approve_status' => 'proccess']);
        }

        $calls = [];
        $push = Mockery::mock(DiscussionPushService::class);
        $push->shouldReceive('sendMessage')->once()->andReturnUsing(function ($users, $title, $body, $data) use (&$calls): void {
            $calls[] = compact('title', 'body', 'data');
        });
        app()->instance(DiscussionPushService::class, $push);
        $friday = Carbon::parse('2026-12-18 08:00:00');
        Cache::forget('performance-reminder:2026-12-18:'.$employee->id);
        $service = app(WeeklyPerformancePushService::class);
        $this->assertSame(1, $service->send($friday));
        $this->assertSame(0, $service->send($friday));
        $this->assertSame('2026-12-16,2026-12-18', $calls[0]['data']['missing_dates']);
        $this->assertStringContainsString('Rabu 16/12', $calls[0]['body']);

        foreach (['2026-12-16', '2026-12-18'] as $date) {
            $batch->items()->create(['tanggal' => $date, 'input_manual' => 'Tes', 'approve_status' => 'proccess']);
        }
        $this->assertSame(0, $service->send(Carbon::parse('2026-12-19 08:00:00')));
        Cache::forget('performance-reminder:2026-12-18:'.$employee->id);
    }

    public function test_saturday_push_warns_about_deadline_when_evidence_is_missing(): void
    {
        MobilePushToken::query()->delete();
        $employee = $this->user('STAFF');
        MobilePushToken::create(['user_id' => $employee->id, 'installation_id' => 'saturday-test',
            'platform' => 'android', 'last_seen_at' => now()]);
        $calls = [];
        $push = Mockery::mock(DiscussionPushService::class);
        $push->shouldReceive('sendMessage')->once()->andReturnUsing(function ($users, $title, $body, $data) use (&$calls): void {
            $calls[] = compact('title', 'body', 'data');
        });
        app()->instance(DiscussionPushService::class, $push);
        Cache::forget('performance-reminder:2026-12-19:'.$employee->id);

        $this->assertSame(1, app(WeeklyPerformancePushService::class)->send(Carbon::parse('2026-12-19 08:00:00')));
        $this->assertSame('performance_reminder', $calls[0]['data']['type']);
        $this->assertSame('2026-12-14,2026-12-15,2026-12-16,2026-12-17,2026-12-18', $calls[0]['data']['missing_dates']);
        $this->assertStringContainsString('batas akhir', $calls[0]['body']);
        Cache::forget('performance-reminder:2026-12-19:'.$employee->id);
    }

    private function request(User $user, array $data, string $method = 'POST'): Request
    {
        $request = Request::create('/api/mobile/v1/push-tokens', $method, $data);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    private function user(string $code): User
    {
        $divisionId = Divisi::query()->value('id') ?? 1;
        $position = Jabatan::create([
            'divisi_id' => $divisionId,
            'code_jabatan' => $code,
            'type_jabatan' => 'push-test',
            'name_jabatan' => 'push-test-'.uniqid(),
        ]);
        return User::create([
            'kerjasama_id' => 1,
            'devisi_id' => $divisionId,
            'jabatan_id' => $position->id,
            'name' => 'push-test-'.uniqid(),
            'nama_lengkap' => 'Pengguna Tes',
            'image' => 'default.png',
            'email' => 'push-test-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
    }
}
