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
        ];
    }
}
