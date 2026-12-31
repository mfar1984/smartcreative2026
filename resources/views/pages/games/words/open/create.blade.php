@extends('layouts.master')

@section('title', 'Create A Word Game')

@section('content')
    @php
        use App\Games\Words\WordsRules;
        use App\Models\WordMatch;
        use App\Models\WordTournament;

        $choice = 'flex items-center gap-3 rounded-xl border border-slate-600 bg-slate-950 px-4 py-3 cursor-pointer transition hover:border-slate-400 has-[:checked]:border-amber-400 has-[:checked]:bg-amber-400/10';
        $legend = 'text-xs font-bold uppercase tracking-widest text-amber-300/90 mb-3';
        $help = [
            WordMatch::ANYONE => 'Shown to everybody on the Smart Words page. The first to press Play sits down.',
            WordMatch::FRIENDS => 'Listed for your friends only. Anybody you send the code can still sit down.',
            WordMatch::INVITED => 'Not listed. Only the friends you invite see it, and anybody you send the code.',
        ];
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Smart Words · Open Play',
        'title' => 'Create A Game',
        'lead' => 'Choose the language, the board and the time. You then wait in the game\'s room, where you can invite your friends.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            <form action="{{ route('games.words.open.store') }}" method="POST"
                  class="rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30 p-5 sm:p-7">
                @csrf

                <fieldset>
                    <legend class="{{ $legend }}">Language of the words</legend>

                    <div class="grid grid-cols-2 gap-3">
                        @foreach (WordsRules::LANGUAGES as $key => $name)
                            <label class="{{ $choice }}">
                                <input type="radio" name="language" value="{{ $key }}" class="accent-amber-400 w-4 h-4" @checked(old('language', 'ms') === $key)>
                                <span class="text-sm font-bold text-white">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-7">
                    <legend class="{{ $legend }}">Board</legend>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        @foreach (WordTournament::SIZE_NAMES as $key => [$name, $hint])
                            <label class="{{ $choice }}">
                                <input type="radio" name="size" value="{{ $key }}" class="accent-amber-400 w-4 h-4" @checked((int) old('size', WordsRules::DEFAULT_SIZE) === $key)>
                                <span>
                                    <span class="block text-sm font-bold text-white">{{ $name }}</span>
                                    <span class="block text-xs text-slate-400">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-7">
                    <legend class="{{ $legend }}">Time for each player</legend>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        @foreach (WordMatch::TIMES as $key => $name)
                            <label class="{{ $choice }}">
                                <input type="radio" name="minutes" value="{{ $key }}" class="accent-amber-400 w-4 h-4" @checked((int) old('minutes', WordMatch::DEFAULT_MINUTES) === $key)>
                                <span class="text-sm font-bold text-white">{{ $key === 0 ? 'No clock' : $key . ' minutes' }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-7">
                    <legend class="{{ $legend }}">A word that is not in the list</legend>

                    <div class="space-y-3">
                        @foreach (WordMatch::WRONG_WORD as $key => $name)
                            <label class="{{ $choice }}">
                                <input type="radio" name="wrong_word" value="{{ $key }}" class="accent-amber-400 w-4 h-4" @checked(old('wrong_word', 'keep') === $key)>
                                <span class="text-sm font-bold text-white">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-7">
                    <legend class="{{ $legend }}">Who may join</legend>

                    <div class="space-y-3">
                        @foreach (WordMatch::ACCESS as $key => $name)
                            <label class="{{ $choice }}">
                                <input type="radio" name="access" value="{{ $key }}" class="accent-amber-400 w-4 h-4" @checked(old('access', WordMatch::ANYONE) === $key)>
                                <span>
                                    <span class="block text-sm font-bold text-white">{{ $name }}</span>
                                    <span class="block text-xs text-slate-400">{{ $help[$key] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <p class="text-xs text-slate-400 mt-6 leading-relaxed">
                    Who goes first is drawn when your opponent sits down.
                    A game nobody joins is taken off the list after {{ WordMatch::WAIT_MINUTES }} minutes.
                </p>

                <button type="submit"
                        class="w-full mt-5 rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition">
                    Create And Wait
                </button>

                <a href="{{ route('games.words') }}" class="block text-center text-sm font-semibold text-slate-400 hover:text-white mt-4">Back to Smart Words</a>
            </form>
        </div>
    </section>
@endsection
