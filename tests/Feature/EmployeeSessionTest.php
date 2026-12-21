<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'database.default' => 'mysql',
            'database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('mysql');
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('password'); $t->integer('role_id');
            $t->integer('status_id'); $t->integer('jabatan_id')->nullable();
            $t->integer('devisi_id')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('jabatans', function (Blueprint $t) {
            $t->id(); $t->string('code_jabatan');
        });
        Schema::create('divisis', function (Blueprint $t) {
            $t->id(); $t->integer('jabatan_id'); $t->string('name');
        });
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
    }

    public function test_employee_token_is_issued_and_revoked(): void
    {
        User::forceCreate(['name'=>'employee', 'password'=>Hash::make('test-password'), 'role_id'=>1, 'status_id'=>1]);
        $token = $this->postJson('/api/mobile/v1/login', ['name'=>'employee','password'=>'test-password'])->assertOk()->json('token');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/mobile/v1/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_employee_can_log_in_with_any_position_and_division(): void
    {
        DB::table('jabatans')->insert(['id' => 10, 'code_jabatan' => 'CO-CS']);
        DB::table('divisis')->insert(['id' => 9, 'jabatan_id' => 10, 'name' => 'LEADER']);
        User::forceCreate(['name' => 'leader-cs',
            'password' => Hash::make('test-password'), 'role_id' => 1,
            'status_id' => 1, 'jabatan_id' => 10, 'devisi_id' => 9]);
        $this->postJson('/api/mobile/v1/login', [
            'name' => 'leader-cs', 'password' => 'test-password',
        ])->assertOk()->assertJsonStructure(['token']);

        DB::table('jabatans')->insert(['id' => 24, 'code_jabatan' => 'DIREKSI']);
        User::forceCreate(['name' => 'other-position',
            'password' => Hash::make('test-password'), 'role_id' => 1,
            'status_id' => 1, 'jabatan_id' => 24, 'devisi_id' => 8]);
        Auth::forgetGuards();
        $this->postJson('/api/mobile/v1/login', [
            'name' => 'other-position', 'password' => 'test-password',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_admin_and_unverified_accounts_cannot_obtain_employee_tokens(): void
    {
        foreach ([[2,1],[1,6]] as [$role,$status]) {
            $name = "account-$role-$status";
            User::forceCreate(['name'=>$name,'password'=>Hash::make('test-password'),'role_id'=>$role,'status_id'=>$status]);
            Auth::forgetGuards();
            $response = $this->postJson('/api/mobile/v1/login',['name'=>$name,'password'=>'test-password'])->assertForbidden();
            $response->assertJsonPath('message', $status === 6
                ? 'Akun belum aktif. Hubungi admin.'
                : 'Peran akun ini belum didukung aplikasi karyawan. Gunakan dashboard web Kinerja.');
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
