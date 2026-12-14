<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\PersonalController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmployeePersonalDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['mysql', 'mysql2'] as $connection) {
            config(["database.connections.$connection" => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
            DB::purge($connection);
        }
        Schema::connection('mysql')->create('users', function (Blueprint $t) {
            $t->id(); $t->string('nama_lengkap'); $t->softDeletes();
        });
        Schema::connection('mysql2')->create('slip_gajis', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->string('bulan_tahun'); $t->integer('gaji_pokok');
            $t->integer('bpjs'); $t->boolean('status')->default(true); $t->timestamps();
        });
    }

    private function employeeRequest(array $query = []): Request
    {
        $employee = (new User)->forceFill(['id'=>17, 'nama_lengkap'=>'Karyawan pengujian']);
        $request = Request::create('/api/mobile/v1/slip', 'GET', $query);
        $request->setUserResolver(fn () => $employee);
        return $request;
    }

    public function test_monthly_slip_uses_only_authenticated_identity_and_handles_negative_deductions(): void
    {
        $db = DB::connection('mysql2')->table('slip_gajis');
        $db->insert([
            ['user_id'=>17, 'bulan_tahun'=>'2026-01', 'gaji_pokok'=>2000, 'bpjs'=>-120],
            ['user_id'=>88, 'bulan_tahun'=>'2026-01', 'gaji_pokok'=>6000, 'bpjs'=>20],
        ]);
        $controller = new PersonalController;
        $data = $controller->slip($this->employeeRequest(['bulan'=>'2026-01','user_id'=>88]))->getData(true);
        $this->assertEquals(1880, $data['slip']['net']);
        $empty = $controller->slip($this->employeeRequest(['bulan'=>'2026-02']))->getData(true);
        $this->assertNull($empty['slip']);
    }

    public function test_contract_history_contains_only_owned_submissions_and_respects_active_application(): void
    {
        Schema::connection('mysql2')->create('p_g_j__kontraks', function (Blueprint $t) {
            $t->id();
            $t->string('nama_pk_kda');
            $t->string('no_srt');
            $t->string('status_pk_kda')->nullable();
            $t->string('tgl_mulai_kontrak')->nullable();
            $t->string('tgl_selesai_kontrak')->nullable();
            $t->string('tgl_dibuat')->nullable();
            $t->string('ttd')->nullable();
            $t->string('ttd_atasan')->nullable();
            $t->integer('send_to_operator')->default(0);
            $t->integer('send_to_atasan')->default(0);
            $t->timestamps();
        });
        $table = DB::connection('mysql2')->table('p_g_j__kontraks');
        $table->insert([
            ['nama_pk_kda'=>'Karyawan pengujian', 'no_srt'=>'001/SAC/XI/2025',
                'status_pk_kda'=>'Selesai', 'created_at'=>'2025-11-20 10:00:00',
                'updated_at'=>'2025-11-20 10:00:00'],
            ['nama_pk_kda'=>'Orang lain', 'no_srt'=>'999/SAC/XII/2026',
                'status_pk_kda'=>'Pengajuan', 'created_at'=>now(),
                'updated_at'=>now()],
            ['nama_pk_kda'=>'Karyawan pengujian', 'no_srt'=>'002/SAC/XII/2026',
                'status_pk_kda'=>'Pengajuan', 'created_at'=>now(),
                'updated_at'=>now()],
        ]);

        $data = (new PersonalController)->contract($this->employeeRequest())->getData(true);

        $this->assertFalse($data['can_apply']);
        $this->assertCount(2, $data['history']);
        $this->assertSame('002/SAC/XII/2026', $data['history'][0]['number']);
        $this->assertSame('Menunggu persetujuan', $data['history'][0]['status']);
        $this->assertSame('001/SAC/XI/2025', $data['history'][1]['number']);
        $this->assertSame($data['history'][0], $data['contract']);
    }

    public function test_ambiguous_legacy_name_never_resolves_another_employee_contract(): void
    {
        DB::connection('mysql')->table('users')->insert([
            ['id'=>17,'nama_lengkap'=>'Karyawan pengujian'], ['id'=>88,'nama_lengkap'=>'Karyawan pengujian']
        ]);
        try {
            (new PersonalController)->contract($this->employeeRequest());
            $this->fail('Ambiguous contract ownership was accepted');
        } catch (HttpException $e) {
            $this->assertEquals(409, $e->getStatusCode());
        }
    }
}
