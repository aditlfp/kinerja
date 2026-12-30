<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserGenerationBatch;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BulkUserTest extends TestCase
{
    private const FORM = ['kerjasama_id' => 1, 'devisi_id' => 2, 'jabatan_id' => 3, 'jumlah' => 2];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\Authenticate::class,
            \App\Http\Middleware\AdminMiddleware::class,
            \App\Http\Middleware\UpdateAbsenTelat::class,
        ]);
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        (require database_path('migrations/2026_12_30_000001_create_user_generation_batches_table.php'))->up();
        $this->actingAs((new User)->forceFill(['id' => 42, 'role_id' => 2]));
        DB::unprepared("
            CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT);
            INSERT INTO clients VALUES (1, 'Mitra Uji');
            CREATE TABLE kerjasamas (id INTEGER PRIMARY KEY, cleaning_service_capacity INTEGER, client_id INTEGER);
            CREATE TABLE divisis (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE jabatans (id INTEGER PRIMARY KEY, code_jabatan TEXT, name_jabatan TEXT);
            CREATE TABLE temp_users (data TEXT);
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT UNIQUE, nama_lengkap TEXT, password TEXT,
                email TEXT UNIQUE, image TEXT, kerjasama_id INTEGER, devisi_id INTEGER, jabatan_id INTEGER,
                created_at TEXT, updated_at TEXT, deleted_at TEXT);
            INSERT INTO kerjasamas VALUES (1, 2, 1);
            INSERT INTO divisis VALUES (2, 'Operasional');
            INSERT INTO jabatans VALUES (3, 'OCS', 'Cleaning Service');
        ");
    }

    public function test_bulk_uses_highest_numeric_suffix_and_skips_pending_names(): void
    {
        DB::table('users')->insert([
            ['name' => 'SAC999', 'deleted_at' => null],
            ['name' => 'SAC1000', 'deleted_at' => now()],
            ['name' => 'admin9999', 'deleted_at' => null],
        ]);
        DB::table('temp_users')->insert(['data' => json_encode(['username' => 'SAC1001'])]);
        $this->post(route('admin.user.bulkStore'), self::FORM)
            ->assertRedirect(route('admin.user.bulkCreate'));

        $accounts = UserGenerationBatch::sole()->accounts;
        $this->assertSame(['SAC1002', 'SAC1003'], array_column($accounts, 'name'));
        foreach ($accounts as $account) {
            $user = User::where('name', $account['name'])->sole();
            $this->assertTrue(Hash::check('123456', $user->password));
            $this->assertSame([1, 2, 3], [$user->kerjasama_id, $user->devisi_id, $user->jabatan_id]);
        }
    }

    public function test_form_displays_generated_credentials_only_once(): void
    {
        $this->withoutVite();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $this->post(route('admin.user.bulkStore'), self::FORM)->assertRedirect();
        $this->get(route('admin.user.bulkCreate'))->assertOk()
            ->assertSee('Mitra Uji')->assertSee('Operasional')->assertSee('Cleaning Service')
            ->assertSee('Jumlah Generate Akun')->assertSee('SAC300')->assertSee('123456')->assertSee('Export Excel');
        $this->get(route('admin.user.bulkCreate'))->assertOk()->assertSee('Export Excel')->assertSee('SAC300')->assertDontSee('123456');
    }

    public function test_export_contains_only_generated_logins_and_rejects_other_batches(): void
    {
        $this->post(route('admin.user.bulkStore'), self::FORM)->assertRedirect();
        $this->withoutVite();
        $id = UserGenerationBatch::sole()->id;
        $this->get(route('admin.user.bulkCreate'))->assertOk()->assertSee($id);
        DB::table('kerjasamas')->update(['cleaning_service_capacity' => 4]);
        $this->post(route('admin.user.bulkStore'), self::FORM)->assertRedirect();
        $this->flushSession();
        $this->get(route('admin.user.bulkCreate'))->assertOk()->assertSeeInOrder(['SAC302', 'SAC300']);
        $this->assertDatabaseCount('user_generation_batches', 2);
        $route = route('admin.user.bulkExport');
        $this->post($route, ['batch_id' => (string) \Illuminate\Support\Str::uuid()])->assertNotFound();
        $response = $this->post($route, ['batch_id' => $id]);
        $response->assertOk()->assertDownload('akun-SAC300-SAC301.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'bulk-test');
        try {
            file_put_contents($path, $response->streamedContent());
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame([
                ['Username', 'Password'],
                ['SAC300', '123456'],
                ['SAC301', '123456'],
            ], $sheet->toArray(null, false, false));
        } finally {
            unlink($path);
        }
    }

    public function test_previous_session_is_imported_only_once(): void
    {
        $this->withoutVite();
        $legacy = ['id' => (string) \Illuminate\Support\Str::uuid(), 'accounts' => [['name' => 'SAC888']]];
        $this->withSession(['bulk_accounts' => $legacy])->get(route('admin.user.bulkCreate'))
            ->assertOk()->assertSee('SAC888')->assertSessionMissing('bulk_accounts');
        $this->get(route('admin.user.bulkCreate'))->assertOk()->assertSee('SAC888');
        $this->assertDatabaseCount('user_generation_batches', 1);
    }

    public function test_history_and_exports_are_private_to_the_admin(): void
    {
        $this->withoutVite();
        $this->post(route('admin.user.bulkStore'), self::FORM)->assertRedirect();
        $id = UserGenerationBatch::sole()->id;
        $this->actingAs((new User)->forceFill(['id' => 43, 'role_id' => 2]));
        $this->get(route('admin.user.bulkCreate'))->assertOk()->assertDontSee($id);
        $this->post(route('admin.user.bulkExport'), ['batch_id' => $id])->assertNotFound();
        $this->actingAs((new User)->forceFill(['id' => 42, 'role_id' => 1]));
        $this->post(route('admin.user.bulkExport'), ['batch_id' => $id])->assertForbidden();
    }

    public function test_quota_rejects_whole_batch(): void
    {
        $this->post(route('admin.user.bulkStore'), ['jumlah' => 3] + self::FORM)
            ->assertSessionHasErrors('kerjasama_id');
        $this->assertDatabaseCount('user_generation_batches', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_inputs_are_rejected(): void
    {
        $this->post(route('admin.user.bulkStore'), array_fill_keys(array_keys(self::FORM), 0))
            ->assertSessionHasErrors(array_keys(self::FORM));
        $this->assertDatabaseCount('users', 0);
    }
}
