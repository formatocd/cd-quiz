<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameSessionQuestion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'game_session_id',
        'original_question_id',
        'order',
        'type',
        'prompt',
        'time_limit',
        'clues_mode',
        'auto_eval_enabled',
        'accepted_answers',
        'answer_text',
        'answer_image_url',
        'media_json',
        'options_json',
        'clues_json',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'time_limit' => 'integer',
            'auto_eval_enabled' => 'boolean',
            'accepted_answers' => 'array',
            'media_json' => 'array',
            'options_json' => 'array',
            'clues_json' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GameSession::class, 'game_session_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(PlayerAnswer::class, 'session_question_id');
    }
}
