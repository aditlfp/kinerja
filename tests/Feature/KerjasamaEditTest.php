<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\UpdateAbsenTelat;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KerjasamaEditTest extends TestCase
{
    private const INPUT = [
        'client_id' => '1', 'value' => '99999999999', 'experied' => '2026-01-01',
        'approve1' => 'SUPERVISOR', 'approve2' => 'LEADER', 'approve3' => 'Admin',
        'cleaning_service_capacity' => '', 'security_capacity' => '0',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([Authenticate::class, AdminMiddleware::class, UpdateAbsenTelat::class]);
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::purge('mysql');
        DB::statement('CREATE TABLE clients (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO clients VALUES (1),(2),(3)');
        DB::statement('CREATE TABLE kerjasamas (id INTEGER PRIMARY KEY, client_id INTEGER UNIQUE,
            value TEXT, experied TEXT, approve1 TEXT, approve2 TEXT, approve3 TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('INSERT INTO kerjasamas (id,client_id) VALUES (11,1),(12,2)');
        (require database_path('migrations/2026_12_28_000002_add_staff_capacities_to_kerjasamas_table.php'))->up();
    }

    public function test_edit_keeps_current_client_and_distinguishes_blank_from_zero(): void
    {
        $this->put('/kerjasama/11', self::INPUT)->assertRedirect(route('admin.kerjasama.index'))
            ->assertSessionHasNoErrors()->assertSessionHas('toast.type', 'success');
        $this->assertDatabaseHas('kerjasamas', ['id' => 11, 'client_id' => 1, 'value' => '99999999999',
            'cleaning_service_capacity' => null, 'security_capacity' => 0]);
        $this->put('/kerjasama/11', ['client_id' => '3'] + self::INPUT)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('kerjasamas', ['id' => 11, 'client_id' => 3]);
    }

    public function test_edit_and_create_reject_a_client_used_by_another_agreement(): void
    {
        $this->put('/kerjasama/11', ['client_id' => '2'] + self::INPUT)
            ->assertSessionHasErrors('client_id')->assertSessionHasInput('value', self::INPUT['value']);
        $this->post('/kerjasama', self::INPUT)->assertSessionHasErrors('client_id');
        $this->assertDatabaseHas('kerjasamas', ['id' => 11, 'client_id' => 1]);
        $this->assertDatabaseCount('kerjasamas', 2);
    }

    public function test_missing_capacity_column_is_not_reported_as_duplicate(): void
    {
        DB::statement('ALTER TABLE kerjasamas DROP COLUMN security_capacity');
        $this->put('/kerjasama/11', self::INPUT)->assertSessionHas('toast.type', 'error')
            ->assertSessionHas('toast.message', 'Kerja sama gagal disimpan. Silakan coba lagi atau hubungi admin.')
            ->assertSessionHasInput('value', self::INPUT['value']);
    }
}
