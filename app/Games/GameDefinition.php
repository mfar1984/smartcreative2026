<?php

namespace App\Games;

use App\Models\GameChallenge;

/**
 * Everything the platform needs to know about one game, and nothing else.
 *
 * Sign-in, challenges, rounds, attempts, points, leaderboards and winners are the
 * platform's and are the same for every game. These eight methods are the whole
 * of what differs. There is no `if ($game->slug === 'rally')` anywhere outside
 * app/Games/Rally, and a second game must not need one either.
 *
 * Adding a game: a class that implements this, one line in config/games.php, one
 * row in GameCatalogueSeeder, and a Vite entry for its client.
 */
interface GameDefinition
{
    /** The catalogue slug this class runs. Must match its key in config/games.php. */
    public function slug(): string;

    /** Game::TIME_ASC or Game::SCORE_DESC. Decides which way a leaderboard sorts. */
    public function resultKind(): string;

    /** The Vite entry for the page the game is played on. */
    public function clientEntry(): string;

    /**
     * The fields the challenge form shows for this game.
     *
     * The form draws whatever is returned and stores the answers as the game's
     * `options` on the challenge. The platform never reads them back; they are
     * handed to setupFor() as they were saved.
     *
     * @return array<int, array<string, mixed>>
     */
    public function optionFields(): array;

    /**
     * What is played in one round, with the fastest result that can be believed
     * and the longest a run may take.
     *
     * Called once per round when a challenge is opened, and the answer is stored.
     * Must be a pure function of its arguments: the same challenge, sequence and
     * options always give the same setup.
     *
     * The setup may carry a `label`: one line saying what the round plays, in
     * words staff would use. It is the only key the platform looks at, and only
     * to show it on the round timetable.
     *
     * @param  int  $sequence  1 for the first round
     * @param  array<string, mixed>  $options  as saved from optionFields()
     * @param  array<string, mixed>|null  $previousSetup  the round before, so a game can avoid repeating itself
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup;

    /**
     * What the browser is sent when an attempt starts.
     *
     * @return array<string, mixed>
     */
    public function clientPayload(RoundSetup $setup): array;

    /**
     * Whether a reported result can be believed.
     *
     * The platform has already checked the token, the round and the clock. This
     * is the game's own knowledge: is this result possible in this game.
     *
     * @param  array<string, mixed>  $payload  what the browser sent at the finish
     */
    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict;

    /** A stored result as a person reads it. 99243 becomes "1:39.243". */
    public function formatResult(int $value): string;
}
