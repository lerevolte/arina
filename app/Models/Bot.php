<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Bot extends Model
{
    protected $fillable = [
        'name', 'user_id', 'system_prompt', 'welcome_message',
        'model', 'temperature', 'max_tokens', 'is_active', 'settings',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'temperature' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (Bot $bot) {
            $bot->uuid = $bot->uuid ?: (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}