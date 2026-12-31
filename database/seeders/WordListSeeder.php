<?php

namespace Database\Seeders;

use App\Games\Words\WordsRules;
use App\Models\WordEntry;
use App\Support\Words\WordList;
use Illuminate\Database\Seeder;

/**
 * The starter word lists for Smart Words: a few thousand everyday words for
 * each language, written for this project (database/data/words).
 *
 * Enough to play with on the day the game is installed. A full list is loaded
 * over it with `php artisan words:load`, or from the Word List page.
 *
 * Safe to run again: a language that already has words is left as it is.
 */
class WordListSeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_keys(WordsRules::LANGUAGES) as $language) {
            $file = database_path("data/words/{$language}.txt");

            if (WordEntry::query()->where('language', $language)->exists() || ! is_file($file)) {
                continue;
            }

            WordList::load($language, file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        }
    }
}
