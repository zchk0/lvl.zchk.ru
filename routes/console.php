<?php

use App\Services\Search\GoalSearchIndex;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('search:reindex', function (GoalSearchIndex $index) {
    $index->rebuild();
    $this->info('Поисковый индекс обновлён.');
})->purpose('Обновить поисковый индекс карточек всех досок');
