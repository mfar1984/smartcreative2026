<?php

namespace Database\Seeders;

use App\Models\Game;
use Illuminate\Database\Seeder;

/**
 * The games that ship with the system.
 *
 * Matched on slug and created only when missing, so running this on every
 * deployment is a no-op: a name somebody changed on the Catalogue screen, or a
 * game somebody switched off, stays as they left it.
 *
 * A game listed here also needs its class in config/games.php. The row says the
 * game exists; the config says what runs it.
 */
class GameCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->games() as $game) {
            Game::firstOrCreate(['slug' => $game['slug']], $game);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function games(): array
    {
        return [
            [
                'slug' => 'rally',
                // A working name. It is one value on the Catalogue screen.
                'name' => 'Smart Rally',
                'description' => 'One car, one stage, against the clock. Fastest time in the round wins.',
                'result_kind' => Game::TIME_ASC,
                'is_active' => true,
                'sort_order' => 10,
            ],
            [
                'slug' => 'puzzle',
                'name' => 'Smart Puzzle',
                'description' => 'One picture cut into pieces. Fastest to put it back together wins.',
                'result_kind' => Game::TIME_ASC,
                // Offered on the challenge form like any other game. It cannot
                // be saved onto a challenge without a picture, and pictures are
                // uploaded on that same form.
                'is_active' => true,
                'sort_order' => 20,
            ],
            [
                'slug' => 'chess',
                'name' => 'Smart Chess',
                'description' => 'Chess against the computer. Fastest to checkmate it wins.',
                'result_kind' => Game::TIME_ASC,
                'is_active' => true,
                'sort_order' => 30,
            ],
            [
                'slug' => 'words',
                'name' => 'Smart Words',
                'description' => 'Make words on the board against the computer. Highest score wins.',
                'result_kind' => Game::SCORE_DESC,
                'is_active' => true,
                'sort_order' => 40,
            ],
            [
                'slug' => 'race',
                // A working name, like the others: one value on the Catalogue screen.
                'name' => 'Smart Racing',
                'description' => 'Race a grid of cars with weapons on the road. Fastest time over the laps wins.',
                'result_kind' => Game::TIME_ASC,
                'is_active' => true,
                'sort_order' => 50,
            ],
        ];
    }
}
