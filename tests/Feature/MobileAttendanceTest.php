<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\AttendanceController;
use App\Http\Controllers\AbsensiController;
use App\Models\Absensi;
use App\Models\Izin;
use App\Models\Shift;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MobileAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // User explicitly uses a connection named mysql; redirect that alias as well.
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        Schema::create((new Izin)->getTable(), function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->integer('shift_id')->nullable();
            $t->string('alasan_izin'); $t->string('approve_status'); $t->string('img')->nullable(); $t->timestamps();
        });
        Schema::create((new Absensi)->getTable(), function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->integer('shift_id')->nullable();
            $t->string('absensi_type_pulang')->nullable(); $t->timestamps();
        });
    }

    private function employeeRequest(array $input = []): Request
    {
        $user = new User;
        $user->setRawAttributes(['id' => 101]);
        $request = Request::create('/api/mobile/v1/attendance', 'POST', $input);
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    public function test_mobile_supervisor_schedule_returns_shift_models_instead_of_a_clock_string(): void
    {
        Schema::create((new Shift)->getTable(), function (Blueprint $t) {
            $t->id();
            $t->boolean('is_active');
        });
        DB::table((new Shift)->getTable())->insert(['id' => 195, 'is_active' => true]);
        $user = $this->employeeRequest()->user();
        $user->kerjasama_id = 3;
        $position = (object) ['code_jabatan' => 'SPV-W', 'name_jabatan' => 'Supervisor'];
        $user->setRelation('jabatan', $position);
        $user->setRelation('divisi', (object) ['jabatan' => $position]);
        $schedule = app(AbsensiController::class)->schedule($user, now(), true);
        $this->assertInstanceOf(Shift::class, $schedule['shift']->sole());
        $this->assertSame(195, $schedule['shift']->sole()->id);
    }

    public function test_izin_history_ignores_caller_supplied_user_id(): void
    {
        foreach ([101 => 'Cuti pribadi', 102 => 'Pengajuan pegawai lain'] as $id => $reason) {
            DB::table((new Izin)->getTable())->insert(['user_id' => $id, 'alasan_izin' => $reason, 'approve_status' => 'process']);
        }
        $data = app(AttendanceController::class)->leaveHistory($this->employeeRequest(['user_id' => 102]))->getData(true);
        $this->assertCount(1, $data['items']);
        $this->assertSame('Cuti pribadi', $data['items'][0]['description']);
    }

    public function test_history_reports_late_minutes_only_for_late_check_in(): void
    {
        $shift = new Shift;
        $shift->setRawAttributes(['shift_name' => 'KANTOR', 'jam_start' => '08:00:00', 'is_overnight' => false]);
        $rows = collect([
            ['keterangan' => 'telat', 'absensi_type_masuk' => '08:42:36'],
            ['keterangan' => 'masuk', 'absensi_type_masuk' => '08:15:00'],
        ])->map(function ($values) use ($shift) {
            $entry = new Absensi;
            $entry->setRawAttributes($values + [
                'tanggal_absen' => '2026-12-09', 'absensi_type_pulang' => '16:00:00',
            ]);
            $entry->setRelation('shift', $shift);
            $entry->setRelation('point', null);
            return $entry;
        });
        $page = new LengthAwarePaginator($rows, 2, 50);
        $web = Mockery::mock(AbsensiController::class);
        $web->shouldReceive('historyAbsensi')->once()->andReturn(view('absensi.history', [
            'absen' => $page, 'persentase' => 80, 'status' => 'BAIK', 'telat' => 1,
        ]));

        $data = (new AttendanceController($web))->history($this->employeeRequest())->getData(true);
        $this->assertSame(42, $data['items'][0]['late_minutes']);
        $this->assertNull($data['items'][1]['late_minutes']);
        $this->assertSame('telat', $data['items'][0]['status']);
    }

    public function test_checkout_cannot_modify_another_employees_open_shift(): void
    {
        DB::table((new Absensi)->getTable())->insert(['id' => 55, 'user_id' => 102, 'created_at' => now()]);
        try {
            app(AttendanceController::class)->checkOut($this->employeeRequest(['lat_user' => -7.2, 'long_user' => 111.4]), 55);
            $this->fail('Expected record ownership check.');
        } catch (ModelNotFoundException) {
            $this->assertNull(DB::table((new Absensi)->getTable())->where('id', 55)->value('absensi_type_pulang'));
        }
    }
}
