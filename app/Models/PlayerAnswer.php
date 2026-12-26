<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlayerAnswer extends Model
{
    protected $fillable = [
        'game_session_id',
        'session_player_id',
        'session_question_id',
        'selected_option_ids',
        'text_answer',
        'normalized_text',
        'clue_index_at_submit',
        'elapsed_ms',
        'is_correct',
        'evaluated_by',
        'points_base',
        'points_streak',
    ];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'clue_index_at_submit' => 'integer',
            'elapsed_ms' => 'integer',
            'is_correct' => 'boolean',
            'points_base' => 'integer',
            'points_streak' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GameSession::class, 'game_session_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(SessionPlayer::class, 'session_player_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(GameSessionQuestion::class, 'session_question_id');
    }
}
