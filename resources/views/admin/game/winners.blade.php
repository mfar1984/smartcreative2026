{{--
    Who has won what in one challenge, and whether it has been handed over.

    One block per round, then the overall block. A round's winners are first
    PROVISIONAL (worked out from its results, moving if a result is voided),
    then CONFIRMED (copied into a record that does not move), then each prize is
    marked as handed over.

    The challenge picker is drawn above everything, as on the Leaderboard.
--}}
@extends('layouts.admin')

@section('title', $challenge ? 'Winners · ' . $challenge->name : 'Winners')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Winners</span>
@endsection

@section('content')
    @php
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
        $input = 'rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $primary = 'inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition';
        $clock = fn ($moment) => LocalTime::format($moment, LocalTime::timeFormat());
        $ordinal = function (int $place): string {
            $suffix = in_array($place % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$place % 10] ?? 'th');

            return $place . $suffix;
        };
    @endphp

    <x-admin.settings-shell
        title="Winners"
        description="Each round's prize winners, the overall winners once a challenge closes, and which prizes have been handed over."
        :tabs="[]"
        route="admin.games.winners.index">

        <x-slot:summary>
            @include('admin.game.partials.challenge-picker', ['route' => 'admin.games.winners.index'])
        </x-slot:summary>

        @include('admin.game.partials.switch-notice')

        @if (! $challenge)
            <div class="bg-white rounded-lg border border-gray-200 px-5 py-14 text-center">
                <x-admin.icon name="trophy" class="w-10 h-10 mx-auto text-gray-300" />

                @if ($unknown)
                    <p class="text-sm font-semibold text-gray-700 mt-3">That challenge has no winners</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">It does not exist, or it is still a draft.</p>
                @elseif ($choices->isEmpty())
                    <p class="text-sm font-semibold text-gray-700 mt-3">No winners yet</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        When a round ends its winners are listed here as provisional. A winner is official only after it is confirmed,
                        and a prize is marked as handed over at the booth.
                    </p>
                @else
                    <p class="text-sm font-semibold text-gray-700 mt-3">Choose a challenge</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        More than one challenge could be meant, so none is shown until you pick.
                    </p>
                @endif
            </div>
        @else
            {{-- How this works, said once --}}
            <div role="note" class="flex items-start gap-3 bg-blue-50 border border-blue-200 rounded-lg p-4 mb-5">
                <x-admin.icon name="trophy" class="w-5 h-5 shrink-0 text-blue-600 mt-0.5" />
                <div class="text-sm text-blue-900 space-y-1">
                    <p>
                        <span class="font-semibold">Provisional winners move</span> if a result is voided. <span class="font-semibold">Confirming</span>
                        copies the names, places and results into a record that does not change, and locks that round's results against voiding
                        until the confirmation is withdrawn. A confirmation with a prize already handed over cannot be withdrawn.
                    </p>
                    @if ($challenge->hasRoundPrizes() && $challenge->one_round_prize_per_player)
                        <p>
                            Each player can win <span class="font-semibold">one round prize</span>: somebody who already holds one is passed over and keeps
                            their points. Rounds are confirmed in order, and withdrawn in reverse.
                        </p>
                    @endif
                </div>
            </div>

            @if (! $challenge->hasRoundPrizes() && ! $challenge->hasOverallPrizes())
                <div class="bg-white rounded-lg border border-gray-200 px-5 py-14 text-center">
                    <x-admin.icon name="trophy" class="w-10 h-10 mx-auto text-gray-300" />
                    <p class="text-sm font-semibold text-gray-700 mt-3">This challenge gives no prizes</p>
                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                        It has no round prize places and no overall prize places. Those are set on the challenge.
                    </p>
                </div>
            @endif

            {{-- ------------------------------------------------------------------
                 The rounds
            ------------------------------------------------------------------- --}}
            @foreach ($blocks as $block)
                @php
                    $round = $block['round'];
                    $state = match (true) {
                        $round->winnersConfirmed() => 'confirmed',
                        $round->isSettled() => 'provisional',
                        $block['ended'] => 'settling',
                        $round->starts_at->getTimestamp() <= $now->getTimestamp() => 'playing',
                        default => 'coming',
                    };
                    $claimed = $block['confirmed']->filter->isClaimed()->count();
                @endphp

                <section id="round-{{ $round->sequence }}" class="bg-white rounded-lg border border-gray-200 overflow-hidden mb-5" aria-labelledby="round-{{ $round->sequence }}-title">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 bg-gray-50">
                        <h2 id="round-{{ $round->sequence }}-title" class="flex flex-wrap items-center gap-2 text-sm font-bold text-gray-900">
                            Round {{ $round->sequence }}
                            <span class="text-xs font-medium text-gray-500">{{ $clock($round->starts_at) }} to {{ $clock($round->ends_at) }}</span>
                        </h2>

                        @switch ($state)
                            @case ('confirmed')
                                <x-admin.badge tone="green" dot>Confirmed</x-admin.badge>
                                @break
                            @case ('provisional')
                                <x-admin.badge tone="amber" dot>Provisional</x-admin.badge>
                                @break
                            @case ('settling')
                                <x-admin.badge tone="gray" dot>Being counted</x-admin.badge>
                                @break
                            @case ('playing')
                                <x-admin.badge tone="blue" dot>Being played</x-admin.badge>
                                @break
                            @default
                                <x-admin.badge tone="gray">To come</x-admin.badge>
                        @endswitch
                    </div>

                    @if ($state === 'coming' || $state === 'playing' || $state === 'settling')
                        <p class="px-5 py-6 text-sm text-gray-500">
                            @if ($state === 'coming')
                                This round has not started. Its winners appear here once it is over and counted.
                            @elseif ($state === 'playing')
                                This round is being played. Its winners appear here once it ends and is counted, a few seconds later.
                            @else
                                This round has ended. Results still on their way are given a few seconds; open this page again in a moment.
                            @endif
                        </p>

                    {{-- Provisional --}}
                    @elseif ($state === 'provisional')
                        @if ($block['provisional']->isEmpty())
                            <p class="px-5 py-6 text-sm text-gray-500">Nobody had a result that stood in this round, so nobody wins its prizes. Confirm it to record that.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-gray-50 text-left">
                                        <tr>
                                            <th scope="col" class="{{ $head }}">Prize</th>
                                            <th scope="col" class="{{ $head }}">Player</th>
                                            <th scope="col" class="{{ $head }} text-right">Finished</th>
                                            <th scope="col" class="{{ $head }} text-right">Result</th>
                                            <th scope="col" class="{{ $head }} text-right">Points</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach ($block['provisional'] as $line)
                                            <tr @class(['align-top', 'bg-gray-50 text-gray-500' => $line->isPassedOver()])>
                                                <td class="px-5 py-3">
                                                    @if ($line->isPassedOver())
                                                        <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Passed over</span>
                                                        <span class="block text-xs text-gray-500 mt-0.5">Already won round {{ $line->holdsRound }}</span>
                                                    @else
                                                        <span class="font-bold text-gray-900">{{ $ordinal($line->place) }}</span>
                                                        @if ($line->prize !== '')
                                                            <span class="block text-xs text-gray-600 mt-0.5">{{ $line->prize }}</span>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td class="px-5 py-3">@include('admin.game.partials.board-player', ['player' => $line->player])</td>
                                                <td class="px-5 py-3 text-right tabular-nums">{{ $ordinal($line->rank) }}</td>
                                                <td class="px-5 py-3 text-right font-mono tabular-nums whitespace-nowrap">{{ $line->result ?? '—' }}</td>
                                                <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ $line->points }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-t border-gray-200">
                            <p class="text-xs text-gray-500">
                                Counted at {{ LocalTime::format($round->settled_at, 'g:i:s a') }}.
                                @if ($canSeeBoard)
                                    <a href="{{ route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => $round->sequence]) }}" class="font-semibold text-blue-600 hover:underline">Check the board</a>
                                    before confirming.
                                @endif
                            </p>

                            @if ($canConfirm)
                                @if ($block['blockedBy'] !== null)
                                    <p class="text-sm font-semibold text-gray-600">Confirm round {{ $block['blockedBy'] }} first</p>
                                @else
                                    <form action="{{ route('admin.games.winners.rounds.confirm', $round) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="{{ $primary }}">
                                            <x-admin.icon name="check" class="w-4 h-4" />
                                            Confirm Round {{ $round->sequence }} Winners
                                        </button>
                                    </form>
                                @endif
                            @endif
                        </div>

                    {{-- Confirmed --}}
                    @else
                        @include('admin.game.partials.winner-record', ['winners' => $block['confirmed'], 'emptyText' => 'Nobody had a result that stood in this round, so nobody won its prizes.'])

                        <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-3.5 border-t border-gray-200">
                            <p class="text-xs text-gray-500">
                                Confirmed {{ LocalTime::format($round->winners_confirmed_at) }} by {{ $round->confirmer?->name ?? 'a removed account' }}.
                                This round's results are locked against voiding.
                            </p>

                            @if ($canConfirm)
                                @if ($claimed > 0)
                                    <p class="text-xs text-gray-500 max-w-xs text-right">A prize has been handed over, so this confirmation cannot be withdrawn.</p>
                                @else
                                    <details class="text-left">
                                        <summary class="cursor-pointer text-sm font-semibold text-red-700 hover:underline">Withdraw Confirmation</summary>
                                        <form action="{{ route('admin.games.winners.rounds.withdraw', $round) }}" method="POST" class="mt-2 w-72">
                                            @csrf
                                            <label for="withdraw-{{ $round->id }}" class="block text-xs font-semibold text-gray-700">Why is it being withdrawn?</label>
                                            <input type="text" id="withdraw-{{ $round->id }}" name="reason" required minlength="3" maxlength="255" class="mt-1 w-full {{ $input }}">
                                            <button type="submit" class="mt-2 inline-flex items-center rounded-lg border border-red-600 bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700 transition">
                                                Withdraw
                                            </button>
                                            <p class="text-xs text-gray-500 mt-1.5">The winners go back to provisional and the round's results can be corrected.</p>
                                        </form>
                                    </details>
                                @endif
                            @endif
                        </div>
                    @endif
                </section>
            @endforeach

            @if (! $challenge->hasRoundPrizes() && $challenge->hasOverallPrizes())
                <p class="text-sm text-gray-500 mb-5">This challenge gives overall prizes only, so its rounds have no winners of their own.</p>
            @endif

            {{-- ------------------------------------------------------------------
                 Overall
            ------------------------------------------------------------------- --}}
            @if ($overall !== null)
                @php
                    $overallClaimed = $overall['confirmed']->filter->isClaimed()->count();
                    $ready = $challenge->isClosed() && $overall['unsettled'] === 0;
                @endphp

                <section id="overall" class="bg-white rounded-lg border border-gray-200 overflow-hidden mb-5" aria-labelledby="overall-title">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 bg-gray-50">
                        <h2 id="overall-title" class="text-sm font-bold text-gray-900">Overall</h2>

                        @if ($challenge->overallConfirmed())
                            <x-admin.badge tone="green" dot>Confirmed</x-admin.badge>
                        @elseif ($ready)
                            <x-admin.badge tone="amber" dot>Provisional</x-admin.badge>
                        @else
                            <x-admin.badge tone="gray">Opens when the challenge closes</x-admin.badge>
                        @endif
                    </div>

                    @if ($challenge->overallConfirmed())
                        @include('admin.game.partials.winner-record', ['winners' => $overall['confirmed'], 'emptyText' => 'Nobody scored a point in this challenge, so nobody won its overall prizes.'])

                        <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-3.5 border-t border-gray-200">
                            <p class="text-xs text-gray-500">
                                Confirmed {{ LocalTime::format($challenge->overall_confirmed_at) }}. The challenge's results are locked against voiding.
                            </p>

                            @if ($canConfirm)
                                @if ($overallClaimed > 0)
                                    <p class="text-xs text-gray-500 max-w-xs text-right">A prize has been handed over, so this confirmation cannot be withdrawn.</p>
                                @else
                                    <details class="text-left">
                                        <summary class="cursor-pointer text-sm font-semibold text-red-700 hover:underline">Withdraw Confirmation</summary>
                                        <form action="{{ route('admin.games.winners.overall.withdraw', $challenge) }}" method="POST" class="mt-2 w-72">
                                            @csrf
                                            <label for="withdraw-overall" class="block text-xs font-semibold text-gray-700">Why is it being withdrawn?</label>
                                            <input type="text" id="withdraw-overall" name="reason" required minlength="3" maxlength="255" class="mt-1 w-full {{ $input }}">
                                            <button type="submit" class="mt-2 inline-flex items-center rounded-lg border border-red-600 bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700 transition">
                                                Withdraw
                                            </button>
                                        </form>
                                    </details>
                                @endif
                            @endif
                        </div>
                    @else
                        @if ($overall['provisional']->isEmpty())
                            <p class="px-5 py-6 text-sm text-gray-500">Nobody has points yet. The overall standing is added up from settled rounds.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-gray-50 text-left">
                                        <tr>
                                            <th scope="col" class="{{ $head }}">Prize</th>
                                            <th scope="col" class="{{ $head }}">Player</th>
                                            <th scope="col" class="{{ $head }} text-right">Points</th>
                                            <th scope="col" class="{{ $head }} text-right">Rounds Won</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach ($overall['provisional'] as $line)
                                            <tr class="align-top">
                                                <td class="px-5 py-3">
                                                    <span class="font-bold text-gray-900">{{ $ordinal($line->place) }}</span>
                                                    @if ($line->prize !== '')
                                                        <span class="block text-xs text-gray-600 mt-0.5">{{ $line->prize }}</span>
                                                    @endif
                                                </td>
                                                <td class="px-5 py-3">@include('admin.game.partials.board-player', ['player' => $line->player])</td>
                                                <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ $line->points }}</td>
                                                <td class="px-5 py-3 text-right tabular-nums">{{ $line->roundsWon }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-t border-gray-200">
                            <p class="text-xs text-gray-500">
                                @if (! $challenge->isClosed())
                                    The standing can change until the challenge closes; it can be confirmed after that.
                                @elseif ($overall['unsettled'] > 0)
                                    {{ $overall['unsettled'] }} {{ Str::plural('round', $overall['unsettled']) }} still to be counted.
                                @else
                                    Final standing, from every round.
                                @endif
                            </p>

                            @if ($canConfirm && $ready)
                                <form action="{{ route('admin.games.winners.overall.confirm', $challenge) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="{{ $primary }}">
                                        <x-admin.icon name="check" class="w-4 h-4" />
                                        Confirm Overall Winners
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </section>
            @endif
        @endif
    </x-admin.settings-shell>
@endsection
