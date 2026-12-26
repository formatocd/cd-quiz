<?php

namespace App\Models;

use App\Domain\Quiz\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionClue extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'question_id',
        'order',
        'text',
        'media_type',
        'media_path',
        'media_start',
        'media_end',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'media_start' => 'integer',
            'media_end' => 'integer',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function hasLocalMedia(): bool
    {
        return in_array($this->media_type, [MediaType::Image->value, MediaType::Audio->value, MediaType::Video->value], true)
            && filled($this->media_path);
    }
}
