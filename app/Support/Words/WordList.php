<?php

namespace App\Support\Words;

use App\Games\Words\WordsRules;
use App\Models\WordChange;
use App\Models\WordEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which words may be played.
 *
 * A language has a base list, loaded once from a file (php artisan
 * words:load), and on top of it whatever staff added or blocked. A word may be
 * played when it is in the base list and not blocked, or when staff added it.
 *
 * Every word is kept in capitals, A to Z only, two to fifteen letters: what
 * fits on a board.
 */
final class WordList
{
    public const SHORTEST = 2;
    public const LONGEST = 15;

    /** A word as the list keeps it, or '' when it is not something a board can hold. */
    public static function clean(mixed $word): string
    {
        if (! is_string($word)) {
            return '';
        }

        $word = strtoupper(trim($word));

        if (strlen($word) < self::SHORTEST || strlen($word) > self::LONGEST || ! ctype_alpha($word)) {
            return '';
        }

        return $word;
    }

    public static function has(string $language, string $word): bool
    {
        return self::missing($language, [$word]) === [];
    }

    /**
     * The words of a turn that may not be played, in the order they were given.
     *
     * @param  array<int, string>  $words
     * @return array<int, string>
     */
    public static function missing(string $language, array $words): array
    {
        $language = WordsRules::language($language);
        $words = array_values(array_unique(array_map(fn ($word) => strtoupper((string) $word), $words)));

        if ($words === []) {
            return [];
        }

        $changes = WordChange::query()->where('language', $language)->whereIn('word', $words)->pluck('change', 'word');
        $base = WordEntry::query()->where('language', $language)->whereIn('word', $words)->pluck('word')->flip();

        return array_values(array_filter($words, function (string $word) use ($changes, $base) {
            $change = $changes[$word] ?? null;

            if ($change === WordChange::BLOCKED) {
                return true;
            }

            return $change !== WordChange::ADDED && ! isset($base[$word]);
        }));
    }

    /** How many words of a language may be played. */
    public static function count(string $language): int
    {
        $language = WordsRules::language($language);
        $blocked = WordChange::query()->where('language', $language)->where('change', WordChange::BLOCKED)
            ->whereIn('word', WordEntry::query()->where('language', $language)->select('word'))->count();
        $added = WordChange::query()->where('language', $language)->where('change', WordChange::ADDED)
            ->whereNotIn('word', WordEntry::query()->where('language', $language)->select('word'))->count();

        return WordEntry::query()->where('language', $language)->count() - $blocked + $added;
    }

    /**
     * Changes whenever the list does, so a browser never plays against the
     * computer with yesterday's words.
     */
    public static function version(string $language): string
    {
        $language = WordsRules::language($language);

        return Cache::rememberForever('words.version.' . $language, function () use ($language) {
            $changes = WordChange::query()->where('language', $language);

            return substr(sha1(implode(':', [
                WordEntry::query()->where('language', $language)->count(),
                (clone $changes)->count(),
                (string) (clone $changes)->max('updated_at'),
                (string) (clone $changes)->max('id'),
            ])), 0, 12);
        });
    }

    /** Called after anything about a language's list has changed. */
    public static function touched(string $language): void
    {
        Cache::forget('words.version.' . $language);
        Cache::forget('words.text.' . $language);
    }

    /**
     * Every word that may be played, one a line, for the browser to play the
     * computer with. Kept until the list changes.
     */
    public static function text(string $language): string
    {
        $language = WordsRules::language($language);

        return Cache::rememberForever('words.text.' . $language, function () use ($language) {
            $changes = WordChange::query()->where('language', $language)->pluck('change', 'word');
            $words = [];

            foreach (WordEntry::query()->where('language', $language)->orderBy('word')->pluck('word') as $word) {
                if (($changes[$word] ?? null) !== WordChange::BLOCKED) {
                    $words[$word] = true;
                }
            }

            foreach ($changes as $word => $change) {
                if ($change === WordChange::ADDED) {
                    $words[$word] = true;
                }
            }

            ksort($words);

            return implode("\n", array_keys($words));
        });
    }

    /**
     * Load a base list. Words that cannot be played on a board (too long, a
     * hyphen, a digit, a capital that says it is a name) are left out.
     *
     * @param  iterable<int, string>  $lines  one word a line
     * @return int how many words the language's base list now holds
     */
    public static function load(string $language, iterable $lines, bool $replace = false): int
    {
        $language = WordsRules::language($language);

        if ($replace) {
            WordEntry::query()->where('language', $language)->delete();
        }

        $batch = [];
        $flush = function () use (&$batch, $language) {
            if ($batch !== []) {
                DB::table('word_entries')->insertOrIgnore(array_map(
                    fn (string $word) => ['language' => $language, 'word' => $word],
                    array_keys($batch),
                ));
                $batch = [];
            }
        };

        foreach ($lines as $line) {
            $line = trim((string) $line);

            // A line that begins with a capital and goes on in small letters is a name.
            if ($line === '' || $line[0] === '#' || (ctype_upper($line[0]) && strlen($line) > 1 && ! ctype_upper($line))) {
                continue;
            }

            $word = self::clean($line);

            if ($word !== '') {
                $batch[$word] = true;
            }

            if (count($batch) >= 1000) {
                $flush();
            }
        }

        $flush();
        self::touched($language);

        return WordEntry::query()->where('language', $language)->count();
    }
}
