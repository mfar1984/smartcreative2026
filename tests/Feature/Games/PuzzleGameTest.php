<?php

namespace Tests\Feature\Games;

use App\Games\GameRegistry;
use App\Games\Puzzle\PuzzleGame;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;
use App\Models\GamePuzzlePicture;
use App\Support\Games\ChallengeReadiness;
use Illuminate\Support\Facades\Storage;

/**
 * The puzzle game on the platform: set up on a challenge, held back when it
 * cannot be played, and one run from start to a place on the board.
 *
 * Nothing in the platform was written for this game. These tests are what says
 * the second game needed no special case.
 */
class PuzzleGameTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->atNineInTheMorning();

        $this->puzzle()->update(['is_active' => true]);
    }

    private function puzzle(): Game
    {
        return Game::where('slug', 'puzzle')->firstOrFail();
    }

    /** A picture in the library, 800 × 1000 like the one the recorded run was made on. */
    private function picture(string $name = 'Expo Poster', int $width = 800, int $height = 1000): GamePuzzlePicture
    {
        $hash = sha1($name . $width . $height);
        $path = "games/puzzle/{$hash}.webp";

        Storage::disk('public')->put($path, 'picture');
        Storage::disk('public')->put("games/puzzle/thumbs/{$hash}.jpg", 'thumb');

        return GamePuzzlePicture::create([
            'name' => $name,
            'path' => $path,
            'thumb_path' => "games/puzzle/thumbs/{$hash}.jpg",
            'width' => $width,
            'height' => $height,
            'bytes' => 7,
        ]);
    }

    /** What the challenge form posts for a challenge of the puzzle alone. */
    private function puzzleForm(array $pictures, array $overrides = [], string $pieces = '20'): array
    {
        $puzzle = $this->puzzle();

        return $overrides + [
            'name' => 'Puzzle Challenge',
            'slug' => 'puzzle-challenge',
            'games' => [$puzzle->id],
            'options' => [$puzzle->id => [
                'pictures' => array_map(fn (GamePuzzlePicture $picture) => $picture->optionKey(), $pictures),
                'pieces' => $pieces,
                'guide' => 'outline',
            ]],
        ];
    }

    private function recorded(): array
    {
        $run = json_decode((string) file_get_contents(base_path('tests/Fixtures/puzzle/trace-20-clean.json')), true);

        return ['result' => $run['result'], 'trace' => $run['trace']];
    }

    private function startPuzzle(GameChallenge $challenge)
    {
        return $this->postJson(route('games.attempts.start', [$challenge, $this->puzzle()]));
    }

    /* ---------------------------------------------------------------------
     | Setting it up
     * ------------------------------------------------------------------ */

    public function test_the_game_is_found_by_its_slug_and_times_read_as_times(): void
    {
        $game = GameRegistry::for($this->puzzle());

        $this->assertInstanceOf(PuzzleGame::class, $game);
        $this->assertSame(Game::TIME_ASC, $game->resultKind());
        $this->assertSame('0:58.424', $game->formatResult(58424));
        $this->assertFileExists(base_path($game->clientEntry()));
    }

    public function test_the_challenge_form_offers_the_pictures_in_the_library_and_not_the_retired_ones(): void
    {
        $this->actingAs($this->superAdmin());

        $this->picture('Expo Poster');
        $this->picture('Old Poster', 900, 1200)->update(['retired_at' => now()]);

        $this->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('Expo Poster (800 × 1000)')
            ->assertDontSee('Old Poster')
            ->assertSee('20 pieces, about 2 minutes to finish')
            ->assertSee('Outlines of the pieces only');
    }

    /** A picture with something all over it, as a JPEG the form can send. */
    private function poster(string $name = 'expo_poster-2026.jpg', int $width = 900, int $height = 1200): \Illuminate\Http\UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        mt_srand($width * 31 + $height);

        for ($n = 0; $n < 600; $n++) {
            imagefilledellipse(
                $image,
                mt_rand(0, $width),
                mt_rand(0, $height),
                mt_rand(20, 160),
                mt_rand(20, 160),
                imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)),
            );
        }

        $path = tempnam(sys_get_temp_dir(), 'pz') . '.jpg';
        imagejpeg($image, $path, 88);

        return new \Illuminate\Http\UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    /** The challenge form with a poster chosen in the puzzle's own section. */
    private function formWithUpload(array $files, bool $rights = true, array $overrides = []): array
    {
        $puzzle = $this->puzzle();

        return $this->challengeForm($overrides + [
            'name' => 'Puzzle Challenge',
            'slug' => 'puzzle-challenge',
            'games' => [$puzzle->id],
            'options' => [$puzzle->id => ['pieces' => '20', 'guide' => 'outline'] + ($rights ? ['rights' => '1'] : [])],
            'uploads' => [$puzzle->id => ['new_pictures' => $files]],
        ]);
    }

    public function test_the_challenge_form_takes_the_poster_itself(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('Smart Puzzle')
            ->assertSee('Upload Pictures')
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('There are no pictures yet. Upload one just below');
    }

    public function test_a_games_settings_stay_out_of_sight_until_the_game_is_ticked(): void
    {
        $this->actingAs($this->superAdmin());

        $rally = $this->rally()->id;
        $puzzle = $this->puzzle()->id;

        // A new challenge: nothing ticked, nothing shown.
        $new = $this->get(route('admin.games.challenges.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-game-options="' . $rally . '"[^>]*\bhidden/', $new);
        $this->assertMatchesRegularExpression('/data-game-options="' . $puzzle . '"[^>]*\bhidden/', $new);

        // A challenge of the puzzle alone: its settings are open, the rally's are not.
        $challenge = $this->draft($this->puzzleForm([$this->picture()]));
        $edit = $this->get(route('admin.games.challenges.edit', $challenge))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-game-options="' . $rally . '"[^>]*\bhidden/', $edit);
        $this->assertDoesNotMatchRegularExpression('/data-game-options="' . $puzzle . '"[^>]*\bhidden/', $edit);
    }

    public function test_a_poster_uploaded_on_the_form_is_stored_and_chosen_for_that_challenge(): void
    {
        $this->actingAs($admin = $this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->formWithUpload([$this->poster()]))
            ->assertSessionHasNoErrors();

        $picture = GamePuzzlePicture::sole();

        $this->assertSame('expo poster 2026', $picture->name);
        $this->assertSame([900, 1200], [$picture->width, $picture->height]);
        $this->assertSame($admin->id, $picture->rights_confirmed_by);
        Storage::disk('public')->assertExists($picture->path);

        $challenge = GameChallenge::sole();

        // Only what the game reads is kept. The tick and the file are not options.
        $this->assertSame(
            ['pictures' => [$picture->optionKey()], 'pieces' => '20', 'guide' => 'outline'],
            $challenge->games->firstWhere('slug', 'puzzle')->pivot->options,
        );

        // And the picture is there to choose, with its thumbnail, next time.
        $this->get(route('admin.games.challenges.edit', $challenge))
            ->assertOk()
            ->assertSee('expo poster 2026 (900 × 1200)')
            ->assertSee($picture->thumb_path, false);
    }

    public function test_several_posters_can_be_uploaded_at_once_beside_one_already_ticked(): void
    {
        $this->actingAs($this->superAdmin());

        $old = $this->picture('Old Favourite');
        $puzzle = $this->puzzle();

        $form = $this->formWithUpload([$this->poster('one.jpg', 900, 1200), $this->poster('two.jpg', 1000, 1300)]);
        $form['options'][$puzzle->id]['pictures'] = [$old->optionKey()];

        $this->post(route('admin.games.challenges.store'), $form)->assertSessionHasNoErrors();

        $this->assertSame(3, GamePuzzlePicture::count());
        $this->assertCount(3, GameChallenge::sole()->games->first()->pivot->options['pictures']);
    }

    public function test_nothing_is_stored_without_the_confirmation_of_rights(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->formWithUpload([$this->poster()], rights: false))
            ->assertSessionHasErrors('options.' . $this->puzzle()->id . '.new_pictures');

        $this->assertSame(0, GamePuzzlePicture::count());
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_a_poster_the_library_already_has_is_simply_chosen_again(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->formWithUpload([$this->poster()]))
            ->assertSessionHasNoErrors();

        GamePuzzlePicture::sole()->update(['retired_at' => now()]);

        $this->post(route('admin.games.challenges.store'), $this->formWithUpload([$this->poster()], overrides: [
            'name' => 'Second Puzzle Challenge',
            'slug' => 'second-puzzle-challenge',
        ]))->assertSessionHasNoErrors();

        $picture = GamePuzzlePicture::sole();

        $this->assertFalse($picture->isRetired(), 'uploading it again brings it back');
        $this->assertSame(
            [$picture->optionKey()],
            GameChallenge::where('slug', 'second-puzzle-challenge')->sole()->games->first()->pivot->options['pictures'],
        );
    }

    public function test_a_file_that_is_not_a_picture_is_named_and_the_form_keeps_what_did_upload(): void
    {
        $this->actingAs($this->superAdmin());

        $path = tempnam(sys_get_temp_dir(), 'pz');
        file_put_contents($path, 'not a picture at all');
        $fake = new \Illuminate\Http\UploadedFile($path, 'notes.jpg', 'image/jpeg', null, true);

        $key = 'options.' . $this->puzzle()->id;

        $this->post(route('admin.games.challenges.store'), $this->formWithUpload([$this->poster(), $fake]))
            ->assertSessionHasErrors($key . '.new_pictures')
            ->assertSessionHasInput($key . '.pictures', [GamePuzzlePicture::sole()->optionKey()]);

        // The challenge was not saved, but the good poster is in the library and
        // comes back ticked, so it does not have to be chosen a second time.
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_a_puzzle_with_no_picture_ticked_is_not_saved(): void
    {
        $this->actingAs($this->superAdmin());
        $this->picture();

        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->puzzleForm([])))
            ->assertSessionHasErrors('options.' . $this->puzzle()->id . '.pictures');
    }

    public function test_what_was_chosen_is_stored_and_anything_made_up_is_not(): void
    {
        $picture = $this->picture();
        $puzzle = $this->puzzle();

        $challenge = $this->draft($this->puzzleForm([$picture], [
            'options' => [$puzzle->id => ['pictures' => [$picture->optionKey(), 'p999', '../etc'], 'pieces' => '41', 'guide' => 'x-ray']],
        ]));

        $this->assertSame(
            ['pictures' => [$picture->optionKey()], 'pieces' => '20', 'guide' => 'outline'],
            $challenge->games->firstWhere('slug', 'puzzle')->pivot->options,
        );
    }

    /* ---------------------------------------------------------------------
     | Held back until it can be played
     * ------------------------------------------------------------------ */

    public function test_saving_makes_room_for_a_large_puzzle_by_itself(): void
    {
        $this->makeEverythingReady();

        // 40 pieces of this picture are 6 × 7, which need 4 minutes 12 seconds
        // and are given 14 minutes where the round has room, as an hour has.
        // The form was sent with the default cut-off of 180 seconds, which
        // gives a run 2:40.
        $this->actingAs($this->admin = $this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->puzzleForm([$this->picture()], pieces: '40')))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $notice) => str_contains($notice, 'raised from 180 to 860 seconds')
                && str_contains($notice, 'Smart Puzzle')
                && str_contains($notice, 'up to 14 minutes'));

        $challenge = GameChallenge::sole();

        // 840 seconds of play and the 20 a run is cut off early.
        $this->assertSame(860, $challenge->entry_cutoff_seconds);
        $this->assertGreaterThanOrEqual(252000, $challenge->runLimitMs());
        $this->assertTrue(ChallengeReadiness::ready($challenge, now()));
    }

    public function test_a_cut_off_already_long_enough_is_left_as_it_was_typed(): void
    {
        $this->actingAs($this->admin = $this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->puzzleForm([$this->picture()], ['entry_cutoff_seconds' => '900'], pieces: '40')))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('warning');

        $this->assertSame(900, GameChallenge::sole()->entry_cutoff_seconds);

        // And a challenge of the rally alone is never touched.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['slug' => 'rally-only']))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('warning');

        $this->assertSame(180, GameChallenge::where('slug', 'rally-only')->sole()->entry_cutoff_seconds);
    }

    public function test_the_shortest_round_there_is_still_has_room_for_the_largest_puzzle(): void
    {
        $this->actingAs($this->superAdmin());

        // Rounds cannot be shorter than 15 minutes, and 100 pieces need entries
        // to close a little over ten minutes before the end.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->puzzleForm([$this->picture()], [
            'round_minutes' => '15',
        ], pieces: '100')))->assertSessionHasNoErrors();

        $challenge = GameChallenge::sole();

        $this->assertSame(620, $challenge->entry_cutoff_seconds);
        $this->assertLessThan(15 * 60, $challenge->entry_cutoff_seconds);
    }

    public function test_a_short_round_gives_the_puzzle_no_more_than_half_of_itself(): void
    {
        $this->actingAs($this->superAdmin());

        // 42 pieces would be given 14 minutes, and a round is only 15. Entries
        // stay open for half the round: the cut-off stops at 7 minutes 30.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->puzzleForm([$this->picture()], [
            'round_minutes' => '15',
        ], pieces: '40')))->assertSessionHasNoErrors();

        $this->assertSame(450, GameChallenge::sole()->entry_cutoff_seconds);
    }

    public function test_a_challenge_whose_cut_off_was_shortened_since_is_still_held_back(): void
    {
        $this->makeEverythingReady();

        $challenge = $this->draft($this->puzzleForm([$this->picture()], pieces: '40'));

        // Not through the form: the form would have put it right.
        $challenge->forceFill(['entry_cutoff_seconds' => 180])->save();

        $games = collect(ChallengeReadiness::check($challenge, now()))->firstWhere('key', 'games');

        $this->assertFalse($games['ok']);
        $this->assertStringContainsString('Smart Puzzle', $games['detail']);
        $this->assertStringContainsString('42 pieces needs about 4 minutes 12 seconds', $games['detail']);
        $this->assertStringContainsString('save it again', $games['detail']);

        $this->post(route('admin.games.challenges.open', $challenge));
        $this->assertSame(0, $challenge->refresh()->rounds()->count());
    }

    public function test_a_longer_cut_off_than_the_rally_ever_needed_makes_room_for_it(): void
    {
        $challenge = $this->opened($this->puzzleForm([$this->picture()], ['entry_cutoff_seconds' => '1220'], pieces: '100'));

        $setup = $challenge->rounds()->firstOrFail()->setups()->firstOrFail();

        // 9 × 11 of an 800 × 1000 picture. A run is given as long as the
        // challenge allows: the cut-off went up to the most there is, 1800 s.
        $this->assertSame([9, 11], [$setup->setup['cols'], $setup->setup['rows']]);
        $this->assertSame(99 * 300, $setup->floor_value);
        $this->assertSame(1_780_000, $setup->limit_value);
        $this->assertSame($challenge->runLimitMs(), $setup->limit_value);
    }

    public function test_a_chosen_picture_whose_file_has_gone_holds_the_challenge_back(): void
    {
        $this->makeEverythingReady();

        $picture = $this->picture();
        $challenge = $this->draft($this->puzzleForm([$picture]));

        $this->assertTrue(ChallengeReadiness::ready($challenge, now()));

        Storage::disk('public')->delete($picture->path);

        $games = collect(ChallengeReadiness::check($challenge, now()))->firstWhere('key', 'games');

        $this->assertFalse($games['ok']);
        $this->assertStringContainsString('missing from storage', $games['detail']);
    }

    /* ---------------------------------------------------------------------
     | Rounds
     * ------------------------------------------------------------------ */

    public function test_every_round_is_given_a_picture_a_grid_and_a_seed_of_its_own(): void
    {
        $first = $this->picture('First Poster');
        $second = $this->picture('Second Poster', 1000, 800);

        $challenge = $this->opened($this->puzzleForm([$first, $second]));

        $setups = $challenge->rounds()->get()->map(fn ($round) => $round->setups()->firstOrFail());

        $this->assertCount(3, $setups);

        // The two pictures take turns, never the same twice running.
        $played = $setups->map(fn ($setup) => $setup->setup['picture'])->all();
        $this->assertNotSame($played[0], $played[1]);
        $this->assertSame($played[0], $played[2]);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_unique($played));

        $this->assertCount(3, $setups->map(fn ($setup) => $setup->setup['seed'])->unique());

        foreach ($setups as $setup) {
            $upright = $setup->setup['picture'] === $first->id;

            $this->assertSame($upright ? [4, 5] : [5, 4], [$setup->setup['cols'], $setup->setup['rows']]);
            $this->assertSame('outline', $setup->setup['guide']);
            $this->assertSame(6000, $setup->floor_value);
            $this->assertSame(400000, $setup->limit_value);
            $this->assertStringContainsString('(20 pieces)', $setup->setup['label']);
        }
    }

    public function test_opening_twice_would_give_the_same_rounds(): void
    {
        $picture = $this->picture();
        $challenge = $this->opened($this->puzzleForm([$picture]));
        $options = $challenge->games->firstWhere('slug', 'puzzle')->pivot->options;

        $game = new PuzzleGame();

        $this->assertEquals(
            $game->setupFor($challenge, 2, $options, null),
            $game->setupFor($challenge, 2, $options, null),
        );
        $this->assertSame(
            $challenge->rounds()->where('sequence', 2)->firstOrFail()->setups()->firstOrFail()->setup,
            $game->setupFor($challenge, 2, $options, null)->setup,
        );
    }

    /* ---------------------------------------------------------------------
     | One run
     * ------------------------------------------------------------------ */

    public function test_a_run_from_start_to_a_place_on_the_board(): void
    {
        $picture = $this->picture();
        $challenge = $this->opened($this->puzzleForm([$picture]));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $start = $this->startPuzzle($challenge)->assertCreated();

        $start->assertJsonPath('game.picture', '/storage/' . $picture->path);
        $start->assertJsonPath('game.cols', 4);
        $start->assertJsonPath('game.rows', 5);
        $start->assertJsonPath('game.guide', 'outline');
        $start->assertJsonPath('game.limit_ms', 400000);
        $this->assertIsInt($start->json('game.seed'));

        $run = $this->recorded();
        $this->wait($run['result'] + 4000);

        $this->finishRun($start->json('token'), $run)->assertOk()->assertJson([
            'recorded' => true,
            'status' => 'finished',
            'counted' => true,
            'result' => $run['result'],
            'result_text' => '0:58.424',
            'place' => 1,
            'is_best' => true,
            'attempts_left' => 2,
        ]);

        $attempt = GameAttempt::sole();

        $this->assertSame($this->puzzle()->id, $attempt->game_id);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $attempt->verdict);
        $this->assertSame($run['trace']['moves'], GameAttemptTrace::sole()->trace['moves']);
    }

    public function test_staff_can_play_a_recorded_run_back(): void
    {
        $picture = $this->picture();
        $challenge = $this->opened($this->puzzleForm([$picture]));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $token = $this->startPuzzle($challenge)->assertCreated()->json('token');
        $run = $this->recorded();
        $this->wait($run['result'] + 4000);
        $this->finishRun($token, $run)->assertOk();

        $this->actingAs($this->admin);

        $this->get(route('admin.games.results.replay', GameAttempt::sole()))
            ->assertOk()
            ->assertSee('id="puzzle-root"', false)
            ->assertSee('id="game-config"', false)
            ->assertSee($picture->fileName(), false);
    }

    public function test_a_made_up_time_with_no_recording_does_not_count(): void
    {
        $challenge = $this->opened($this->puzzleForm([$this->picture()]));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $token = $this->startPuzzle($challenge)->assertCreated()->json('token');
        $this->wait(30000);

        $response = $this->finishRun($token, ['result' => 20000, 'trace' => ['v' => 1, 'pieces' => 20, 'moves' => []]])
            ->assertOk()
            ->assertJson(['counted' => false]);

        $this->assertStringNotContainsString('puzzle_', $response->getContent());

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::VERDICT_REJECTED, $attempt->verdict);
        $this->assertSame(['puzzle_malformed'], $attempt->verdict_reasons);
    }

    public function test_a_recording_of_another_size_of_puzzle_does_not_count(): void
    {
        // The round is 30 pieces; the recording is of 20.
        $challenge = $this->opened($this->puzzleForm([$this->picture()], ['entry_cutoff_seconds' => '240'], pieces: '30'));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $token = $this->startPuzzle($challenge)->assertCreated()->json('token');
        $run = $this->recorded();
        $this->wait($run['result'] + 4000);

        $this->finishRun($token, $run)->assertOk()->assertJson(['counted' => false]);
        $this->assertSame(['puzzle_malformed'], GameAttempt::sole()->verdict_reasons);
    }

    /* ---------------------------------------------------------------------
     | Beside the other game
     * ------------------------------------------------------------------ */

    public function test_a_challenge_can_hold_the_rally_and_the_puzzle_side_by_side(): void
    {
        $picture = $this->picture();
        $rally = $this->rally();
        $puzzle = $this->puzzle();

        // The form makes a challenge of one game. A challenge saved before that
        // rule may hold two, and the platform still runs it, so the second game
        // is put on the way such a challenge already has it.
        $this->makeEverythingReady();
        $challenge = $this->draft();
        $challenge->games()->attach($puzzle->id, [
            'sort_order' => 20,
            'options' => ['pictures' => [$picture->optionKey()], 'pieces' => '20', 'guide' => 'faint'],
        ]);
        $this->post(route('admin.games.challenges.open', $challenge))->assertSessionHasNoErrors();
        $challenge->refresh();

        $round = $challenge->rounds()->firstOrFail();

        $this->assertCount(2, $round->setups()->get());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        // One run of each, in the same round, each on its own board.
        $this->driveRun($challenge)->assertOk()->assertJson(['counted' => true, 'place' => 1]);

        $start = $this->startPuzzle($challenge)->assertCreated();
        $run = $this->recorded();
        $this->wait($run['result'] + 4000);
        $this->finishRun($start->json('token'), $run)->assertOk()->assertJson(['counted' => true, 'place' => 1]);

        $this->assertSame(2, GameAttempt::query()->where('verdict', GameAttempt::VERDICT_ACCEPTED)->count());
    }

    /* ---------------------------------------------------------------------
     | What the public pages give away
     * ------------------------------------------------------------------ */

    public function test_the_challenge_page_does_not_hand_out_the_picture(): void
    {
        $picture = $this->picture();
        $challenge = $this->opened($this->puzzleForm([$picture]));

        $this->clockTo('10:05:00');

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertDontSee($picture->path)
            ->assertDontSee($picture->fileName());
    }

    public function test_the_page_the_game_is_played_on_mounts_the_puzzle(): void
    {
        $picture = $this->picture();
        $challenge = $this->opened($this->puzzleForm([$picture]));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $this->get(route('games.play', [$challenge, $this->puzzle()]))
            ->assertOk()
            ->assertSee('id="puzzle-root"', false)
            ->assertSee('id="game-config"', false);
    }

    public function test_test_drive_opens_for_staff_with_nothing_recorded(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.catalogue.test', $this->puzzle()) . '?pieces=40')
            ->assertOk()
            ->assertSee('id="puzzle-root"', false)
            ->assertDontSee('id="game-config"', false);

        $this->assertSame(0, GameAttempt::count());
    }
}
