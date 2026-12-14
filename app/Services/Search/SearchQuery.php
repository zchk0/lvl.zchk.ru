<?php

namespace App\Services\Search;

use Illuminate\Support\HtmlString;

final class SearchQuery
{
    public readonly array $exact;
    public readonly ?string $prefix;
    private readonly ?string $pattern;

    /**
     * Разбирает запрос на полные слова и префикс последнего слова
     */
    public function __construct(string $input)
    {
        $words = SearchText::words($input);
        $prefix = preg_match('/[\p{L}\p{N}]\z/u', $input) ? array_pop($words) : null;
        $this->prefix = $prefix === null ? null : mb_substr($prefix, 0, SearchText::TERM_LENGTH);
        $this->exact = array_values(array_unique(array_map(
            fn ($word) => mb_substr($word, 0, SearchText::TERM_LENGTH), array_slice($words, 0, 64)
        )));

        // Из поискового запроса в регулярное выражение попадают только буквы и цифры
        $alternatives = [];
        if ($this->exact) {
            $alternatives[] = '(?:'.implode('|', $this->exact).')(?![\p{L}\p{N}])';
        }
        if ($this->prefix !== null) {
            $alternatives[] = $this->prefix;
        }
        $this->pattern = $alternatives
            ? '/(?<![\p{L}\p{N}])('.str_replace('е', '[её]', implode('|', $alternatives)).')/iu'
            : null;
    }

    /**
     * Подсвечивает совпадения и экранирует исходный текст для вывода в HTML
     */
    public function highlight(string $text): HtmlString
    {
        if (! $this->pattern) {
            return new HtmlString(e($text));
        }

        $html = '';
        foreach (preg_split($this->pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $index => $part) {
            $html .= $index % 2 ? '<mark class="rounded bg-amber-200 text-slate-900">'.e($part).'</mark>' : e($part);
        }

        return new HtmlString($html);
    }

    /**
     * Возвращает фрагмент с подсветкой первого совпадения или null, если совпадений нет
     */
    public function excerpt(string $text): ?HtmlString
    {
        if (! $this->pattern || ! preg_match($this->pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $before = substr($text, 0, $match[0][1]);
        $after = substr($text, $match[0][1]);
        $snippet = (mb_strlen($before) > 48 ? '…'.mb_substr($before, -48) : $before)
            .mb_substr($after, 0, 108).(mb_strlen($after) > 108 ? '…' : '');

        return $this->highlight($snippet);
    }
}
