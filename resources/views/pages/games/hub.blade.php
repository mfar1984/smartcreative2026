@extends('layouts.master')

@section('title', 'Games')

@section('content')
    {{--
        The hero-section class stays because the main header measures its height
        to decide when to switch to its scrolled state.
    --}}
    <section class="hero-section relative bg-gradient-to-br from-slate-900 via-blue-950 to-slate-900 text-white pt-28 pb-14 md:pt-32 md:pb-16 overflow-hidden">
        <div class="absolute -top-28 -right-20 w-[24rem] h-[24rem] rounded-full bg-amber-500/15 blur-3xl"></div>

        <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <span class="inline-flex items-center gap-2 rounded-full bg-amber-500/15 border border-amber-400/40 px-3.5 py-1.5 text-xs font-bold uppercase tracking-widest text-amber-300">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h10a5 5 0 015 5v1.5a3.5 3.5 0 01-6.3 2.1L14.5 14h-5l-1.2 1.6A3.5 3.5 0 012 13.5V12a5 5 0 015-5z"/>
                </svg>
                Play
            </span>

            <h1 class="text-3xl md:text-5xl font-bold leading-tight uppercase mt-4">Games</h1>

            <div class="w-24 h-1 bg-amber-500 mt-5 rounded-full"></div>

            <p class="text-sm md:text-base text-gray-300 mt-5 max-w-2xl">
                Quick challenges you can play on your own phone at our events. A few
                attempts each round, a fresh leaderboard every time, and prizes for
                the fastest.
            </p>
        </div>
    </section>

    <section class="py-10 md:py-16 bg-gray-50">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            {{-- Chess between players, when staff have switched Open Play on. --}}
            @if (App\Support\Games\GameSettings::openPlay())
                <a href="{{ route('games.open') }}"
                   class="group flex items-center gap-4 rounded-2xl border border-amber-400/50 bg-gradient-to-r from-slate-900 via-slate-900 to-blue-950 p-5 sm:p-6 mb-8 shadow-sm hover:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/50 transition">
                    <img src="{{ asset(App\Models\GamePlayer::iconPath(1)) }}" alt="" width="64" height="64" class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shrink-0">
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold uppercase tracking-widest text-amber-300">Open Play · open to everybody</span>
                        <span class="block text-xl font-bold text-white mt-0.5">Smart Chess</span>
                        <span class="block text-sm text-slate-300 mt-1">Create a game, invite a friend, or play whoever is waiting.</span>
                    </span>
                    <span class="shrink-0 text-sm font-bold text-amber-300 group-hover:underline">Play</span>
                </a>
            @endif

            {{-- Smart Words: its own page has the three ways to play. Shown while
                 there is something on it to do. --}}
            @if (App\Support\Games\GameSettings::openPlay() || App\Models\WordTournament::query()->shown()->where('status', '!=', App\Models\WordTournament::FINISHED)->exists())
                <a href="{{ route('games.words') }}"
                   class="group flex items-center gap-4 rounded-2xl border border-amber-400/50 bg-gradient-to-r from-[#0e1a3a] via-[#182650] to-[#27348b] p-5 sm:p-6 mb-8 shadow-sm hover:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/50 transition">
                    <span class="flex gap-1 shrink-0" aria-hidden="true">
                        @foreach (['K', 'A', 'T', 'A'] as $letter)
                            <span class="w-8 h-9 sm:w-9 sm:h-10 rounded-md bg-amber-300 text-slate-900 text-lg font-black flex items-center justify-center shadow-[inset_0_-3px_0_#c99a00]">{{ $letter }}</span>
                        @endforeach
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold uppercase tracking-widest text-amber-300">Bahasa Melayu · English</span>
                        <span class="block text-xl font-bold text-white mt-0.5">Smart Words</span>
                        <span class="block text-sm text-indigo-100/80 mt-1">Make words on the board. Play a friend, or join a tournament.</span>
                    </span>
                    <span class="shrink-0 text-sm font-bold text-amber-300 group-hover:underline">Play</span>
                </a>
            @endif

            {{-- A quiz whose lobby is open or that is being played. --}}
            @foreach (App\Models\QuizSession::query()->whereIn('status', [App\Models\QuizSession::LOBBY, App\Models\QuizSession::PLAYING])->latest('id')->limit(3)->get() as $quiz)
                <a href="{{ route('games.quiz.play', ['code' => $quiz->code]) }}"
                   class="group flex items-center gap-4 rounded-2xl border border-amber-400/50 bg-gradient-to-r from-[#17123B] via-[#241C55] to-[#17123B] p-5 sm:p-6 mb-8 shadow-sm hover:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/50 transition">
                    <img src="{{ asset(App\Models\QuizPlayer::avatarPath(1)) }}" alt="" width="64" height="64" class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shrink-0">
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold uppercase tracking-widest text-amber-300">Smart Quiz · {{ $quiz->stageText() }}</span>
                        <span class="block text-xl font-bold text-white mt-0.5 break-words">{{ $quiz->name }}</span>
                        <span class="block text-sm text-indigo-100/80 mt-1">Answer from your phone. Code {{ $quiz->spacedCode() }}.</span>
                    </span>
                    <span class="shrink-0 text-sm font-bold text-amber-300 group-hover:underline">Join</span>
                </a>
            @endforeach

            {{-- Chess tournaments that are taking players or being played. --}}
            @foreach (App\Models\ChessTournament::query()->shown()->where('status', '!=', App\Models\ChessTournament::FINISHED)->latest('id')->limit(3)->get() as $cup)
                <a href="{{ route('games.chess.show', $cup) }}"
                   class="group flex items-center gap-4 rounded-2xl border border-amber-400/50 bg-gradient-to-r from-slate-900 via-slate-900 to-amber-950 p-5 sm:p-6 mb-8 shadow-sm hover:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/50 transition">
                    <img src="{{ asset(App\Models\GamePlayer::iconPath(3)) }}" alt="" width="64" height="64" class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shrink-0">
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold uppercase tracking-widest text-amber-300">Chess tournament · {{ $cup->stageText() }}</span>
                        <span class="block text-xl font-bold text-white mt-0.5 break-words">{{ $cup->name }}</span>
                        <span class="block text-sm text-slate-300 mt-1">{{ App\Models\ChessTournament::FORMATS[$cup->format] ?? '' }} · {{ $cup->timeText() }}</span>
                    </span>
                    <span class="shrink-0 text-sm font-bold text-amber-300 group-hover:underline">{{ $cup->status === App\Models\ChessTournament::REGISTRATION ? 'Join' : 'Watch' }}</span>
                </a>
            @endforeach

            {{-- ----------------------------------------------------------
                 Open now, or about to be
            ----------------------------------------------------------- --}}
            @if ($running->isNotEmpty())
                <h2 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-3">Open now</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    @foreach ($running as $item)
                        @php
                            $challenge = $item['challenge'];
                            $headline = $item['headline'];
                        @endphp

                        {{-- The whole card is the link: on a phone a card is
                             what a thumb goes for, not a word inside it. --}}
                        <a href="{{ route('games.challenge', $challenge) }}"
                           class="group block bg-white rounded-2xl border border-gray-200 shadow-sm p-6 hover:border-blue-400 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                            <p data-tone="{{ $headline['tone'] }}"
                               class="text-xs font-bold uppercase tracking-wide
                                      data-[tone=green]:text-green-700 data-[tone=blue]:text-blue-700
                                      data-[tone=amber]:text-amber-700 data-[tone=gray]:text-gray-500">{{ $headline['kicker'] }}</p>

                            <p class="text-xl font-bold text-gray-900 mt-1 break-words">{{ $challenge->name }}</p>

                            @if ($challenge->event)
                                <p class="text-sm text-gray-500 mt-0.5">{{ $challenge->event->title }}</p>
                            @endif

                            <p class="text-sm font-semibold text-gray-800 mt-4">{{ $headline['title'] }}</p>

                            <p class="text-sm text-gray-600 mt-1">
                                {{ $challenge->games->pluck('name')->implode(', ') }}@if ($challenge->games->isNotEmpty()).@endif
                                {{ $challenge->attempts_per_round }} {{ Str::plural('attempt', $challenge->attempts_per_round) }}
                                in every round of {{ $challenge->round_minutes }} minutes.
                            </p>

                            <p class="inline-flex items-center gap-1.5 text-sm font-semibold text-blue-600 mt-5 group-hover:underline">
                                See the leaderboard and join
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                </svg>
                            </p>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- ----------------------------------------------------------
                 Recently finished: listed for the number of days in Games
                 Settings, with their final boards
            ----------------------------------------------------------- --}}
            @if ($finished->isNotEmpty())
                <h2 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-3 {{ $running->isNotEmpty() ? 'mt-10' : '' }}">Recently finished</h2>

                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm divide-y divide-gray-100 overflow-hidden">
                    @foreach ($finished as $challenge)
                        <a href="{{ route('games.challenge', $challenge) }}"
                           class="group flex items-center justify-between gap-4 px-6 py-4 hover:bg-blue-50/50 focus:outline-none focus:bg-blue-50 transition">
                            <span class="min-w-0">
                                <span class="block text-base font-bold text-gray-900 break-words">{{ $challenge->name }}</span>
                                <span class="block text-sm text-gray-500 mt-0.5">
                                    @if ($challenge->event){{ $challenge->event->title }} · @endif
                                    Closed on {{ App\Support\LocalTime::format($challenge->closed_at) }}
                                </span>
                            </span>

                            <span class="shrink-0 text-sm font-semibold text-blue-600 group-hover:underline">Final standings</span>
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($hallOfFame)
                <a href="{{ route('games.hall-of-fame') }}"
                   class="group flex items-center justify-between gap-4 bg-white rounded-2xl border border-gray-200 shadow-sm px-6 py-5 hover:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-500/40 transition {{ $running->isNotEmpty() || $finished->isNotEmpty() ? 'mt-10' : 'mb-6' }}">
                    <span class="flex items-center gap-4 min-w-0">
                        <span class="inline-flex items-center justify-center w-11 h-11 shrink-0 rounded-xl bg-amber-50">
                            <svg class="w-6 h-6 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3h14v4a7 7 0 01-14 0V3zm7 11v4m-4 3h8"/>
                            </svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block text-base font-bold text-gray-900">Hall of Fame</span>
                            <span class="block text-sm text-gray-500 mt-0.5">Everybody who has won a prize in a challenge.</span>
                        </span>
                    </span>
                    <span class="shrink-0 text-sm font-semibold text-blue-600 group-hover:underline">See the winners</span>
                </a>
            @endif

            @if ($running->isEmpty() && $finished->isEmpty())
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm px-6 py-20 text-center">
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-amber-50">
                        <svg class="w-8 h-8 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>

                    <p class="text-lg font-bold text-gray-900 mt-5">No challenge is running right now</p>
                    <p class="text-sm text-gray-500 mt-2 max-w-md mx-auto">
                        Challenges open during our events. When one is running it is listed
                        here, with its leaderboard and the time left in the round.
                    </p>

                    <a href="{{ route('registration') }}"
                       class="inline-flex items-center gap-2 mt-6 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition">
                        See what is open for registration
                    </a>
                </div>
            @endif
        </div>
    </section>
@endsection
