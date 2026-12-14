<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\LeaderCsController;
use App\Models\Absensi;
use App\Models\Izin;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LeaderCsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'database.connections.mysql2' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        DB::purge('mysql2');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('nama_lengkap');
            $table->integer('role_id'); $table->integer('status_id')->nullable();
            $table->integer('jabatan_id'); $table->integer('devisi_id');
            $table->integer('kerjasama_id'); $table->string('email')->nullable();
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('jabatans', function (Blueprint $table) {
            $table->id(); $table->string('code_jabatan');
            $table->string('name_jabatan')->nullable();
        });
        Schema::create('divisis', function (Blueprint $table) {
            $table->id(); $table->integer('jabatan_id'); $table->string('name');
        });
        Schema::create('kerjasamas', function (Blueprint $table) {
            $table->id(); $table->integer('client_id');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id(); $table->string('name');
        });
        Schema::create('izins', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('kerjasama_id');
            $table->integer('shift_id')->nullable(); $table->string('alasan_izin');
            $table->string('approve_status'); $table->timestamps();
        });
        Schema::create('ratings', function (Blueprint $table) {
            $table->id(); $table->integer('user_id');
            $table->string('leader_name')->nullable();
            $table->integer('isLeader')->nullable();
            $table->integer('rate_leader')->nullable();
            $table->integer('rate_mitra')->nullable();
            $table->timestamps();
        });
        Schema::create('absensis', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('kerjasama_id');
            $table->date('tanggal_absen');
            $table->boolean('dzuhur')->nullable(); $table->string('fotoDzuhur')->nullable();
            $table->boolean('maghrib')->nullable(); $table->string('fotoMagrib')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance_location_points', function (Blueprint $table) {
            $table->id(); $table->integer('attendance_id'); $table->integer('user_id');
            $table->decimal('latitude', 10, 7); $table->decimal('longitude', 10, 7);
            $table->timestamp('recorded_at');
        });
        Schema::create('areas', function (Blueprint $table) {
            $table->id(); $table->string('nama_area');
        });
        Schema::create('subareas', function (Blueprint $table) {
            $table->id(); $table->string('name');
        });
        Schema::create('area_sub', function (Blueprint $table) {
            $table->id(); $table->integer('area_id'); $table->integer('subarea_id');
        });
        Schema::create('checklists', function (Blueprint $table) {
            $table->id(); $table->string('area'); $table->string('sub_area');
            $table->string('tingkat_bersih'); $table->timestamps();
        });
        Schema::create('finalisasis', function (Blueprint $table) {
            $table->id(); $table->integer('checklist_id');
            $table->string('approve'); $table->timestamps();
        });
        Schema::connection('mysql2')->create('slip_gajis', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('karyawan');
            $table->string('bulan_tahun'); $table->decimal('gaji_pokok')->nullable();
            $table->decimal('gaji_lembur')->nullable();
            $table->decimal('tj_jabatan')->nullable();
            $table->decimal('tj_kehadiran')->nullable();
            $table->decimal('tj_kinerja')->nullable();
            $table->decimal('tj_lain')->nullable();
            $table->decimal('bpjs')->nullable();
            $table->decimal('pinjaman')->nullable();
            $table->decimal('absen')->nullable();
            $table->decimal('lain_lain')->nullable();
            $table->timestamps();
        });
        DB::table('areas')->insert(['id' => 1, 'nama_area' => 'Lobby']);
        DB::table('subareas')->insert(['id' => 1, 'name' => 'Lantai']);
        DB::table('area_sub')->insert(['area_id' => 1, 'subarea_id' => 1]);
        DB::table('jabatans')->insert([
            ['id' => 10, 'code_jabatan' => 'CO-CS'],
            ['id' => 9, 'code_jabatan' => 'OCS'],
            ['id' => 8, 'code_jabatan' => 'SCR'],
        ]);
        DB::table('divisis')->insert([
            ['id' => 9, 'jabatan_id' => 10, 'name' => 'LEADER'],
            ['id' => 8, 'jabatan_id' => 9, 'name' => 'CS'],
            ['id' => 7, 'jabatan_id' => 8, 'name' => 'SECURITY'],
        ]);
        DB::table('clients')->insert([['id' => 3, 'name' => 'Mitra A'],
            ['id' => 4, 'name' => 'Mitra B']]);
        DB::table('kerjasamas')->insert([['id' => 3, 'client_id' => 3],
            ['id' => 4, 'client_id' => 4]]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'leader', 'nama_lengkap' => 'Leader CS',
                'role_id' => 1, 'jabatan_id' => 10, 'devisi_id' => 9, 'kerjasama_id' => 3],
            ['id' => 2, 'name' => 'crew', 'nama_lengkap' => 'Crew A',
                'role_id' => 1, 'jabatan_id' => 9, 'devisi_id' => 8, 'kerjasama_id' => 3],
            ['id' => 3, 'name' => 'other', 'nama_lengkap' => 'Crew B',
                'role_id' => 1, 'jabatan_id' => 9, 'devisi_id' => 8, 'kerjasama_id' => 4],
            ['id' => 4, 'name' => 'security', 'nama_lengkap' => 'Security',
                'role_id' => 1, 'jabatan_id' => 8, 'devisi_id' => 7, 'kerjasama_id' => 3],
        ]);
        DB::table('izins')->insert([
            ['id' => 11, 'user_id' => 2, 'kerjasama_id' => 3,
                'alasan_izin' => 'Sakit', 'approve_status' => 'process'],
            ['id' => 12, 'user_id' => 3, 'kerjasama_id' => 4,
                'alasan_izin' => 'Sakit', 'approve_status' => 'process'],
        ]);
        DB::table('absensis')->insert([
            ['id' => 21, 'user_id' => 2, 'kerjasama_id' => 3,
                'tanggal_absen' => today(), 'created_at' => now(), 'updated_at' => now()],
            ['id' => 22, 'user_id' => 3, 'kerjasama_id' => 4,
                'tanggal_absen' => today(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('attendance_location_points')->insert([
            'attendance_id' => 21, 'user_id' => 2,
            'latitude' => -7.86, 'longitude' => 111.46, 'recorded_at' => now(),
        ]);
    }

    private function request(string $method = 'GET', array $input = [], int $userId = 1): Request
    {
        $request = Request::create('/api/mobile/v1/leader-cs', $method, $input);
        $request->setUserResolver(fn () => User::findOrFail($userId));
        return $request;
    }

    public function test_lists_and_route_only_return_own_cleaning_service_placement(): void
    {
        $controller = new LeaderCsController;
        $employees = $controller->employees($this->request())->getData(true)['items'];
        $this->assertSame([2, 1], array_column($employees, 'id'));
        $leaves = $controller->leaves($this->request())->getData(true)['items'];
        $this->assertSame([11], array_column($leaves, 'id'));
        $attendance = $controller->attendance($this->request())->getData(true)['items'];
        $this->assertSame([21], array_column($attendance, 'id'));
        $route = $controller->attendanceRoute($this->request(), Absensi::findOrFail(21))
            ->getData(true)['points'];
        $this->assertCount(1, $route);
        try {
            $controller->attendanceRoute($this->request(), Absensi::findOrFail(22));
            $this->fail('Leader CS read another placement route.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
    }

    public function test_leave_and_rating_actions_reject_other_placements(): void
    {
        $controller = new LeaderCsController;
        $controller->decideLeave($this->request('POST', ['decision' => 'accept']),
            Izin::findOrFail(11));
        $this->assertSame('accept', Izin::findOrFail(11)->approve_status);
        try {
            $controller->decideLeave($this->request('POST', ['decision' => 'denied']),
                Izin::findOrFail(12));
            $this->fail('Leader CS changed another placement leave.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $controller->rate($this->request('POST', ['score' => 4]), 2);
        $this->assertSame(4, (int) DB::table('ratings')->where('user_id', 2)->value('rate_leader'));
        try {
            $controller->rate($this->request('POST', ['score' => 1]), 3);
            $this->fail('Leader CS rated another placement.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) {
            $this->assertInstanceOf(\Illuminate\Database\Eloquent\ModelNotFoundException::class, $error);
        }
        $this->assertNull(DB::table('ratings')->where('user_id', 3)->first());
    }

    public function test_prayer_photo_only_updates_selected_staff_during_allowed_window(): void
    {
        Storage::fake('public');
        $this->travelTo(today()->setTime(12, 0));
        $controller = new LeaderCsController;
        $invalid = $this->request('POST', ['user_ids' => [2, 3]]);
        $invalid->files->set('photo', UploadedFile::fake()->image('prayer.jpg'));
        try {
            $controller->submitPrayer($invalid);
            $this->fail('Prayer photo changed another placement.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $request = $this->request('POST', ['user_ids' => [2]]);
        $request->files->set('photo', UploadedFile::fake()->image('prayer.jpg'));
        $result = $controller->submitPrayer($request)->getData(true);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, (int) DB::table('absensis')->where('id', 21)->value('dzuhur'));
        $this->assertNull(DB::table('absensis')->where('id', 22)->value('dzuhur'));
        $this->assertNotNull(DB::table('absensis')->where('id', 21)->value('fotoDzuhur'));
    }

    public function test_checklist_creation_and_signed_approval_are_native(): void
    {
        Storage::fake('public');
        $controller = new LeaderCsController;
        $this->assertSame([['area' => 'Lobby', 'sub_area' => 'Lantai']],
            $controller->checklistAreas($this->request())->getData(true)['items']);
        $created = $controller->createChecklist($this->request('POST', [
            'area' => 'Lobby', 'sub_area' => 'Lantai', 'cleanliness' => 'bersih',
        ]))->getData(true);
        $id = $created['id'];
        $this->assertSame('bersih', DB::table('checklists')->where('id', $id)
            ->value('tingkat_bersih'));
        $request = $this->request('POST');
        $request->files->set('signature', UploadedFile::fake()->image('sign.png'));
        $this->assertTrue($controller->approveChecklist($request,
            \App\Models\Checklist::findOrFail($id))->getData(true)['approved']);
        $this->assertNotNull(DB::table('finalisasis')->where('checklist_id', $id)->first());
        try {
            $controller->deleteChecklist($this->request('DELETE'),
                \App\Models\Checklist::findOrFail($id));
            $this->fail('Approved checklist was deleted.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
    }

    public function test_slips_are_scoped_and_total_matches_web_calculation(): void
    {
        DB::connection('mysql2')->table('slip_gajis')->insert(
            ['user_id' => 2, 'karyawan' => 'Crew A', 'bulan_tahun' => '2026-08',
                'gaji_pokok' => 1000, 'gaji_lembur' => 200,
                'tj_jabatan' => 50, 'tj_kehadiran' => 0,
                'tj_kinerja' => 0, 'tj_lain' => 0,
                'bpjs' => 100, 'pinjaman' => 0, 'absen' => 0, 'lain_lain' => -10]);
        DB::connection('mysql2')->table('slip_gajis')->insert(
            ['user_id' => 3, 'karyawan' => 'Crew B', 'bulan_tahun' => '2026-08',
                'gaji_pokok' => 9000]);
        $controller = new LeaderCsController;
        $request = $this->request('GET', ['month' => '2026-08']);
        $items = $controller->slips($request)->getData(true)['items'];
        $this->assertCount(1, $items);
        $this->assertSame('Crew A', $items[0]['name']);
        $this->assertSame(1160, (int) $items[0]['total']);
    }

    public function test_non_leader_cannot_open_management_lists(): void
    {
        $controller = new LeaderCsController;
        try {
            $controller->employees($this->request(userId: 2));
            $this->fail('Crew member opened Leader CS data.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }
}
