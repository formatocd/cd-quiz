<?php

namespace App\Models;

use App\Domain\Quiz\Enums\QuizStatus;
use App\Domain\Quiz\Enums\QuizVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'cover_image_path',
        'status',
        'visibility',
        'default_time',
        'default_clue_time',
        'default_question_count',
        'randomize_questions',
        'show_question_on_mobile',
        'streak_enabled',
    ];

    protected function casts(): array
    {
        return [
            'default_time' => 'integer',
            'default_clue_time' => 'integer',
            'default_question_count' => 'integer',
            'randomize_questions' => 'boolean',
            'show_question_on_mobile' => 'boolean',
            'streak_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('order');
    }

    public function isPublished(): bool
    {
        return $this->status === QuizStatus::Published->value;
    }

    public function isPublic(): bool
    {
        return $this->visibility === QuizVisibility::Public->value;
    }

    public function hasLocalMedia(): bool
    {
        if (filled($this->cover_image_path)) {
            return true;
        }

        $this->loadMissing('questions.clues');

        foreach ($this->questions as $question) {
            if ($question->hasLocalMedia()) {
                return true;
            }

            foreach ($question->clues as $clue) {
                if ($clue->hasLocalMedia()) {
                    return true;
                }
            }
        }

        return false;
    }
}
