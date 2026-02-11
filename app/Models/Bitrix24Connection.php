<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bitrix24Connection extends Model
{
    protected $fillable = [
        'user_id', 'domain', 'member_id',
        'access_token', 'refresh_token', 'token_expires_at',
        'app_info',
    ];

    protected $casts = [
        'app_info' => 'array',
        'token_expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isTokenExpired(): bool
    {
        return $this->token_expires_at->isPast();
    }
}