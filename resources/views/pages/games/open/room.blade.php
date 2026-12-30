@extends('layouts.master')

@section('title', 'Waiting Room')

@section('content')
    @php
        use App\Models\ChessMatch;

        $card = 'rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30';
        $heading = 'text-xs font-bold uppercase tracking-widest text-amber-300/90';
        $gold = 'inline-flex items-center justify-center rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition';
        $steel = 'inline-flex items-center justify-center rounded-lg border border-slate-500/70 bg-slate-800 px-3.5 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-slate-400/50 transition';
        $stale = $match->waitedTooLong();
        $address = route('games.open.room', $match);
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Open Play',
        'title' => 'Waiting Room',
        'lead' => $isHost
            ? 'Your game is open. It starts the moment somebody sits down, so stay on this page.'
            : $match->host->label() . ' is waiting for somebody to play.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-2xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            {{-- The two seats. --}}
            <div class="{{ $card }} p-6 sm:p-8">
                <div class="flex items-center justify-center gap-4 sm:gap-8">
                    <div class="text-center min-w-0 flex-1">
                        <img src="{{ $match->host->iconUrl() }}" alt="" width="96" height="96" class="w-20 h-20 sm:w-24 sm:h-24 rounded-full ring-2 ring-amber-400/70 mx-auto">
                        <p class="text-base font-bold text-white mt-3 truncate">{{ $match->host->label() }}</p>
                        <p class="text-xs text-slate-400">Created the game</p>
                    </div>

                    <p class="text-2xl font-black text-amber-300 shrink-0">VS</p>

                    <div class="text-center min-w-0 flex-1">
                        <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full border-2 border-dashed border-slate-500 mx-auto flex items-center justify-center text-3xl text-slate-500 animate-pulse" aria-hidden="true">?</div>
                        <p class="text-base font-bold text-slate-300 mt-3">Open seat</p>
                        <p class="text-xs text-slate-400">{{ ChessMatch::ACCESS[$match->access] ?? '' }}</p>
                    </div>
                </div>

                <p class="text-center text-sm text-slate-300 mt-6">
                    {{ $match->timeText() }} · {{ $match->minutes }} minutes each{{ $match->increment ? ', plus ' . $match->increment . ' seconds a move' : '' }}
                </p>

                @if ($stale)
                    <p class="text-center text-sm font-semibold text-amber-300 mt-5">
                        This game waited too long and is no longer listed.
                    </p>
                @elseif ($isHost)
                    <p class="text-center text-sm text-slate-400 mt-5" role="status">
                        <span class="inline-block w-2 h-2 rounded-full bg-emerald-400 animate-pulse mr-1.5"></span>
                        Waiting for an opponent…
                    </p>
                @elseif ($mayJoin)
                    <form action="{{ route('games.open.join', $match) }}" method="POST" class="mt-6 text-center">
                        @csrf
                        <button type="submit" class="{{ $gold }} w-full sm:w-auto sm:px-12">Play This Game</button>
                    </form>
                @endif
            </div>

            @if ($isHost && ! $stale)
                {{-- Bringing somebody in: the code, the address, and friends by name. --}}
                <h2 class="{{ $heading }} mt-8 mb-3">Invite people</h2>

                <div class="{{ $card }} p-5 sm:p-6">
                    <p class="text-sm text-slate-300">Send this code, or the address, to anybody you want to play. They sign in and sit down.</p>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 mt-4">
                        <p class="flex-1 rounded-xl border border-amber-400/50 bg-slate-950 px-4 py-3 text-center text-2xl font-black tracking-[0.3em] text-amber-300 select-all">{{ $match->codeText() }}</p>
                        <button type="button" data-copy="{{ $address }}" class="{{ $steel }} py-3 px-5">Copy The Address</button>
                    </div>

                    <p class="text-xs text-slate-500 mt-2 break-all select-all">{{ $address }}</p>
                </div>

                <div class="{{ $card }} mt-4 overflow-hidden">
                    @forelse ($friends as $friend)
                        <div class="flex items-center gap-3 px-4 py-3 border-b border-slate-700/70 last:border-b-0">
                            <img src="{{ $friend->iconUrl() }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-white truncate">{{ $friend->label() }}</p>
                                <p class="text-xs {{ $friend->isOnline() ? 'text-emerald-400' : 'text-slate-500' }}">{{ $friend->isOnline() ? 'Online' : 'Away' }}</p>
                            </div>

                            @if (in_array($friend->id, $invitedIds, true))
                                <span class="text-xs font-bold text-emerald-400">Invited</span>
                            @else
                                <form action="{{ route('games.open.invite', $match) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="player" value="{{ $friend->id }}">
                                    <button type="submit" class="{{ $steel }} border-amber-400/70 text-amber-200">Invite</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="p-5 text-sm text-slate-400">
                            You have no friends to invite yet. Add them on the
                            <a href="{{ route('games.open') }}" class="font-semibold text-amber-300 hover:underline">Open Play page</a>,
                            or send the code.
                        </p>
                    @endforelse
                </div>
            @endif

            @if ($others->isNotEmpty())
                <h2 class="{{ $heading }} mt-8 mb-3">Also waiting for a player</h2>

                <div class="{{ $card }} divide-y divide-slate-700/70 overflow-hidden">
                    @foreach ($others as $other)
                        <div class="flex items-center gap-3 p-4">
                            <img src="{{ $other->host->iconUrl() }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0">
                            <p class="min-w-0 flex-1 text-sm font-semibold text-white truncate">{{ $other->host->label() }} <span class="font-normal text-slate-400">· {{ $other->timeText() }}</span></p>

                            @unless ($isHost)
                                <a href="{{ route('games.open.room', $other) }}" class="{{ $steel }}">Look</a>
                            @endunless
                        </div>
                    @endforeach
                </div>

                @if ($isHost)
                    <p class="text-xs text-slate-500 mt-2">To play one of them instead, close your game first.</p>
                @endif
            @endif

            <div class="flex items-center justify-between gap-4 mt-8">
                <a href="{{ route('games.open') }}" class="text-sm font-semibold text-slate-400 hover:text-white">Back to Open Play</a>

                @if ($isHost)
                    <form action="{{ route('games.open.close', $match) }}" method="POST">
                        @csrf
                        <button type="submit" class="text-sm font-semibold text-red-400 hover:text-red-300 underline">Close this game</button>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    {{-- The game begins when somebody sits down, and this page finds out by
         asking how it stands. The same address then shows the board. --}}
    <script>
        (function () {
            var state = @json(route('games.open.state', ['code' => $match->code]));

            setInterval(function () {
                fetch(state, { headers: { Accept: 'application/json' }, cache: 'no-store' })
                    .then(function (answer) { return answer.ok ? answer.json() : null; })
                    .then(function (game) {
                        if (game && game.status !== 'waiting') {
                            window.location.reload();
                        }
                    })
                    .catch(function () {});
            }, 2000);

            var copy = document.querySelector('[data-copy]');

            if (copy) {
                copy.addEventListener('click', function () {
                    var done = function () { copy.textContent = 'Copied'; };

                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(copy.dataset.copy).then(done, function () {});
                    }
                });
            }
        })();
    </script>
@endpush
