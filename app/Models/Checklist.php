<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Checklist extends Model
{
    use HasFactory;

    public static function team(User $leader): array
    {
        $position = $leader->jabatan?->code_jabatan === 'SPV-W' ? (int) $leader->jabatan_id : 20;
        abort_unless($leader->kerjasama_id && \App\Services\SpvwTeam::positions($position), 403);
        return ['kerjasama_id' => $leader->kerjasama_id, 'supervisor_position_id' => $position];
    }
    
    protected $fillable = [
        'area',
        'sub_area',
        'kerjasama_id',
        'supervisor_position_id',
        'tingkat_bersih',
    ];
    
}
