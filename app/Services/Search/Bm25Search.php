<?php

namespace App\Services\Search;

use Illuminate\Support\Facades\DB;

final class Bm25Search
{
    private const K1 = 1.2;
    private const B = 0.75;

    /**
     * Рассчитывает релевантность карточек одной доски по формуле BM25
     *
     * @return array<int, float> Оценки по идентификаторам карточек
     */
    public function scores(int $boardId, SearchQuery $query): array
    {
        if (! $query->exact && $query->prefix === null) {
            return [];
        }

        $stats = DB::table('goal_search_documents')->where('board_id', $boardId)
            ->selectRaw('COUNT(*) AS total');
        foreach (GoalSearchIndex::WEIGHTS as $field => $weight) {
            $stats->selectRaw("AVG(NULLIF({$field}_length, 0)) AS {$field}_avg");
        }
        $averages = $stats->first();

        $rows = DB::table('goal_search_terms as t')
            ->join('goal_search_documents as d', 'd.goal_id', '=', 't.goal_id')
            ->where('t.board_id', $boardId)
            ->where(function ($terms) use ($query) {
                $terms->whereIn('t.term', $query->exact);
                if ($query->prefix !== null) {
                    $terms->orWhere('t.term', 'like', $query->prefix . '%');
                }
            })
            ->select(
                't.*',
                'd.title_length',
                'd.tags_length',
                'd.description_length',
                'd.subgoals_length'
            )
            ->cursor();

        // Объединяем варианты последнего слова по префиксу и считаем каждую карточку один раз,
        // чтобы редкие варианты не завышали вес префикса
        $matches = [];
        foreach ($rows as $row) {
            $term = in_array($row->term, $query->exact, true) ? $row->term : $query->prefix;
            if (isset($matches[$term][$row->goal_id])) {
                foreach (GoalSearchIndex::WEIGHTS as $field => $weight) {
                    $matches[$term][$row->goal_id]->$field += $row->$field;
                }
            } else {
                $matches[$term][$row->goal_id] = $row;
            }
        }

        $scores = [];
        foreach ($matches as $documents) {
            $df = count($documents);
            $idf = log(1 + ($averages->total - $df + 0.5) / ($df + 0.5));
            foreach ($documents as $id => $row) {
                $scores[$id] ??= 0.0;
                foreach (GoalSearchIndex::WEIGHTS as $field => $weight) {
                    $tf = $row->$field;
                    if (! $tf) {
                        continue;
                    }
                    $relativeLength = $row->{$field . '_length'} / max(1, $averages->{$field . '_avg'});
                    $norm = self::K1 * (1 - self::B + self::B * $relativeLength);
                    $scores[$id] += $weight * $idf * $tf * (self::K1 + 1) / ($tf + $norm);
                }
            }
        }

        return $scores;
    }
}
