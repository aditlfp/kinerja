<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceTrackingController;
use App\Models\Absensi;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AttendanceTrackingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array']);
        DB::purge('mysql');
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('absensi_type_pulang')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance_location_points', function (Blueprint $table) {
            $table->id();
            $table->integer('attendance_id');
            $table->integer('user_id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->integer('accuracy_m')->nullable();
            $table->timestamp('recorded_at');
        });
        DB::table('absensis')->insert([
            'id' => 7, 'user_id' => 101, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::flush();
    }

    private function request(int $userId, array $coordinates): Request
    {
        $user = new User;
        $user->setRawAttributes(['id' => $userId, 'role_id' => 1]);
        $request = Request::create('/api/mobile/v1/attendance/7/locations', 'POST', $coordinates);
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    public function test_tracking_saves_sparse_history_for_active_owner_only(): void
    {
        $controller = new AttendanceTrackingController;
        $entry = Absensi::findOrFail(7);
        $location = ['latitude' => -7.8601, 'longitude' => 111.4612, 'accuracy_m' => 12];

        $first = $controller->upload($this->request(101, $location), $entry)->getData(true);
        $this->assertFalse($first['watching']);
        $this->assertNull(Cache::get('attendance-live:7'));
        $controller->upload($this->request(101, $location), $entry);
        $this->assertSame(1, DB::table('attendance_location_points')->count());

        Cache::put('attendance-watch:7', true, 20);
        $watched = $controller->upload($this->request(101, [
            'latitude' => -7.8611, 'longitude' => 111.4612,
        ]), $entry)->getData(true);
        $this->assertTrue($watched['watching']);
        $this->assertNotNull(Cache::get('attendance-live:7'));
        $this->assertSame(2, DB::table('attendance_location_points')->count());
    }

    public function test_batch_records_meter_scale_route_with_one_insert_batch(): void
    {
        $controller = new AttendanceTrackingController;
        $entry = Absensi::findOrFail(7);
        $lat = -7.8601000;
        $lng = 111.4612000;
        $response = $controller->upload($this->request(101, [
            'latitude' => $lat + 0.000026,
            'longitude' => $lng,
            'points' => [
                ['latitude' => $lat, 'longitude' => $lng],
                ['latitude' => $lat + 0.000004, 'longitude' => $lng],
                ['latitude' => $lat + 0.000012, 'longitude' => $lng],
                ['latitude' => $lat + 0.000016, 'longitude' => $lng],
                ['latitude' => $lat + 0.000026, 'longitude' => $lng],
            ],
        ]), $entry)->getData(true);

        $this->assertSame(3, $response['accepted']);
        $this->assertSame(3, DB::table('attendance_location_points')->count());
        $this->assertSame([$lat, $lat + 0.000012, $lat + 0.000026],
            DB::table('attendance_location_points')->orderBy('id')->pluck('latitude')
                ->map(fn ($value) => (float) $value)->all());

        $controller->upload($this->request(101, [
            'latitude' => $lat + 0.000026, 'longitude' => $lng, 'points' => [],
        ]), $entry);
        $this->assertSame(3, DB::table('attendance_location_points')->count());
    }

    public function test_utc_phone_samples_follow_jakarta_database_timestamps(): void
    {
        DB::table('attendance_location_points')->insert([
            'attendance_id' => 7, 'user_id' => 101,
            'latitude' => -7.8601000, 'longitude' => 111.4612000,
            'accuracy_m' => 15, 'recorded_at' => now()->subSeconds(20),
        ]);
        $controller = new AttendanceTrackingController;
        $entry = Absensi::findOrFail(7);
        $response = $controller->upload($this->request(101, [
            'latitude' => -7.8601200, 'longitude' => 111.4612000,
            'points' => [[
                'latitude' => -7.8601200, 'longitude' => 111.4612000,
                'accuracy_m' => 15, 'sampled_at' => now()->utc()->toIso8601String(),
            ]],
        ]), $entry)->getData(true);

        $this->assertSame(1, $response['accepted']);
        $this->assertSame(2, DB::table('attendance_location_points')->count());
        $saved = DB::table('attendance_location_points')->orderByDesc('id')->first();
        $this->assertEqualsWithDelta(now()->timestamp,
            \Carbon\Carbon::parse($saved->recorded_at, config('app.timezone'))->timestamp, 5);
    }

    public function test_only_admin_mitra_of_same_client_and_supervisor_can_view(): void
    {
        $controller = new AttendanceTrackingController;
        $method = new \ReflectionMethod($controller, 'canView');
        $entry = Absensi::findOrFail(7);
        $entry->setRelation('kerjasama', (new \App\Models\Kerjasama)->forceFill(['client_id' => 4]));
        $viewer = new User;
        $viewer->setRawAttributes(['id' => 200, 'role_id' => 1]);
        $viewer->setRelation('divisi', null);
        $viewer->setRelation('jabatan', null);
        try {
            $method->invoke($controller, $viewer, $entry);
            $this->fail('Ordinary employee could view tracking.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }

        $viewer->setRawAttributes(['id' => 200, 'role_id' => 2]);
        $method->invoke($controller, $viewer, $entry);
        $viewer->setRawAttributes(['id' => 200, 'role_id' => 1]);
        $viewer->setRelation('jabatan', (new \App\Models\Jabatan)->forceFill(['code_jabatan' => 'SPV-W']));
        $method->invoke($controller, $viewer, $entry);

        $viewer->setRelation('jabatan', (new \App\Models\Jabatan)->forceFill(['code_jabatan' => 'MITRA']));
        $viewer->setRelation('kerjasama', (new \App\Models\Kerjasama)->forceFill(['client_id' => 5]));
        try {
            $method->invoke($controller, $viewer, $entry);
            $this->fail('Mitra of another client could view tracking.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $viewer->setRelation('kerjasama', (new \App\Models\Kerjasama)->forceFill(['client_id' => 4]));
        $method->invoke($controller, $viewer, $entry);
    }

    public function test_other_employee_and_finished_shift_cannot_upload(): void
    {
        $controller = new AttendanceTrackingController;
        $entry = Absensi::findOrFail(7);
        try {
            $controller->upload($this->request(102, [
                'latitude' => -7.86, 'longitude' => 111.46,
            ]), $entry);
            $this->fail('Other employee uploaded a location.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }

        $entry->absensi_type_pulang = '17:00:00';
        try {
            $controller->upload($this->request(101, [
                'latitude' => -7.86, 'longitude' => 111.46,
            ]), $entry);
            $this->fail('Finished shift accepted tracking.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $this->assertSame(0, DB::table('attendance_location_points')->count());
    }
}
