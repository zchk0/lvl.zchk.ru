<?php

namespace App\Models;

use App\Services\Search\GoalSearchIndex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Goal extends Model
{
    public const DESCRIPTION_FORMATS = ['raw', 'markdown', 'html'];

    /**
     * Регистрирует обновление поискового индекса при сохранении карточки
     */
    protected static function booted(): void
    {
        static::saved(function (Goal $goal) {
            if ($goal->wasRecentlyCreated || $goal->wasChanged([
                'board_id',
                'title',
                'description',
                'description_format',
                'author_name',
                'subgoals',
            ])) {
                app(GoalSearchIndex::class)->refresh($goal->id);
            }
        });
    }

    protected $fillable = [
        'board_id',
        'title',
        'description',
        'description_format',
        'subgoals',
        'url',
        'author_name',
        'target_amount',
        'saved_amount',
        'priority',
        'is_completed',
        'is_public',
        'public_token',
        'position',
    ];

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    protected $casts = [
        'subgoals' => 'array',
        'is_completed' => 'boolean',
        'is_public' => 'boolean',
        'priority' => 'integer',
        'position' => 'integer',
    ];

    public static function parseAuthorTags(?string $value): array
    {
        $tags = [];

        foreach (preg_split('/[,;\r\n]+/u', $value ?? '') ?: [] as $tag) {
            $tag = trim((string) preg_replace('/\s+/u', ' ', $tag));

            if ($tag !== '') {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }

        return array_values($tags);
    }

    public function getAuthorTagsAttribute(): array
    {
        return self::parseAuthorTags($this->author_name);
    }

    // Акцессор прогресса в процентах
    public function getProgressPercentAttribute(): int
    {
        if ($this->target_amount <= 0) {
            return 0;
        }

        $percent = ($this->saved_amount / $this->target_amount) * 100;

        return (int) min(100, max(0, round($percent)));
    }

    public function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            1 => 'Высокий приоритет',
            2 => 'Средний приоритет',
            3 => 'Низкий приоритет',
            4 => 'Архив',
            default => 'Без приоритета',
        };
    }
}
