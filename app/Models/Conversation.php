<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Conversation extends Model
{
    protected $fillable = [
        'bot_id', 'channel_id', 'external_chat_id',
        'client_name', 'client_email', 'client_meta',
        'status', 'operator_id',
    ];

    protected $casts = [
        'client_meta' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Conversation $conv) {
            $conv->uuid = $conv->uuid ?: (string) Str::uuid();
        });
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}