<?php

use App\Games\Chess\ChessGame;
use App\Games\Puzzle\PuzzleGame;
use App\Games\Race\RaceGame;
use App\Games\Rally\RallyGame;
use App\Games\Words\WordsGame;

return [

    /*
    |--------------------------------------------------------------------------
    | Game definitions
    |--------------------------------------------------------------------------
    |
    | Which class runs each game in the catalogue, keyed by the game's slug.
    |
    | This is in configuration and not in the `games` table on purpose. A class
    | name held in the database would let anybody who can write to that table
    | choose the code the server runs.
    |
    | Adding a game is one line here, one class implementing
    | App\Games\GameDefinition, one row in GameCatalogueSeeder, and the game's
    | own client entry in vite.config.js. Nothing else in the module changes.
    |
    */

    'definitions' => [
        'rally' => RallyGame::class,
        'puzzle' => PuzzleGame::class,
        'chess' => ChessGame::class,
        'words' => WordsGame::class,
        'race' => RaceGame::class,
    ],

];
