@extends('layouts.master')

@section('title', $tournament->name)

@section('content')
    @php
        use App\Models\ChessPairing;
        use App\Models\ChessTournament;

        $card = 'rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30';
        $heading = 'text-xs font-bold uppercase tracking-widest text-amber-300/90';
        $gold = 'inline-flex items-center justify-center rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-6 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition';
        $steel = 'inline-flex items-center justify-center rounded-lg border border-slate-500/70 bg-slate-800 px-3.5 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700 transition';
        $swatch = 'relative block rounded-xl border-2 border-slate-600 bg-slate-950 p-1.5 cursor-pointer transition hover:border-slate-400 has-[:checked]:border-amber-400';

        $registering = $tournament->status === ChessTournament::REGISTRATION;
        $finished = $tournament->status === ChessTournament::FINISHED;
        $upper = $tournament->format === 'league_bracket' ? $tournament->upper_size : 0;
        $lower = $tournament->format === 'league_bracket' ? $tournament->lower_size : 0;

        // Who the player's next game is against, and which side they have.
        $seat = $next?->seatOf($player);
        $other = $seat === 'a' ? $next?->b : $next?->a;
        $isWhite = $next && $seat === $next->white;
        $myColour = $entry ? ($isWhite ? ChessTournament::LIGHT_PIECES[$tournament->lightFor($entry->light)] : ChessTournament::DARK_PIECES[$tournament->darkFor($entry->dark)]) : null;
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Smart Chess',
        'title' => $tournament->name,
        'lead' => (ChessTournament::FORMATS[$tournament->format] ?? '') . ' · ' . $tournament->minutes . ' minutes each'
            . ($tournament->increment ? ', plus ' . $tournament->increment . ' seconds a move' : '') . ' · ' . $tournament->stageText(),
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100" data-refresh="{{ $finished ? '' : '1' }}"
             @if ($nextGame) data-go="{{ route('games.chess.play', [$tournament, $nextGame]) }}" @endif>
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            {{-- ----------------------------------------------------------
                 Winners
            ----------------------------------------------------------- --}}
            @if ($finished && $winners->isNotEmpty())
                <div class="{{ $card }} p-6 sm:p-8 mb-8 text-center bg-gradient-to-b from-slate-900 to-slate-950">
                    <p class="{{ $heading }}">Final result</p>

                    <div class="flex flex-wrap items-end justify-center gap-6 sm:gap-10 mt-6">
                        @foreach ($winners as $winner)
                            <div class="flex flex-col items-center {{ $winner->place === 1 ? 'order-none' : '' }}">
                                @include('pages.games.chess.badge', ['place' => $winner->place, 'size' => $winner->place === 1 ? 'w-20 h-20 text-3xl' : 'w-14 h-14 text-xl'])
                                @if ($winner->player)
                                    <img src="{{ $winner->player->iconUrl() }}" alt="" width="48" height="48" class="w-12 h-12 rounded-full mt-3">
                                @endif
                                <p class="text-base font-bold text-white mt-2">{{ $winner->player?->label() ?? 'A player who has left' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- ----------------------------------------------------------
                 Joining
            ----------------------------------------------------------- --}}
            @if ($registering)
                <div class="{{ $card }} p-6 mb-8 flex flex-col sm:flex-row sm:items-center gap-5">
                    <div class="flex-1">
                        <p class="text-lg font-bold text-white">{{ $entry ? 'You are in' : 'Players are joining now' }}</p>
                        <p class="text-sm text-slate-400 mt-1">
                            {{ $entries->count() }} of {{ $tournament->max_players }} places taken.
                            {{ $entry ? 'Keep this page open: your first game appears here when staff start the tournament.' : 'It starts when staff press Start; nobody can join after that.' }}
                        </p>
                    </div>

                    @if ($entry)
                        <form action="{{ route('games.chess.leave', $tournament) }}" method="POST">
                            @csrf
                            <button type="submit" class="{{ $steel }}">Leave</button>
                        </form>
                    @elseif ($player)
                        <form action="{{ route('games.chess.join', $tournament) }}" method="POST">
                            @csrf
                            <button type="submit" class="{{ $gold }}">Join The Tournament</button>
                        </form>
                    @else
                        <a href="{{ route('games.join') }}" class="{{ $gold }}">Sign In To Join</a>
                    @endif
                </div>
            @endif

            {{-- ----------------------------------------------------------
                 The player's next game
            ----------------------------------------------------------- --}}
            @if ($next)
                <div id="next" class="{{ $card }} p-6 sm:p-8 mb-8 border-amber-400/60">
                    <p class="{{ $heading }}">Your next game · {{ $next->stage === 'league' ? 'League · ' : '' }}{{ $next->label }}</p>

                    <div class="flex items-center justify-center gap-4 sm:gap-8 mt-5">
                        <div class="text-center min-w-0 flex-1">
                            <img src="{{ $player->iconUrl() }}" alt="" width="72" height="72" class="w-16 h-16 sm:w-[72px] sm:h-[72px] rounded-full ring-2 ring-amber-400/70 mx-auto">
                            <p class="text-base font-bold text-white mt-2 truncate">{{ $player->label() }}</p>
                            <p class="text-xs text-slate-400">You · {{ $isWhite ? 'White' : 'Black' }} · {{ $myColour }}</p>
                        </div>
                        <p class="text-2xl font-black text-amber-300 shrink-0">VS</p>
                        <div class="text-center min-w-0 flex-1">
                            <img src="{{ $other?->iconUrl() }}" alt="" width="72" height="72" class="w-16 h-16 sm:w-[72px] sm:h-[72px] rounded-full ring-2 ring-slate-500 mx-auto">
                            <p class="text-base font-bold text-white mt-2 truncate">{{ $other?->label() }}</p>
                            <p class="text-xs text-slate-400">{{ $isWhite ? 'Black' : 'White' }}</p>
                        </div>
                    </div>

                    <p class="text-center text-sm text-slate-300 mt-5">
                        {{ $next->games_played > 0 && $next->stage !== 'league' ? $tournament->replay_minutes : $tournament->minutes }} minutes each.
                        @if ($next->games_played > 0) The last game was drawn, so it is played again with colours changed. @endif
                        The clocks start when both players press Ready.
                    </p>

                    <div class="mt-5 text-center">
                        @if ($nextGame)
                            <a href="{{ route('games.chess.play', [$tournament, $nextGame]) }}" class="{{ $gold }} w-full sm:w-auto sm:px-12">Your Game Is On · Go To The Board</a>
                        @elseif ($next->isReady($seat))
                            <p class="text-sm font-semibold text-emerald-300" role="status">
                                <span class="inline-block w-2 h-2 rounded-full bg-emerald-400 animate-pulse mr-1.5"></span>
                                You are ready. Waiting for {{ $other?->label() }}…
                            </p>
                        @else
                            @if ($next->isReady($seat === 'a' ? 'b' : 'a'))
                                <p class="text-sm font-semibold text-emerald-300 mb-3">{{ $other?->label() }} is ready and waiting.</p>
                            @endif
                            <form action="{{ route('games.chess.ready', [$tournament, $next]) }}" method="POST">
                                @csrf
                                <button type="submit" class="{{ $gold }} w-full sm:w-auto sm:px-12">I'm Ready, Play</button>
                            </form>
                        @endif
                    </div>
                </div>
            @elseif ($entry && $tournament->isRunning())
                <div class="{{ $card }} p-5 mb-8 text-sm text-slate-300">
                    You have no game to play right now. Your next one appears here as soon as it is decided.
                </div>
            @endif

            @if ($liveCount > 0)
                <a href="{{ route('games.chess.live', $tournament) }}" class="{{ $card }} flex items-center justify-between gap-4 p-5 mb-8 hover:border-amber-400/70 transition">
                    <span>
                        <span class="flex items-center gap-2 text-base font-bold text-white">
                            <span class="w-2.5 h-2.5 rounded-full bg-red-500 animate-pulse"></span>
                            {{ $liveCount }} {{ Str::plural('game', $liveCount) }} live now
                        </span>
                        <span class="block text-sm text-slate-400 mt-0.5">Watch any board as it is played.</span>
                    </span>
                    <span class="shrink-0 text-sm font-bold text-amber-300">Watch</span>
                </a>
            @endif

            {{-- ----------------------------------------------------------
                 The colours a player plays with
            ----------------------------------------------------------- --}}
            @if ($entry && ! $finished)
                <details class="{{ $card }} mb-8 group" @if ($errors->has('light') || $errors->has('dark')) open @endif>
                    <summary class="flex items-center justify-between gap-4 p-5 cursor-pointer list-none">
                        <span>
                            <span class="block text-base font-bold text-white">Your pieces</span>
                            <span class="block text-sm text-slate-400 mt-0.5">
                                {{ ChessTournament::LIGHT_PIECES[$tournament->lightFor($entry->light)] }} when you play White,
                                {{ ChessTournament::DARK_PIECES[$tournament->darkFor($entry->dark)] }} when you play Black.
                            </span>
                        </span>
                        <span class="shrink-0 text-sm font-bold text-amber-300 group-open:hidden">Change</span>
                    </summary>

                    <form action="{{ route('games.chess.pieces', $tournament) }}" method="POST" class="px-5 pb-6">
                        @csrf
                        @method('PUT')

                        <p class="text-xs text-slate-400 max-w-2xl">
                            Whoever plays White uses a light colour and whoever plays Black a dark one, so the two sides never look alike.
                            Choose one of each: you will play both sides during the tournament.
                        </p>

                        @foreach ([['When you play White', 'light', ChessTournament::LIGHT_PIECES, $tournament->light_pieces, $tournament->lightFor($entry->light)], ['When you play Black', 'dark', ChessTournament::DARK_PIECES, $tournament->dark_pieces, $tournament->darkFor($entry->dark)]] as [$title, $field, $names, $allowed, $current])
                            <p class="text-sm font-semibold text-slate-200 mt-5 mb-2">{{ $title }}</p>

                            <div class="grid grid-cols-3 sm:grid-cols-5 gap-3 max-w-2xl">
                                @foreach ($names as $key => $name)
                                    @continue(! in_array($key, $allowed ?? [], true))
                                    <label class="{{ $swatch }}">
                                        <input type="radio" name="{{ $field }}" value="{{ $key }}" class="sr-only" @checked(old($field, $current) === $key)>
                                        <img src="{{ asset("images/games/chess/pieces-{$key}.webp") }}" alt="" loading="lazy" class="w-full aspect-square object-cover rounded-lg">
                                        <span class="block text-center text-xs font-semibold text-slate-200 mt-1.5">{{ $name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endforeach

                        <button type="submit" class="{{ $steel }} mt-6 border-amber-400/70 text-amber-200">Save My Pieces</button>
                    </form>
                </details>
            @endif

            {{-- ----------------------------------------------------------
                 The bracket
            ----------------------------------------------------------- --}}
            @if ($bracket->isNotEmpty())
                <h2 class="{{ $heading }} mb-1">Bracket</h2>
                <p class="text-sm text-slate-400 mb-4">Lose once in Upper and you drop to Lower. Lose in Lower and you are out.</p>

                @foreach (['upper' => 'Upper Bracket', 'lower' => 'Lower Bracket', 'final' => $bracket->where('stage', '!=', 'final')->isEmpty() ? 'Final' : 'Grand Final'] as $stage => $title)
                    @php $rounds = $bracket->where('stage', $stage)->groupBy('round'); @endphp
                    @continue($rounds->isEmpty())

                    <p class="text-xs font-bold uppercase tracking-wide text-slate-400 mt-5 mb-2">{{ $title }}</p>

                    <div class="flex gap-3 overflow-x-auto pb-2">
                        @foreach ($rounds as $pairings)
                            <div class="flex flex-col justify-around gap-3 min-w-56 flex-1">
                                @foreach ($pairings as $pairing)
                                    @php $game = $pairing->game(); @endphp
                                    <div class="{{ $card }} p-3 {{ $pairing->status === ChessPairing::PLAYING ? 'border-red-400/70' : '' }} {{ $stage === 'final' ? 'border-amber-400/60' : '' }}">
                                        <p class="flex items-center justify-between gap-2 text-[11px] font-bold uppercase tracking-wide text-slate-400">
                                            <span>{{ $pairing->label }}@if ($pairing->games_played > 0 && $pairing->status !== ChessPairing::DONE) · drawn, replay @endif</span>
                                            @if ($pairing->status === ChessPairing::PLAYING && $game)
                                                <a href="{{ route('games.chess.watch', [$tournament, $game]) }}" class="text-red-400 hover:underline">Live</a>
                                            @endif
                                        </p>

                                        @foreach (['a', 'b'] as $side)
                                            @php
                                                $who = $pairing->{$side};
                                                $won = $pairing->status === ChessPairing::DONE && $pairing->result === $side;
                                                $lost = $pairing->status === ChessPairing::DONE && $pairing->result !== $side;
                                            @endphp
                                            <p class="flex items-center gap-2 mt-1.5 text-sm {{ $won ? 'font-bold text-white' : ($lost ? 'text-slate-500' : 'text-slate-200') }}">
                                                @if ($who)
                                                    <img src="{{ $who->iconUrl() }}" alt="" width="24" height="24" class="w-6 h-6 rounded-full {{ $lost ? 'opacity-50' : '' }}">
                                                    <span class="truncate">{{ $who->label() }}</span>
                                                    @if ($won) <span class="ml-auto text-xs text-amber-300">won</span> @endif
                                                @else
                                                    <span class="w-6 h-6 rounded-full border border-dashed border-slate-600 shrink-0"></span>
                                                    <span class="truncate text-slate-500 italic">{{ $pairing->{$side . '_bye'} ? 'Nobody' : $pairing->waitingFor($side, $labels) }}</span>
                                                @endif
                                            </p>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endforeach
            @endif

            {{-- ----------------------------------------------------------
                 The league table
            ----------------------------------------------------------- --}}
            @if ($standings)
                <h2 class="{{ $heading }} mt-10 mb-1">League table</h2>
                <p class="text-sm text-slate-400 mb-4">
                    {{ $tournament->status === ChessTournament::LEAGUE ? 'Round ' . $tournament->current_round . ' of ' . $tournament->league_rounds . '.' : 'After ' . $tournament->league_rounds . ' ' . Str::plural('round', $tournament->league_rounds) . '.' }}
                    @if ($upper) 1 to {{ $upper }}: Upper Bracket.@if ($lower) {{ $upper + 1 }} to {{ $upper + $lower }}: Lower Bracket.@endif @endif
                </p>

                <div class="{{ $card }} overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="text-xs uppercase tracking-wide text-slate-400 border-b border-slate-700">
                            <tr>
                                <th class="pl-4 pr-2 py-3 text-left font-semibold w-14">#</th>
                                <th class="px-2 py-3 text-left font-semibold">Player</th>
                                <th class="px-2 py-3 text-center font-semibold">P</th>
                                <th class="px-2 py-3 text-center font-semibold">W</th>
                                <th class="px-2 py-3 text-center font-semibold">D</th>
                                <th class="px-2 py-3 text-center font-semibold">L</th>
                                <th class="pl-2 pr-4 py-3 text-right font-semibold">Pts</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($standings as $line)
                                @php $mine = $player && $line['id'] === $player->id; @endphp
                                <tr class="border-b border-slate-800 last:border-b-0 {{ $mine ? 'bg-amber-400/10' : '' }}
                                           {{ $upper && $line['rank'] === $upper ? 'border-b-2 border-b-amber-400/50' : '' }}
                                           {{ $lower && $line['rank'] === $upper + $lower ? 'border-b-2 border-b-sky-400/50' : '' }}">
                                    <td class="pl-4 pr-2 py-2">@include('pages.games.chess.badge', ['place' => $line['rank'], 'size' => 'w-8 h-8 text-xs'])</td>
                                    <td class="px-2 py-2">
                                        <span class="flex items-center gap-2 min-w-0">
                                            @if ($line['player']) <img src="{{ $line['player']->iconUrl() }}" alt="" width="28" height="28" class="w-7 h-7 rounded-full shrink-0"> @endif
                                            <span class="font-semibold text-white truncate">{{ $line['player']?->label() ?? 'A player who has left' }}</span>
                                            @if ($mine) <span class="text-xs text-amber-300">(you)</span> @endif
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 text-center text-slate-300">{{ $line['played'] }}</td>
                                    <td class="px-2 py-2 text-center text-slate-300">{{ $line['won'] }}</td>
                                    <td class="px-2 py-2 text-center text-slate-300">{{ $line['drawn'] }}</td>
                                    <td class="px-2 py-2 text-center text-slate-300">{{ $line['lost'] }}</td>
                                    <td class="pl-2 pr-4 py-2 text-right text-base font-black text-white">{{ $line['points'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="text-xs text-slate-500 mt-2">
                    Win 1 point, draw ½. Level on points: the games between those players decide, then whoever used less time on their clock.
                </p>
            @endif

            {{-- ----------------------------------------------------------
                 Who is in, before it starts
            ----------------------------------------------------------- --}}
            @if ($registering && $entries->isNotEmpty())
                <h2 class="{{ $heading }} mt-10 mb-3">Players so far</h2>

                <div class="flex flex-wrap gap-2">
                    @foreach ($entries as $one)
                        @continue(! $one->player)
                        <span class="inline-flex items-center gap-2 rounded-full border border-slate-700 bg-slate-900 pl-1 pr-3 py-1 text-sm text-slate-200">
                            <img src="{{ $one->player->iconUrl() }}" alt="" width="28" height="28" class="w-7 h-7 rounded-full">
                            {{ $one->player->label() }}
                        </span>
                    @endforeach
                </div>
            @endif

            @if ($tournament->rules_note)
                <h2 class="{{ $heading }} mt-10 mb-3">Rules</h2>
                <p class="{{ $card }} p-5 text-sm text-slate-300 whitespace-pre-line">Standard rules of chess. {{ $tournament->rules_note }}</p>
            @endif

            <p class="mt-10"><a href="{{ route('games.chess') }}" class="text-sm font-semibold text-slate-400 hover:text-white">All chess tournaments</a></p>
        </div>
    </section>
@endsection

@push('scripts')
    {{-- A tournament moves on by itself, and this page has to keep up: it is
         drawn again every few seconds, and a player whose game has begun is
         taken to the board. Never while somebody is choosing their pieces. --}}
    <script>
        (function () {
            var page = document.querySelector('[data-refresh]');

            if (page.dataset.go) {
                window.location.replace(page.dataset.go);

                return;
            }

            if (page.dataset.refresh) {
                setInterval(function () {
                    var choosing = document.querySelector('details[open]');

                    if (!choosing && !document.hidden) {
                        window.location.reload();
                    }
                }, 6000);
            }
        })();
    </script>
@endpush
