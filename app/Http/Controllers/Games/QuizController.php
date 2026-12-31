<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\GamePlayer;
use App\Models\QuizPlayer;
use App\Models\QuizSession;
use App\Support\Games\PlayerSession;
use App\Support\Quiz\QuizDirector;
use App\Support\Quiz\QuizNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Smart Quiz, from the players' and the hall's side.
 *
 * Three pages: where a code is typed, the phone's page for one session, and
 * the big screen for a projector. The two live pages are drawn by their own
 * scripts, which ask state() about once a second.
 *
 * WHO A PHONE IS is a token it was handed when it joined. The state feed and
 * the answers arrive without a session (a hall of phones asking every second
 * would otherwise write a session row each time), so the token is what they
 * carry, in a header. Only its hash is stored.
 *
 * What a session does is QuizDirector's. This decides who may ask.
 */
class QuizController extends Controller
{
    /** The header a phone puts its token in. Never the address: addresses end up in logs. */
    private const TOKEN_HEADER = 'X-Quiz-Token';

    public function __construct(private readonly QuizDirector $director)
    {
    }

    /** A draft is nobody's business but the staff's, and neither is a code that does not exist. */
    private function session(string $code): QuizSession
    {
        return QuizSession::query()->shown()->where('code', $code)->firstOrFail();
    }

    private function playerOf(QuizSession $session, ?string $token): ?QuizPlayer
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        return $session->players()->where('token_hash', QuizPlayer::hashToken($token))->first();
    }

    /** Where a code is typed by somebody who did not scan the QR. */
    public function index(Request $request)
    {
        $code = preg_replace('/\D+/', '', (string) $request->query('code', ''));
        $tried = $request->has('code');

        if ($tried && QuizSession::query()->shown()->where('code', $code)->exists()) {
            return redirect()->route('games.quiz.play', ['code' => $code]);
        }

        return view('pages.games.quiz.index', [
            'tried' => $tried,
            'open' => QuizSession::query()->whereIn('status', [QuizSession::LOBBY, QuizSession::PLAYING])->latest('id')->limit(5)->get(),
        ]);
    }

    /** The phone's page. */
    public function play(Request $request, string $code)
    {
        $session = $this->session($code);
        $registered = $session->join_mode === 'registered';

        /** @var GamePlayer|null $known */
        $known = Auth::guard('player')->user();

        // Sent to sign in and back here afterwards, by the link on the page.
        if ($registered && $known === null) {
            PlayerSession::rememberDestination($request);
        }

        return view('pages.games.quiz.live', [
            'title' => $session->name,
            'rootId' => 'quiz-play-root',
            'entry' => 'resources/js/games/quiz/play.js',
            'config' => [
                'code' => $session->code,
                'name' => $session->name,
                'urls' => [
                    'state' => route('games.quiz.state', ['code' => $session->code]),
                    'join' => route('games.quiz.join', ['code' => $session->code]),
                    'answer' => route('games.quiz.answer', ['code' => $session->code]),
                    'signin' => route('games.join'),
                ],
                'csrf' => csrf_token(),
                'token' => $request->session()->get('quiz_tokens.' . $session->code),
                'registered' => $registered,
                'known' => $registered ? $known?->label() : null,
                'icons' => $session->give_icons,
                'choose' => $session->give_icons && $session->change_icon,
                'avatars' => ['base' => asset('images/games/quiz/avatars'), 'names' => QuizPlayer::AVATARS],
                'longest' => QuizNames::LONGEST,
                'initial' => $this->director->state($this->director->tick($session), $this->playerOf($session, $request->session()->get('quiz_tokens.' . $session->code))),
            ],
        ]);
    }

    /** The big screen: for a projector. Nobody answers from here. */
    public function screen(string $code)
    {
        $session = $this->session($code);

        return view('pages.games.quiz.live', [
            'title' => $session->name,
            'rootId' => 'quiz-screen-root',
            'entry' => 'resources/js/games/quiz/screen.js',
            'config' => [
                'code' => $session->code,
                'spaced' => $session->spacedCode(),
                'name' => $session->name,
                'urls' => [
                    'state' => route('games.quiz.state', ['code' => $session->code, 'screen' => 1]),
                    'join' => route('games.quiz.play', ['code' => $session->code]),
                    'short' => preg_replace('#^https?://#', '', route('games.quiz')),
                ],
                'avatars' => ['base' => asset('images/games/quiz/avatars'), 'names' => QuizPlayer::AVATARS],
                'initial' => $this->director->state($this->director->tick($session), null, true),
            ],
        ]);
    }

    /** Somebody joins. The one request of a phone that has a session, so a reload finds its token again. */
    public function join(Request $request, string $code): JsonResponse
    {
        $session = $this->session($code);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'avatar' => ['nullable', 'integer', 'between:1,' . count(QuizPlayer::AVATARS)],
        ]);

        $result = $this->director->join($session, (string) ($data['name'] ?? ''), isset($data['avatar']) ? (int) $data['avatar'] : null, Auth::guard('player')->user());

        if ($result['refusal'] !== null) {
            return response()->json(['joined' => false, 'message' => $result['refusal']], 422);
        }

        $request->session()->put('quiz_tokens.' . $session->code, $result['token']);

        return response()->json([
            'joined' => true,
            'token' => $result['token'],
            'state' => $this->director->state($session, $result['player']),
        ]);
    }

    /** How the session stands. Asked about once a second by every phone and by the big screen. */
    public function state(Request $request, string $code): JsonResponse
    {
        $session = $this->director->tick($this->session($code));
        $me = $this->playerOf($session, $request->header(self::TOKEN_HEADER));

        return response()->json($this->director->state($session, $me, $request->boolean('screen')))
            ->header('Cache-Control', 'no-store');
    }

    /** One answer. The token in the header says whose. */
    public function answer(Request $request, string $code): JsonResponse
    {
        $session = $this->director->tick($this->session($code));
        $me = $this->playerOf($session, $request->header(self::TOKEN_HEADER));

        if ($me === null) {
            return response()->json(['taken' => false, 'message' => 'Join the quiz first.'], 401);
        }

        $choice = $request->input('choice');

        if (! is_int($choice) && ! (is_string($choice) && ctype_digit($choice))) {
            return response()->json(['taken' => false, 'message' => 'Choose one of the answers.'], 422);
        }

        $refusal = $this->director->answer($session, $me, (int) $choice);

        return response()->json([
            'taken' => $refusal === null,
            'message' => $refusal,
            'state' => $this->director->state($session->refresh(), $me->refresh()),
        ], $refusal === null ? 200 : 409);
    }
}
