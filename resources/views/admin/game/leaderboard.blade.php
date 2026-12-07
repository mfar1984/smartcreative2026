{{--
    The staff boards of one challenge.

    The challenge picker is drawn above the tabs on every state of this screen,
    and the challenge on screen is named beside it. Nothing below it is ever
    shown without a challenge having been chosen.
--}}
@extends('layouts.admin')

@section('title', $challenge ? 'Leaderboard · ' . $challenge->name : 'Leaderboard')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Leaderboard</span>
@endsection

@section('content')
    @php
        use App\Models\Game;
        use App\Models\GameChallenge;
        use App\Support\Games\VerdictReasons;
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
        $input = 'rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $plain = 'inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition';
        $pill = 'inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-sm font-semibold transition';

        $tones = [
            GameChallenge::STATUS_OPEN => 'green',
            GameChallenge::STATUS_PAUSED => 'blue',
            GameChallenge::STATUS_CLOSED => 'purple',
        ];

        $clock = fn ($moment) => LocalTime::format($moment, LocalTime::timeFormat());
        $toTheSecond = fn ($moment) => LocalTime::format($moment, 'g:i:s a');

        // Every link on this page keeps the challenge, and whatever else is given.
        $here = fn (array $query = []) => route('admin.games.leaderboard.index', ['challenge' => $challenge?->id] + $query);
    @endphp

    <x-admin.settings-shell
        title="Leaderboard"
        description="Each round's board, and the points every player has collected across the challenge."
        :tabs="$challenge ? $tabs : []"
        :active-tab="$activeTab"
        route="admin.games.leaderboard.index"
        :route-params="$challenge ? ['challenge' => $challenge->id] : []">

        {{-- ------------------------------------------------------------------
             Which challenge. Always here, whatever is below.
        ------------------------------------------------------------------- --}}
        <x-slot:summary>
            @include('admin.game.partials.challenge-picker', ['route' => 'admin.games.leaderboard.index'])
        </x-slot:summary>

        @include('admin.game.partials.switch-notice')

        {{-- ------------------------------------------------------------------
             No challenge chosen
        ------------------------------------------------------------------- --}}
        @if (! $challenge)
            <div class="bg-white rounded-lg border border-gray-200 px-5 py-14 text-center">
                <x-admin.icon name="trophy" class="w-10 h-10 mx-auto text-gray-300" />

                @if ($unknown)
                    <p class="text-sm font-semibold text-gray-700 mt-3">That challenge has no board</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        It does not exist, or it is still a draft. A board begins when a challenge is opened.
                    </p>
                @elseif ($choices->isEmpty())
                    <p class="text-sm font-semibold text-gray-700 mt-3">No results yet</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        Boards appear here once a challenge has been opened and somebody has finished a run.
                        A challenge is always chosen first, so it is never unclear whose board is on screen.
                    </p>
                @else
                    <p class="text-sm font-semibold text-gray-700 mt-3">Choose a challenge</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        More than one challenge could be meant, so none is shown until you pick.
                        The one on screen is always named at the top of this page.
                    </p>
                @endif
            </div>

        {{-- ------------------------------------------------------------------
             Cumulative
        ------------------------------------------------------------------- --}}
        @elseif ($activeTab === 'cumulative')
            @php
                $live = $moment?->isLive() ? $moment->sequence : null;
                $waiting = $rounds->filter(fn ($round) => ! $round->isSettled() && $round->ends_at->getTimestamp() <= $now->getTimestamp())->count();
            @endphp

            <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
                <x-admin.section-intro
                    title="Cumulative"
                    :description="sprintf('Every player\'s points across the settled rounds of %s. Ordered by points, then rounds won, then who reached their total first.', $challenge->name)"
                    icon="trophy"
                    accent="purple"
                    class="mb-0" />

                @if ($canExport && $standings->isNotEmpty())
                    <a href="{{ route('admin.games.leaderboard.export', ['challenge' => $challenge->id, 'tab' => 'cumulative']) }}" class="{{ $plain }} shrink-0">
                        <x-admin.icon name="download" class="w-4 h-4" />
                        Export CSV
                    </a>
                @endif
            </div>

            <div role="note" class="flex items-start gap-3 bg-blue-50 border border-blue-200 rounded-lg p-4 mb-5">
                <x-admin.icon name="activity" class="w-5 h-5 shrink-0 text-blue-600 mt-0.5" />
                <p class="text-sm text-blue-900">
                    <span class="font-semibold">{{ $settledRounds }} of {{ $rounds->count() }} {{ Str::plural('round', $rounds->count()) }} settled and included.</span>
                    @if ($live)
                        Round {{ $live }} is being played and is not included yet: its points are awarded when it is settled.
                    @elseif ($waiting > 0)
                        The round that has just ended is settled a few seconds after it ends, and is then included.
                    @elseif ($challenge->isClosed())
                        The challenge is closed, so these totals are final unless a result is voided.
                    @endif
                </p>
            </div>

            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Place</th>
                                <th scope="col" class="{{ $head }}">Player</th>
                                <th scope="col" class="{{ $head }} text-right">Points</th>
                                <th scope="col" class="{{ $head }} text-right">Rounds Won</th>
                                <th scope="col" class="{{ $head }} text-right">Rounds Played</th>
                                <th scope="col" class="{{ $head }}">Reached</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            @forelse ($standings as $row)
                                <tr class="align-top">
                                    <td class="px-5 py-3 font-bold text-gray-900 tabular-nums">{{ $row->rank }}</td>
                                    <td class="px-5 py-3">
                                        @include('admin.game.partials.board-player', ['player' => $row->player])
                                    </td>
                                    <td class="px-5 py-3 text-right font-bold text-gray-900 tabular-nums">{{ number_format($row->points) }}</td>
                                    <td class="px-5 py-3 text-right text-gray-700 tabular-nums">{{ $row->roundsWon }}</td>
                                    <td class="px-5 py-3 text-right text-gray-700 tabular-nums">{{ $row->roundsPlayed }}</td>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap tabular-nums">{{ LocalTime::format($row->reachedAt, 'j M, g:i:s a') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-12 text-center">
                                        <x-admin.icon name="trophy" class="w-10 h-10 mx-auto text-gray-300" />
                                        <p class="text-sm font-semibold text-gray-700 mt-3">No points yet</p>
                                        <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                                            Points are awarded when a round is settled, a few seconds after it ends.
                                            Until the first one is, the Round tab shows who is ahead.
                                        </p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($standings->isNotEmpty())
                    <p class="px-5 py-3.5 border-t border-gray-200 text-xs text-gray-500">
                        {{ $standings->count() }} {{ Str::plural('player', $standings->count()) }}.
                        Every total is added up from the settled rounds each time this page is opened; none is stored.
                    </p>
                @endif
            </div>

        {{-- ------------------------------------------------------------------
             One round
        ------------------------------------------------------------------- --}}
        @elseif (! $round || ! $game)
            <div class="bg-white rounded-lg border border-gray-200 px-5 py-14 text-center">
                <x-admin.icon name="activity" class="w-10 h-10 mx-auto text-gray-300" />
                <p class="text-sm font-semibold text-gray-700 mt-3">No round was played</p>
                <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                    This challenge was closed before its window started, so it has no board.
                </p>
            </div>
        @else
            @php
                $current = $moment?->isLive() && $moment->sequence === $round->sequence;
                $ended = $round->ends_at->getTimestamp() <= $now->getTimestamp();
                $keep = array_filter(['game' => $games->count() > 1 ? $game->id : null]);
                $isTime = $game->result_kind === Game::TIME_ASC;

                // Confirmed winners lock the results they were decided on.
                $locked = $round->winnersConfirmed() || $challenge->overallConfirmed();
                $mayVoid = $canVoid && ! $locked;
            @endphp

            {{-- Which round --}}
            <nav aria-label="Rounds" class="flex flex-wrap gap-2 mb-4">
                @foreach ($rounds as $each)
                    @php
                        $isNow = $moment?->isLive() && $moment->sequence === $each->sequence;
                        $isOver = $each->ends_at->getTimestamp() <= $now->getTimestamp();
                        $chosen = $each->id === $round->id;
                    @endphp

                    <a href="{{ $here(['round' => $each->sequence] + $keep) }}"
                       @if ($chosen) aria-current="true" @endif
                       @class([
                           $pill,
                           'border-blue-600 bg-blue-600 text-white' => $chosen,
                           'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => ! $chosen,
                       ])>
                        Round {{ $each->sequence }}
                        <span @class(['text-xs font-medium', 'text-blue-100' => $chosen, 'text-gray-500' => ! $chosen])>
                            {{ $each->isSettled() ? 'Settled' : ($isNow ? 'Now' : ($isOver ? 'Ended' : 'To come')) }}
                        </span>
                    </a>
                @endforeach
            </nav>

            {{-- Which game, when the challenge has more than one --}}
            @if ($games->count() > 1)
                <nav aria-label="Games" class="flex flex-wrap gap-2 mb-4">
                    @foreach ($games as $each)
                        <a href="{{ $here(['round' => $round->sequence, 'game' => $each->id]) }}"
                           @if ($each->id === $game->id) aria-current="true" @endif
                           @class([
                               $pill,
                               'border-gray-900 bg-gray-900 text-white' => $each->id === $game->id,
                               'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $each->id !== $game->id,
                           ])>
                            {{ $each->name }}
                        </a>
                    @endforeach
                </nav>
            @endif

            {{-- What state this board is in --}}
            <div role="note" @class([
                'flex items-start gap-3 rounded-lg border p-4 mb-5',
                'bg-purple-50 border-purple-200' => ! $board->live,
                'bg-green-50 border-green-200' => $board->live && $current,
                'bg-amber-50 border-amber-200' => $board->live && ! $current,
            ])>
                <x-admin.icon :name="$board->live ? 'activity' : 'lock'" @class([
                    'w-5 h-5 shrink-0 mt-0.5',
                    'text-purple-600' => ! $board->live,
                    'text-green-600' => $board->live && $current,
                    'text-amber-600' => $board->live && ! $current,
                ]) />

                <p @class([
                    'text-sm',
                    'text-purple-900' => ! $board->live,
                    'text-green-900' => $board->live && $current,
                    'text-amber-900' => $board->live && ! $current,
                ])>
                    @if (! $board->live)
                        <span class="font-semibold">Round {{ $round->sequence }} is settled.</span>
                        It ran from {{ $clock($round->starts_at) }} to {{ $clock($round->ends_at) }} and was settled at {{ $toTheSecond($round->settled_at) }}.
                        These places and points do not move again unless a result is voided or restored.
                    @elseif ($current)
                        <span class="font-semibold">Round {{ $round->sequence }} is being played.</span>
                        It ends at {{ $clock($round->ends_at) }}; new runs can start until {{ $clock($round->entries_close_at) }}.
                        This board is live: places move, and points are awarded only when the round is settled.
                    @elseif ($ended)
                        <span class="font-semibold">Round {{ $round->sequence }} has ended and is about to be settled.</span>
                        Results still on their way are given a few seconds to arrive. Open this page again in a moment.
                    @else
                        <span class="font-semibold">Round {{ $round->sequence }} has not started.</span>
                        It begins at {{ $clock($round->starts_at) }}.
                    @endif
                </p>
            </div>

            @if ($locked && $canVoid)
                <div role="note" class="flex items-start gap-3 bg-gray-50 border border-gray-200 rounded-lg p-4 mb-5">
                    <x-admin.icon name="lock" class="w-5 h-5 shrink-0 text-gray-600 mt-0.5" />
                    <p class="text-sm text-gray-800">
                        <span class="font-semibold">{{ $round->winnersConfirmed() ? "This round's winners are confirmed" : 'The overall winners are confirmed' }}, so its results cannot be voided or restored.</span>
                        Withdraw the confirmation on the
                        <a href="{{ route('admin.games.winners.index', ['challenge' => $challenge->id]) }}" class="font-semibold text-blue-600 hover:underline">Winners</a>
                        screen, make the correction, then confirm again.
                    </p>
                </div>
            @endif

            {{-- The board --}}
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden mb-5">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-xs font-bold uppercase tracking-wide text-gray-700">
                        Round {{ $round->sequence }} · {{ $game->name }}
                        <span class="font-semibold normal-case tracking-normal text-gray-500">
                            · {{ $board->rows->count() }} {{ Str::plural('player', $board->rows->count()) }}
                            @if ($board->flaggedCount() > 0)
                                · {{ $board->flaggedCount() }} flagged
                            @endif
                        </span>
                    </h2>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($only === 'flagged')
                            <a href="{{ $here(['round' => $round->sequence] + $keep) }}" class="{{ $plain }}">Show Everyone</a>
                        @elseif ($board->flaggedCount() > 0)
                            <a href="{{ $here(['round' => $round->sequence, 'only' => 'flagged'] + $keep) }}" class="{{ $plain }}">
                                <x-admin.icon name="warning" class="w-4 h-4 text-amber-600" />
                                Flagged Only
                            </a>
                        @endif

                        @if ($canExport && $board->rows->isNotEmpty())
                            <a href="{{ route('admin.games.leaderboard.export', ['challenge' => $challenge->id, 'round' => $round->sequence] + $keep) }}" class="{{ $plain }}">
                                <x-admin.icon name="download" class="w-4 h-4" />
                                Export CSV
                            </a>
                        @endif
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Place</th>
                                <th scope="col" class="{{ $head }}">Player</th>
                                <th scope="col" class="{{ $head }} text-right">Result</th>
                                <th scope="col" class="{{ $head }}">{{ $isTime ? 'Sectors' : 'Detail' }}</th>
                                <th scope="col" class="{{ $head }} text-right">Runs</th>
                                <th scope="col" class="{{ $head }} text-right">Points</th>
                                <th scope="col" class="{{ $head }}">Checked</th>
                                <th scope="col" class="{{ $head }}"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            @forelse ($rows as $row)
                                <tr @class(['align-top', 'bg-amber-50/60' => $row->isFlagged()])>
                                    <td class="px-5 py-3 font-bold text-gray-900 tabular-nums">{{ $row->rank }}</td>

                                    <td class="px-5 py-3">
                                        @include('admin.game.partials.board-player', ['player' => $row->player])
                                    </td>

                                    <td class="px-5 py-3 text-right whitespace-nowrap">
                                        <span class="font-bold text-gray-900 tabular-nums">{{ $format($row->value) }}</span>
                                        <span class="block text-xs text-gray-500 tabular-nums mt-0.5">at {{ $toTheSecond($row->achievedAt) }}</span>
                                    </td>

                                    <td class="px-5 py-3 text-xs text-gray-600 tabular-nums">
                                        @forelse ((array) $row->attempt->splits as $split)
                                            <span class="inline-block mr-2 whitespace-nowrap">{{ $isTime && is_int($split) ? $format($split) : $split }}</span>
                                        @empty
                                            —
                                        @endforelse
                                    </td>

                                    <td class="px-5 py-3 text-right text-gray-700 tabular-nums whitespace-nowrap">
                                        {{ $runs[$row->player->id] ?? 0 }} <span class="text-gray-400">of {{ $challenge->attempts_per_round }}</span>
                                    </td>

                                    <td class="px-5 py-3 text-right font-bold text-gray-900 tabular-nums">
                                        @if ($row->points === null)
                                            <span class="font-normal text-gray-400" title="Awarded when the round is settled">—</span>
                                            <span class="sr-only">Awarded when the round is settled</span>
                                        @else
                                            {{ $row->points }}
                                        @endif
                                    </td>

                                    <td class="px-5 py-3">
                                        @if ($row->isFlagged())
                                            <x-admin.badge tone="amber" dot>Flagged</x-admin.badge>
                                        @else
                                            <x-admin.badge tone="green" dot>Accepted</x-admin.badge>
                                        @endif

                                        @foreach (VerdictReasons::labels($row->attempt->verdict_reasons) as $reason)
                                            <span class="block text-xs text-gray-600 mt-1">{{ $reason }}</span>
                                        @endforeach
                                    </td>

                                    <td class="px-5 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('admin.games.results.replay', $row->attempt) }}" class="text-sm font-semibold text-blue-600 hover:underline">
                                            Replay<span class="sr-only"> the run of {{ $row->player->label() }}</span>
                                        </a>

                                        @if ($mayVoid)
                                            <details class="inline-block text-left ml-3">
                                                <summary class="cursor-pointer text-sm font-semibold text-red-700 hover:underline whitespace-nowrap">
                                                    Void<span class="sr-only"> the result of {{ $row->player->label() }}</span>
                                                </summary>

                                                <form action="{{ route('admin.games.results.void', $row->attempt) }}" method="POST" class="mt-2 w-64">
                                                    @csrf
                                                    <label for="void-{{ $row->attempt->id }}" class="block text-xs font-semibold text-gray-700">Why is it being voided?</label>
                                                    <input type="text" id="void-{{ $row->attempt->id }}" name="reason" required minlength="3" maxlength="255"
                                                           class="mt-1 w-full {{ $input }}">
                                                    <button type="submit"
                                                            class="mt-2 inline-flex items-center rounded-lg border border-red-600 bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700 transition">
                                                        Void This Result
                                                    </button>
                                                    <p class="text-xs text-gray-500 mt-1.5">
                                                        The run stays used. {{ $board->live ? 'Their next best result takes its place.' : 'The round is worked out again.' }}
                                                    </p>
                                                </form>
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-5 py-12 text-center">
                                        <x-admin.icon name="activity" class="w-10 h-10 mx-auto text-gray-300" />
                                        <p class="text-sm font-semibold text-gray-700 mt-3">
                                            {{ $only === 'flagged' ? 'No flagged result on this board' : 'Nobody has a result in this round' . ($board->live ? ' yet' : '') }}
                                        </p>
                                        <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                                            @if ($only === 'flagged')
                                                Every result here passed the checks without a mark against it.
                                            @elseif ($board->live)
                                                A player appears here the moment a run of theirs is finished and believed.
                                            @else
                                                The round was settled with no result that stood, so no points were awarded for it.
                                            @endif
                                        </p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <p class="px-5 py-3.5 border-t border-gray-200 text-xs text-gray-500">
                    One line per player: their best result in the round. Equal results are separated by who finished first.
                    A flagged result counts; the mark asks staff to look at it. Banned players are not ranked.
                </p>
            </div>

            {{-- Results staff have struck out --}}
            @if ($voided->isNotEmpty())
                <x-admin.panel title="Voided Results" icon="trash" :flush="true">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-left">
                                <tr>
                                    <th scope="col" class="{{ $head }}">Player</th>
                                    <th scope="col" class="{{ $head }} text-right">Result</th>
                                    <th scope="col" class="{{ $head }}">Voided</th>
                                    <th scope="col" class="{{ $head }}">Reason</th>
                                    <th scope="col" class="{{ $head }}"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-gray-100">
                                @foreach ($voided as $attempt)
                                    <tr class="align-top">
                                        <td class="px-5 py-3">
                                            @include('admin.game.partials.board-player', ['player' => $attempt->player])
                                            <span class="block text-xs text-gray-500 mt-0.5">Run {{ $attempt->sequence }}</span>
                                        </td>
                                        <td class="px-5 py-3 text-right font-semibold text-gray-500 tabular-nums line-through whitespace-nowrap">
                                            {{ $attempt->result_value === null ? '—' : $format($attempt->result_value) }}
                                        </td>
                                        <td class="px-5 py-3 text-gray-700 whitespace-nowrap">
                                            {{ LocalTime::format($attempt->voided_at) }}
                                            <span class="block text-xs text-gray-500 mt-0.5">by {{ $attempt->voider?->name ?? 'a removed account' }}</span>
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $attempt->void_reason }}</td>

                                        <td class="px-5 py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('admin.games.results.replay', $attempt) }}" class="text-sm font-semibold text-blue-600 hover:underline">
                                                Replay<span class="sr-only"> the run of {{ $attempt->player?->label() }}</span>
                                            </a>

                                            @if ($mayVoid)
                                                <details class="inline-block text-left ml-3">
                                                    <summary class="cursor-pointer text-sm font-semibold text-blue-600 hover:underline whitespace-nowrap">
                                                        Restore<span class="sr-only"> the result of {{ $attempt->player?->label() }}</span>
                                                    </summary>

                                                    <form action="{{ route('admin.games.results.restore', $attempt) }}" method="POST" class="mt-2 w-64">
                                                        @csrf
                                                        <label for="restore-{{ $attempt->id }}" class="block text-xs font-semibold text-gray-700">Why is it being put back?</label>
                                                        <input type="text" id="restore-{{ $attempt->id }}" name="reason" required minlength="3" maxlength="255"
                                                               class="mt-1 w-full {{ $input }}">
                                                        <button type="submit"
                                                                class="mt-2 inline-flex items-center rounded-lg border border-blue-600 bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700 transition">
                                                            Restore This Result
                                                        </button>
                                                    </form>
                                                </details>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin.panel>
            @endif
        @endif
    </x-admin.settings-shell>
@endsection
