<?php

namespace Tests\Feature;

use App\Models\Jabatan;
use App\Models\User;
use App\Services\DashboardMenus;
use Tests\TestCase;

class EmployeeMenuTest extends TestCase
{
    public function test_active_employees_are_eligible_regardless_of_position_or_division(): void
    {
        $user = new User;
        $user->forceFill(['role_id' => 1, 'status_id' => null,
            'jabatan_id' => 10, 'devisi_id' => 9]);
        $user->setRelation('jabatan', (new Jabatan)->forceFill(['code_jabatan' => 'CO-CS']));

        $this->assertTrue(\App\Http\Middleware\EmployeeMenu::eligible($user));
        $user->devisi_id = 8;
        $this->assertTrue(\App\Http\Middleware\EmployeeMenu::eligible($user));
        $user->jabatan_id = 24;
        $user->setRelation('jabatan', (new Jabatan)->forceFill(['code_jabatan' => 'DIREKSI']));
        $this->assertTrue(\App\Http\Middleware\EmployeeMenu::eligible($user));
        $user->role_id = 2;
        $this->assertFalse(\App\Http\Middleware\EmployeeMenu::eligible($user));
        $user->role_id = 1;
        $user->status_id = 6;
        $this->assertFalse(\App\Http\Middleware\EmployeeMenu::eligible($user));
    }

    public function test_leader_cs_extra_menus_match_web_dashboard(): void
    {
        $user = new User;
        $user->forceFill(['id' => 39, 'role_id' => 1, 'status_id' => null,
            'jabatan_id' => 10, 'devisi_id' => 9, 'kerjasama_id' => 3]);
        $user->setRelation('jabatan', (new Jabatan)->forceFill(['code_jabatan' => 'CO-CS']));
        $keys = (new DashboardMenus)->forUser($user)['dashboardAddMenus']->pluck('key')->all();
        $this->assertSame([
            'data-karyawan-leader', 'data-absensi-leader', 'data-izin-leader',
            'data-absen-sholat-leader', 'data-rating-leader',
            'data-checklist-leader', 'data-slip-leader', 'alquran',
        ], $keys);
    }

    public function test_internal_and_external_employee_menus_follow_the_web_rules(): void
    {
        $user = new User;
        $user->forceFill(['id'=>101, 'role_id'=>1, 'kerjasama_id'=>9, 'jabatan_id'=>8]);
        $user->setRelation('jabatan', (new Jabatan)->forceFill(['code_jabatan'=>'CS']));
        $menus = new DashboardMenus;
        $external = $menus->forUser($user)['dashboardMenus']->pluck('key')->all();
        $this->assertSame(['kehadiran','izin','rating','laporan','kontrak'], $external);
        $user->kerjasama_id = 1;
        $internal = $menus->forUser($user)['dashboardMenus']->pluck('key')->all();
        $this->assertSame(['kehadiran','izin','kinerja','rating','laporan','kontrak','sppd'], $internal);
    }
}
