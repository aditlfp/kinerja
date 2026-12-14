<?php

namespace App\Http\Middleware;

use App\Models\Kontrak;
use App\Models\User;
use App\Services\DashboardMenus;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class EmployeeMenu
{
    public static function leaderCs(User $user): bool
    {
        $code = $user->jabatan?->code_jabatan ?? $user->divisi?->jabatan?->code_jabatan;
        return (int) $user->role_id === 1 && (int) $user->status_id !== 6
            && (int) $user->jabatan_id === 10 && (int) $user->devisi_id === 9
            && $code === 'CO-CS';
    }

    public static function eligible(User $user): bool
    {
        $code = $user->jabatan?->code_jabatan ?? $user->divisi?->jabatan?->code_jabatan;
        $leaderCs = self::leaderCs($user);

        return (int) $user->role_id === 1 && (int) $user->status_id !== 6
            && !in_array((int) $user->jabatan_id, [3, 4, 14, 24], true)
            && ($leaderCs || !in_array($code,
                ['DIREKSI', 'MITRA', 'LEADER', 'CO-CS', 'CO-SCR', 'SPV-W'], true));
    }

    public function handle(Request $request, Closure $next, ?string $menu = null)
    {
        $user = $request->user();
        abort_unless($user && $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan('employee') && self::eligible($user), 403, 'Akses hanya untuk akun karyawan biasa.');
        if ($menu !== null) {
            $contract = Kontrak::where('nama_pk_kda', $user->nama_lengkap)->latest()->first();
            $context = app(DashboardMenus::class)->forUser($user, $contract);
            $item = $context['dashboardMenus']->firstWhere('key', $menu);
            abort_unless($item && !($item['disabled'] ?? false), 403, 'Menu tidak tersedia untuk akun ini.');
        }
        return $next($request);
    }
}
