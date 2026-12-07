<?php

namespace App\Http\Controllers\Games;

use App\Games\GameRegistry;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundSetup;
use App\Support\Games\AttemptGate;
use App\Support\Games\AttemptLedger;
use App\Support\Games\AttemptRefused;
use App\Support\Games\FinishedAttempt;
use App\Support\Games\ResultIntake;
use App\Support\Games\ResultRefused;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundMoment;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Playing: the page a game runs on, and the three calls a run makes.
 *
 *   play     the page. Spends nothing.
 *   start    hands out a run. This is where an attempt is spent.
 *   finish   takes its result.
 *   abandon  the player quit, restarted or left.
 *
 * `play` and `start` belong to a signed-in player and sit behind a session.
 * `finish` and `abandon` are reached with the run's token and nothing else; see
 * ResultIntake for why.
 *
 * Every answer to the browser carries `server_now`. The page works out once how
 * far its own clock is from the server's and counts every deadline on the
 * server's, so a phone whose clock is three minutes out still shows the same
 * time left as the screen at the booth.
 */
class AttemptController extends Controller
{
    /** The longest body a result may arrive in. A long run's recording is about 40 KB. */
    private const LARGEST_RESULT_BYTES = 300_000;

    public function __construct(
        private readonly AttemptGate $gate,
        private readonly AttemptLedger $ledger,
        private readonly ResultIntake $intake,
    ) {
    }

    /* ---------------------------------------------------------------------
     | The page
     * ------------------------------------------------------------------ */

    public function play(Request $request, GameChallenge $challenge, Game $game)
    {
        $this->mustBePublic($challenge);

        /** @var GamePlayer $player */
        $player = Auth::guard('player')->user();
        $back = redirect()->route('games.challenge', $challenge);

        if (! $player->hasJoined($challenge)) {
            return $back->withErrors(['accept' => 'Join this challenge before playing. Tick the box below.']);
        }

        $now = now();
        $moment = $challenge->isRunning() ? RoundClock::at($challenge, $now) : null;
        [$round, $setup] = $this->whatIsPlayed($challenge, $game, $moment);

        // With no round on there is no stage to show and nothing to wait for on
        // this page. The challenge page says where things stand.
        if ($round === null || $setup === null) {
            $refusal = $this->gate->refusalFor($player, $challenge, $game, $now);

            return $back->withErrors(['play' => $refusal?->getMessage() ?? 'There is no round on at the moment.']);
        }

        $definition = GameRegistry::for($game);
        $refusal = $this->gate->refusalFor($player, $challenge, $game, $now);
        $used = $this->ledger->usedBy($player, $round, $game);

        return response()
            ->view('pages.games.play', [
                'challenge' => $challenge,
                'game' => $game,
                'entry' => $definition->clientEntry(),
                'config' => [
                    'mode' => 'challenge',
                    'urls' => [
                        'start' => route('games.attempts.start', [$challenge, $game]),
                        // The token is not known until a run starts. The page puts
                        // it where the placeholder is.
                        'finish' => route('games.attempts.finish', ['token' => '__TOKEN__']),
                        'abandon' => route('games.attempts.abandon', ['token' => '__TOKEN__']),
                        'exit' => route('games.challenge', $challenge),
                    ],
                    'csrf' => csrf_token(),
                    'player' => $player->label(),
                    'challenge' => $challenge->name,
                    'round' => self::roundFor($moment),
                    'attempts' => [
                        'allowed' => (int) $challenge->attempts_per_round,
                        'left' => max(0, (int) $challenge->attempts_per_round - $used),
                    ],
                    'refusal' => self::refusal($refusal),
                    'setup_key' => self::setupKey($setup),
                    'game' => $definition->clientPayload($setup->toRoundSetup()),
                    'best' => $this->bestFor($player, $round, $game),
                    'server_now' => self::ms($now),
                ],
            ])
            // What a round plays, and how many runs somebody has left, are true
            // for a minute. A copy kept by the browser's Back button is not.
            ->header('Cache-Control', 'no-store, private');
    }

    /* ---------------------------------------------------------------------
     | A run
     * ------------------------------------------------------------------ */

    public function start(Request $request, GameChallenge $challenge, Game $game): JsonResponse
    {
        $this->mustBePublic($challenge);

        /** @var GamePlayer $player */
        $player = Auth::guard('player')->user();

        try {
            $started = $this->gate->start($player, $challenge, $game, $request);
        } catch (AttemptRefused $refused) {
            return self::json([
                'started' => false,
                'refusal' => self::refusal($refused),
            ], $refused->reason === AttemptRefused::BANNED ? 403 : 409);
        }

        $attempt = $started->attempt;

        return self::json([
            'started' => true,
            'token' => $started->token,
            'attempt' => [
                'number' => $attempt->sequence,
                'allowed' => (int) $challenge->attempts_per_round,
                'left' => $started->attemptsLeft,
                'deadline_at' => self::ms($attempt->deadline_at),
            ],
            'round' => self::roundFor($started->moment),
            'setup_key' => self::setupKey($started->setup),
            'setup' => $started->setup->setup,
            'limit_value' => (int) $started->setup->limit_value,
            'game' => GameRegistry::for($game)->clientPayload($started->setup->toRoundSetup()),
            'best' => $this->bestFor($player, $attempt->round, $game),
        ], 201);
    }

    public function finish(Request $request, string $token): JsonResponse
    {
        if (strlen($request->getContent()) > self::LARGEST_RESULT_BYTES) {
            return self::json(['message' => 'That is more than a run can be.'], 413);
        }

        $payload = $request->json()->all();

        try {
            $finished = $this->intake->finish($token, is_array($payload) ? $payload : [], now());
        } catch (ResultRefused $refused) {
            return self::json([
                'recorded' => false,
                'message' => $refused->getMessage(),
            ], $refused->reason === ResultRefused::UNKNOWN ? 404 : 409);
        }

        return self::json($this->outcome($finished));
    }

    public function abandon(Request $request, string $token): JsonResponse
    {
        try {
            $attempt = $this->intake->abandon($token, now());
        } catch (ResultRefused) {
            return self::json(['abandoned' => false], 404);
        }

        return self::json([
            'abandoned' => $attempt->status !== GameAttempt::STATUS_FINISHED,
            'attempts_left' => $this->intake->describe($attempt)->attemptsLeft,
        ]);
    }

    /* ---------------------------------------------------------------------
     | What the browser is told
     * ------------------------------------------------------------------ */

    /**
     * How a finished run went, in the words the player sees.
     *
     * NOTHING HERE SAYS WHY A RUN DID NOT COUNT. A rejected result gets one
     * sentence, the same whatever was wrong with it; the reason is on the
     * attempt, for staff. A precise reason is a list of what to fix for anybody
     * trying to send a time they did not drive.
     */
    private function outcome(FinishedAttempt $finished): array
    {
        $attempt = $finished->attempt;
        $definition = GameRegistry::for($attempt->game);
        $moment = RoundClock::at($attempt->challenge, now());

        $answer = [
            'recorded' => true,
            'status' => $attempt->status,
            'counted' => $finished->counted,
            'attempts_left' => $finished->attemptsLeft,
            'round' => self::roundFor($moment->isLive() ? $moment : null),
            'entries_open' => $attempt->challenge->isOpen() && $moment->isLive() && $moment->entriesOpen
                && $moment->sequence === $attempt->round->sequence,
        ];

        if ($finished->expired()) {
            return $answer + [
                'message' => 'This run went past its time limit before a result arrived, so there is no time to record.',
            ];
        }

        if (! $finished->counted) {
            return $answer + [
                'message' => 'This run could not be verified, so it does not count. The attempt has been used.',
            ];
        }

        return $answer + [
            'result' => $attempt->result_value,
            'result_text' => $definition->formatResult((int) $attempt->result_value),
            'place' => $finished->place,
            'is_best' => $finished->isBest,
            'best' => $finished->bestValue,
            'best_text' => $finished->bestValue === null ? null : $definition->formatResult($finished->bestValue),
        ];
    }

    /** The player's best result that stands in a round, with its sector times. */
    private function bestFor(GamePlayer $player, GameRound $round, Game $game): ?array
    {
        $best = $this->ledger->bestOf($player, $round, $game);

        if ($best === null) {
            return null;
        }

        return [
            'result' => $best->result_value,
            'result_text' => GameRegistry::for($game)->formatResult((int) $best->result_value),
            'splits' => $best->splits ?? [],
        ];
    }

    private static function refusal(?AttemptRefused $refused): ?array
    {
        if ($refused === null) {
            return null;
        }

        return [
            'reason' => $refused->reason,
            'message' => $refused->getMessage(),
            'retry_at' => $refused->retryAt === null ? null : self::ms($refused->retryAt),
        ];
    }

    private static function roundFor(?RoundMoment $moment): ?array
    {
        if ($moment === null || ! $moment->isLive()) {
            return null;
        }

        return [
            'number' => $moment->sequence,
            'of' => $moment->rounds,
            'ends_at' => self::ms($moment->roundEndsAt),
            'entries_close_at' => self::ms($moment->entriesCloseAt),
            'next_round_at' => $moment->nextRoundAt === null ? null : self::ms($moment->nextRoundAt),
        ];
    }

    /* ---------------------------------------------------------------------
     | Small things
     * ------------------------------------------------------------------ */

    /**
     * The round the clock is in and what this game plays in it; nulls when the
     * clock is in no round or the game is not part of it.
     *
     * @return array{0: GameRound|null, 1: GameRoundSetup|null}
     */
    private function whatIsPlayed(GameChallenge $challenge, Game $game, ?RoundMoment $moment): array
    {
        if ($moment === null || ! $moment->isLive()) {
            return [null, null];
        }

        $round = $challenge->rounds()->where('sequence', $moment->sequence)->first();

        $setup = $round === null ? null : GameRoundSetup::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->first();

        return [$round, $setup];
    }

    /**
     * Names what a page built its scene from, so the page can tell whether the
     * run it is then handed still plays the same thing. It will not, if the
     * player sat on the start screen while one round became the next.
     */
    private static function setupKey(GameRoundSetup $setup): string
    {
        return $setup->game_round_id . ':' . $setup->getKey();
    }

    /** Every answer carries the server's time, and none of them may be kept. */
    private static function json(array $data, int $status = 200): JsonResponse
    {
        return response()
            ->json($data + ['server_now' => self::ms(now())], $status)
            ->header('Cache-Control', 'no-store, private');
    }

    private static function ms(CarbonInterface $moment): int
    {
        return (int) $moment->format('Uv');
    }

    private function mustBePublic(GameChallenge $challenge): void
    {
        if (! $challenge->isPublic()) {
            throw new NotFoundHttpException();
        }
    }
}
