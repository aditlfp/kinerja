<?php

namespace Tests\Feature;

use App\Http\Middleware\EmployeeMenu;
use App\Http\Middleware\UpdateAbsenTelat;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\User;
use App\Services\DashboardMenus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DireksiMitraTest extends TestCase
{
    private function employee(int $position): User
    {
        $user = (new User)->forceFill(['id' => 1, 'jabatan_id' => $position, 'role_id' => 1, 'status_id' => 1]);
        $job = (new Jabatan)->forceFill(['code_jabatan' => $position === 24 ? 'DIREKSI' : 'MRT']);
        return $user->setRelation('jabatan', $job)
            ->setRelation('divisi', (new Divisi)->setRelation('jabatan', $job));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([UpdateAbsenTelat::class, EmployeeMenu::class]);
        $this->withoutVite();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::purge('mysql');
        DB::statement('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE kerjasamas (id INTEGER PRIMARY KEY, client_id INTEGER, value TEXT,
            experied TEXT, cleaning_service_capacity INTEGER, security_capacity INTEGER, approve1 TEXT)');
        DB::statement("INSERT INTO clients VALUES (1,'Mitra Satu'), (2,'Mitra Dua')");
        DB::statement("INSERT INTO kerjasamas VALUES (1,1,'1000000','2026-05-01',null,0,'internal'),
            (2,2,'2000000','2026-03-03',5,6,'internal')");
    }

    public function test_director_can_search_read_only_contracts_on_web_and_mobile(): void
    {
        $user = $this->employee(24);
        $this->assertTrue(app(DashboardMenus::class)->forUser($user)['dashboardAddMenus']->contains('key', 'mitra-direksi'));
        $this->actingAs($user)->get('/direksi-mitra')->assertOk()
            ->assertSeeInOrder(['Mitra Dua', 'Mitra Satu', 'Rp. 1.000.000', '01 Mei 2026', 'Tanpa batas'])
            ->assertDontSee('internal', false);
        $this->actingAs($user, 'sanctum')->getJson('/api/mobile/v1/direksi/mitra?q=Satu')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'Mitra Satu')
            ->assertJsonPath('items.0.security_capacity', 0)->assertJsonPath('items.0.cleaning_service_capacity', null)
            ->assertJsonMissingPath('items.0.approve1');
    }

    public function test_web_expiry_filters_include_today_and_day_thirty_and_support_live_search(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-03-03 18:00:00', 'Asia/Jakarta'));
        DB::statement("INSERT INTO clients VALUES (3,'Mitra Tiga'), (4,'Mitra Empat')");
        DB::statement("INSERT INTO kerjasamas VALUES (3,3,'100','2026-04-02',1,2,'x'),
            (4,4,'100','2026-03-02',2,3,'x')");
        $this->actingAs($this->employee(24));
        $this->actingAs($this->employee(24), 'sanctum')->getJson('/api/mobile/v1/direksi/mitra?status=soon')
            ->assertOk()->assertJsonPath('counts.all', 4)->assertJsonPath('counts.active', 3)
            ->assertJsonPath('counts.expired', 1)->assertJsonPath('counts.soon', 2)
            ->assertJsonPath('total', 2)->assertJsonPath('items.0.days', 0)->assertJsonPath('items.1.days', 30);
        $this->actingAs($this->employee(24), 'web');
        $this->get('/direksi-mitra?status=soon')
            ->assertOk()->assertSee('Berakhir hari ini')->assertSee('Sisa 30 hari')
            ->assertDontSee('Mitra Empat')->assertDontSee('Mitra Satu');
        $this->get('/direksi-mitra?status=expired')->assertSee('Mitra Empat')->assertDontSee('Mitra Dua');
        $this->get('/direksi-mitra?status=active')->assertSee('Mitra Satu')->assertDontSee('Mitra Empat');
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get('/direksi-mitra?q=Tiga&status=soon')->assertOk()->assertViewIs('direksi.mitra-results')
            ->assertSee('Mitra Tiga')->assertDontSee('Mitra Dua')->assertDontSee('partner-directory');
        $this->get('/direksi-mitra?q=Kosong')->assertSee('Tidak ada kontrak yang cocok');
    }

    public function test_mobile_reviews_target_an_exact_item_and_authorized_month(): void
    {
        $this->actingAs($this->employee(24), 'sanctum');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, deleted_at TEXT, name TEXT, nama_lengkap TEXT, kerjasama_id INTEGER, devisi_id INTEGER, jabatan_id INTEGER)');
        DB::statement('CREATE TABLE divisis (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement("INSERT INTO users VALUES (8,null,'uji','Pengguna Uji',1,null,null),(9,null,'lain','Lain',2,null,null)");
        DB::statement('CREATE TABLE performance_final_scores (id INTEGER PRIMARY KEY, user_id INTEGER, month INTEGER, year INTEGER, score REAL, created_by INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE check_points (id INTEGER PRIMARY KEY, user_id INTEGER, type_check TEXT)');
        DB::statement("INSERT INTO check_points VALUES (10,8,'dikerjakan')");
        DB::statement('CREATE TABLE check_point_items (id INTEGER PRIMARY KEY, check_point_id INTEGER, urutan INTEGER, approve_status TEXT, note TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO check_point_items VALUES (15,10,1,'proccess',null,null),(16,10,2,'proccess',null,null)");
        $body = ['month' => 3, 'year' => 2026, 'score' => 85];
        $this->postJson('/api/mobile/v1/direksi/score/8', $body)->assertOk();
        $this->postJson('/api/mobile/v1/direksi/score/9', $body)->assertNotFound();
        $this->assertDatabaseHas('performance_final_scores', $body + ['user_id' => 8]);
        $this->postJson('/api/mobile/v1/direksi/review/16', ['status' => 'denied'])->assertUnprocessable();
        $this->postJson('/api/mobile/v1/direksi/review/16', ['status' => 'accept', 'index' => 0])->assertOk();
        $this->assertDatabaseHas('check_point_items', ['id' => 15, 'approve_status' => 'proccess']);
        $this->assertDatabaseHas('check_point_items', ['id' => 16, 'approve_status' => 'accept']);
    }

    public function test_only_pending_contracts_for_the_selected_partner_are_changed(): void
    {
        config(['database.connections.mysql2' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql2');
        $this->actingAs($this->employee(24), 'sanctum');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, deleted_at TEXT, nama_lengkap TEXT, kerjasama_id INTEGER)');
        DB::statement("INSERT INTO users VALUES (8,null,'Uji',1),(9,null,'Lain',2)");
        $db = DB::connection('mysql2');
        $db->statement('CREATE TABLE p_g_j__kontraks (id INTEGER PRIMARY KEY, nama_pk_kda TEXT, send_to_atasan INTEGER, ttd_atasan INTEGER, updated_at TEXT)');
        $db->statement("INSERT INTO p_g_j__kontraks VALUES (1,'Uji',1,null,null),(2,'Lain',1,null,null),(3,'Uji',0,0,null)");
        $body = ['mitra' => 1, 'ids' => [1,2,3], 'accept' => true];
        $this->postJson('/api/mobile/v1/direksi/contracts', $body)->assertOk()->assertJsonPath('processed', 1);
        $this->postJson('/api/mobile/v1/direksi/contracts', $body)->assertJsonPath('processed', 0);
        $this->assertSame([1, null, 0], $db->table('p_g_j__kontraks')->orderBy('id')->pluck('ttd_atasan')->all());
    }

    public function test_order_checks_recipient_and_date_before_sending(): void
    {
        $this->actingAs($this->employee(24), 'sanctum');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, deleted_at TEXT, name TEXT, nama_lengkap TEXT, kerjasama_id INTEGER, devisi_id INTEGER, jabatan_id INTEGER)');
        DB::statement("INSERT INTO users VALUES (8,null,'uji','Uji',1,2,null),(9,null,'lain','Lain',2,2,null)");
        $this->mock(\App\Services\WorkOrderService::class)->shouldReceive('store')->once()->andReturn(new \App\Models\WorkOrder);
        $url = '/api/mobile/v1/direksi/orders';
        $body = ['user_id' => 8, 'tanggal' => today()->toDateString(), 'deskripsi' => 'Uji'];
        $this->postJson($url, ['tanggal' => today()->subDay()->toDateString()] + $body)->assertUnprocessable();
        $this->postJson($url, ['user_id' => 9] + $body)->assertNotFound();
        $this->postJson($url, $body)->assertOk();
    }

    public function test_other_staff_cannot_open_the_endpoint(): void
    {
        $user = $this->employee(4);
        $this->assertFalse(app(DashboardMenus::class)->forUser($user)['dashboardAddMenus']->contains('key', 'mitra-direksi'));
        $this->actingAs($user, 'sanctum');
        foreach (['mitra', 'karyawan', 'absensi', 'izin', 'kontrak', 'kinerja', 'perintah-kinerja', 'kinerja/1', 'perintah-kinerja/1'] as $path) {
            $this->getJson('/api/mobile/v1/direksi/'.$path)->assertForbidden();
        }
        foreach (['orders', 'score/1', 'review/1', 'contracts'] as $path) {
            $this->postJson('/api/mobile/v1/direksi/'.$path)->assertForbidden();
        }
    }
}
