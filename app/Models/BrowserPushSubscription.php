<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrowserPushSubscription extends Model
{
    protected $fillable = ['user_id', 'endpoint_hash', 'subscription'];

    protected $casts = ['subscription' => 'encrypted:array'];

    protected $hidden = ['subscription', 'endpoint_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
