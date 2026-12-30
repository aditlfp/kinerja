<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UserGenerationBatch extends Model
{
    use HasUuids;

    protected $connection = 'mysql';

    protected $fillable = ['id', 'created_by', 'mitra', 'divisi', 'jabatan', 'accounts'];

    protected $casts = ['accounts' => 'array'];
}
