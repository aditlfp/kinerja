<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobilePushToken extends Model
{
    protected $fillable = ['user_id', 'installation_id', 'platform', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];
}
