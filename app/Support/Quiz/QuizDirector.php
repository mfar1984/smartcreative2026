<?php

namespace App\Support\Quiz;

use App\Models\GamePlayer;
use App\Models\QuizAnswer;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What happens in a quiz session, and when.
 *
 * A session goes draft, lobby, playing, finished. While it is being played it
 * is in one of three phases for the question it is on:
 *
 *   question   the question is on the screen and phones may answer. It opens a
 *              few seconds after it is announced (so every phone has heard of
 *              it before the clock starts) and closes when its time is up, or
 *              sooner when everybody has answered;
 *   reveal     the right answer and how many chose each;
 *   scores     the leaderboard, when the session shows one after every question.
 *
 * THERE IS NO PUSH. Phones and the big screen ask for the state about once a
 * second, and every one of them counts down on the server's clock. So nothing
 * here waits or sleeps: a question whose time has passed is closed by the
 * first request that notices (tick), under a lock, and by nobody else.
 *
 * Points are added to a player's score when the question closes, not when the
 * answer arrives, so a leaderboard never gives away who has answered right
 * while others are still thinking.
 */
class QuizDirector
{
    /** From announcing a question to opening it. */
    public const GET_READY_MS = 3000;

    /** How long the answer and the leaderboard stay up when the quiz moves on by itself. */
    public const AUTO_MS = 5000;

    /** An answer sent as the clock reached zero is still on its way; it is taken this much late. */
    public const LATE_MS = 400;

    /** How many of the lobby the big screen is told about; the newest. */
    private const LOBBY_SHOWN = 60;

    public static function nowMs(): int
    {
        return (int) now()->getTimestampMs();
    }

    /* ---------------------------------------------------------------------
     | Before it is played
     * ------------------------------------------------------------------ */

    /** From draft to lobby: players can join from here. Returns why not, or null. */
    public function openLobby(QuizSession $session): ?string
    {
        if ($session->status !== QuizSession::DRAFT) {
            return 'Only a draft can be opened.';
        }

        $questions = $session->set?->questions->map(fn (QuizQuestion $question) => $question->forSession())->all() ?? [];

        if ($questions === []) {
            return 'This session has no questions. Choose a set that has some, or add them in the Question Bank.';
        }

        $session->update(['status' => QuizSession::LOBBY, 'questions' => $questions, 'current_index' => -1, 'phase' => null]);

        return null;
    }

    /**
     * Somebody joins. The token is what their phone proves itself with from
     * then on; it is handed over once, here, and only its hash is kept.
     *
     * @return array{player: ?QuizPlayer, token: ?string, refusal: ?string}
     */
    public function join(QuizSession $session, string $name, ?int $avatar, ?GamePlayer $known = null): array
    {
        $refuse = fn (string $why) => ['player' => null, 'token' => null, 'refusal' => $why];

        if (! $session->isOpen()) {
            return $refuse('This quiz is not taking players.');
        }

        $registered = $session->join_mode === 'registered';

        if ($registered && $known === null) {
            return $refuse('Sign in first to join this quiz.');
        }

        $name = $registered ? Str::limit(QuizNames::tidy($known->label()), 40, '') : QuizNames::tidy($name);

        if (! $registered && ! QuizNames::lengthIsRight($name)) {
            return $refuse(sprintf('Use a name of %d to %d letters.', QuizNames::SHORTEST, QuizNames::LONGEST));
        }

        if (! $registered && $session->block_rude && QuizNames::isRude($name)) {
            return $refuse('Please choose another name.');
        }

        $token = Str::random(48);

        // A registered player joining again (another phone, a cleared browser)
        // is the same player: the new phone takes over.
        if ($registered) {
            $mine = $session->players()->where('game_player_id', $known->getKey())->first();

            if ($mine !== null) {
                if ($mine->removed_at !== null) {
                    return $refuse('The host has removed you from this quiz.');
                }

                $mine->update(['token_hash' => QuizPlayer::hashToken($token)]);

                return ['player' => $mine, 'token' => $token, 'refusal' => null];
            }
        }

        $avatar = match (true) {
            ! $session->give_icons => null,
            $session->change_icon && array_key_exists((int) $avatar, QuizPlayer::AVATARS) => (int) $avatar,
            default => random_int(1, count(QuizPlayer::AVATARS)),
        };

        try {
            return DB::transaction(function () use ($session, $name, $avatar, $known, $token, $refuse) {
                // Locked so two phones cannot both take the last place.
                $live = QuizSession::query()->lockForUpdate()->findOrFail($session->getKey());

                if ($live->activePlayers()->count() >= $live->max_players) {
                    return $refuse('This quiz is full.');
                }

                if ($live->players()->where('name_key', QuizNames::key($name))->exists()) {
                    return $refuse('That name is taken here. Try another.');
                }

                $player = $live->players()->create([
                    'game_player_id' => $known?->getKey(),
                    'name' => $name,
                    'name_key' => QuizNames::key($name),
                    'avatar' => $avatar,
                    'token_hash' => QuizPlayer::hashToken($token),
                ]);

                return ['player' => $player, 'token' => $token, 'refusal' => null];
            });
        } catch (UniqueConstraintViolationException) {
            return $refuse('That name is taken here. Try another.');
        }
    }

    /** The host takes somebody out. Their phone is told; their name stays taken. */
    public function remove(QuizPlayer $player): void
    {
        $player->update(['removed_at' => now()]);
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function start(QuizSession $session): ?string
    {
        if ($session->status !== QuizSession::LOBBY) {
            return 'Open the lobby first.';
        }

        if ($session->activePlayers()->count() === 0) {
            return 'Nobody has joined yet.';
        }

        $session->update(['status' => QuizSession::PLAYING, 'started_at' => now()]);
        $this->openQuestion($session, 0);

        return null;
    }

    private function openQuestion(QuizSession $session, int $index): void
    {
        $now = self::nowMs();
        $opens = $now + self::GET_READY_MS;

        $session->update([
            'phase' => QuizSession::QUESTION,
            'current_index' => $index,
            'phase_at_ms' => $now,
            'opens_at_ms' => $opens,
            'closes_at_ms' => $opens + ((int) $session->questions[$index]['seconds']) * 1000,
        ]);
    }

    /** What a correct answer earns: all of it at once, falling to half as the time runs out. */
    public static function pointsFor(array $question, int $ms): int
    {
        $most = QuizQuestion::POINTS[$question['points']] ?? QuizQuestion::POINTS['standard'];
        $whole = max(1, ((int) $question['seconds']) * 1000);

        return (int) round($most * (1 - (min($ms, $whole) / $whole) / 2));
    }

    /** One player's answer to the question that is open. Returns why not, or null. */
    public function answer(QuizSession $session, QuizPlayer $player, int $choice): ?string
    {
        $now = self::nowMs();
        $question = $session->currentQuestion();

        if ($player->removed_at !== null) {
            return 'You are no longer in this quiz.';
        }

        if ($session->status !== QuizSession::PLAYING || $session->phase !== QuizSession::QUESTION || $question === null) {
            return 'This question is closed.';
        }

        if ($now < $session->opens_at_ms) {
            return 'Wait for the question.';
        }

        if ($now > $session->closes_at_ms + self::LATE_MS) {
            return 'Time is up.';
        }

        if ($choice < 0 || $choice >= count($question['answers'])) {
            return 'Choose one of the answers.';
        }

        $ms = max(0, min($now, $session->closes_at_ms) - $session->opens_at_ms);
        $correct = $choice === (int) $question['correct'];

        try {
            QuizAnswer::create([
                'quiz_session_id' => $session->getKey(),
                'quiz_player_id' => $player->getKey(),
                'question_index' => $session->current_index,
                'choice' => $choice,
                'is_correct' => $correct,
                'ms' => $ms,
                'points' => $correct ? self::pointsFor($question, $ms) : 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'You have already answered.';
        }

        // Nobody left to wait for.
        if ($this->answeredCount($session) >= $session->activePlayers()->count()) {
            $this->closeQuestion($session);
        }

        return null;
    }

    /** How many of the players still in it have answered the current question. */
    public function answeredCount(QuizSession $session): int
    {
        return $session->answers()
            ->where('question_index', $session->current_index)
            ->whereHas('player', fn ($query) => $query->whereNull('removed_at'))
            ->count();
    }

    /**
     * Close the open question: add what each answer earned, and work out who
     * stands where. Safe to call from many requests at once; one of them does it.
     */
    public function closeQuestion(QuizSession $session): void
    {
        DB::transaction(function () use ($session) {
            $live = QuizSession::query()->lockForUpdate()->find($session->getKey());

            if ($live === null || $live->status !== QuizSession::PLAYING || $live->phase !== QuizSession::QUESTION) {
                return;
            }

            $answers = $live->answers()->where('question_index', $live->current_index)->get()->keyBy('quiz_player_id');

            foreach ($live->activePlayers()->get() as $player) {
                $answer = $answers->get($player->getKey());
                $right = $answer !== null && $answer->is_correct;

                $player->update([
                    'score' => $player->score + ($answer?->points ?? 0),
                    'time_ms' => $player->time_ms + ($right ? $answer->ms : 0),
                    'streak' => $right ? $player->streak + 1 : 0,
                    'last_gain' => $answer?->points ?? 0,
                ]);
            }

            $this->rank($live);

            $live->update(['phase' => QuizSession::REVEAL, 'phase_at_ms' => self::nowMs()]);
        });

        $session->refresh();
    }

    /** Most points first; of two equal scores, whoever was quicker with their correct answers. */
    private function rank(QuizSession $session): void
    {
        $standing = 0;

        foreach ($session->activePlayers()->orderByDesc('score')->orderBy('time_ms')->orderBy('id')->get() as $player) {
            $standing++;
            $player->update(['previous_standing' => $player->standing, 'standing' => $standing]);
        }
    }

    /**
     * Move on one step: what the host's Next button does, and what a session
     * that runs by itself does when its few seconds are up.
     *
     * $onlyIfPhaseAt guards the automatic step: of all the phones that notice
     * the time is up, only the first finds the phase still where it was.
     */
    public function next(QuizSession $session, ?int $onlyIfPhaseAt = null): ?string
    {
        if ($session->status !== QuizSession::PLAYING) {
            return 'The quiz is not being played.';
        }

        if ($session->phase === QuizSession::QUESTION) {
            $this->closeQuestion($session);

            return null;
        }

        DB::transaction(function () use ($session, $onlyIfPhaseAt) {
            $live = QuizSession::query()->lockForUpdate()->find($session->getKey());

            if ($live === null || $live->status !== QuizSession::PLAYING || $live->phase === QuizSession::QUESTION) {
                return;
            }

            if ($onlyIfPhaseAt !== null && $live->phase_at_ms !== $onlyIfPhaseAt) {
                return;
            }

            if ($live->onLastQuestion()) {
                $this->conclude($live);
            } elseif ($live->phase === QuizSession::REVEAL && $live->leaderboard === 'every') {
                $live->update(['phase' => QuizSession::SCORES, 'phase_at_ms' => self::nowMs()]);
            } else {
                $this->openQuestion($live, $live->current_index + 1);
            }
        });

        $session->refresh();

        return null;
    }

    /** Whatever the clock says is due. Called by every request for the state. */
    public function tick(QuizSession $session): QuizSession
    {
        if ($session->status !== QuizSession::PLAYING) {
            return $session;
        }

        $now = self::nowMs();

        if ($session->phase === QuizSession::QUESTION && $now >= $session->closes_at_ms + self::LATE_MS) {
            $this->closeQuestion($session);
        } elseif ($session->advance === 'auto'
            && in_array($session->phase, [QuizSession::REVEAL, QuizSession::SCORES], true)
            && $now >= $session->phase_at_ms + self::AUTO_MS) {
            $this->next($session, $session->phase_at_ms);
        }

        return $session;
    }

    /** The host ends it, wherever it is. An open question is thrown away, not counted. */
    public function finish(QuizSession $session): ?string
    {
        if (! $session->isOpen()) {
            return 'This quiz is not open.';
        }

        DB::transaction(function () use ($session) {
            $live = QuizSession::query()->lockForUpdate()->find($session->getKey());

            if ($live !== null && $live->isOpen()) {
                $this->conclude($live);
            }
        });

        $session->refresh();

        return null;
    }

    private function conclude(QuizSession $session): void
    {
        // Ended before a single question closed: nobody has a standing yet.
        if ($session->activePlayers()->whereNull('standing')->exists()) {
            $this->rank($session);
        }

        foreach ($session->activePlayers()->get() as $player) {
            $player->update(['place' => $player->standing]);
        }

        $session->update([
            'status' => QuizSession::FINISHED,
            'phase' => null,
            'phase_at_ms' => self::nowMs(),
            'finished_at' => now(),
        ]);
    }

    /* ---------------------------------------------------------------------
     | What the phones and the screens are told
     * ------------------------------------------------------------------ */

    /** Everybody who finished in a place that wins, best first. */
    public function winners(QuizSession $session)
    {
        return $session->activePlayers()->whereNotNull('place')->where('place', '<=', $session->prize_places)->orderBy('place')->get();
    }

    /**
     * How the session stands, for one phone ($me), for the big screen
     * ($screen), or for anybody.
     *
     * A phone's answer costs three small queries. The big screen's costs more
     * (it shows counts and lists), and there are one or two of those in a hall.
     * A question's text and answers are left out until the moment it opens.
     */
    public function state(QuizSession $session, ?QuizPlayer $me = null, bool $screen = false): array
    {
        $now = self::nowMs();
        $question = $session->currentQuestion();
        $playing = $session->status === QuizSession::PLAYING;
        $shown = $playing && in_array($session->phase, [QuizSession::REVEAL, QuizSession::SCORES], true);

        $state = [
            'server_now' => $now,
            'status' => $session->status,
            'phase' => $session->phase,
            'name' => $session->name,
            'index' => $session->current_index,
            'total' => $session->questionCount(),
        ];

        if ($screen || $session->status === QuizSession::LOBBY) {
            $state['players'] = $session->activePlayers()->count();
        }

        if ($screen && $session->status === QuizSession::LOBBY) {
            $state['lobby'] = $session->activePlayers()->latest('id')->limit(self::LOBBY_SHOWN)->get()
                ->reverse()->values()->map(fn (QuizPlayer $player) => $player->forScreen())->all();
        }

        if ($playing && $question !== null) {
            $state['question'] = [
                'opens_at' => $session->opens_at_ms,
                'closes_at' => $session->closes_at_ms,
                'seconds' => (int) $question['seconds'],
                'points' => $question['points'],
            ];

            if ($now >= $session->opens_at_ms || $shown) {
                $state['question'] += ['text' => $question['text'], 'image' => $question['image'] ?? null, 'answers' => $question['answers']];
            }

            if ($shown) {
                $state['question']['correct'] = (int) $question['correct'];
            }

            if ($screen && $session->phase === QuizSession::QUESTION) {
                $state['answered'] = $this->answeredCount($session);
            }

            if ($screen && $shown) {
                $counts = $session->answers()->where('question_index', $session->current_index)
                    ->selectRaw('choice, COUNT(*) as chosen')->groupBy('choice')->pluck('chosen', 'choice');

                $state['counts'] = array_map(fn (int $choice) => (int) ($counts[$choice] ?? 0), array_keys($question['answers']));
            }

            if ($screen && $session->phase === QuizSession::SCORES) {
                $state['top'] = $this->top($session, 5);

                $fastest = $session->answers()->with('player')->where('question_index', $session->current_index)
                    ->where('is_correct', true)->orderBy('ms')->first();

                $state['fastest'] = $fastest?->player ? ['name' => $fastest->player->name, 'ms' => $fastest->ms] : null;
            }
        }

        if ($session->status === QuizSession::FINISHED) {
            $state['podium'] = $this->top($session, max(5, (int) $session->prize_places));
            $state['prize_places'] = (int) $session->prize_places;
        }

        if ($me !== null) {
            $answer = $playing ? $me->answers()->where('question_index', $session->current_index)->first() : null;

            $state['me'] = [
                'id' => $me->getKey(),
                'name' => $me->name,
                'avatar' => $me->avatar,
                'score' => $me->score,
                'standing' => $me->standing,
                'place' => $me->place,
                'streak' => $me->streak,
                'removed' => $me->removed_at !== null,
                'choice' => $answer?->choice,
                // Only once the question has closed: until then nobody is told.
                'correct' => $shown ? (bool) ($answer?->is_correct) : null,
                'gain' => $shown ? $me->last_gain : null,
            ];
        }

        return $state;
    }

    /** The best few, as a leaderboard shows them. */
    private function top(QuizSession $session, int $many): array
    {
        return $session->activePlayers()->whereNotNull('standing')->orderBy('standing')->limit($many)->get()
            ->map(fn (QuizPlayer $player) => $player->forScreen() + [
                'score' => $player->score,
                'gain' => $player->last_gain,
                'standing' => $player->standing,
                // Up, down, or where they were. Null the first time there is a table.
                'move' => $player->previous_standing === null ? null : $player->previous_standing <=> $player->standing,
            ])->all();
    }
}
