<?php

use App\Services\Search\GoalSearchIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Создаёт таблицы поискового индекса и индексирует существующие карточки
     */
    public function up(): void
    {
        Schema::create('goal_search_documents', function (Blueprint $table) {
            $table->foreignId('goal_id')->primary()->constrained('goals')->cascadeOnDelete();
            $table->unsignedBigInteger('board_id')->index();
            $table->unsignedInteger('title_length');
            $table->unsignedInteger('tags_length');
            $table->unsignedInteger('subgoals_length');
            $table->unsignedInteger('description_length');
        });

        Schema::create('goal_search_terms', function (Blueprint $table) {
            $table->foreignId('goal_id')->constrained('goal_search_documents', 'goal_id')->cascadeOnDelete();
            $table->unsignedBigInteger('board_id');
            $term = $table->string('term', 191);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $term->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->unsignedInteger('title');
            $table->unsignedInteger('tags');
            $table->unsignedInteger('subgoals');
            $table->unsignedInteger('description');
            $table->primary(['goal_id', 'term']);
            $table->index(['board_id', 'term']);
        });

        app(GoalSearchIndex::class)->rebuild();
    }

    /**
     * Удаляет таблицы поискового индекса
     */
    public function down(): void
    {
        Schema::dropIfExists('goal_search_terms');
        Schema::dropIfExists('goal_search_documents');
    }
};
