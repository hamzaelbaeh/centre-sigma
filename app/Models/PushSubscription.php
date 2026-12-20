<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'user_agent', 'last_ok_at'];

    protected $casts = ['last_ok_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
