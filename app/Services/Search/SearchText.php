<?php

namespace App\Services\Search;

use App\Models\Goal;
use Illuminate\Support\Str;

final class SearchText
{
    public const TERM_LENGTH = 191;

    /**
     * Приводит текст к нижнему регистру и заменяет «ё» на «е»
     */
    public static function normalize(string $text): string
    {
        return str_replace('ё', 'е', mb_strtolower($text));
    }

    /**
     * Разбивает нормализованный текст на слова и числа
     */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', self::normalize($text), $matches);

        return $matches[0];
    }

    /**
     * Извлекает текст описания с учётом формата карточки
     */
    public static function description(Goal $goal): string
    {
        $text = (string) $goal->description;
        if ($goal->description_format === 'markdown') {
            $text = Str::markdown($text);
        }
        if (in_array($goal->description_format, ['markdown', 'html'], true)) {
            $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', $text);
            $text = preg_replace('~</?(?:p|br|div|li|h[1-6]|td|th|hr|pre|section)\b[^>]*>~i', ' ', $text);
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Объединяет названия подзадач для индексации и подсветки
     */
    public static function subgoals(Goal $goal): string
    {
        return implode(' · ', array_column($goal->subgoals ?? [], 'title'));
    }
}
