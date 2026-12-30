@extends('layouts.master')

@section('title', 'Smart Chess Tournaments')

@section('content')
    @php
        use App\Models\ChessTournament;

        $card = 'rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30';
        $heading = 'text-xs font-bold uppercase tracking-widest text-amber-300/90';
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Games',
        'title' => 'Smart Chess',
        'lead' => 'Tournaments, player against player. Join one, follow its table and bracket, or watch any game as it is played.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-4xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            <h2 class="{{ $heading }} mb-3">Tournaments</h2>

            <div class="space-y-3">
                @forelse ($running as $tournament)
                    <a href="{{ route('games.chess.show', $tournament) }}" class="{{ $card }} flex items-center justify-between gap-4 p-5 hover:border-amber-400/70 transition">
                        <span class="min-w-0">
                            <span class="block text-lg font-bold text-white break-words">{{ $tournament->name }}</span>
                            <span class="block text-sm text-slate-400 mt-0.5">
                                {{ ChessTournament::FORMATS[$tournament->format] ?? '' }} · {{ $tournament->timeText() }} · {{ $tournament->entries_count }} {{ Str::plural('player', $tournament->entries_count) }}
                            </span>
                        </span>
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $tournament->status === ChessTournament::REGISTRATION ? 'bg-amber-400 text-slate-950' : 'bg-emerald-500/20 text-emerald-300' }}">
                            {{ $tournament->status === ChessTournament::REGISTRATION ? 'Join now' : $tournament->stageText() }}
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
                        <a href="{{ route('games.chess.show', $tournament) }}" class="{{ $card }} block p-5 hover:border-amber-400/70 transition">
                            <span class="block text-base font-bold text-white break-words">{{ $tournament->name }}</span>
                            <span class="flex flex-wrap gap-x-5 gap-y-2 mt-3">
                                @foreach ($tournament->winners as $winner)
                                    <span class="inline-flex items-center gap-2 text-sm text-slate-200">
                                        @include('pages.games.chess.badge', ['place' => $winner->place, 'size' => 'w-8 h-8 text-xs'])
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
