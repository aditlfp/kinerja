<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\MobileAttendanceEvent;
use App\Models\Shift;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\AttendanceWindows;
use App\Services\LaravelMobileOfflineAttendanceProcessor;
use App\Services\MobileOfflineAttendanceProcessor;
use App\Services\OfflineAttendanceService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class MobileOfflineAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('mysql');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->softDeletes();
        });
    }

    private function migrateLedger(): void
    {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_28_000001_create_mobile_attendance_events_table.php',
            '--force' => true,
        ])->assertExitCode(0);
    }

    private function event(int $userId, string $uuid, string $hash): MobileAttendanceEvent
    {
        return MobileAttendanceEvent::create([
            'user_id' => $userId,
            'client_event_id' => $uuid,
            'local_session_id' => 'session-'.$userId,
            'event_type' => 'check_in',
            'payload_hash' => $hash,
            'payload' => ['occurred_at' => '2026-12-28T01:00:00Z'],
            'status' => 'needs_review',
            'response_json' => ['message' => 'Waktu perlu diperiksa.'],
            'received_at' => now(),
        ]);
    }

    public function test_ledger_defaults_receipt_time_without_marking_the_event_reviewed(): void
    {
        $this->migrateLedger();
        $event = MobileAttendanceEvent::create([
            'user_id' => 101,
            'client_event_id' => '01234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => 'session-101',
            'event_type' => 'check_in',
            'payload_hash' => str_repeat('a', 64),
            'payload' => [],
        ])->refresh();

        $this->assertNotNull($event->received_at);
        $this->assertNull($event->reviewed_at);
    }

    public function test_mobile_event_ledger_persists_json_result_and_server_receipt_time(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert(['id' => 101]);

        $event = $this->event(101, '01234567-89ab-cdef-0123-456789abcdef', str_repeat('a', 64));

        $this->assertSame(['message' => 'Waktu perlu diperiksa.'], $event->fresh()->response_json);
        $this->assertNotNull($event->fresh()->received_at);
    }

    public function test_ledger_keeps_audit_rows_without_requiring_foreign_keys_on_legacy_users(): void
    {
        $this->migrateLedger();
        $this->assertSame([], Schema::getForeignKeys('mobile_attendance_events'));
        DB::table('users')->insert(['id' => 101]);
        $event = $this->event(101, '01234567-89ab-cdef-0123-456789abcdef', str_repeat('a', 64));
        DB::table('users')->where('id', 101)->delete();

        $this->assertSame(101, $event->fresh()->user_id);
        try {
            app(OfflineAttendanceService::class)->review($event, new User, true);
            $this->fail('Approval must not apply an event without an employee.');
        } catch (HttpResponseException $error) {
            $this->assertSame(422, $error->getResponse()->getStatusCode());
        }
    }

    public function test_event_uuid_is_unique_per_employee_and_payload_conflict_can_be_detected(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert([['id' => 101], ['id' => 102]]);
        $uuid = '01234567-89ab-cdef-0123-456789abcdef';

        $this->event(101, $uuid, str_repeat('a', 64));
        $this->expectException(QueryException::class);
        $this->event(101, $uuid, str_repeat('b', 64));
    }

    public function test_different_employees_can_use_the_same_client_event_uuid(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert([['id' => 101], ['id' => 102]]);
        $uuid = '01234567-89ab-cdef-0123-456789abcdef';

        $first = $this->event(101, $uuid, str_repeat('a', 64));
        $second = $this->event(102, $uuid, str_repeat('a', 64));

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, MobileAttendanceEvent::query()->where('client_event_id', $uuid)->count());
    }

    public function test_offline_event_endpoint_requires_employee_authentication(): void
    {
        $this->postJson('/api/mobile/v1/attendance/offline-events', [])
            ->assertUnauthorized();
    }

    public function test_prayer_event_requires_its_own_location_and_photo(): void
    {
        $this->withoutMiddleware();
        $this->postJson('/api/mobile/v1/attendance/offline-events', [
            'client_event_id' => '01234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'prayer', 'prayer' => 'Zuhur',
            'occurred_at' => '2026-12-28T05:00:00Z',
            'time_confidence' => 'anchored',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'latitude', 'longitude', 'accuracy_m', 'location_captured_at', 'camera_photo',
        ]);
    }

    public function test_matching_event_retry_returns_saved_result_without_running_processor_twice(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert(['id' => 101]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $event = [
            'client_event_id' => '01234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'check_in',
            'occurred_at' => '2026-12-28T01:00:00Z',
            'time_confidence' => 'anchored',
            'latitude' => -7.86,
            'longitude' => 111.46,
            'accuracy_m' => 5,
        ];
        $processor = Mockery::mock(MobileOfflineAttendanceProcessor::class);
        $processor->shouldReceive('process')->once()->andReturn([
            'status' => 'accepted', 'attendance_id' => 76, 'message' => 'Absen masuk berhasil disimpan.',
        ]);
        $service = new OfflineAttendanceService($processor);

        $first = $service->submit($user, $event);
        $retry = $service->submit($user, $event);

        $this->assertSame('accepted', $first['status']);
        $this->assertSame(76, $retry['attendance_id']);
        $this->assertSame(1, MobileAttendanceEvent::query()->count());
    }

    public function test_changed_payload_with_same_event_uuid_returns_conflict(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert(['id' => 101]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $event = [
            'client_event_id' => '01234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'check_in',
            'occurred_at' => '2026-12-28T01:00:00Z',
            'time_confidence' => 'anchored',
            'latitude' => -7.86,
            'longitude' => 111.46,
            'accuracy_m' => 5,
        ];
        $processor = Mockery::mock(MobileOfflineAttendanceProcessor::class);
        $processor->shouldReceive('process')->once()->andReturn([
            'status' => 'accepted', 'attendance_id' => 76, 'message' => 'Absen masuk berhasil disimpan.',
        ]);
        $service = new OfflineAttendanceService($processor);
        $service->submit($user, $event);
        $event['latitude'] = -7.87;

        try {
            $service->submit($user, $event);
            $this->fail('Expected an idempotency conflict.');
        } catch (HttpResponseException $error) {
            $this->assertSame(409, $error->getResponse()->getStatusCode());
        }
        $this->assertSame(1, MobileAttendanceEvent::query()->count());
    }

    public function test_admin_review_decisions_are_persisted_and_acceptance_runs_event_once(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert([['id' => 101], ['id' => 202]]);
        $event = $this->event(101, '01234567-89ab-cdef-0123-456789abcdef', str_repeat('a', 64));
        $admin = new User;
        $admin->setRawAttributes(['id' => 202, 'role_id' => 2]);
        $processor = Mockery::mock(MobileOfflineAttendanceProcessor::class);
        $processor->shouldReceive('process')->once()->withArgs(fn ($user, $data, $photo, $approved) =>
            $user->id === 101 && $approved === true
        )->andReturn(['status' => 'accepted', 'attendance_id' => 76, 'message' => 'Disetujui admin.']);
        $service = new OfflineAttendanceService($processor);

        $result = $service->review($event, $admin, true);

        $this->assertSame('accepted', $result['status']);
        $this->assertSame(202, $event->fresh()->reviewed_by);
        $this->assertNotNull($event->fresh()->reviewed_at);

        $rejectedEvent = $this->event(101, '11234567-89ab-cdef-0123-456789abcdef', str_repeat('b', 64));
        $rejected = $service->review($rejectedEvent, $admin, false, 'Data lokasi tidak sesuai.');
        $this->assertSame('rejected', $rejected['status']);
        $this->assertSame('Data lokasi tidak sesuai.', $rejectedEvent->fresh()->review_reason);
        $this->assertSame(202, $rejectedEvent->fresh()->reviewed_by);
    }

    public function test_review_photo_is_private_until_approval_then_moves_to_attendance_storage(): void
    {
        $this->migrateLedger();
        Storage::fake('local');
        DB::table('users')->insert([['id' => 101], ['id' => 202]]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $admin = new User;
        $admin->setRawAttributes(['id' => 202, 'role_id' => 2]);
        $event = [
            'client_event_id' => '31234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'check_in', 'time_confidence' => 'anchored',
            'occurred_at' => now()->toIso8601String(),
            'latitude' => -7.86, 'longitude' => 111.46, 'accuracy_m' => 5,
        ];
        $processor = Mockery::mock(MobileOfflineAttendanceProcessor::class);
        $processor->shouldReceive('process')->once()->andReturn([
            'status' => 'needs_review', 'attendance_id' => null, 'message' => 'Perlu tinjauan.', 'review_reason' => 'Jarak mencurigakan.',
        ]);
        $processor->shouldReceive('process')->once()->withArgs(fn ($employee, $data, $photo, $approved) =>
            $employee->id === 101 && $photo instanceof UploadedFile && $approved === true
        )->andReturn(['status' => 'accepted', 'attendance_id' => 77, 'message' => 'Disetujui admin.']);
        $service = new OfflineAttendanceService($processor);
        $created = $service->submit($user, $event, UploadedFile::fake()->create('evidence.jpg', 8, 'image/jpeg'));
        $record = MobileAttendanceEvent::query()->firstOrFail();
        $privatePath = $record->payload['private_photo_path'];
        Storage::disk('local')->assertExists($privatePath);

        $approved = $service->review($record, $admin, true);

        $this->assertSame('accepted', $approved['status']);
        $this->assertSame('needs_review', $created['status']);
        Storage::disk('local')->assertMissing($privatePath);
    }

    public function test_rejected_review_photo_is_removed_from_private_storage(): void
    {
        $this->migrateLedger();
        Storage::fake('local');
        DB::table('users')->insert([['id' => 101], ['id' => 202]]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $admin = new User;
        $admin->setRawAttributes(['id' => 202, 'role_id' => 2]);
        $processor = Mockery::mock(MobileOfflineAttendanceProcessor::class);
        $processor->shouldReceive('process')->once()->andReturn([
            'status' => 'needs_review', 'attendance_id' => null,
            'message' => 'Perlu tinjauan.', 'review_reason' => 'Waktu tidak pasti.',
        ]);
        $service = new OfflineAttendanceService($processor);
        $service->submit($user, [
            'client_event_id' => '41234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'check_in', 'time_confidence' => 'uncertain',
            'device_time_candidate' => now()->toIso8601String(),
            'latitude' => -7.86, 'longitude' => 111.46, 'accuracy_m' => 5,
        ], UploadedFile::fake()->create('evidence.jpg', 8, 'image/jpeg'));
        $event = MobileAttendanceEvent::query()->firstOrFail();
        $privatePath = $event->payload['private_photo_path'];
        Storage::disk('local')->assertExists($privatePath);

        $service->review($event, $admin, false, 'Data tidak valid.');

        Storage::disk('local')->assertMissing($privatePath);
    }

    public function test_non_admin_cannot_open_the_offline_review_queue(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $user = new User;
        $user->setRawAttributes(['id' => 101, 'role_id' => 1]);

        $this->actingAs($user)->get('/admin/attendance/offline-review')->assertForbidden();
    }

    public function test_uncertain_time_outcome_is_persisted_for_admin_review(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert(['id' => 101]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $outcome = app(OfflineAttendanceService::class)->submit($user, [
            'client_event_id' => '01234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'check_in',
            'time_confidence' => 'uncertain',
            'device_time_candidate' => '2026-12-28T01:00:00Z',
            'latitude' => -7.86, 'longitude' => 111.46, 'accuracy_m' => 5,
        ]);

        $this->assertSame('needs_review', $outcome['status']);
        $this->assertSame('needs_review', MobileAttendanceEvent::query()->firstOrFail()->status);
        $this->assertSame('2026-12-28T01:00:00Z', MobileAttendanceEvent::query()->firstOrFail()->payload['device_time_candidate']);
    }

    public function test_prayer_event_without_accepted_session_checkin_is_not_applied(): void
    {
        $this->migrateLedger();
        DB::table('users')->insert(['id' => 101]);
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $outcome = app(OfflineAttendanceService::class)->submit($user, [
            'client_event_id' => '21234567-89ab-cdef-0123-456789abcdef',
            'local_session_id' => '11234567-89ab-cdef-0123-456789abcdef',
            'type' => 'prayer',
            'time_confidence' => 'anchored',
            'occurred_at' => now()->subMinutes(10)->toIso8601String(),
            'latitude' => -7.86, 'longitude' => 111.46, 'accuracy_m' => 5,
            'prayer' => 'Zuhur',
        ]);

        $this->assertSame('needs_review', $outcome['status']);
        $this->assertNull(MobileAttendanceEvent::query()->firstOrFail()->attendance_id);
    }

    public function test_reboot_uncertain_event_time_is_queued_for_admin_review(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $processor = app(LaravelMobileOfflineAttendanceProcessor::class);

        $outcome = $processor->process($user, [
            'type' => 'check_in', 'time_confidence' => 'uncertain',
            'device_time_candidate' => '2026-12-28T01:00:00Z',
        ], null);

        $this->assertSame('needs_review', $outcome['status']);
        $this->assertNotEmpty($outcome['review_reason']);
    }

    public function test_anchored_event_more_than_three_days_old_requires_review(): void
    {
        $outcome = app(LaravelMobileOfflineAttendanceProcessor::class)->process(new User, [
            'type' => 'check_in', 'time_confidence' => 'anchored',
            'occurred_at' => now()->subDays(4)->toIso8601String(),
        ], null);

        $this->assertSame('needs_review', $outcome['status']);
        $this->assertStringContainsString('tiga hari', $outcome['review_reason']);
    }

    public function test_checkin_creation_uses_captured_event_time_as_effective_created_at(): void
    {
        Schema::create('absensis', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
        $eventTime = Carbon::parse('2026-12-28T08:15:00+07:00');

        $attendance = app(AbsensiService::class)->create([
            'user_id' => 101,
            'created_at' => $eventTime,
        ]);

        $this->assertSame($eventTime->utc()->format('Y-m-d H:i:s'), $attendance->fresh()->created_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_checkout_window_is_checked_at_the_event_time_not_sync_time(): void
    {
        $shift = new Shift;
        $shift->setRawAttributes([
            'jam_start' => '08:00:00',
            'jam_end' => '17:00:00',
            'is_overnight' => false,
        ]);
        $entry = new Absensi;
        $entry->created_at = Carbon::parse('2026-12-28 08:00:00', 'Asia/Jakarta');
        $entry->setRelation('shift', $shift);
        $user = new User;
        $user->devisi_id = 1;
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', 'Asia/Jakarta'));

        try {
            $this->assertFalse(AttendanceWindows::canCheckout($entry, $user));
            $this->assertTrue(AttendanceWindows::canCheckout(
                $entry,
                $user,
                Carbon::parse('2026-12-28 16:00:00', 'Asia/Jakarta'),
            ));
        } finally {
            Carbon::setTestNow();
        }
    }
}
