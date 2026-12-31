<?php

namespace Tests\Feature\Games;

use App\Models\GameChallenge;
use App\Models\QuizAnswer;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizSession;
use App\Models\QuizSet;
use App\Support\Games\PublicGames;
use App\Support\Quiz\QuizDirector;
use App\Support\Quiz\QuizNames;
use Illuminate\Http\UploadedFile;

/**
 * Smart Quiz: the question bank, a session from draft to podium, what a phone
 * may and may not do, and who is told what and when.
 */
class QuizTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->switchGames(true);
        $this->clockTo('09:00:00');
    }

    private function director(): QuizDirector
    {
        return app(QuizDirector::class);
    }

    /** A set of three questions: the right answers are A, B and C. */
    private function set(int $many = 3): QuizSet
    {
        $set = QuizSet::create(['name' => 'General Knowledge']);

        for ($n = 0; $n < $many; $n++) {
            $set->questions()->create([
                'position' => $n + 1,
                'text' => 'Question ' . ($n + 1) . '?',
                'answers' => ['Alpha', 'Bravo', 'Charlie', 'Delta'],
                'correct' => $n % 4,
                'seconds' => 20,
                'points' => 'standard',
            ]);
        }

        return $set;
    }

    private function quiz(array $attributes = []): QuizSession
    {
        return QuizSession::create($attributes + [
            'quiz_set_id' => $this->set()->id,
            'name' => 'Family Day Quiz',
            'code' => '482913',
        ])->refresh();
    }

    private function lobby(array $attributes = []): QuizSession
    {
        $quiz = $this->quiz($attributes);

        $this->assertNull($this->director()->openLobby($quiz));

        return $quiz->refresh();
    }

    /** @return array{0: QuizPlayer, 1: string} the player and their phone's token */
    private function joins(QuizSession $quiz, string $name): array
    {
        $result = $this->director()->join($quiz, $name, 3);

        $this->assertNull($result['refusal'], (string) $result['refusal']);

        return [$result['player'], $result['token']];
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Family Day Quiz',
            'quiz_set_id' => QuizSet::value('id') ?? $this->set()->id,
            'join_mode' => 'name',
            'max_players' => 200,
            'advance' => 'host',
            'leaderboard' => 'every',
            'prize_places' => 3,
            'give_icons' => '1',
            'change_icon' => '1',
            'block_rude' => '1',
        ];
    }

    /* ---------------------------------------------------------------------
     | The question bank
     * ------------------------------------------------------------------ */

    public function test_staff_make_a_set_and_add_change_and_delete_a_question(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.quiz.sets.store'), ['name' => 'Merdeka'])->assertRedirect();
        $set = QuizSet::firstOrFail();

        $this->get(route('admin.games.quiz.sets.index'))->assertOk()->assertSee('Merdeka');

        $question = [
            'text' => 'Which is the largest state in Malaysia?',
            'answers' => ['Sarawak', 'Sabah', 'Pahang', 'Perak'],
            'correct' => 0,
            'seconds' => 30,
            'points' => 'double',
        ];

        $this->post(route('admin.games.quiz.sets.questions.store', $set), $question)->assertRedirect();

        $saved = $set->questions()->firstOrFail();
        $this->assertSame(['Sarawak', 'Sabah', 'Pahang', 'Perak'], $saved->answers);
        $this->assertSame(30, $saved->seconds);
        $this->assertSame('double', $saved->points);
        $this->assertSame('Sarawak', $saved->correctAnswer());

        $this->put(route('admin.games.quiz.sets.questions.update', [$set, $saved]), ['correct' => 1, 'seconds' => 10] + $question)->assertRedirect();
        $this->assertSame(1, $saved->refresh()->correct);

        $this->get(route('admin.games.quiz.sets.show', [$set, 'question' => $saved->id]))
            ->assertOk()->assertSee('Edit Question 1')->assertSee('Which is the largest state in Malaysia?');

        $this->delete(route('admin.games.quiz.sets.questions.destroy', [$set, $saved]))->assertRedirect();
        $this->assertSame(0, $set->questions()->count());
    }

    public function test_a_question_needs_four_answers_a_known_time_and_a_right_answer(): void
    {
        $this->actingAs($this->superAdmin());
        $set = QuizSet::create(['name' => 'Merdeka']);

        $this->post(route('admin.games.quiz.sets.questions.store', $set), [
            'text' => 'Half a question', 'answers' => ['One', 'Two', '', 'Four'], 'correct' => 7, 'seconds' => 45, 'points' => 'triple',
        ])->assertSessionHasErrors(['answers.2', 'correct', 'seconds', 'points']);

        $this->assertSame(0, $set->questions()->count());
    }

    public function test_questions_are_imported_from_a_file_saved_from_excel(): void
    {
        $this->actingAs($this->superAdmin());
        $set = QuizSet::create(['name' => 'Merdeka']);

        $csv = "\u{FEFF}Question,A,B,C,D,Correct,Seconds,Points\r\n"
            . "\"Capital of Malaysia?\",Ipoh,Kuala Lumpur,Kuching,Melaka,B,10,double\r\n"
            . "Two plus two?,3,4,5,6,2\r\n"
            . "No right answer,1,2,3,4,Z\r\n"
            . "Three answers only,1,2,3,,A\r\n";

        $this->post(route('admin.games.quiz.sets.import', $set), ['file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
            ->assertRedirect()->assertSessionHas('status');

        $questions = $set->questions()->get();

        $this->assertCount(2, $questions);
        $this->assertSame('Capital of Malaysia?', $questions[0]->text);
        $this->assertSame(1, $questions[0]->correct);
        $this->assertSame(10, $questions[0]->seconds);
        $this->assertSame('double', $questions[0]->points);
        $this->assertSame(1, $questions[1]->correct);
        $this->assertSame(20, $questions[1]->seconds);
        $this->assertSame('standard', $questions[1]->points);
        $this->assertStringContainsString('Skipped rows 4, 5', session('status'));
    }

    /* ---------------------------------------------------------------------
     | A session, as staff set it up
     * ------------------------------------------------------------------ */

    public function test_staff_save_a_draft_and_open_its_lobby_in_one_go(): void
    {
        $this->actingAs($this->superAdmin());
        $this->set();

        $this->get(route('admin.games.quiz.create'))->assertOk()->assertSee('New Quiz Session')->assertSee('Open The Lobby');

        $this->post(route('admin.games.quiz.store'), $this->form())->assertRedirect();
        $draft = QuizSession::firstOrFail();

        $this->assertSame(QuizSession::DRAFT, $draft->status);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $draft->code);
        $this->assertTrue($draft->give_icons);
        $this->assertFalse($draft->hall_of_fame);

        // A draft is nobody's business but the staff's.
        $this->get(route('games.quiz.play', ['code' => $draft->code]))->assertNotFound();

        $this->put(route('admin.games.quiz.update', $draft), $this->form(['name' => 'Family Day', 'hall_of_fame' => '1', 'then' => 'open']))
            ->assertRedirect(route('admin.games.quiz.show', $draft));

        $draft->refresh();
        $this->assertSame(QuizSession::LOBBY, $draft->status);
        $this->assertSame('Family Day', $draft->name);
        $this->assertTrue($draft->hall_of_fame);
        $this->assertCount(3, $draft->questions);

        $this->get(route('admin.games.quiz.show', $draft))->assertOk()->assertSee('Start Quiz')->assertSee($draft->spacedCode());
        $this->get(route('admin.games.quiz.index'))->assertOk()->assertSee('Family Day');
        $this->get(route('admin.games.quiz.edit', $draft))->assertOk()->assertSee('the questions are fixed');
    }

    public function test_a_session_keeps_its_own_copy_of_the_questions_once_the_lobby_is_open(): void
    {
        $quiz = $this->lobby();

        $quiz->set->questions()->delete();
        $quiz->set->delete();

        $quiz->refresh();
        $this->assertNull($quiz->quiz_set_id);
        $this->assertSame(3, $quiz->questionCount());
        $this->assertSame('Question 1?', $quiz->questions[0]['text']);
    }

    public function test_a_lobby_is_not_opened_on_an_empty_set(): void
    {
        $this->actingAs($this->superAdmin());
        $quiz = $this->quiz(['quiz_set_id' => QuizSet::create(['name' => 'Empty'])->id]);

        $this->post(route('admin.games.quiz.open', $quiz))->assertSessionHasErrors();
        $this->assertSame(QuizSession::DRAFT, $quiz->refresh()->status);
    }

    public function test_a_session_being_played_is_neither_changed_nor_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $quiz = $this->lobby();
        $this->joins($quiz, 'Aiman');
        $this->director()->start($quiz);

        $this->put(route('admin.games.quiz.update', $quiz), $this->form(['name' => 'Changed']))->assertSessionHasErrors();
        $this->delete(route('admin.games.quiz.destroy', $quiz))->assertSessionHasErrors();

        $this->assertSame('Family Day Quiz', $quiz->refresh()->name);
    }

    /* ---------------------------------------------------------------------
     | Joining
     * ------------------------------------------------------------------ */

    public function test_a_phone_joins_with_a_name_and_is_known_by_its_token_from_then_on(): void
    {
        $quiz = $this->lobby();

        $this->get(route('games.quiz.play', ['code' => $quiz->code]))->assertOk()->assertSee('quiz-play-root', false);

        $joined = $this->postJson(route('games.quiz.join', ['code' => $quiz->code]), ['name' => '  Aiman  ', 'avatar' => 7])
            ->assertOk()->assertJsonPath('joined', true)->assertJsonPath('state.me.name', 'Aiman')->assertJsonPath('state.me.avatar', 7);

        $token = $joined->json('token');
        $player = $quiz->players()->firstOrFail();

        // Only the hash is kept.
        $this->assertSame(hash('sha256', $token), $player->token_hash);
        $this->assertStringNotContainsString($token, json_encode($player->getAttributes()));

        $this->getJson(route('games.quiz.state', ['code' => $quiz->code]), ['X-Quiz-Token' => $token])
            ->assertOk()->assertJsonPath('me.name', 'Aiman')->assertJsonPath('status', 'lobby')->assertJsonPath('players', 1);

        // Without the token, or with somebody's guess, the feed knows nobody.
        $this->getJson(route('games.quiz.state', ['code' => $quiz->code]))->assertOk()->assertJsonMissingPath('me');
        $this->getJson(route('games.quiz.state', ['code' => $quiz->code]), ['X-Quiz-Token' => 'a-guess'])->assertOk()->assertJsonMissingPath('me');
    }

    public function test_names_are_tidied_and_a_rude_short_or_taken_one_is_refused(): void
    {
        $quiz = $this->lobby();
        $url = route('games.quiz.join', ['code' => $quiz->code]);

        $this->postJson($url, ['name' => 'Aiman'])->assertOk();
        $this->postJson($url, ['name' => 'AIMAN'])->assertStatus(422)->assertJsonPath('joined', false);
        $this->postJson($url, ['name' => 'A'])->assertStatus(422);
        $this->postJson($url, ['name' => 'A name far too long'])->assertStatus(422);
        $this->postJson($url, ['name' => 'B4bi'])->assertStatus(422);
        $this->postJson($url, ['name' => 'Siti'])->assertOk();

        $this->assertSame(['Aiman', 'Siti'], $quiz->players()->orderBy('id')->pluck('name')->all());

        $this->assertTrue(QuizNames::isRude('f.u.c.k'));
        $this->assertFalse(QuizNames::isRude('Hassan'));
        $this->assertFalse(QuizNames::isRude('Class 5 Bestari'));
    }

    public function test_a_rude_name_is_let_through_when_staff_switched_the_filter_off(): void
    {
        $quiz = $this->lobby(['block_rude' => false]);

        $this->postJson(route('games.quiz.join', ['code' => $quiz->code]), ['name' => 'Babi'])->assertOk();
    }

    public function test_icons_are_given_chosen_or_left_out_as_the_session_says(): void
    {
        $chosen = $this->director()->join($this->lobby(), 'Aiman', 9)['player'];
        $this->assertSame(9, $chosen->avatar);
        $this->assertStringEndsWith('images/games/quiz/avatars/avatar-09.svg', $chosen->avatarUrl());
        $this->assertFileExists(public_path(QuizPlayer::avatarPath(9)));

        $given = $this->director()->join($this->lobby(['code' => '111111', 'change_icon' => false]), 'Aiman', 9)['player'];
        $this->assertContains($given->avatar, array_keys(QuizPlayer::AVATARS));

        $none = $this->director()->join($this->lobby(['code' => '222222', 'give_icons' => false]), 'Aiman', 9)['player'];
        $this->assertNull($none->avatar);
        $this->assertNull($none->avatarUrl());
    }

    public function test_a_full_lobby_takes_nobody_else(): void
    {
        $quiz = $this->lobby(['max_players' => 2]);

        $this->joins($quiz, 'Aiman');
        $this->joins($quiz, 'Siti');

        $this->assertSame('This quiz is full.', $this->director()->join($quiz, 'Wei Jie', null)['refusal']);
    }

    public function test_a_quiz_for_registered_players_takes_only_somebody_signed_in(): void
    {
        $quiz = $this->lobby(['join_mode' => 'registered']);
        $url = route('games.quiz.join', ['code' => $quiz->code]);

        $this->postJson($url, ['name' => 'Anybody'])->assertStatus(422);
        $this->get(route('games.quiz.play', ['code' => $quiz->code]))->assertOk();

        $player = $this->asPlayer($this->player(['display_name' => 'Nur Aisyah']));

        $first = $this->postJson($url, ['name' => 'Ignored'])->assertOk()->assertJsonPath('state.me.name', 'Nur Aisyah')->json('token');

        // The same person on another phone is the same player; the new phone takes over.
        $second = $this->postJson($url, [])->assertOk()->json('token');

        $this->assertNotSame($first, $second);
        $this->assertSame(1, $quiz->players()->count());
        $this->assertSame($player->id, $quiz->players()->value('game_player_id'));
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function test_a_question_is_kept_from_the_phones_until_it_opens_and_its_answer_until_it_closes(): void
    {
        $quiz = $this->lobby();
        [, $token] = $this->joins($quiz, 'Aiman');
        $this->joins($quiz, 'Siti');
        $this->director()->start($quiz);

        $state = route('games.quiz.state', ['code' => $quiz->code]);
        $answer = route('games.quiz.answer', ['code' => $quiz->code]);
        $me = ['X-Quiz-Token' => $token];

        // Get ready: the clock is known, the question is not.
        $this->getJson($state, $me)->assertOk()->assertJsonPath('phase', 'question')
            ->assertJsonPath('question.seconds', 20)->assertJsonMissingPath('question.text')->assertJsonMissingPath('question.correct');
        $this->postJson($answer, ['choice' => 0], $me)->assertStatus(409)->assertJsonPath('taken', false);

        $this->wait(QuizDirector::GET_READY_MS + 2000);

        $this->getJson($state, $me)->assertJsonPath('question.text', 'Question 1?')
            ->assertJsonPath('question.answers.1', 'Bravo')->assertJsonMissingPath('question.correct')->assertJsonPath('me.correct', null);

        $this->postJson($answer, ['choice' => 0], $me)->assertOk()->assertJsonPath('taken', true)
            ->assertJsonPath('state.me.choice', 0)->assertJsonPath('state.me.correct', null)->assertJsonMissingPath('state.question.correct');

        // One answer a question.
        $this->postJson($answer, ['choice' => 1], $me)->assertStatus(409);
        $this->assertSame(1, QuizAnswer::count());

        // Time runs out for the other player: whoever asks next closes it.
        $this->wait(20000);

        $this->getJson($state, $me)->assertJsonPath('phase', 'reveal')->assertJsonPath('question.correct', 0)
            ->assertJsonPath('me.correct', true)->assertJsonPath('me.standing', 1);

        $this->assertSame(QuizDirector::pointsFor(['points' => 'standard', 'seconds' => 20], 2000), (int) $this->getJson($state, $me)->json('me.score'));
    }

    public function test_an_answer_needs_the_token_and_one_of_the_four_choices(): void
    {
        $quiz = $this->lobby();
        [, $token] = $this->joins($quiz, 'Aiman');
        $this->joins($quiz, 'Siti');
        $this->director()->start($quiz);
        $this->wait(QuizDirector::GET_READY_MS + 100);

        $answer = route('games.quiz.answer', ['code' => $quiz->code]);

        $this->postJson($answer, ['choice' => 0])->assertStatus(401);
        $this->postJson($answer, ['choice' => 0], ['X-Quiz-Token' => 'a-guess'])->assertStatus(401);
        $this->postJson($answer, ['choice' => 'first'], ['X-Quiz-Token' => $token])->assertStatus(422);
        $this->postJson($answer, ['choice' => 4], ['X-Quiz-Token' => $token])->assertStatus(409);

        $this->assertSame(0, QuizAnswer::count());
    }

    public function test_points_fall_from_all_to_half_and_a_wrong_answer_earns_none(): void
    {
        $standard = ['points' => 'standard', 'seconds' => 20];

        $this->assertSame(1000, QuizDirector::pointsFor($standard, 0));
        $this->assertSame(750, QuizDirector::pointsFor($standard, 10000));
        $this->assertSame(500, QuizDirector::pointsFor($standard, 20000));
        $this->assertSame(500, QuizDirector::pointsFor($standard, 99000));
        $this->assertSame(2000, QuizDirector::pointsFor(['points' => 'double', 'seconds' => 10], 0));
        $this->assertSame(0, QuizDirector::pointsFor(['points' => 'none', 'seconds' => 10], 0));
    }

    public function test_the_question_closes_as_soon_as_everybody_has_answered(): void
    {
        $quiz = $this->lobby();
        [$aiman] = $this->joins($quiz, 'Aiman');
        [$siti] = $this->joins($quiz, 'Siti');
        $this->director()->start($quiz);

        $this->wait(QuizDirector::GET_READY_MS + 1000);
        $this->assertNull($this->director()->answer($quiz->refresh(), $siti, 0));
        $this->assertSame(QuizSession::QUESTION, $quiz->refresh()->phase);

        $this->wait(3000);
        $this->assertNull($this->director()->answer($quiz, $aiman, 2));
        $this->assertSame(QuizSession::REVEAL, $quiz->refresh()->phase);

        // Right and quick beats wrong; the streak counts the right ones in a row.
        $this->assertSame([1, 975, 1], [$siti->refresh()->standing, $siti->score, $siti->streak]);
        $this->assertSame([2, 0, 0], [$aiman->refresh()->standing, $aiman->score, $aiman->streak]);
    }

    public function test_a_whole_quiz_runs_from_the_lobby_to_the_podium(): void
    {
        $quiz = $this->lobby(['prize_places' => 2, 'hall_of_fame' => true]);
        [$aiman] = $this->joins($quiz, 'Aiman');
        [$siti] = $this->joins($quiz, 'Siti');
        [$wei] = $this->joins($quiz, 'Wei Jie');
        $director = $this->director();
        $screen = route('games.quiz.state', ['code' => $quiz->code, 'screen' => 1]);

        $this->getJson($screen)->assertJsonPath('players', 3)->assertJsonPath('lobby.0.name', 'Aiman')->assertJsonPath('lobby.2.name', 'Wei Jie');

        $this->assertNull($director->start($quiz));

        // Aiman is always right, Siti is right but slower, Wei Jie is always wrong.
        foreach ([0, 1, 2] as $index) {
            $quiz->refresh();
            $this->assertSame([QuizSession::QUESTION, $index], [$quiz->phase, $quiz->current_index]);

            $this->wait(QuizDirector::GET_READY_MS + 1000);
            $director->answer($quiz, $aiman, $index);
            $this->getJson($screen)->assertJsonPath('answered', 1)->assertJsonMissingPath('counts');

            $this->wait(4000);
            $director->answer($quiz, $siti, $index);
            $director->answer($quiz, $wei, 3);

            $this->getJson($screen)->assertJsonPath('phase', 'reveal')->assertJsonPath('question.correct', $index)
                ->assertJsonPath('counts.' . $index, 2)->assertJsonPath('counts.3', 1);

            // Reveal, then the leaderboard, then the next question; after the last one, the podium.
            $director->next($quiz->refresh());

            if ($index < 2) {
                $this->getJson($screen)->assertJsonPath('phase', 'scores')->assertJsonPath('top.0.name', 'Aiman')
                    ->assertJsonPath('top.1.name', 'Siti')->assertJsonPath('fastest.name', 'Aiman');
                $director->next($quiz->refresh());
            }
        }

        $quiz->refresh();
        $this->assertSame(QuizSession::FINISHED, $quiz->status);
        $this->assertNotNull($quiz->finished_at);
        $this->assertSame([1, 2, 3], [$aiman->refresh()->place, $siti->refresh()->place, $wei->refresh()->place]);
        $this->assertSame(3 * 975, $aiman->score);
        $this->assertSame(3 * 875, $siti->score);
        $this->assertSame(0, $wei->score);
        $this->assertSame(['Aiman', 'Siti'], $director->winners($quiz)->pluck('name')->all());

        $this->getJson($screen)->assertJsonPath('status', 'finished')->assertJsonPath('podium.0.name', 'Aiman')->assertJsonPath('prize_places', 2);

        // Nobody else joins a quiz that is over, and its page still opens.
        $this->postJson(route('games.quiz.join', ['code' => $quiz->code]), ['name' => 'Late'])->assertStatus(422);
        $this->get(route('games.quiz.play', ['code' => $quiz->code]))->assertOk();
        $this->get(route('games.quiz.screen', ['code' => $quiz->code]))->assertOk()->assertSee('quiz-screen-root', false);

        PublicGames::flush();
        $this->get(route('games.hall-of-fame'))->assertOk()->assertSee('Smart Quiz winners')->assertSee('Family Day Quiz')
            ->assertSee('Aiman')->assertSee('Siti')->assertDontSee('Wei Jie');
    }

    public function test_winners_stay_out_of_the_hall_of_fame_when_the_host_unticked_it(): void
    {
        $quiz = $this->lobby(['hall_of_fame' => false]);
        $this->joins($quiz, 'Aiman');
        $this->director()->start($quiz);
        $this->director()->finish($quiz);

        $this->assertSame(1, $quiz->players()->value('place'));
        $this->get(route('games.hall-of-fame'))->assertOk()->assertDontSee('Smart Quiz winners');
    }

    public function test_equal_points_are_parted_by_time(): void
    {
        $quiz = $this->lobby();
        [$slow] = $this->joins($quiz, 'Slow');
        [$quick] = $this->joins($quiz, 'Quick');

        $slow->update(['score' => 1500, 'time_ms' => 9000]);
        $quick->update(['score' => 1500, 'time_ms' => 4000]);

        $this->director()->start($quiz);
        $this->director()->finish($quiz);

        $this->assertSame(1, $quick->refresh()->place);
        $this->assertSame(2, $slow->refresh()->place);
    }

    public function test_a_session_that_runs_by_itself_moves_on_after_a_few_seconds(): void
    {
        $quiz = $this->lobby(['advance' => 'auto', 'leaderboard' => 'end']);
        [$aiman] = $this->joins($quiz, 'Aiman');
        $director = $this->director();
        $director->start($quiz);

        $this->wait(QuizDirector::GET_READY_MS + 500);
        $director->answer($quiz, $aiman, 0);
        $this->assertSame(QuizSession::REVEAL, $quiz->refresh()->phase);

        $this->wait(QuizDirector::AUTO_MS - 1000);
        $this->assertSame(0, $director->tick($quiz->refresh())->current_index);

        // Straight to the next question: this session shows no leaderboard in between.
        $this->wait(1500);
        $director->tick($quiz->refresh());
        $this->assertSame([QuizSession::QUESTION, 1], [$quiz->refresh()->phase, $quiz->current_index]);

        // A second phone noticing the same moment does not skip a question.
        $director->next($quiz, 12345);
        $this->assertSame(1, $quiz->refresh()->current_index);
    }

    public function test_a_session_whose_host_presses_next_waits_for_the_host(): void
    {
        $quiz = $this->lobby();
        [$aiman] = $this->joins($quiz, 'Aiman');
        $this->director()->start($quiz);
        $this->wait(QuizDirector::GET_READY_MS + 500);
        $this->director()->answer($quiz, $aiman, 0);

        $this->wait(600000);
        $this->getJson(route('games.quiz.state', ['code' => $quiz->code]))->assertJsonPath('phase', 'reveal')->assertJsonPath('index', 0);
    }

    public function test_somebody_who_joins_late_plays_from_the_next_question(): void
    {
        $quiz = $this->lobby();
        [$aiman] = $this->joins($quiz, 'Aiman');
        $this->director()->start($quiz);

        [$late] = $this->joins($quiz->refresh(), 'Late');

        $this->wait(QuizDirector::GET_READY_MS + 500);
        $this->director()->answer($quiz, $aiman, 0);
        $this->assertSame(QuizSession::QUESTION, $quiz->refresh()->phase);

        $this->director()->answer($quiz, $late, 1);
        $this->assertSame(QuizSession::REVEAL, $quiz->refresh()->phase);
        $this->assertSame(2, $late->refresh()->standing);
    }

    /* ---------------------------------------------------------------------
     | The host
     * ------------------------------------------------------------------ */

    public function test_the_host_runs_the_quiz_from_the_staff_page(): void
    {
        $this->actingAs($this->superAdmin());
        $quiz = $this->lobby();

        // Nobody to play with.
        $this->post(route('admin.games.quiz.start', $quiz))->assertSessionHasErrors();
        $this->assertSame(QuizSession::LOBBY, $quiz->refresh()->status);

        [$aiman] = $this->joins($quiz, 'Aiman');
        [$rude] = $this->joins($quiz, 'Budak Nakal');

        $this->getJson(route('admin.games.quiz.host', $quiz))->assertOk()->assertJsonPath('status', 'lobby')
            ->assertJsonPath('players', 2)->assertJsonPath('answered', null)->assertJsonCount(2, 'newest');

        // Removed: off the screens, and their phone is told. The name stays taken.
        $this->delete(route('admin.games.quiz.players.remove', [$quiz, $rude]))->assertRedirect();
        $this->assertNotNull($rude->refresh()->removed_at);
        $this->getJson(route('admin.games.quiz.host', $quiz))->assertJsonPath('players', 1);
        $this->assertSame('That name is taken here. Try another.', $this->director()->join($quiz, 'budak nakal', null)['refusal']);

        $this->post(route('admin.games.quiz.start', $quiz))->assertRedirect();
        $this->assertSame(QuizSession::PLAYING, $quiz->refresh()->status);
        $this->get(route('admin.games.quiz.show', $quiz))->assertOk()->assertSee('Close The Question Now');

        $this->assertSame('You are no longer in this quiz.', $this->director()->answer($quiz, $rude, 0));

        // Next closes the question, then shows the leaderboard, then opens the next one.
        $this->post(route('admin.games.quiz.next', $quiz))->assertRedirect();
        $this->assertSame(QuizSession::REVEAL, $quiz->refresh()->phase);
        $this->get(route('admin.games.quiz.show', $quiz))->assertSee('Show The Leaderboard');

        $this->post(route('admin.games.quiz.next', $quiz));
        $this->assertSame(QuizSession::SCORES, $quiz->refresh()->phase);

        $this->post(route('admin.games.quiz.next', $quiz));
        $this->assertSame([QuizSession::QUESTION, 1], [$quiz->refresh()->phase, $quiz->current_index]);

        $this->post(route('admin.games.quiz.end', $quiz))->assertRedirect();
        $this->assertSame(QuizSession::FINISHED, $quiz->refresh()->status);
        $this->assertSame(1, $aiman->refresh()->place);
        $this->assertNull($rude->refresh()->place);

        $this->get(route('admin.games.quiz.show', $quiz))->assertOk()->assertSee('Winners')->assertSee('Aiman')->assertDontSee('Start Quiz');

        $this->delete(route('admin.games.quiz.destroy', $quiz))->assertRedirect(route('admin.games.quiz.index'));
        $this->assertSame(0, QuizSession::count() + QuizPlayer::count());
    }

    public function test_one_sessions_player_is_not_removed_through_another_session(): void
    {
        $this->actingAs($this->superAdmin());
        $quiz = $this->lobby();
        $other = $this->lobby(['code' => '111111']);
        [$player] = $this->joins($other, 'Aiman');

        $this->delete(route('admin.games.quiz.players.remove', [$quiz, $player]))->assertNotFound();
        $this->assertNull($player->refresh()->removed_at);
    }

    public function test_the_marshal_looks_but_does_not_run_or_change_a_quiz(): void
    {
        $quiz = $this->lobby();
        $this->joins($quiz, 'Aiman');
        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.quiz.index'))->assertOk();
        $this->get(route('admin.games.quiz.show', $quiz))->assertOk()->assertDontSee('Start Quiz');
        $this->get(route('admin.games.quiz.sets.show', $quiz->set))->assertOk()->assertDontSee('Add A Question');

        $this->post(route('admin.games.quiz.start', $quiz))->assertForbidden();
        $this->get(route('admin.games.quiz.create'))->assertForbidden();
        $this->post(route('admin.games.quiz.sets.store'), ['name' => 'Mine'])->assertForbidden();
    }

    /* ---------------------------------------------------------------------
     | Where it shows on the site
     * ------------------------------------------------------------------ */

    public function test_a_typed_code_leads_to_the_quiz_and_a_wrong_one_says_so(): void
    {
        $quiz = $this->lobby();

        $this->get(route('games.quiz'))->assertOk()->assertSee('Quiz code')->assertSee('Family Day Quiz');
        $this->get(route('games.quiz', ['code' => '482 913']))->assertRedirect(route('games.quiz.play', ['code' => $quiz->code]));
        $this->get(route('games.quiz', ['code' => '000000']))->assertOk()->assertSee('No quiz is open with that code');
        $this->get('/games/quiz/000000')->assertNotFound();
        $this->getJson('/games/quiz/000000/state.json')->assertNotFound();

        PublicGames::flush();
        $this->get(route('games'))->assertOk()->assertSee('Family Day Quiz')->assertSee('Smart Quiz');
    }

    public function test_the_quiz_is_shut_with_the_games_module(): void
    {
        $quiz = $this->lobby();
        $this->switchGames(false);

        $this->get(route('games.quiz'))->assertNotFound();
        $this->get(route('games.quiz.play', ['code' => $quiz->code]))->assertNotFound();
        $this->getJson(route('games.quiz.state', ['code' => $quiz->code]))->assertNotFound();
    }

    public function test_quiz_is_not_an_address_a_challenge_may_take(): void
    {
        $this->assertContains('quiz', GameChallenge::RESERVED_SLUGS);
    }

    public function test_the_feed_and_the_answers_are_served_without_a_session(): void
    {
        foreach (['games.quiz.state', 'games.quiz.answer'] as $name) {
            $middleware = app('router')->getRoutes()->getByName($name)->gatherMiddleware();

            $this->assertNotContains('web', $middleware, $name);
            $this->assertContains('games.enabled', $middleware, $name);
        }
    }

    public function test_the_quiz_has_its_place_in_the_staff_menu(): void
    {
        $this->assertContains('Quiz', $this->gamesMenuFor($this->superAdmin()));
    }
}
