@extends('layouts.master')

@section('title', 'Smart Words')

@section('content')
    @php
        use App\Models\WordMatch;
        use App\Models\WordTournament;

        $card = 'rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30';
        $heading = 'text-xs font-bold uppercase tracking-widest text-amber-300/90';
        $gold = 'inline-flex items-center justify-center rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition';
        $steel = 'inline-flex items-center justify-center rounded-lg border border-slate-500/70 bg-slate-800 px-3.5 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-slate-400/50 transition';
        $field = 'w-full rounded-lg border border-slate-600 bg-slate-950 px-4 py-3 text-base text-white placeholder-slate-500 focus:outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-400/30 transition';
        $way = $card . ' p-5 sm:p-6 flex flex-col';
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Games',
        'title' => 'Smart Words',
        'lead' => 'Make words on the board, in Bahasa Melayu or English. Play the computer, another player, or a whole tournament.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices', ['beside' => ['code']])

            {{-- ----------------------------------------------------------
                 The three ways to play
            ----------------------------------------------------------- --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <a href="#computer" class="{{ $way }} hover:border-amber-400/70 transition">
                    <span class="{{ $heading }}">1 · Against the computer</span>
                    <span class="block text-lg font-bold text-white mt-2">Event Game</span>
                    <span class="block text-sm text-slate-400 mt-1 flex-1">A set number of turns against the computer. Your points go on the event's leaderboard.</span>
                    <span class="block text-sm font-bold text-amber-300 mt-4">{{ $challenges->count() }} open now</span>
                </a>

                <a href="#open" class="{{ $way }} hover:border-amber-400/70 transition">
                    <span class="{{ $heading }}">2 · Against a player</span>
                    <span class="block text-lg font-bold text-white mt-2">Open Play</span>
                    <span class="block text-sm text-slate-400 mt-1 flex-1">Create a game and invite a friend, or sit down at a game that is waiting.</span>
                    <span class="block text-sm font-bold text-amber-300 mt-4">{{ $openPlay ? ($player ? $waiting->count() . ' waiting for a player' : 'Sign in to play') : 'Not open just now' }}</span>
                </a>

                <a href="#tournaments" class="{{ $way }} hover:border-amber-400/70 transition">
                    <span class="{{ $heading }}">3 · Tournament</span>
                    <span class="block text-lg font-bold text-white mt-2">League And Bracket</span>
                    <span class="block text-sm text-slate-400 mt-1 flex-1">Everybody plays the league rounds, then the best meet in the bracket.</span>
                    <span class="block text-sm font-bold text-amber-300 mt-4">{{ $running->count() }} {{ Str::plural('tournament', $running->count()) }}</span>
                </a>
            </div>

            {{-- ----------------------------------------------------------
                 1. Against the computer
            ----------------------------------------------------------- --}}
            <h2 id="computer" class="{{ $heading }} mt-10 mb-3 scroll-mt-24">Against the computer</h2>

            <div class="space-y-3">
                @forelse ($challenges as $challenge)
                    <a href="{{ route('games.challenge', $challenge) }}" class="{{ $card }} flex items-center justify-between gap-4 p-5 hover:border-amber-400/70 transition">
                        <span class="min-w-0">
                            <span class="block text-lg font-bold text-white break-words">{{ $challenge->name }}</span>
                            <span class="block text-sm text-slate-400 mt-0.5">A few runs each round. Your best score counts.</span>
                        </span>
                        <span class="shrink-0 rounded-full bg-amber-400 px-3 py-1 text-xs font-bold text-slate-950">Play</span>
                    </a>
                @empty
                    <p class="{{ $card }} p-6 text-sm text-slate-400">No event has a Smart Words game open just now.</p>
                @endforelse
            </div>

            {{-- ----------------------------------------------------------
                 2. Open Play
            ----------------------------------------------------------- --}}
            <h2 id="open" class="{{ $heading }} mt-10 mb-3 scroll-mt-24">Open Play</h2>

            @if (! $openPlay)
                <p class="{{ $card }} p-6 text-sm text-slate-400">Open Play is not switched on just now.</p>
            @elseif (! $player)
                <div class="{{ $card }} p-6 flex flex-col sm:flex-row sm:items-center gap-4">
                    <p class="flex-1 text-sm text-slate-300">Sign in with your e-mail to create a game or to sit down at one.</p>
                    <a href="{{ route('games.join') }}" class="{{ $gold }}">Sign In To Play</a>
                </div>
            @else
                <div class="{{ $card }} p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center gap-5">
                    <div class="flex items-center gap-4 min-w-0 flex-1">
                        <img src="{{ $player->iconUrl() }}" alt="" width="64" height="64" class="w-16 h-16 rounded-full ring-2 ring-amber-400/70 shrink-0">
                        <div class="min-w-0">
                            <p class="text-lg font-bold text-white truncate">{{ $player->label() }}</p>
                            <a href="{{ route('games.open') }}" class="text-sm font-semibold text-amber-300 hover:underline">Icon and friends</a>
                        </div>
                    </div>

                    <a href="{{ route('games.words.open.create') }}" class="{{ $gold }}">Create A Game</a>
                </div>

                @if ($mine->isNotEmpty())
                    <div class="space-y-3 mt-4">
                        @foreach ($mine as $match)
                            @php $other = $match->host_id === $player->id ? $match->guest : $match->host; @endphp
                            <a href="{{ route('games.words.open.room', $match) }}" class="{{ $card }} flex items-center justify-between gap-4 p-4 border-amber-400/60 hover:border-amber-400 transition">
                                <span class="min-w-0">
                                    <span class="block text-base font-bold text-white truncate">
                                        {{ $match->status === WordMatch::PLAYING ? 'Playing ' . ($other?->label() ?? 'somebody') : 'Waiting for an opponent' }}
                                    </span>
                                    <span class="block text-sm text-slate-400 mt-0.5">{{ $match->languageText() }} · {{ $match->timeText() }} · code {{ $match->codeText() }}</span>
                                </span>
                                <span class="shrink-0 text-sm font-bold text-amber-300">{{ $match->status === WordMatch::PLAYING ? 'Back to the board' : 'Waiting room' }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 mt-6">
                    <div class="lg:col-span-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400 mb-2">Waiting for a player</p>

                        <div class="{{ $card }} divide-y divide-slate-700/70 overflow-hidden">
                            @forelse ($waiting as $match)
                                <div class="flex items-center gap-3 p-4">
                                    <img src="{{ $match->host->iconUrl() }}" alt="" width="44" height="44" class="w-11 h-11 rounded-full shrink-0">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-base font-semibold text-white truncate">{{ $match->host->label() }}</p>
                                        <p class="text-sm text-slate-400">
                                            {{ $match->languageText() }} · {{ $match->size }} × {{ $match->size }} · {{ $match->timeText() }}
                                            @if ($match->access !== WordMatch::ANYONE) · {{ $match->invited->contains($player) ? 'invited you' : 'friends only' }} @endif
                                        </p>
                                    </div>
                                    <form action="{{ route('games.words.open.join', $match) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="{{ $steel }} border-amber-400/70 text-amber-200">Play</button>
                                    </form>
                                </div>
                            @empty
                                <p class="p-6 text-sm text-slate-400">Nobody is waiting just now. Create a game and you will be the one people find here.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400 mb-2">Have a code?</p>

                        <form action="{{ route('games.words.open.find') }}" method="POST" class="{{ $card }} p-4 flex gap-3" novalidate>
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
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-400 mt-6 mb-2">Your last games</p>

                            <div class="{{ $card }} divide-y divide-slate-700/70 overflow-hidden">
                                @foreach ($recent as $match)
                                    @php
                                        $other = $match->host_id === $player->id ? $match->guest : $match->host;
                                        $seat = $match->seatOf($player);
                                        $outcome = $match->result === 'draw' ? 'Draw' : ($match->result === $seat ? 'Won' : 'Lost');
                                    @endphp
                                    <a href="{{ route('games.words.open.room', $match) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-800/70 transition">
                                        <span class="text-sm text-slate-200 truncate">{{ $other?->label() ?? 'A player who has left' }} · {{ $match->host_score }} : {{ $match->guest_score }}</span>
                                        <span class="shrink-0 text-sm font-bold {{ $outcome === 'Won' ? 'text-emerald-400' : ($outcome === 'Lost' ? 'text-red-400' : 'text-slate-300') }}">{{ $outcome }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ----------------------------------------------------------
                 3. Tournaments
            ----------------------------------------------------------- --}}
            <h2 id="tournaments" class="{{ $heading }} mt-10 mb-3 scroll-mt-24">Tournaments</h2>

            <div class="space-y-3">
                @forelse ($running as $tournament)
                    <a href="{{ route('games.words.show', $tournament) }}" class="{{ $card }} flex items-center justify-between gap-4 p-5 hover:border-amber-400/70 transition">
                        <span class="min-w-0">
                            <span class="block text-lg font-bold text-white break-words">{{ $tournament->name }}</span>
                            <span class="block text-sm text-slate-400 mt-0.5">
                                {{ WordTournament::FORMATS[$tournament->format] ?? '' }} · {{ $tournament->languageText() }} · {{ $tournament->timeText() }} · {{ $tournament->entries_count }} {{ Str::plural('player', $tournament->entries_count) }}
                            </span>
                        </span>
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $tournament->status === WordTournament::REGISTRATION ? 'bg-amber-400 text-slate-950' : 'bg-emerald-500/20 text-emerald-300' }}">
                            {{ $tournament->status === WordTournament::REGISTRATION ? 'Join now' : $tournament->stageText() }}
                        </span>
                    </a>
                @empty
                    <p class="{{ $card }} p-6 text-sm text-slate-400">No tournament is open just now.</p>
                @endforelse
            </div>

            @if ($finished->isNotEmpty())
                <h2 class="{{ $heading }} mt-10 mb-3">Champions</h2>

                <div class="space-y-3">
                    @foreach ($finished as $tournament)
                        <a href="{{ route('games.words.show', $tournament) }}" class="{{ $card }} block p-5 hover:border-amber-400/70 transition">
                            <span class="block text-base font-bold text-white break-words">{{ $tournament->name }}</span>
                            <span class="flex flex-wrap gap-x-5 gap-y-2 mt-3">
                                @foreach ($tournament->winners as $winner)
                                    <span class="inline-flex items-center gap-2 text-sm text-slate-200">
                                        @include('pages.games.words.badge', ['place' => $winner->place, 'size' => 'w-8 h-8 text-xs'])
                                        {{ $winner->player?->label() ?? 'A player who has left' }}
                                    </span>
                                @endforeach
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
