<?php

namespace App\Services\Search;

use App\Models\Goal;
use Illuminate\Support\Facades\DB;

/**
 * Хранит длины полей карточек и частоты слов для ранжирования по BM25
 */
final class GoalSearchIndex
{
    /** @var array<string, int|float> Веса полей при расчёте релевантности */
    public const WEIGHTS = [
        'title' => 3,
        'tags' => 2,
        'subgoals' => 1.5,
        'description' => 1
    ];

    /**
     * Переиндексирует карточки всех досок, загружая их идентификаторы порциями
     */
    public function rebuild(): void
    {
        foreach (Goal::select('id')->lazyById(500) as $goal) {
            $this->refresh($goal->id);
        }
    }

    /**
     * Заменяет индекс карточки в одной транзакции
     * Для карточки без доски удаляет прежние записи из индекса
     *
     * @param int $id Идентификатор карточки
     */
    public function refresh(int $id): void
    {
        DB::transaction(function () use ($id) {
            // Блокировка защищает от одновременного изменения карточки при переиндексации
            /** @var Goal|null $goal */
            $goal = Goal::lockForUpdate()->find($id);
            if (! $goal) {
                return;
            }

            DB::table('goal_search_documents')
                ->where('goal_id', $id)
                ->delete();
            if (! $goal->board_id) {
                return;
            }

            /** @var array $fields */
            $fields = [
                'title' => $goal->title,
                'tags' => implode(' ', $goal->author_tags),
                'subgoals' => SearchText::subgoals($goal),
                'description' => SearchText::description($goal),
            ];
            $document = ['goal_id' => $id, 'board_id' => $goal->board_id];
            /**
             * Частоты нормализованных слов по полям карточки
             * PHP преобразует целочисленные строковые ключи в int
             * @var array $terms
             */
            $terms = [];
            $empty = array_fill_keys(array_keys(self::WEIGHTS), 0);
            foreach ($fields as $field => $text) {
                $words = SearchText::words($text);
                $document[$field . '_length'] = count($words);
                foreach ($words as $word) {
                    $word = mb_substr($word, 0, SearchText::TERM_LENGTH);
                    $terms[$word] ??= [
                        'goal_id' => $id,
                        'board_id' => $goal->board_id,
                        'term' => $word
                    ] + $empty;
                    $terms[$word][$field]++;
                }
            }

            DB::table('goal_search_documents')->insert($document);
            foreach (array_chunk($terms, 100) as $batch) {
                DB::table('goal_search_terms')->insert($batch);
            }
        });
    }
}
