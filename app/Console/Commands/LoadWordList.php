<?php

namespace App\Console\Commands;

use App\Games\Words\WordsRules;
use App\Support\Words\WordList;
use Illuminate\Console\Command;

/**
 * Loads a language's base word list for Smart Words from a file of one word a
 * line.
 *
 *   php artisan words:load ms storage/app/words/ms.txt
 *   php artisan words:load en storage/app/words/en.txt --replace
 *
 * Without --replace the file's words are added to the list already there.
 * With it the list becomes exactly the file. What staff added or blocked on
 * the Word List page is not touched either way.
 */
class LoadWordList extends Command
{
    protected $signature = 'words:load {language : ms or en} {file : a text file, one word a line} {--replace : empty the base list first}';

    protected $description = 'Load a base word list for Smart Words from a file of one word a line';

    public function handle(): int
    {
        $language = (string) $this->argument('language');
        $file = (string) $this->argument('file');

        if (! isset(WordsRules::LANGUAGES[$language])) {
            $this->error('The language is ms or en.');

            return self::FAILURE;
        }

        if (! is_file($file) || ! is_readable($file)) {
            $this->error(sprintf('There is no file to read at %s.', $file));

            return self::FAILURE;
        }

        $lines = (function () use ($file) {
            $handle = fopen($file, 'r');

            while (($line = fgets($handle)) !== false) {
                yield $line;
            }

            fclose($handle);
        })();

        $count = WordList::load($language, $lines, (bool) $this->option('replace'));

        $this->info(sprintf('%s: the base list now holds %s words.', WordsRules::LANGUAGES[$language], number_format($count)));

        return self::SUCCESS;
    }
}
