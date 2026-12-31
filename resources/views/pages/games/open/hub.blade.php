@extends('layouts.master')

@section('title', 'Open Play')

@section('content')
    @php
        use App\Models\ChessMatch;

        $card = 'rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30';
        $heading = 'text-xs font-bold uppercase tracking-widest text-amber-300/90';
        $gold = 'inline-flex items-center justify-center rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition';
        $steel = 'inline-flex items-center justify-center rounded-lg border border-slate-500/70 bg-slate-800 px-3.5 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-slate-400/50 transition';
        $field = 'w-full rounded-lg border border-slate-600 bg-slate-950 px-4 py-3 text-base text-white placeholder-slate-500 focus:outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-400/30 transition';
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Games',
        'title' => 'Open Play',
        'lead' => 'Chess against other players, open to everybody. Create a game and invite somebody, or sit down at a game that is waiting.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices', ['beside' => ['name', 'code']])

            {{-- Who is playing, and the two things most people came to do. --}}
            <div class="{{ $card }} p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center gap-5">
                <div class="flex items-center gap-4 min-w-0 flex-1">
                    <img src="{{ $player->iconUrl() }}" alt="" width="64" height="64" class="w-16 h-16 rounded-full ring-2 ring-amber-400/70 shrink-0">
                    <div class="min-w-0">
                        <p class="text-lg font-bold text-white truncate">{{ $player->label() }}</p>
                        <a href="{{ route('games.open.icon') }}" class="text-sm font-semibold text-amber-300 hover:underline">Change icon</a>
                    </div>
                </div>

                <a href="{{ route('games.open.create') }}" class="{{ $gold }}">Create A Game</a>
            </div>

            {{-- The other game that is played between two players. --}}
            <a href="{{ route('games.words') }}#open" class="{{ $card }} flex items-center justify-between gap-4 p-4 mt-4 hover:border-amber-400/70 transition">
                <span class="min-w-0">
                    <span class="block text-base font-bold text-white">Smart Words</span>
                    <span class="block text-sm text-slate-400 mt-0.5">Make words on a board against another player, in Bahasa Melayu or English. Same icon, same friends.</span>
                </span>
                <span class="shrink-0 text-sm font-bold text-amber-300">Play</span>
            </a>

            {{-- Games this player is in and has not finished. --}}
            @if ($mine->isNotEmpty())
                <h2 class="{{ $heading }} mt-8 mb-3">Your game</h2>

                <div class="space-y-3">
                    @foreach ($mine as $match)
                        @php $other = $match->host_id === $player->id ? $match->guest : $match->host; @endphp
                        <a href="{{ route('games.open.room', $match) }}" class="{{ $card }} flex items-center justify-between gap-4 p-4 hover:border-amber-400/70 transition">
                            <span class="min-w-0">
                                <span class="block text-base font-bold text-white truncate">
                                    @if ($match->status === ChessMatch::PLAYING)
                                        Playing {{ $other?->label() ?? 'somebody' }}
                                    @else
                                        Waiting for an opponent
                                    @endif
                                </span>
                                <span class="block text-sm text-slate-400 mt-0.5">{{ $match->timeText() }} · code {{ $match->codeText() }}</span>
                            </span>
                            <span class="shrink-0 text-sm font-bold text-amber-300">{{ $match->status === ChessMatch::PLAYING ? 'Back to the board' : 'Waiting room' }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 mt-8">
                {{-- ------------------------------------------------------
                     Games waiting for a second player
                ------------------------------------------------------- --}}
                <div class="lg:col-span-3">
                    <h2 class="{{ $heading }} mb-3">Waiting for a player</h2>

                    <div class="{{ $card }} divide-y divide-slate-700/70 overflow-hidden">
                        @forelse ($waiting as $match)
                            <div class="flex items-center gap-3 p-4">
                                <img src="{{ $match->host->iconUrl() }}" alt="" width="44" height="44" class="w-11 h-11 rounded-full shrink-0">
                                <div class="min-w-0 flex-1">
                                    <p class="text-base font-semibold text-white truncate">{{ $match->host->label() }}</p>
                                    <p class="text-sm text-slate-400">
                                        {{ $match->timeText() }}
                                        @if ($match->access !== ChessMatch::ANYONE) · {{ $match->invited->contains($player) ? 'invited you' : 'friends only' }} @endif
                                    </p>
                                </div>
                                <form action="{{ route('games.open.join', $match) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="{{ $steel }} border-amber-400/70 text-amber-200">Play</button>
                                </form>
                            </div>
                        @empty
                            <p class="p-6 text-sm text-slate-400">
                                Nobody is waiting just now. Create a game and you will be the one
                                people find here.
                            </p>
                        @endforelse
                    </div>

                    <h2 class="{{ $heading }} mt-8 mb-3">Have a code?</h2>

                    <form action="{{ route('games.open.find') }}" method="POST" class="{{ $card }} p-4 flex gap-3" novalidate>
                        @csrf
                        <label for="code" class="sr-only">Game code</label>
                        <input type="text" id="code" name="code" value="{{ old('code') }}" placeholder="K7Q-4MXB" maxlength="12"
                               autocomplete="off" autocapitalize="characters" spellcheck="false" class="{{ $field }} uppercase tracking-widest">
                        <button type="submit" class="{{ $steel }} px-5">Open</button>
                    </form>
                    @error('code')
                        <p class="text-sm text-red-400 mt-2">{{ $message }}</p>
                    @enderror

                    @if ($recent->isNotEmpty())
                        <h2 class="{{ $heading }} mt-8 mb-3">Your last games</h2>

                        <div class="{{ $card }} divide-y divide-slate-700/70 overflow-hidden">
                            @foreach ($recent as $match)
                                @php
                                    $other = $match->host_id === $player->id ? $match->guest : $match->host;
                                    $side = $match->sideOf($player);
                                    $outcome = $match->result === 'draw' ? 'Draw' : ($match->result === $side ? 'Won' : 'Lost');
                                @endphp
                                <a href="{{ route('games.open.room', $match) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-800/70 transition">
                                    <span class="text-sm text-slate-200 truncate">{{ $other?->label() ?? 'A player who has left' }} · {{ $match->timeText() }}</span>
                                    <span class="shrink-0 text-sm font-bold {{ $outcome === 'Won' ? 'text-emerald-400' : ($outcome === 'Lost' ? 'text-red-400' : 'text-slate-300') }}">{{ $outcome }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- ------------------------------------------------------
                     Friends
                ------------------------------------------------------- --}}
                <div class="lg:col-span-2">
                    <h2 class="{{ $heading }} mb-3">Friends</h2>

                    <div class="{{ $card }} overflow-hidden">
                        @foreach ($requests as $request)
                            <div class="flex items-center gap-3 p-4 border-b border-slate-700/70 bg-amber-400/10">
                                <img src="{{ $request->requester->iconUrl() }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0">
                                <p class="min-w-0 flex-1 text-sm text-slate-100">
                                    <span class="font-bold">{{ $request->requester->label() }}</span> wants to be your friend.
                                </p>
                                <form action="{{ route('games.open.friends.accept', $request) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="{{ $steel }} border-emerald-400/70 text-emerald-200">Accept</button>
                                </form>
                                <form action="{{ route('games.open.friends.remove', $request) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="{{ $steel }}">No</button>
                                </form>
                            </div>
                        @endforeach

                        @forelse ($friends as $friend)
                            <div class="flex items-center gap-3 px-4 py-3 border-b border-slate-700/70 last:border-b-0">
                                <img src="{{ $friend->iconUrl() }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0">
                                <p class="min-w-0 flex-1 text-sm font-semibold text-white truncate">{{ $friend->label() }}</p>
                                <span class="shrink-0 inline-flex items-center gap-1.5 text-xs font-semibold {{ $friend->isOnline() ? 'text-emerald-400' : 'text-slate-500' }}">
                                    <span class="w-2 h-2 rounded-full {{ $friend->isOnline() ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                    {{ $friend->isOnline() ? 'Online' : 'Away' }}
                                </span>
                            </div>
                        @empty
                            @if ($requests->isEmpty())
                                <p class="p-5 text-sm text-slate-400">No friends yet. Add somebody by the name they play under.</p>
                            @endif
                        @endforelse

                        @foreach ($asked as $request)
                            <div class="flex items-center gap-3 px-4 py-3 border-t border-slate-700/70">
                                <img src="{{ $request->addressee->iconUrl() }}" alt="" width="40" height="40" class="w-10 h-10 rounded-full shrink-0 opacity-70">
                                <p class="min-w-0 flex-1 text-sm text-slate-300 truncate">{{ $request->addressee->label() }} <span class="text-slate-500">· asked</span></p>
                                <form action="{{ route('games.open.friends.remove', $request) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-slate-400 hover:text-white underline">Take back</button>
                                </form>
                            </div>
                        @endforeach
                    </div>

                    <form action="{{ route('games.open.friends.add') }}" method="POST" class="{{ $card }} p-4 mt-4" novalidate>
                        @csrf
                        <label for="name" class="block text-sm font-semibold text-slate-200 mb-2">Add a friend</label>
                        <div class="flex gap-3">
                            <input type="text" id="name" name="name" value="{{ old('name') }}" placeholder="Their player name" maxlength="40"
                                   autocomplete="off" spellcheck="false" class="{{ $field }}">
                            <button type="submit" class="{{ $steel }} px-5">Add</button>
                        </div>
                        @error('name')
                            <p class="text-sm text-red-400 mt-2">{{ $message }}</p>
                        @enderror
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    {{-- The list of who is waiting goes stale quickly. Drawn again every fifteen
         seconds, but never while somebody is typing in one of the forms. --}}
    <script>
        setInterval(function () {
            var busy = document.activeElement && document.activeElement.tagName === 'INPUT';
            var typed = Array.prototype.some.call(document.querySelectorAll('input[type=text]'), function (one) { return one.value !== ''; });

            if (!busy && !typed && !document.hidden) {
                window.location.reload();
            }
        }, 15000);
    </script>
@endpush
