<?php

namespace App\Models;

use App\Domain\Quiz\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    protected $fillable = [
        'quiz_id',
        'order',
        'type',
        'prompt',
        'time_limit',
        'clues_mode',
        'auto_eval_enabled',
        'accepted_answers',
        'answer_text',
        'answer_image_path',
        'media_type',
        'media_path',
        'media_start',
        'media_end',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'time_limit' => 'integer',
            'auto_eval_enabled' => 'boolean',
            'accepted_answers' => 'array',
            'media_start' => 'integer',
            'media_end' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('label');
    }

    public function clues(): HasMany
    {
        return $this->hasMany(QuestionClue::class)->orderBy('order');
    }

    public function hasLocalMedia(): bool
    {
        if (filled($this->answer_image_path)) {
            return true;
        }

        return in_array($this->media_type, [MediaType::Image->value, MediaType::Audio->value, MediaType::Video->value], true)
            && filled($this->media_path);
    }

    public function usesYoutube(): bool
    {
        if ($this->media_type === MediaType::Youtube->value && filled($this->media_path)) {
            return true;
        }

        $this->loadMissing('clues');

        return $this->clues->contains(fn (QuestionClue $clue) => $clue->media_type === MediaType::Youtube->value && filled($clue->media_path));
    }
}
