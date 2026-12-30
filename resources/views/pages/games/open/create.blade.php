@extends('layouts.master')

@section('title', 'Create A Game')

@section('content')
    @php
        use App\Models\ChessMatch;

        $choice = 'flex items-center gap-3 rounded-xl border border-slate-600 bg-slate-950 px-4 py-3 cursor-pointer transition hover:border-slate-400 has-[:checked]:border-amber-400 has-[:checked]:bg-amber-400/10';
        $help = [
            ChessMatch::ANYONE => 'Shown to everybody in Open Play. The first to press Play sits down.',
            ChessMatch::FRIENDS => 'Listed for your friends only. Anybody you send the code can still sit down.',
            ChessMatch::INVITED => 'Not listed. Only the friends you invite see it, and anybody you send the code.',
        ];
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Open Play',
        'title' => 'Create A Game',
        'lead' => 'Choose the time and who may join. You then wait in the game\'s room, where you can invite your friends.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            <form action="{{ route('games.open.store') }}" method="POST"
                  class="rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30 p-5 sm:p-7">
                @csrf

                <fieldset>
                    <legend class="text-xs font-bold uppercase tracking-widest text-amber-300/90 mb-3">Time for each player</legend>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach (ChessMatch::TIMES as $key => [$name, $minutes, $increment])
                            <label class="{{ $choice }}">
                                <input type="radio" name="time" value="{{ $key }}" class="accent-amber-400 w-4 h-4"
                                       @checked(old('time', ChessMatch::DEFAULT_TIME) === $key)>
                                <span>
                                    <span class="block text-sm font-bold text-white">{{ $name }}</span>
                                    <span class="block text-xs text-slate-400">
                                        {{ $minutes }} minutes{{ $increment ? ', plus ' . $increment . ' seconds a move' : '' }}
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-7">
                    <legend class="text-xs font-bold uppercase tracking-widest text-amber-300/90 mb-3">Who may join</legend>

                    <div class="space-y-3">
                        @foreach (ChessMatch::ACCESS as $key => $name)
                            <label class="{{ $choice }}">
                                <input type="radio" name="access" value="{{ $key }}" class="accent-amber-400 w-4 h-4"
                                       @checked(old('access', ChessMatch::ANYONE) === $key)>
                                <span>
                                    <span class="block text-sm font-bold text-white">{{ $name }}</span>
                                    <span class="block text-xs text-slate-400">{{ $help[$key] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <p class="text-xs text-slate-400 mt-6 leading-relaxed">
                    Standard chess rules. Who plays White is drawn when your opponent sits down.
                    A game nobody joins is taken off the list after {{ ChessMatch::WAIT_MINUTES }} minutes.
                </p>

                <button type="submit"
                        class="w-full mt-5 rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition">
                    Create And Wait
                </button>

                <a href="{{ route('games.open') }}" class="block text-center text-sm font-semibold text-slate-400 hover:text-white mt-4">Back to Open Play</a>
            </form>
        </div>
    </section>
@endsection
