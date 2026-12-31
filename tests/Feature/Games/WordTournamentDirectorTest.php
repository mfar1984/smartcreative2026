<?php

namespace Tests\Feature\Games;

use App\Models\WordMatch;
use App\Models\WordPairing;
use App\Models\WordTournament;
use App\Support\Words\WordTournamentDirector;

/**
 * The rules of a Smart Words tournament: pairing the league, laying out and playing
 * the Upper and Lower brackets, and deciding who finished where.
 *
 * Games here are decided by resigning, which is a result like any other; the
 * moves themselves are covered by OpenPlayTest.
 */
class WordTournamentDirectorTest extends GamesTestCase
{
    private WordTournamentDirector $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
        $this->director = app(WordTournamentDirector::class);
    }

    private function tournament(array $attributes = [], int $players = 8): WordTournament
    {
        $tournament = WordTournament::create($attributes + [
            'name' => 'Booth Cup', 'slug' => 'booth-cup', 'status' => 'registration', 'format' => 'league_bracket',
            'league_rounds' => 3, 'upper_size' => 4, 'lower_size' => 4, 'minutes' => 5, 'language' => 'ms', 'size' => 11,
        ]);

        for ($i = 1; $i <= $players; $i++) {
            $this->assertNull($this->director->join($tournament, $this->player(['display_name' => "P{$i}"])));
        }

        return $tournament;
    }

    /** Both press Ready and the stronger player (the lower id) wins; or a draw. */
    private function playOut(WordPairing $pairing, string $how = 'lower-id-wins'): void
    {
        $pairing->refresh()->load(['a', 'b']);

        $this->assertNull($this->director->ready($pairing, $pairing->a));
        $this->assertNull($this->director->ready($pairing, $pairing->b));

        $match = $pairing->matches()->where('status', 'playing')->firstOrFail();

        if ($how === 'draw') {
            $match->finish('draw', 'passes');

            return;
        }

        $loser = $pairing->a_id < $pairing->b_id ? $pairing->b : $pairing->a;

        $this->assertTrue($match->resign($loser));
    }

    private function playRound(WordTournament $tournament, string $how = 'lower-id-wins'): void
    {
        foreach ($tournament->pairings()->where('status', 'ready')->orderBy('id')->get() as $pairing) {
            $this->playOut($pairing, $how);
        }
    }

    /* ---------------------------------------------------------------------
     | Joining and starting
     * ------------------------------------------------------------------ */

    public function test_players_join_until_it_is_full_and_only_while_it_is_open(): void
    {
        $tournament = $this->tournament(['max_players' => 3], 3);

        $this->assertSame('This tournament is full.', $this->director->join($tournament, $this->player()));
        $this->assertSame(3, $tournament->entries()->count());

        $first = $tournament->players()->first();

        $this->assertTrue($this->director->leave($tournament, $first));
        $this->assertNull($this->director->join($tournament, $first));

        $this->director->start($tournament);

        $this->assertNotNull($this->director->join($tournament->refresh(), $this->player()));
        $this->assertFalse($this->director->leave($tournament, $first));
    }

    public function test_a_tournament_needs_two_players(): void
    {
        $tournament = $this->tournament([], 1);

        $this->assertNotNull($this->director->start($tournament));
        $this->assertSame('registration', $tournament->refresh()->status);
    }

    /* ---------------------------------------------------------------------
     | The league
     * ------------------------------------------------------------------ */

    public function test_the_first_round_pairs_everybody_once(): void
    {
        $tournament = $this->tournament();

        $this->assertNull($this->director->start($tournament));

        $tournament->refresh();
        $pairings = $tournament->pairings;

        $this->assertSame(['league', 1], [$tournament->status, $tournament->current_round]);
        $this->assertCount(4, $pairings);
        $this->assertCount(8, $pairings->pluck('a_id')->merge($pairings->pluck('b_id'))->unique());
        $this->assertSame(['ready'], $pairings->pluck('status')->unique()->all());
        $this->assertSame('League · Round 1 of 3', $tournament->stageText());
    }

    public function test_the_clocks_start_only_when_both_players_are_ready(): void
    {
        $tournament = $this->tournament();
        $this->director->start($tournament);

        $pairing = $tournament->pairings()->with(['a', 'b'])->first();

        $this->director->ready($pairing, $pairing->a);
        $this->assertSame(0, WordMatch::count());
        $this->assertNotNull($this->director->ready($pairing, $this->player()));

        $this->director->ready($pairing, $pairing->b);

        $match = WordMatch::firstOrFail();

        $this->assertSame(['playing', 5, 300000, 300000], [$match->status, $match->minutes, $match->host_ms, $match->guest_ms]);
        // Seat a is the host, and whoever the pairing puts first goes first.
        $this->assertSame([$pairing->a_id, $pairing->b_id], [$match->host_id, $match->guest_id]);
        $this->assertSame($pairing->fresh()->white === 'a' ? 'host' : 'guest', $match->first);
        $this->assertSame($match->first, $match->turn);
        $this->assertSame([7, 7, 60 - 14], [strlen($match->state['hands']['host']), strlen($match->state['hands']['guest']), strlen($match->state['bag'])]);
        $this->assertSame('playing', $pairing->fresh()->status);
    }

    public function test_a_game_is_played_with_the_tournaments_words_board_and_rules(): void
    {
        $tournament = $this->tournament(['language' => 'en', 'size' => 15, 'wrong_word' => 'lose', 'look' => 'midnight', 'bonus' => 25]);
        $this->director->start($tournament);

        $pairing = $tournament->pairings()->with(['a', 'b'])->first();
        $this->director->ready($pairing, $pairing->a);
        $this->director->ready($pairing, $pairing->b);

        $match = WordMatch::firstOrFail();

        $this->assertSame(['en', 15, 'lose', 'midnight', 25], [$match->language, $match->size, $match->wrong_word, $match->look, $match->bonus]);
        $this->assertSame(100 - 14, strlen($match->state['bag']));
    }

    public function test_each_round_is_made_when_the_last_is_over_and_nobody_meets_twice(): void
    {
        $tournament = $this->tournament(['format' => 'league']);
        $this->director->start($tournament);

        $this->playRound($tournament);
        $this->assertSame(2, $tournament->refresh()->current_round);
        $this->playRound($tournament);
        $this->assertSame(3, $tournament->refresh()->current_round);

        $met = $tournament->pairings->map(fn ($p) => collect([$p->a_id, $p->b_id])->sort()->implode('-'));

        $this->assertCount(12, $met);
        $this->assertCount(12, $met->unique());

        // After two rounds the two players on two wins meet.
        $round3 = $tournament->pairings->where('round', 3);
        $top = collect($this->director->standings($tournament))->where('points2', 4)->pluck('id')->sort()->values();

        $this->assertCount(2, $top);
        $this->assertTrue($round3->contains(fn ($p) => collect([$p->a_id, $p->b_id])->sort()->values()->all() === $top->all()));
    }

    public function test_the_table_counts_a_win_as_one_and_a_draw_as_half(): void
    {
        $tournament = $this->tournament(['format' => 'league', 'league_rounds' => 1], 4);
        $this->director->start($tournament);

        [$first, $second] = $tournament->pairings()->orderBy('id')->get()->all();

        $this->playOut($first);
        $this->playOut($second, 'draw');

        $rows = $this->director->standings($tournament);

        $this->assertSame(['1', '½', '½', '0'], array_column($rows, 'points'));
        $this->assertSame([1, 0, 0, 0], array_column($rows, 'won'));
        $this->assertSame(min($first->a_id, $first->b_id), $rows[0]['id']);
        $this->assertSame('finished', $tournament->refresh()->status);
        $this->assertSame([1, 2, 3, 4], $tournament->entries()->orderBy('place')->pluck('place')->all());
    }

    public function test_with_an_odd_number_somebody_sits_out_with_the_point_and_never_twice(): void
    {
        $tournament = $this->tournament(['format' => 'league', 'league_rounds' => 3], 5);
        $this->director->start($tournament);

        $this->playRound($tournament);
        $this->playRound($tournament);
        $this->playRound($tournament);

        $out = $tournament->pairings()->where('b_bye', true)->pluck('a_id');

        $this->assertCount(3, $out);
        $this->assertCount(3, $out->unique());
        $this->assertSame('finished', $tournament->refresh()->status);
    }

    public function test_staff_give_a_game_to_the_player_who_turned_up(): void
    {
        $tournament = $this->tournament(['format' => 'league', 'league_rounds' => 1], 2);
        $this->director->start($tournament);

        $pairing = $tournament->pairings()->with(['a', 'b'])->first();
        $this->director->ready($pairing, $pairing->a);

        $this->assertNull($this->director->walkover($pairing, 'a'));

        $pairing->refresh();

        $this->assertSame(['done', 'a', true], [$pairing->status, $pairing->result, $pairing->walkover]);
        $this->assertSame($pairing->a_id, $pairing->winner_id);
        $this->assertNotNull($this->director->walkover($pairing, 'b'));
    }

    /* ---------------------------------------------------------------------
     | The bracket
     * ------------------------------------------------------------------ */

    public function test_the_league_feeds_the_upper_and_lower_brackets(): void
    {
        $tournament = $this->tournament();
        $this->director->start($tournament);

        $this->playRound($tournament);
        $this->playRound($tournament);
        $this->playRound($tournament);

        $tournament->refresh();
        $ranked = array_column($this->director->standings($tournament), 'id');
        $by = $tournament->pairings()->whereIn('stage', ['upper', 'lower', 'final'])->orderBy('id')->get()->keyBy('key');

        $this->assertSame('bracket', $tournament->status);
        $this->assertSame(['U1.1', 'U1.2', 'U2.1', 'L1.1', 'L1.2', 'L2.1', 'L2.2', 'L3.1', 'L4.1', 'GF'], $by->keys()->all());

        // 1 v 4 and 2 v 3 in Upper; 5 v 8 and 6 v 7 in Lower.
        $pair = fn (string $key) => collect([$by[$key]->a_id, $by[$key]->b_id])->sort()->values()->all();
        $seeds = fn (int ...$n) => collect($n)->map(fn ($seed) => $ranked[$seed - 1])->sort()->values()->all();

        $this->assertSame($seeds(1, 4), $pair('U1.1'));
        $this->assertSame($seeds(2, 3), $pair('U1.2'));
        $this->assertSame($seeds(5, 8), $pair('L1.1'));
        $this->assertSame($seeds(6, 7), $pair('L1.2'));

        $this->assertSame(['Upper Semi 1', 'Upper Final', 'Lower Final', 'Grand Final'], [$by['U1.1']->label, $by['U2.1']->label, $by['L4.1']->label, $by['GF']->label]);
        $this->assertSame('pending', $by['U2.1']->status);
        $this->assertSame(['W:U2.1', 'W:L4.1'], [$by['GF']->a_from, $by['GF']->b_from]);
    }

    public function test_losing_in_upper_drops_to_lower_and_losing_in_lower_is_out(): void
    {
        $tournament = $this->tournament();
        $this->director->start($tournament);

        for ($round = 0; $round < 3; $round++) {
            $this->playRound($tournament);
        }

        $by = fn () => $tournament->pairings()->get()->keyBy('key');

        $this->playOut($by()['U1.1']);

        // Its loser is now waiting in Lower Round 2 for the winner of a Lower Round 1 game.
        $semi = $by()['U1.1'];
        $lower = $by()['L2.2'];

        $this->assertSame($semi->loser_id, $lower->b_id);
        $this->assertSame('pending', $lower->status);
        $this->assertSame($semi->winner_id, $by()['U2.1']->a_id);

        // Play everything that can be played until nothing is left.
        for ($guard = 0; $guard < 12 && $tournament->refresh()->status === 'bracket'; $guard++) {
            $this->playRound($tournament);
        }

        $tournament->refresh();
        $final = $by()['GF'];

        $this->assertSame('finished', $tournament->status);
        $this->assertSame('done', $final->status);
        $this->assertSame(10, $tournament->pairings()->whereIn('stage', ['upper', 'lower', 'final'])->where('status', 'done')->count());

        // The champion came through Upper unbeaten; the other finalist lost once.
        $places = $tournament->entries()->orderBy('place')->pluck('game_player_id', 'place');

        $this->assertSame($final->winner_id, $places[1]);
        $this->assertSame($final->loser_id, $places[2]);
        $this->assertSame($by()['L4.1']->loser_id, $places[3]);
        $this->assertSame($by()['L3.1']->loser_id, $places[4]);
        $this->assertSame(range(1, 8), $places->keys()->all());
    }

    public function test_a_drawn_bracket_game_is_played_again_on_the_shorter_clock_with_the_other_player_first(): void
    {
        $tournament = $this->tournament(['format' => 'bracket', 'replay_minutes' => 3], 2);
        $this->director->start($tournament);

        $pairing = $tournament->pairings()->firstOrFail();

        $this->assertSame(['final', 'Final', 'ready'], [$pairing->stage, $pairing->label, $pairing->status]);

        $white = $pairing->white;
        $this->playOut($pairing, 'draw');
        $pairing->refresh();

        $this->assertSame(['ready', 1, null], [$pairing->status, $pairing->games_played, $pairing->a_ready_at]);
        $this->assertNotSame($white, $pairing->white);
        $this->assertSame('bracket', $tournament->refresh()->status);

        $this->playOut($pairing);

        $this->assertSame(3, WordMatch::orderByDesc('id')->first()->minutes);
        $this->assertSame('finished', $tournament->refresh()->status);
        $this->assertSame($pairing->fresh()->winner_id, $tournament->entries()->where('place', 1)->value('game_player_id'));
    }

    public function test_a_bracket_of_five_gives_the_top_seeds_a_bye(): void
    {
        $tournament = $this->tournament(['format' => 'bracket'], 5);
        $this->director->start($tournament);

        $first = $tournament->pairings()->where('stage', 'upper')->where('round', 1)->get();

        // Eight seats, five players: three first round games are byes, already through.
        $this->assertCount(4, $first);
        $this->assertSame(3, $first->where('status', 'done')->count());
        $this->assertSame(1, $first->where('status', 'ready')->count());

        for ($guard = 0; $guard < 12 && $tournament->refresh()->status === 'bracket'; $guard++) {
            $this->playRound($tournament);
        }

        $this->assertSame('finished', $tournament->status);
        $this->assertSame(range(1, 5), $tournament->entries()->orderBy('place')->pluck('place')->all());
    }

    public function test_a_league_too_small_for_the_brackets_asked_for_still_ends_in_a_final(): void
    {
        $tournament = $this->tournament(['league_rounds' => 1], 3);
        $this->director->start($tournament);
        $this->playRound($tournament);

        // Three players cannot fill a bracket of four and four: the top two play a final.
        $this->assertSame(['GF'], $tournament->pairings()->where('stage', '!=', 'league')->pluck('key')->all());

        $this->playRound($tournament);

        $this->assertSame('finished', $tournament->refresh()->status);
    }
}
