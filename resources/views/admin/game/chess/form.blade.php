@extends('layouts.admin')

@section('title', $tournament->exists ? 'Edit Tournament' : 'New Tournament')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.chess.index') }}" class="hover:text-gray-700 transition">Chess</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $tournament->exists ? $tournament->name : 'New' }}</span>
@endsection

@section('content')
    @php
        use App\Models\ChessTournament;

        // The same building blocks as the challenge form: a panel for each
        // group, and in it one row per setting, label left and control right.
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $narrow = 'w-32 rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $hint = 'text-xs text-gray-500 mt-1.5 max-w-xl';
        $file = 'block w-full max-w-xl text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer';
        $card = 'relative block w-32 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-2 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition';
        $value = fn (string $key, $default = null) => old($key, $tournament->{$key} ?? $default);
        $light = old('light_pieces', $tournament->light_pieces ?? []);
        $dark = old('dark_pieces', $tournament->dark_pieces ?? []);
    @endphp

    <x-admin.page-card
        :title="$tournament->exists ? 'Edit ' . $tournament->name : 'New Chess Tournament'"
        description="Player against player. Saved as a draft: nobody sees it until you open it for players."
        :back="$tournament->exists ? route('admin.games.chess.show', $tournament) : route('admin.games.chess.index')">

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
                <p class="text-sm text-amber-800">
                    This tournament has started. The format, the number of rounds and the time cannot change now; the look, the winners and the sponsors still can.
                </p>
            </div>
        @endif

        <form action="{{ $tournament->exists ? route('admin.games.chess.update', $tournament) : route('admin.games.chess.store') }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            @if ($tournament->exists) @method('PUT') @endif

            <x-admin.panel title="The Tournament" icon="clipboard">
                <x-admin.field-row label="Name" help="What players see at the top of the page and on the big screen." for="name" :required="true">
                    <input type="text" id="name" name="name" required maxlength="120" value="{{ $value('name') }}" class="{{ $input }}" placeholder="e.g. Borneo Expo Chess Cup">
                </x-admin.field-row>

                <x-admin.field-row label="Address" help="The last part of the public link." for="slug">
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-500 font-mono shrink-0">/games/chess/</span>
                        <input type="text" id="slug" name="slug" maxlength="120" value="{{ $value('slug') }}" class="{{ $input }} font-mono" placeholder="left blank, it is made from the name">
                    </div>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="How It Is Played" icon="sliders">
                <x-admin.field-row label="Format" help="League, brackets, or one after the other." for="format">
                    <select id="format" name="format" class="{{ $input }} bg-white max-w-md" @disabled($locked)>
                        @foreach (ChessTournament::FORMATS as $key => $name)
                            <option value="{{ $key }}" @selected($value('format') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <p class="{{ $hint }}">
                        In the league each player meets, every round, somebody on about the same points they have not met yet. A win is 1 point, a draw ½.
                        In the brackets, lose in Upper and you drop to Lower; lose in Lower and you are out. A bracket-only tournament puts everybody in Upper.
                    </p>
                </x-admin.field-row>

                <x-admin.field-row label="League Rounds" help="Five suits 16 players. Never more than there are different opponents." for="league_rounds">
                    <input type="number" id="league_rounds" name="league_rounds" min="1" max="15" value="{{ $value('league_rounds') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>

                <x-admin.field-row label="Most Players" help="Joining closes when this many are in. From 2 to 64." for="max_players">
                    <input type="number" id="max_players" name="max_players" min="2" max="64" value="{{ $value('max_players') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>

                <x-admin.field-row label="Into The Upper Bracket" help="How many go on from the league." for="upper_size">
                    <select id="upper_size" name="upper_size" class="{{ $input }} bg-white max-w-md" @disabled($locked)>
                        @foreach ([2, 4, 8] as $size)
                            <option value="{{ $size }}" @selected((int) $value('upper_size') === $size)>The top {{ $size }} of the league</option>
                        @endforeach
                    </select>
                </x-admin.field-row>

                <x-admin.field-row label="Into The Lower Bracket" help="With the top 4 in Upper, 5th to 8th start in Lower.">
                    <input type="hidden" name="lower_bracket" value="0">
                    <label class="inline-flex items-center gap-2.5 text-sm text-gray-800 cursor-pointer select-none md:pt-2">
                        <input type="checkbox" name="lower_bracket" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                               @checked(old('lower_bracket', $tournament->lower_size > 0)) @disabled($locked)>
                        The same number again, from the places just below
                    </label>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Time For Each Player" icon="activity">
                <x-admin.field-row label="Usual Choices" help="Bullet is under 3 minutes, Blitz 3 to 10, Rapid 10 to 60, Classical 60 and over.">
                    <div class="flex flex-wrap gap-2 md:pt-1">
                        @foreach (ChessTournament::TIMES as [$name, $minutes, $increment])
                            <button type="button" data-time="{{ $minutes }},{{ $increment }}" @disabled($locked)
                                    class="rounded-full border border-gray-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-gray-700 hover:border-blue-400 hover:text-blue-700 transition disabled:bg-gray-100 disabled:text-gray-400">{{ $name }}</button>
                        @endforeach
                    </div>
                    <p class="{{ $hint }}">Press one to fill in the two boxes below.</p>
                </x-admin.field-row>

                <x-admin.field-row label="Minutes" help="What each player has on the clock at the start." for="minutes">
                    <input type="number" id="minutes" name="minutes" min="1" max="180" value="{{ $value('minutes') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>

                <x-admin.field-row label="Seconds Added After Every Move" help="0 for none." for="increment">
                    <input type="number" id="increment" name="increment" min="0" max="60" value="{{ $value('increment') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>

                <x-admin.field-row label="Minutes For A Replayed Game" help="A drawn bracket game is played again, colours changed, on this shorter clock." for="replay_minutes">
                    <input type="number" id="replay_minutes" name="replay_minutes" min="1" max="30" value="{{ $value('replay_minutes') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Winners And Rules" icon="trophy">
                <x-admin.field-row label="Places That Win" help="3 is 1st, 2nd and 3rd. They are shown with their badges when the tournament ends." for="prize_places">
                    <input type="number" id="prize_places" name="prize_places" min="1" max="8" value="{{ $value('prize_places') }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Rules" help="Standard rules of chess apply. Add anything else players must know." for="rules_note">
                    <textarea id="rules_note" name="rules_note" rows="4" maxlength="2000" class="{{ $input }}" placeholder="e.g. A player who is 3 minutes late loses the game.">{{ $value('rules_note') }}</textarea>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Board And Background" icon="photo">
                <x-admin.field-row label="Board" help="Used for every game of the tournament.">
                    <div class="flex flex-wrap gap-3">
                        @foreach (ChessTournament::BOARDS as $key => $name)
                            <label class="{{ $card }}">
                                <input type="radio" name="board" value="{{ $key }}" class="sr-only" @checked($value('board') === $key)>
                                <img src="{{ asset("images/games/chess/board-{$key}.webp") }}" alt="" loading="lazy" class="w-full aspect-square object-cover rounded">
                                <span class="block text-center text-xs font-semibold text-gray-800 mt-1.5">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field-row>

                <x-admin.field-row label="Background" help="What fills the screen behind the board." for="background">
                    <select id="background" name="background" class="{{ $input }} bg-white max-w-md">
                        @foreach (ChessTournament::BACKGROUNDS as $key => $name)
                            <option value="{{ $key }}" @selected($value('background') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-admin.field-row>

                <x-admin.field-row label="Or Your Own Picture" help="It can carry the event's name and artwork. Used instead of the background above." for="background_picture">
                    <input type="file" id="background_picture" name="background_picture" accept="image/jpeg,image/png,image/webp" class="{{ $file }}">
                    <p class="{{ $hint }}">JPG, PNG or WebP, 1920 × 1080 or larger, up to 4 MB.</p>

                    @if ($tournament->background_path)
                        <div class="flex items-center gap-3 mt-3">
                            <img src="{{ $tournament->backgroundUrl() }}" alt="" class="h-16 rounded-lg border border-gray-200">
                            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer select-none">
                                <input type="checkbox" name="remove_background" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                Take this picture away
                            </label>
                        </div>
                    @endif
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Piece Colours Players May Pick" icon="grid">
                <p class="px-5 py-4 text-sm text-gray-600">
                    Whoever plays White picks from the light colours, whoever plays Black from the dark ones. So two players can never have the
                    same colour, or two that look alike, such as black and dark blue. A player who picks nothing gets the first colour ticked.
                </p>

                @foreach ([['Light Side', 'Offered to whoever plays White.', 'light_pieces', ChessTournament::LIGHT_PIECES, $light], ['Dark Side', 'Offered to whoever plays Black.', 'dark_pieces', ChessTournament::DARK_PIECES, $dark]] as [$title, $help, $field, $choices, $chosen])
                    <x-admin.field-row :label="$title" :help="$help">
                        <div class="flex flex-wrap gap-3">
                            @foreach ($choices as $key => $name)
                                <label class="{{ $card }}">
                                    <input type="checkbox" name="{{ $field }}[]" value="{{ $key }}" class="absolute top-3 left-3 rounded border-gray-300 text-blue-600 focus:ring-blue-500" @checked(in_array($key, $chosen, true))>
                                    <img src="{{ asset("images/games/chess/pieces-{$key}.webp") }}" alt="" loading="lazy" class="w-full aspect-square object-cover rounded">
                                    <span class="block text-center text-xs font-semibold text-gray-800 mt-1.5">{{ $name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </x-admin.field-row>
                @endforeach
            </x-admin.panel>

            <x-admin.panel title="Sponsor Logos On The Big Screen" icon="building">
                @if ($tournament->exists && $tournament->sponsors)
                    <x-admin.field-row label="Logos Now" help="Shown along the bottom of the big screen whenever one game is opened from the list of live games.">
                        <div class="flex flex-wrap gap-3">
                            @foreach ($tournament->sponsorList() as $index => $sponsor)
                                <div class="flex items-center gap-3 rounded-lg border border-gray-200 bg-slate-900 px-3 py-2">
                                    <img src="{{ $sponsor['url'] }}" alt="{{ $sponsor['name'] }}" class="h-9 max-w-28 object-contain">
                                    <button type="submit" form="remove-sponsor-{{ $index }}" class="text-xs font-semibold text-red-300 hover:text-red-200 underline">Remove</button>
                                </div>
                            @endforeach
                        </div>
                    </x-admin.field-row>
                @endif

                <x-admin.field-row label="Add Logos" help="Up to eight in all. Shown along the bottom of the big screen when one live game is opened.">
                    <input type="file" name="sponsor_logos[]" multiple accept="image/jpeg,image/png,image/webp" aria-label="Sponsor logos" class="{{ $file }}">
                    <p class="{{ $hint }}">Choose several files at once to add several logos. A PNG with a clear background looks best. Up to 1 MB each.</p>
                </x-admin.field-row>
            </x-admin.panel>

            <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
                <a href="{{ $tournament->exists ? route('admin.games.chess.show', $tournament) : route('admin.games.chess.index') }}"
                   class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                    Cancel
                </a>
                <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                    <x-admin.icon name="check" class="w-4 h-4" />
                    Save Tournament
                </button>
            </div>
        </form>

        {{-- Outside the main form: a form cannot sit inside another. --}}
        @if ($tournament->exists)
            @foreach ($tournament->sponsors ?? [] as $index => $sponsor)
                <form id="remove-sponsor-{{ $index }}" action="{{ route('admin.games.chess.sponsors.remove', [$tournament, $index]) }}" method="POST" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endforeach
        @endif
    </x-admin.page-card>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-time]').forEach(function (button) {
            button.addEventListener('click', function () {
                var parts = button.dataset.time.split(',');

                document.getElementById('minutes').value = parts[0];
                document.getElementById('increment').value = parts[1];
            });
        });
    </script>
@endpush
