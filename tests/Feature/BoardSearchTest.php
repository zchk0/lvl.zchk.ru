<?php

namespace Tests\Feature;

use App\Livewire\GoalsBoard;
use App\Models\Board;
use App\Models\Goal;
use App\Services\Search\Bm25Search;
use App\Services\Search\SearchQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BoardSearchTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    /**
     * Выбирает тестовую доску и сохраняет её идентификатор в сессии
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->board = Board::firstOrFail();
        $this->withSession(['board_id' => $this->board->id]);
    }

    /**
     * Проверяет поиск по префиксу, ранжирование и восстановление ручного порядка
     */
    public function test_relevance_with_partial_last_word_and_manual_order_after_clearing(): void
    {
        $partial = $this->goal('Ошибка сервера');
        $both = $this->goal('Оплата VPN — ошибка');
        $this->goal('Ошибаться');
        $this->goal('Неоплаченный заказ');

        Livewire::test(GoalsBoard::class)
            ->set('search', 'оШиБкА ОПЛ')
            ->assertViewHas('mediumGoals', fn($goals) => $goals->modelKeys() === [$both->id, $partial->id])
            ->assertSee('>Опл</mark>ата', false)
            ->assertSee('>ошибка</mark>', false)
            ->set('search', 'опл ')
            ->assertSee('По вашему запросу ничего не найдено.')
            ->set('search', '')
            ->assertViewHas('mediumGoals', fn($goals) => $goals->first()->id === $partial->id && $goals->count() === 4)
            ->assertDontSee('<mark', false);
    }

    /**
     * Проверяет нормализацию и безопасную подсветку с сохранением исходного написания
     */
    public function test_normalization_and_safe_highlighting_preserve_original_spelling(): void
    {
        $this->goal('Ёлка <b>тест</b>', [
            'author_name' => 'елочка',
            'description_format' => 'html',
            'description' => '<a href="secret">Елки &amp; &lt;img&gt;</a>',
            'subgoals' => [['title' => 'Повесить Ёлочные шары']],
        ]);
        Livewire::test(GoalsBoard::class)
            ->set('search', 'ел')
            ->assertSee('>Ёл</mark>ка &lt;b&gt;', false)
            ->assertSee('>ел</mark>очка', false)
            ->assertSee('>Ел</mark>ки &amp; &lt;img&gt;', false)
            ->assertSee('>Ёл</mark>очные', false)
            ->assertDontSee('<b>тест</b>', false)
            ->set('search', 'ЁЛОЧК')
            ->assertSee('>елочк</mark>а', false)
            ->set('search', 'secret')
            ->assertViewHas('mediumGoals', fn($goals) => $goals->isEmpty());
    }

    /**
     * Проверяет влияние частоты слова, длины текста и веса поля на оценку BM25
     */
    public function test_bm25_saturation_length_and_field_weights(): void
    {
        $short = $this->goal('VPN');
        $long = $this->goal('VPN для тестового подключения');
        $body = $this->goal('Другое', ['description' => 'VPN VPN']);
        $scores = $this->scores('vpn');
        $this->assertGreaterThan($scores[$long->id], $scores[$short->id]);
        $this->assertGreaterThan($scores[$body->id], $scores[$short->id]);
        $this->assertEqualsWithDelta(log(1 + 0.5 / 3.5) * 2 * 2.2 / 3.2, $scores[$body->id], 0.00001);
    }

    /**
     * Проверяет объединение вариантов префикса и независимость оценок разных досок
     */
    public function test_prefix_variants_count_as_one_term_and_other_boards_do_not_change_scores(): void
    {
        $goal = $this->goal('Оплата оплаты');
        $this->goal('Заказ');
        $scores = $this->scores('ОПЛ');
        $norm = 1.2 * (0.25 + 0.75 * 2 / 1.5);
        $this->assertEqualsWithDelta(3 * log(2) * 2 * 2.2 / (2 + $norm), $scores[$goal->id], 0.00001);

        $other = Board::create(['name' => 'Other', 'pin_code' => '9876']);
        $other->goals()->create(['title' => 'оплачено']);
        $this->assertSame($scores, $this->scores('опл'));
    }

    /**
     * Проверяет актуальность индекса после изменения, удаления и переиндексации карточек
     */
    public function test_updates_deletions_and_rebuild_do_not_leave_stale_matches(): void
    {
        $goal = $this->goal('First');
        $goal->update(['title' => 'Next', 'description' => '**Лёд**', 'description_format' => 'markdown']);
        $this->assertSame([], $this->scores('first'));
        $this->assertSame([$goal->id], array_keys($this->scores('лед')));
        DB::table('goal_search_documents')->delete();
        $this->artisan('search:reindex')->assertSuccessful();
        $this->assertSame([$goal->id], array_keys($this->scores('next')));
        Goal::whereKey($goal->id)->delete();
        $this->assertDatabaseCount('goal_search_terms', 0);
        $this->assertDatabaseCount('goal_search_documents', 0);
    }

    /**
     * Создаёт тестовую карточку на текущей доске
     */
    private function goal(string $title, array $fields = []): Goal
    {
        return $this->board->goals()->create(['title' => $title, ...$fields]);
    }

    /**
     * Возвращает оценки релевантности тестовых карточек по запросу
     */
    private function scores(string $input): array
    {
        return app(Bm25Search::class)->scores($this->board->id, new SearchQuery($input));
    }
}
