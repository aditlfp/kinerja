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
            $table->string('kabupaten')->nullable();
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
            $table->id(); $table->string('nama_area'); $table->integer('kerjasama_id');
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
        (require database_path('migrations/2026_12_24_000001_scope_checklists_by_team.php'))->up();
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
        DB::table('areas')->insert(['id' => 1, 'nama_area' => 'Lobby', 'kerjasama_id' => 3]);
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

    public function test_marketing_by_position_or_division_uses_separate_hr_and_security_scopes(): void
    {
        DB::table('divisis')->insert(['id' => 3, 'jabatan_id' => 4, 'name' => 'MARKETING']);
        DB::table('jabatans')->insert(['id' => 4, 'code_jabatan' => 'MRT']);
        DB::table('users')->where('id', 1)->update(['jabatan_id' => 4, 'kerjasama_id' => 1]);
        DB::table('users')->where('id', 2)->update(['devisi_id' => 3]);
        DB::statement('CREATE TABLE laporans (id INTEGER PRIMARY KEY, user_id INTEGER, client_id INTEGER, created_at TEXT)');
        DB::table('laporans')->insert(['user_id' => 3, 'client_id' => 4, 'created_at' => now()]);
        $controller = new LeaderCsController;
        foreach ([1, 2, 3, 4] as $id) {
            DB::connection('mysql2')->table('slip_gajis')->insert(['user_id' => $id,
                'karyawan' => "User $id", 'bulan_tahun' => '2026-11']);
        }
        foreach ([1, 2] as $id) {
            $request = $this->request('GET', [], $id);
            $this->assertSame([4], array_column($controller->employees($request)->getData(true)['items'], 'id'));
            $this->assertCount(2, $controller->attendance($request)->getData(true)['items']);
            $this->assertCount(1, $controller->reports($request)->getData(true)['items']);
            $request->merge(['placement' => 4]);
            $this->assertSame([22], array_column($controller->attendance($request)->getData(true)['items'], 'id'));
            $request->merge(['month' => '2026-11']);
            $this->assertCount(1, $controller->slips($request)->getData(true)['items']);
            $this->assertCount(3, $controller->slips($this->request('GET', ['month' => '2026-11'], $id))->getData(true)['items']);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->reports($this->request('GET', [], 3));
    }

    public function test_payslip_sound_requires_a_recent_published_slip_for_the_signed_in_employee(): void
    {
        $now = \Carbon\Carbon::parse('2026-12-02 10:00:00');
        $employee = User::findOrFail(1);
        $slips = DB::connection('mysql2')->table('slip_gajis');
        $slips->insert(['user_id' => 2, 'karyawan' => 'Other', 'bulan_tahun' => '2026-11', 'created_at' => $now]);
        $this->assertNull(\App\Models\SlipGaji::recentPeriod($employee, $now));
        $slips->insert(['user_id' => 1, 'karyawan' => 'Owner', 'bulan_tahun' => '2026-11', 'created_at' => '2026-11-30 12:00:00']);
        $this->assertSame('2026-11', \App\Models\SlipGaji::recentPeriod($employee, $now));
        $this->assertNull(\App\Models\SlipGaji::recentPeriod($employee, $now->copy()->addMonth()));
    }

    public function test_spvw_menu_scopes_and_leader_only_prayers(): void
    {
        DB::table('jabatans')->insert(['id' => 35, 'code_jabatan' => 'SPV-W']);
        DB::table('divisis')->insert(['id' => 26, 'jabatan_id' => 35, 'name' => 'SPV-W']);
        DB::table('users')->where('id', 1)->update(['jabatan_id' => 35, 'devisi_id' => 26]);
        DB::table('absensis')->insert(['id' => 23, 'user_id' => 4, 'kerjasama_id' => 3,
            'tanggal_absen' => today()->toDateString()]);
        foreach ([2, 4] as $id) {
            DB::connection('mysql2')->table('slip_gajis')->insert(['user_id' => $id,
                'karyawan' => "Employee $id", 'bulan_tahun' => '2026-10']);
        }
        $controller = new LeaderCsController;
        $this->assertSame([23], array_column($controller->attendance($this->request())->getData(true)['items'], 'id'));
        $this->assertContains(4, array_column($controller->employees($this->request())->getData(true)['items'], 'id'));
        DB::table('izins')->insert(['id' => 13, 'user_id' => 4, 'kerjasama_id' => 3,
            'alasan_izin' => 'Sakit', 'approve_status' => 'process']);
        $this->assertSame([13], array_column($controller->leaves($this->request())->getData(true)['items'], 'id'));
        $this->assertNotContains(3, array_column($controller->ratings($this->request())->getData(true)['items'], 'id'));
        $this->assertSame([], $controller->checklists($this->request())->getData(true)['items']);
        $slips = $controller->slips($this->request('GET', ['month' => '2026-10']))->getData(true);
        $this->assertSame(['Employee 4'], array_column($slips['items'], 'name'));
        $this->expectException(HttpException::class);
        $controller->prayers($this->request());
    }

    public function test_supervisor_leave_decisions_require_matching_position_division_and_placement(): void
    {
        DB::table('jabatans')->insert([['id' => 35, 'code_jabatan' => 'SPV-W'],
            ['id' => 20, 'code_jabatan' => 'SPV-W'], ['id' => 2, 'code_jabatan' => 'IT']]);
        DB::table('divisis')->insert(['id' => 2, 'jabatan_id' => 2, 'name' => 'IT']);
        DB::table('users')->where('id', 1)->update(['jabatan_id' => 35]);
        $controller = new LeaderCsController;
        $listed = fn () => array_column($controller->leaves($this->request())->getData(true)['items'], 'id');
        foreach ([[2, 2], [8, 2], [2, 7]] as [$position, $division]) {
            DB::table('users')->where('id', 2)->update(['jabatan_id' => $position, 'devisi_id' => $division]);
            $this->assertSame([], $listed());
            foreach (['accept', 'denied'] as $decision) {
                try {
                    $controller->decideLeave($this->request('POST', ['decision' => $decision]), Izin::findOrFail(11));
                    $this->fail('Keputusan di luar tim seharusnya ditolak.');
                } catch (HttpException $e) {
                    $this->assertSame(404, $e->getStatusCode());
                }
            }
        }
        $this->assertSame('process', Izin::findOrFail(11)->approve_status);
        DB::table('users')->where('id', 2)->update(['jabatan_id' => 9, 'devisi_id' => 8]);
        DB::table('users')->where('id', 1)->update(['jabatan_id' => 20]);
        $this->assertSame([11], $listed());
        $controller->decideLeave($this->request('POST', ['decision' => 'accept']), Izin::findOrFail(11));
        $this->assertSame('accept', Izin::findOrFail(11)->approve_status);
    }

    public function test_spvw_team_filters_directory_routes_ratings_slips_and_checklists(): void
    {
        DB::table('jabatans')->insert([['id' => 35, 'code_jabatan' => 'SPV-W'],
            ['id' => 20, 'code_jabatan' => 'SPV-W'], ['id' => 2, 'code_jabatan' => 'IT']]);
        DB::table('divisis')->insert(['id' => 2, 'jabatan_id' => 2, 'name' => 'IT']);
        DB::table('clients')->where('id', 3)->update(['kabupaten' => 'regional-A']);
        DB::table('clients')->where('id', 4)->update(['kabupaten' => 'regional-B']);
        foreach ([[5,2,2],[6,8,2],[7,9,7]] as [$id,$job,$division]) {
            DB::table('users')->insert(['id'=>$id,'name'=>"uji$id",'nama_lengkap'=>"Uji $id",
                'role_id'=>1,'jabatan_id'=>$job,'devisi_id'=>$division,'kerjasama_id'=>3]);
        }
        foreach ([2,3,4,5,6,7] as $id) {
            DB::connection('mysql2')->table('slip_gajis')->insert(['user_id'=>$id,
                'karyawan'=>"Employee $id", 'bulan_tahun'=>'2026-10']);
            if ($id >= 4) DB::table('absensis')->insert(['id'=>20+$id,'user_id'=>$id,
                'kerjasama_id'=>3,'tanggal_absen'=>today()->toDateString()]);
        }
        $controller = new LeaderCsController;
        $created = [];
        foreach ([[35,4,24,2,21],[20,2,21,4,24]] as [$job,$member,$attendance,$other,$outside]) {
            DB::table('users')->where('id',1)->update(['jabatan_id'=>$job]);
            foreach (['employees','ratings','attendance'] as $action) {
                $rows = $controller->$action($this->request())->getData(true)['items'];
                $this->assertSame([$action === 'attendance' ? $attendance : $member], array_column($rows,'id'));
            }
            $slips = $controller->slips($this->request('GET',['month'=>'2026-10']))->getData(true);
            $this->assertSame(["Employee $member"],array_column($slips['items'],'name'));
            foreach (['rate','ratingHistory'] as $method) {
                try {
                    $controller->$method($this->request('POST',['score'=>4]),$other);
                    $this->fail('Cross-team rating access');
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                    $this->assertSame(User::class,$e->getModel());
                }
            }
            try {
                $controller->attendanceRoute($this->request(),Absensi::findOrFail($outside));
                $this->fail('Cross-team route access');
            } catch (HttpException $e) {
                $this->assertSame(404,$e->getStatusCode());
            }
            $created[$job] = $controller->createChecklist($this->request('POST',[
                'area'=>'Lobby','sub_area'=>'Lantai','cleanliness'=>'bersih',
            ]))->getData(true)['id'];
            $this->assertSame([$created[$job]],array_column($controller->checklists($this->request())->getData(true)['items'],'id'));
        }
        foreach (['deleteChecklist','updateChecklist','approveChecklist'] as $method) {
            try {
                $controller->$method($this->request('POST'),\App\Models\Checklist::findOrFail($created[35]));
                $this->fail('Cross-team checklist access');
            } catch (HttpException $e) {
                $this->assertSame(404,$e->getStatusCode());
            }
        }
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
