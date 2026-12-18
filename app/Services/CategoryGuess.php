<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Collection;

/**
 * Категория единицы по ее названию – для заведения из 1С (OnecSync), где категории нет.
 *
 * Сначала словарь config/category_keywords.php (бренды, синонимы, опечатки 1С): побеждает
 * слово, которое в названии раньше, а на одном слове – самое длинное совпадение. Затем слова
 * названий категорий (ProjectImport::guessCategory). Не нашлось – категория 'default', а без
 * нее первая "Прочее ...".
 */
class CategoryGuess
{
    /**
     * @param  Collection<int, Category>  $categories
     */
    public static function guess(string $name, Collection $categories): ?Category
    {
        $byName = $categories->keyBy('name');

        return self::byKeywords($name, $byName)
            ?? ProjectImport::guessCategory($name, $categories)
            ?? $byName[config('category_keywords.default')]
            ?? $categories->first(fn (Category $c) => str_starts_with($c->name, 'Проч'))
            ?? $categories->first();
    }

    /**
     * @param  Collection<string, Category>  $byName
     */
    private static function byKeywords(string $name, Collection $byName): ?Category
    {
        $stems = [];
        foreach ((array) config('category_keywords.keywords', []) as $category => $list) {
            if (! isset($byName[$category])) {
                continue;
            }
            foreach ($list as $stem) {
                $stems[] = [self::normalize($stem), $category];
            }
        }
        // Длинное совпадение главнее короткого: "кресло коляска" раньше "кресл".
        usort($stems, fn ($a, $b) => mb_strlen($b[0]) <=> mb_strlen($a[0]));

        $words = explode(' ', self::normalize($name));
        foreach (array_keys($words) as $i) {
            $tail = implode(' ', array_slice($words, $i));
            foreach ($stems as [$stem, $category]) {
                if ($stem !== '' && str_starts_with($tail, $stem)) {
                    return $byName[$category];
                }
            }
        }

        return null;
    }

    /** Нижний регистр, е вместо е с точками, все кроме букв и цифр – один пробел. */
    private static function normalize(string $s): string
    {
        $s = str_replace("\u{0451}", 'е', mb_strtolower($s));

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s));
    }
}
