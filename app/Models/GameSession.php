<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameSession extends Model
{
    protected $fillable = [
        'quiz_id',
        'quiz_title_snapshot',
        'host_user_id',
        'pin',
        'stage_token_hash',
        'status',
        'screen_mode',
        'offline_mode',
        'question_count',
        'randomize_questions',
        'show_question_on_mobile',
        'streak_enabled',
        'phase',
        'current_question_index',
        'current_clue_index',
        'phase_started_at',
        'phase_duration_ms',
        'phase_version',
        'live_version',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'offline_mode' => 'boolean',
            'question_count' => 'integer',
            'randomize_questions' => 'boolean',
            'show_question_on_mobile' => 'boolean',
            'streak_enabled' => 'boolean',
            'current_question_index' => 'integer',
            'current_clue_index' => 'integer',
            'phase_started_at' => 'datetime',
            'phase_duration_ms' => 'integer',
            'phase_version' => 'integer',
            'live_version' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(GameSessionQuestion::class)->orderBy('order');
    }

    public function players(): HasMany
    {
        return $this->hasMany(SessionPlayer::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(PlayerAnswer::class);
    }

    public function currentQuestion(): ?GameSessionQuestion
    {
        return $this->questions()->where('order', $this->current_question_index)->first();
    }
}
