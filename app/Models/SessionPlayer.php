<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionPlayer extends Model
{
    protected $fillable = [
        'game_session_id',
        'nickname',
        'nickname_normalized',
        'reconnect_token_hash',
        'score',
        'current_streak',
        'is_banned',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'current_streak' => 'integer',
            'is_banned' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GameSession::class, 'game_session_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(PlayerAnswer::class);
    }
}
