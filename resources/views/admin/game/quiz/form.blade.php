@extends('layouts.admin')

@section('title', $quiz->exists ? 'Edit ' . $quiz->name : 'New Quiz Session')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.quiz.index') }}" class="hover:text-gray-700 transition">Quiz</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $quiz->exists ? Str::limit($quiz->name, 40) : 'New Session' }}</span>
@endsection

@section('content')
    @php
        use App\Models\QuizSession;

        // The same building blocks as the challenge form: a panel for each
        // group, and in it one row per setting, label left and control right.
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $narrow = 'w-32 rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $value = fn (string $key) => old($key, $quiz->{$key});
        $on = fn (string $key) => (bool) (old('_token') !== null ? old($key) : $quiz->{$key});
    @endphp

    <x-admin.page-card
        :title="$quiz->exists ? 'Edit ' . $quiz->name : 'New Quiz Session'"
        description="A live quiz on the big screen. Players join with the QR code."
        :back="$quiz->exists ? route('admin.games.quiz.show', $quiz) : route('admin.games.quiz.index')">

        @if ($errors->any())
            <div role="alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-5">
                <p class="text-sm font-bold text-red-900 mb-1">Nothing was saved</p>
                <ul class="text-sm text-red-800 space-y-0.5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($locked)
            <div role="note" class="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-lg p-4 mb-5">
                <x-admin.icon name="lock" class="w-5 h-5 mt-0.5 shrink-0 text-amber-600" />
                <p class="text-sm text-amber-800">The lobby is open, so the questions are fixed: this session has taken its own copy of them. Everything else can still change until the quiz starts.</p>
            </div>
        @endif

        <form action="{{ $quiz->exists ? route('admin.games.quiz.update', $quiz) : route('admin.games.quiz.store') }}" method="POST">
            @csrf
            @if ($quiz->exists) @method('PUT') @endif

            <x-admin.panel title="The Quiz" icon="clipboard">
                <x-admin.field-row label="Session Name" help="Shown at the top of the big screen." for="name" :required="true" error="name">
                    <input type="text" id="name" name="name" required maxlength="120" value="{{ $value('name') }}" class="{{ $input }}" placeholder="e.g. Family Day Quiz">
                </x-admin.field-row>

                <x-admin.field-row label="Questions" help="A set made in the Question Bank." for="quiz_set_id" :required="! $locked" error="quiz_set_id">
                    @if ($locked)
                        <p class="text-sm text-gray-900 md:pt-2">{{ $quiz->set?->name ?? 'Set deleted' }} · {{ $quiz->questionCount() }} questions</p>
                    @elseif ($sets->isEmpty())
                        <p class="text-sm text-gray-600 md:pt-2">
                            There is no set yet.
                            <a href="{{ route('admin.games.quiz.sets.index') }}" class="font-semibold text-blue-700 underline">Open the Question Bank</a> and make one first.
                        </p>
                    @else
                        <select id="quiz_set_id" name="quiz_set_id" required class="{{ $input }} bg-white max-w-md">
                            <option value="">Choose a set</option>
                            @foreach ($sets as $set)
                                <option value="{{ $set->id }}" @selected((string) $value('quiz_set_id') === (string) $set->id)>{{ $set->name }} · {{ $set->questions_count }} {{ Str::plural('question', $set->questions_count) }}</option>
                            @endforeach
                        </select>
                    @endif
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Who Can Join" icon="users">
                <x-admin.field-row label="Players Join With" help="Name only is the quickest way to fill a hall." error="join_mode">
                    <div class="grid gap-3 sm:grid-cols-2 max-w-3xl" role="radiogroup" aria-label="Players join with">
                        @foreach (QuizSession::JOIN_MODES as $key => [$name, $note])
                            <label class="flex items-start gap-3 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-4 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50/40 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition">
                                <input type="radio" name="join_mode" value="{{ $key }}" @checked($value('join_mode') === $key) class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500">
                                <span>
                                    <span class="block text-sm font-semibold text-gray-900">{{ $name }}</span>
                                    <span class="block text-xs text-gray-500 mt-0.5">{{ $note }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field-row>

                <x-admin.field-row label="Most Players" help="The lobby closes when it is full. From 2 to 500." for="max_players" :required="true" error="max_players">
                    <input type="number" id="max_players" name="max_players" required min="2" max="500" value="{{ $value('max_players') }}" class="{{ $narrow }}">
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Player Icons And Names" icon="identification">
                <x-admin.field-row label="Icon For Every Player" help="A cartoon icon, as on the big screen.">
                    <div class="md:pt-2"><x-admin.toggle name="give_icons" :checked="$on('give_icons')" label="Picked the moment they join" /></div>
                </x-admin.field-row>

                <x-admin.field-row label="Changing The Icon" help="From the 24 icons, on their own phone, before they join.">
                    <div class="md:pt-2"><x-admin.toggle name="change_icon" :checked="$on('change_icon')" label="Players may choose their own icon" /></div>
                </x-admin.field-row>

                <x-admin.field-row label="Rude Names" help="For Name only. The host can also remove a player from the lobby.">
                    <div class="md:pt-2"><x-admin.toggle name="block_rude" :checked="$on('block_rude')" label="A rude name is refused and asked for again" /></div>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="How It Is Played" icon="sliders">
                <x-admin.field-row label="Next Question" help="Who moves the quiz on." for="advance" error="advance">
                    <select id="advance" name="advance" class="{{ $input }} bg-white max-w-md">
                        @foreach (QuizSession::ADVANCES as $key => $name)
                            <option value="{{ $key }}" @selected($value('advance') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-admin.field-row>

                <x-admin.field-row label="Leaderboard" help="When the big screen shows the places." for="leaderboard" error="leaderboard">
                    <select id="leaderboard" name="leaderboard" class="{{ $input }} bg-white max-w-md">
                        @foreach (QuizSession::LEADERBOARDS as $key => $name)
                            <option value="{{ $key }}" @selected($value('leaderboard') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Winners" icon="trophy">
                <x-admin.field-row label="Winning Places" help="3 is 1st, 2nd and 3rd. Shown on the podium at the end." for="prize_places" :required="true" error="prize_places">
                    <input type="number" id="prize_places" name="prize_places" required min="1" max="10" value="{{ $value('prize_places') }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Hall Of Fame" help="With Name only, the name they typed is what is shown.">
                    <label class="inline-flex items-center gap-2.5 text-sm text-gray-800 cursor-pointer select-none md:pt-2">
                        <input type="checkbox" name="hall_of_fame" value="1" @checked($on('hall_of_fame')) class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        Add the winners to the Hall of Fame
                    </label>
                </x-admin.field-row>
            </x-admin.panel>

            <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
                <a href="{{ $quiz->exists ? route('admin.games.quiz.show', $quiz) : route('admin.games.quiz.index') }}"
                   class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                    Cancel
                </a>

                @if (! $locked && $canRun)
                    <button type="submit" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                        {{ $quiz->exists ? 'Save Changes' : 'Save As Draft' }}
                    </button>
                    <button type="submit" name="then" value="open"
                            class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                        <x-admin.icon name="check" class="w-4 h-4" />
                        Open The Lobby
                    </button>
                @else
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                        <x-admin.icon name="check" class="w-4 h-4" />
                        {{ $quiz->exists ? 'Save Changes' : 'Save As Draft' }}
                    </button>
                @endif
            </div>
        </form>
    </x-admin.page-card>
@endsection
