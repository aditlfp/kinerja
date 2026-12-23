<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class SlipGaji extends Model
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $connection = 'mysql2';
    
    // Payroll is published in a separate database. A calendar date alone is not proof of publication.
    public static function recentPeriod(User $user, Carbon $now): ?string
    {
        try {
            return self::where('user_id', $user->id)
                ->whereIn('bulan_tahun', [$now->format('Y-m'), $now->copy()->subMonthNoOverflow()->format('Y-m')])
                ->whereBetween('created_at', [$now->copy()->subDays(7), $now])
                ->latest('created_at')->value('bulan_tahun');
        } catch (\Illuminate\Database\QueryException $e) {
            // Keep attendance alarms available during a payroll database outage.
            report($e);
            return null;
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class)->latest();
    }
}
