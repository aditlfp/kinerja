<?php

namespace Tests\Feature;

use App\Models\Kerjasama;
use App\Models\PersonOut;
use App\Models\User;
use App\Services\KerjasamaStaffCapacity;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class KerjasamaStaffCapacityTest extends TestCase
{
    private array $mysqlConfig;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mysqlConfig = config('database.connections.mysql');
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        Schema::create('kerjasamas', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        $this->capacityMigration()->up();
        Schema::create('jabatans', function (Blueprint $table): void {
            $table->id();
            $table->string('code_jabatan');
            $table->string('name_jabatan')->nullable();
            $table->string('type_jabatan')->nullable();
            $table->unsignedBigInteger('divisi_id')->nullable();
            $table->unsignedBigInteger('kerjasama_id')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('kerjasama_id');
            $table->unsignedBigInteger('jabatan_id');
            $table->unsignedBigInteger('devisi_id')->default(1);
            $table->unsignedInteger('status_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('person_outs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('status');
            $table->timestamps();
        });
        DB::table('kerjasamas')->insert([
            ['id' => 1, 'cleaning_service_capacity' => 1, 'security_capacity' => 1],
            ['id' => 2, 'cleaning_service_capacity' => null, 'security_capacity' => 0],
        ]);
        DB::table('jabatans')->insert([
            ['id' => 1, 'code_jabatan' => 'OCS'],
            ['id' => 2, 'code_jabatan' => 'SCR'],
            ['id' => 3, 'code_jabatan' => 'CO-CS'],
            ['id' => 4, 'code_jabatan' => 'CO-SCR'],
            ['id' => 5, 'code_jabatan' => 'DRV'],
        ]);
    }

    public function test_full_cleaning_quota_does_not_block_security_or_other_agreements(): void
    {
        $this->employee(1, 1);
        $this->assertFull(fn () => $this->employee(1, 3), 'Cleaning Service');

        $this->employee(1, 2);
        $this->assertFull(fn () => $this->employee(1, 4), 'Security');
        $this->employee(1, 5);
        $this->employee(2, 3);
        $this->employee(2, 3);
        $this->assertFull(fn () => $this->employee(2, 2), 'Security');

        $this->assertSame(5, User::query()->count());
    }

    public function test_offboarded_and_inactive_users_only_consume_quota_when_reactivated(): void
    {
        $former = $this->employee(1, 1);
        $former->delete();
        $inactive = $this->employee(1, 3, 6);
        $active = $this->employee(1, 1);

        $this->assertFull(fn () => $former->restore(), 'Cleaning Service');
        $this->assertFull(fn () => $inactive->update(['status_id' => 1]), 'Cleaning Service');
        $this->assertTrue($former->fresh()->trashed());
        $this->assertEquals(6, $inactive->fresh()->status_id);

        $active->delete();
        $this->assertTrue($former->fresh()->restore());
    }

    public function test_existing_members_can_edit_details_but_moves_to_full_groups_fail(): void
    {
        $cleaner = $this->employee(1, 1);
        $cleaner->update(['jabatan_id' => 3]);
        $this->assertEquals(3, $cleaner->fresh()->jabatan_id);

        $outside = $this->employee(2, 1);
        $this->assertFull(fn () => $outside->update(['kerjasama_id' => 1]), 'Cleaning Service');
        $guard = $this->employee(1, 2);
        $this->assertFull(fn () => $cleaner->update(['jabatan_id' => 4]), 'Security');
        $guard->update(['name' => 'Nama diperbarui']);
        $this->assertSame('Nama diperbarui', $guard->fresh()->name);
    }

    public function test_person_out_status_change_and_deletion_cannot_restore_into_full_quota(): void
    {
        $former = $this->employee(1, 2);
        $former->delete();
        $this->employee(1, 2);
        $record = PersonOut::create(['user_id' => $former->id, 'status' => 'Di Ajukan']);

        $this->withoutMiddleware()->patchJson(route('api-person-out-status', $record), [
            'status' => 'Di Tolak',
        ])->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertFull(fn () => $record->delete(), 'Security');
        $this->assertTrue($former->fresh()->trashed());
        $this->assertSame('Di Ajukan', $record->fresh()->status);
    }

    public function test_failed_person_out_write_rolls_back_the_employee_restore(): void
    {
        $former = $this->employee(1, 2);
        $former->delete();
        $record = PersonOut::create(['user_id' => $former->id, 'status' => 'Di Ajukan']);
        DB::unprepared("CREATE TRIGGER reject_status BEFORE UPDATE ON person_outs BEGIN SELECT RAISE(ABORT, 'cannot save'); END");

        try {
            $record->update(['status' => 'Di Tolak']);
            $this->fail('Expected the PersonOut write to fail.');
        } catch (QueryException) {
            $this->assertTrue($former->fresh()->trashed());
            $this->assertSame('Di Ajukan', $record->fresh()->status);
        }
    }

    public function test_capacity_fields_can_be_saved_on_the_agreement(): void
    {
        $agreement = Kerjasama::findOrFail(1);
        $agreement->update(['cleaning_service_capacity' => null, 'security_capacity' => 0]);
        $this->assertNull($agreement->fresh()->cleaning_service_capacity);
        $this->assertEquals(0, $agreement->fresh()->security_capacity);
    }

    public function test_bulk_move_rolls_back_when_the_destination_has_only_one_slot(): void
    {
        $this->employee(2, 1);
        $this->employee(2, 1);

        $this->withoutMiddleware()->postJson(route('admin.user.mass-update'), [
            'devisi' => 1, 'field' => 'kerjasama_id', 'old_value' => 2, 'new_value' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('kerjasama_id');

        $this->assertSame(2, User::where('kerjasama_id', 2)->count());
        $this->assertSame(0, User::where('kerjasama_id', 1)->count());
    }

    public function test_mass_update_rejects_noncanonical_field_names(): void
    {
        $this->withoutMiddleware()->postJson(route('admin.user.mass-update'), [
            'devisi' => 1, 'field' => 'JABATAN_ID', 'old_value' => 5, 'new_value' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('field');
    }

    public function test_bulk_update_rejects_fractional_job_ids_before_the_database_can_round_them(): void
    {
        $employee = $this->employee(1, 5);
        $this->withoutMiddleware()->postJson(route('admin.user.mass-update'), [
            'devisi' => 1, 'field' => 'jabatan_id', 'old_value' => 5, 'new_value' => '1.6',
        ])->assertUnprocessable()->assertJsonValidationErrors('new_value');
        $this->assertEquals(5, $employee->fresh()->jabatan_id);
    }

    public function test_occupancy_and_placement_use_the_same_exact_job_codes(): void
    {
        DB::table('jabatans')->insert([
            ['id' => 6, 'code_jabatan' => 'ÓCS'],
            ['id' => 7, 'code_jabatan' => ' ocs '],
        ]);
        $this->employee(1, 6);
        $this->employee(1, 7);
        $this->assertFull(fn () => $this->employee(1, 1), 'Cleaning Service');
    }

    public function test_editing_an_assigned_job_cannot_reclassify_existing_employees(): void
    {
        $this->employee(1, 1);
        $this->employee(1, 5);

        $this->withoutMiddleware()->putJson(route('admin.jabatan.update', 5), [
            'code_jabatan' => 'OCS', 'name_jabatan' => 'Operator',
        ])->assertUnprocessable()->assertJsonValidationErrors('code_jabatan');

        $this->assertSame('DRV', DB::table('jabatans')->where('id', 5)->value('code_jabatan'));
    }

    public function test_update_rejects_negative_and_fractional_capacities(): void
    {
        $this->withoutMiddleware()->putJson(route('admin.kerjasama.update', 1), [
            'cleaning_service_capacity' => -1, 'security_capacity' => '1.5',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cleaning_service_capacity', 'security_capacity']);
    }

    public function test_capacity_is_enforced_on_schemas_without_an_account_status_column(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('status_id'));
        User::create(['kerjasama_id' => 1, 'jabatan_id' => 1]);
        $this->assertFull(fn () => User::create(['kerjasama_id' => 1, 'jabatan_id' => 1]), 'Cleaning Service');
    }

    public function test_rollback_drops_only_the_capacity_columns(): void
    {
        $this->capacityMigration()->down();
        $this->assertFalse(Schema::hasColumn('kerjasamas', 'cleaning_service_capacity'));
        $this->assertFalse(Schema::hasColumn('kerjasamas', 'security_capacity'));
        $this->assertSame(2, DB::table('kerjasamas')->count());
    }

    public function test_mysql_quota_lock_blocks_another_connection_and_releases_on_error(): void
    {
        if (($this->mysqlConfig['database'] ?? null) !== 'kinerja_test'
            || !in_array($this->mysqlConfig['host'] ?? null, ['127.0.0.1', 'localhost'], true)) {
            $this->markTestSkipped('Local MySQL test database not configured.');
        }
        config(['database.connections.quota_first' => $this->mysqlConfig, 'database.connections.quota_second' => $this->mysqlConfig]);
        $first = DB::connection('quota_first');
        $second = DB::connection('quota_second');
        try {
            $first->getPdo();
            $second->getPdo();
        } catch (\PDOException) {
            $this->markTestSkipped('Local MySQL test database not reachable.');
        }
        $lock = 'staff-quota:'.substr(hash('sha256', $first->getDatabaseName()), 0, 48);

        try {
            app(KerjasamaStaffCapacity::class)->synchronized($first, function () use ($first, $second, $lock): void {
                $this->assertSame(1, (int) $first->selectOne('SELECT GET_LOCK(?, 0) AS result', [$lock], false)->result);
                $first->selectOne('SELECT RELEASE_LOCK(?)', [$lock], false);
                $this->assertSame(0, (int) $second->selectOne('SELECT GET_LOCK(?, 0) AS result', [$lock], false)->result);
                throw ValidationException::withMessages(['kerjasama_id' => 'Kuota penuh.']);
            });
            $this->fail('Expected the validation exception to propagate.');
        } catch (ValidationException) {
            $this->assertNull($second->selectOne('SELECT IS_USED_LOCK(?) AS owner', [$lock], false)->owner);
        } finally {
            DB::disconnect('quota_first');
            DB::disconnect('quota_second');
        }
    }

    private function capacityMigration(): \Illuminate\Database\Migrations\Migration
    {
        return require database_path('migrations/2026_12_28_000002_add_staff_capacities_to_kerjasamas_table.php');
    }

    private function employee(int $agreement, int $position, ?int $status = null): User
    {
        return User::create(['kerjasama_id' => $agreement, 'jabatan_id' => $position, 'status_id' => $status]);
    }

    private function assertFull(callable $change, string $category): void
    {
        try {
            $change();
            $this->fail('Expected the staffing quota to reject the change.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($category, $exception->getMessage());
        }
    }
}
