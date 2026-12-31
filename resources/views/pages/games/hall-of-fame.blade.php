@extends('layouts.master')

@section('title', 'Games Hall of Fame')

@section('content')
    @php
        use App\Support\LocalTime;

        $ordinal = function (int $place): string {
            $suffix = in_array($place % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$place % 10] ?? 'th');

            return $place . $suffix;
        };
    @endphp

    {{-- hero-section: the main header measures it to decide when to switch to its scrolled state. --}}
    <section class="hero-section relative bg-gradient-to-br from-slate-900 via-blue-950 to-slate-900 text-white pt-28 pb-14 md:pt-32 md:pb-16 overflow-hidden">
        <div class="absolute -top-28 -right-20 w-[24rem] h-[24rem] rounded-full bg-amber-500/15 blur-3xl"></div>

        <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <a href="{{ route('games') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-300 hover:text-amber-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Games
            </a>

            <h1 class="text-3xl md:text-5xl font-bold leading-tight uppercase mt-4">Hall of Fame</h1>

            <div class="w-24 h-1 bg-amber-500 mt-5 rounded-full"></div>

            <p class="text-sm md:text-base text-gray-300 mt-5 max-w-2xl">
                Everybody who has won a prize in one of our game challenges, as confirmed by the organisers.
            </p>
        </div>
    </section>

    <section class="py-10 md:py-16 bg-gray-50">
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            {{-- Chess tournaments: the winning places, as the bracket or the table left them. --}}
            @if ($chess->isNotEmpty() && $challenges->onFirstPage())
                <h2 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-3">Smart Chess champions</h2>

                <div class="grid gap-4 md:grid-cols-2 mb-10">
                    @foreach ($chess as $cup)
                        <a href="{{ route('games.chess.show', $cup) }}"
                           class="block rounded-2xl border border-slate-700 bg-gradient-to-br from-slate-900 to-slate-950 p-5 shadow-sm hover:border-amber-400 transition">
                            <span class="block text-base font-bold text-white break-words">{{ $cup->name }}</span>
                            <span class="block text-xs text-slate-400 mt-0.5">{{ $cup->finished_at?->format('j F Y') }}</span>

                            <span class="block mt-4 space-y-2">
                                @foreach ($cup->winners as $winner)
                                    <span class="flex items-center gap-3 text-sm text-slate-100">
                                        @include('pages.games.chess.badge', ['place' => $winner->place, 'size' => 'w-9 h-9 text-xs'])
                                        <span class="font-semibold truncate">{{ $winner->player?->label() ?? 'A player who has left' }}</span>
                                    </span>
                                @endforeach
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Smart Words tournaments whose staff asked for the winners to be kept here. --}}
            @if ($words->isNotEmpty() && $challenges->onFirstPage())
                <h2 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-3">Smart Words champions</h2>

                <div class="grid gap-4 md:grid-cols-2 mb-10">
                    @foreach ($words as $cup)
                        <a href="{{ route('games.words.show', $cup) }}"
                           class="block rounded-2xl border border-indigo-800 bg-gradient-to-br from-[#182650] to-[#0e1a3a] p-5 shadow-sm hover:border-amber-400 transition">
                            <span class="block text-base font-bold text-white break-words">{{ $cup->name }}</span>
                            <span class="block text-xs text-indigo-200/70 mt-0.5">{{ $cup->languageText() }} · {{ $cup->finished_at?->format('j F Y') }}</span>

                            <span class="block mt-4 space-y-2">
                                @foreach ($cup->winners as $winner)
                                    <span class="flex items-center gap-3 text-sm text-slate-100">
                                        @include('pages.games.chess.badge', ['place' => $winner->place, 'size' => 'w-9 h-9 text-xs'])
                                        <span class="font-semibold truncate">{{ $winner->player?->label() ?? 'A player who has left' }}</span>
                                    </span>
                                @endforeach
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Quizzes whose host asked for the winners to be kept here. --}}
            @if ($quizzes->isNotEmpty() && $challenges->onFirstPage())
                <h2 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-3">Smart Quiz winners</h2>

                <div class="grid gap-4 md:grid-cols-2 mb-10">
                    @foreach ($quizzes as $quiz)
                        <div class="rounded-2xl border border-indigo-900 bg-gradient-to-br from-[#241C55] to-[#17123B] p-5 shadow-sm">
                            <span class="block text-base font-bold text-white break-words">{{ $quiz->name }}</span>
                            <span class="block text-xs text-indigo-200/80 mt-0.5">{{ $quiz->finished_at?->format('j F Y') }}</span>

                            <span class="block mt-4 space-y-2">
                                @foreach ($quiz->winners as $winner)
                                    <span class="flex items-center gap-3 text-sm text-white">
                                        @include('pages.games.chess.badge', ['place' => $winner->place, 'size' => 'w-9 h-9 text-xs'])
                                        @if ($winner->avatarUrl())
                                            <img src="{{ $winner->avatarUrl() }}" alt="" width="32" height="32" class="w-8 h-8 rounded-full shrink-0">
                                        @endif
                                        <span class="font-semibold truncate">{{ $winner->name }}</span>
                                        <span class="ml-auto shrink-0 text-xs text-indigo-200/80 tabular-nums">{{ number_format($winner->score) }} points</span>
                                    </span>
                                @endforeach
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @forelse ($challenges as $challenge)
                @php
                    $overall = $challenge->winners->where('round_sequence', 0)->values();
                    $rounds = $challenge->winners->where('round_sequence', '>', 0)->groupBy('round_sequence');
                @endphp

                <article class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden mb-6 last:mb-0" aria-labelledby="hof-{{ $challenge->id }}">
                    <header class="px-5 sm:px-6 py-4 border-b border-gray-200 bg-gray-50 flex flex-wrap items-baseline justify-between gap-2">
                        <div class="min-w-0">
                            <h2 id="hof-{{ $challenge->id }}" class="text-lg font-bold text-gray-900 break-words">{{ $challenge->name }}</h2>
                            <p class="text-sm text-gray-500 mt-0.5">
                                @if ($challenge->event){{ $challenge->event->title }} · @endif
                                {{ LocalTime::format($challenge->starts_at, 'j F Y') }}
                            </p>
                        </div>

                        <a href="{{ route('games.challenge', $challenge) }}" class="shrink-0 text-sm font-semibold text-blue-600 hover:underline">Standings</a>
                    </header>

                    @if ($overall->isNotEmpty())
                        <div class="px-5 sm:px-6 pt-5">
                            <h3 class="text-xs font-bold uppercase tracking-widest text-amber-600">Overall</h3>
                        </div>

                        <ol class="px-5 sm:px-6 py-3 grid grid-cols-1 sm:grid-cols-3 gap-3">
                            @foreach ($overall as $winner)
                                <li @class([
                                    'rounded-xl border px-4 py-3',
                                    'border-amber-300 bg-amber-50' => $winner->place === 1,
                                    'border-gray-200 bg-white' => $winner->place !== 1,
                                ])>
                                    <span class="block text-sm font-bold tabular-nums text-amber-600">{{ $ordinal($winner->place) }}</span>
                                    <span class="block text-base font-bold text-gray-900 break-words mt-0.5">{{ $winner->display_name }}</span>
                                    <span class="block text-xs text-gray-600 mt-0.5">
                                        {{ $winner->figure('points') }} points
                                        @if ($winner->prize_label !== '') · {{ $winner->prize_label }} @endif
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @endif

                    @if ($rounds->isNotEmpty())
                        <div class="px-5 sm:px-6 pt-4">
                            <h3 class="text-xs font-bold uppercase tracking-widest text-gray-500">Round winners</h3>
                        </div>

                        <ul class="px-5 sm:px-6 py-3 pb-5 divide-y divide-gray-100">
                            @foreach ($rounds as $sequence => $winners)
                                <li class="py-2.5 flex flex-wrap items-baseline gap-x-4 gap-y-1">
                                    <span class="w-20 shrink-0 text-sm font-semibold text-gray-500">Round {{ $sequence }}</span>

                                    <span class="flex-1 min-w-0 flex flex-wrap gap-x-5 gap-y-1">
                                        @foreach ($winners as $winner)
                                            <span class="text-sm text-gray-900 break-words">
                                                @if ($winners->count() > 1)
                                                    <span class="font-bold tabular-nums text-amber-600">{{ $ordinal($winner->place) }}</span>
                                                @endif
                                                <span class="font-semibold">{{ $winner->display_name }}</span>
                                                @if ($winner->figure('result'))
                                                    <span class="font-mono tabular-nums text-gray-600">{{ $winner->figure('result') }}</span>
                                                @endif
                                                @if ($winner->prize_label !== '')
                                                    <span class="text-gray-500">· {{ $winner->prize_label }}</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($overall->isNotEmpty())
                        <div class="pb-3"></div>
                    @endif
                </article>
            @empty
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm px-6 py-20 text-center">
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-amber-50">
                        <svg class="w-8 h-8 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3h14v4a7 7 0 01-14 0V3zm7 11v4m-4 3h8"/>
                        </svg>
                    </div>

                    <p class="text-lg font-bold text-gray-900 mt-5">No winners yet</p>
                    <p class="text-sm text-gray-500 mt-2 max-w-md mx-auto">
                        Prize winners are listed here once the organisers have confirmed them.
                    </p>
                </div>
            @endforelse

            @if ($challenges->hasPages())
                <div class="mt-8">{{ $challenges->links() }}</div>
            @endif
        </div>
    </section>
@endsection
