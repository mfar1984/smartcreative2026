@extends('layouts.admin')

@section('title', $tournament->exists ? 'Edit Tournament' : 'New Tournament')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.words.index') }}" class="hover:text-gray-700 transition">Words</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $tournament->exists ? $tournament->name : 'New' }}</span>
@endsection

@section('content')
    @php
        use App\Games\Words\WordsRules;
        use App\Models\WordMatch;
        use App\Models\WordTournament;
        use App\Support\Words\WordList;

        // The same building blocks as the challenge form: a panel for each
        // group, and in it one row per setting, label left and control right.
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $narrow = 'w-32 rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $hint = 'text-xs text-gray-500 mt-1.5 max-w-xl';
        $file = 'block w-full max-w-xl text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer';
        $card = 'relative block w-40 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-2 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition';
        $radio = 'flex items-start gap-2.5 text-sm text-gray-800 cursor-pointer select-none';
        // The three looks of the board, as the squares a player sees: board, empty square, bonus squares, letter.
        $looks = [
            'paper' => ['#F6F7FB', '#E1E6F2', '#BFE3FF', '#C2410C', '#27348B', '#FFFFFF'],
            'midnight' => ['#0B1226', '#1B2648', '#1F4E79', '#D9541A', '#F4F6FF', '#141B3D'],
            'board' => ['#123A31', '#1B5144', '#2E7F9A', '#B8440F', '#FFFFFF', '#0E2B24'],
        ];
        $value = fn (string $key, $default = null) => old($key, $tournament->{$key} ?? $default);
    @endphp

    <x-admin.page-card
        :title="$tournament->exists ? 'Edit ' . $tournament->name : 'New Word Tournament'"
        description="Player against player. Saved as a draft: nobody sees it until you open it for players."
        :back="$tournament->exists ? route('admin.games.words.show', $tournament) : route('admin.games.words.index')">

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
                    This tournament has started. The format, the number of rounds, the words, the board's size and the time cannot change now; the look, the winners and the sponsors still can.
                </p>
            </div>
        @endif

        <form action="{{ $tournament->exists ? route('admin.games.words.update', $tournament) : route('admin.games.words.store') }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            @if ($tournament->exists) @method('PUT') @endif

            <x-admin.panel title="The Tournament" icon="clipboard">
                <x-admin.field-row label="Name" help="What players see at the top of the page and on the big screen." for="name" :required="true">
                    <input type="text" id="name" name="name" required maxlength="120" value="{{ $value('name') }}" class="{{ $input }}" placeholder="e.g. Borneo Expo Word Cup">
                </x-admin.field-row>

                <x-admin.field-row label="Address" help="The last part of the public link." for="slug">
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-500 font-mono shrink-0">/games/words/</span>
                        <input type="text" id="slug" name="slug" maxlength="120" value="{{ $value('slug') }}" class="{{ $input }} font-mono" placeholder="left blank, it is made from the name">
                    </div>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="How It Is Played" icon="sliders">
                <x-admin.field-row label="Format" help="League, brackets, or one after the other." for="format">
                    <select id="format" name="format" class="{{ $input }} bg-white max-w-md" @disabled($locked)>
                        @foreach (WordTournament::FORMATS as $key => $name)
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

            <x-admin.panel title="The Words" icon="clipboard">
                <x-admin.field-row label="Language" help="Every word of every game is checked against this language's list.">
                    <div class="flex flex-wrap gap-x-8 gap-y-2 md:pt-2">
                        @foreach (WordsRules::LANGUAGES as $key => $name)
                            <label class="{{ $radio }}">
                                <input type="radio" name="language" value="{{ $key }}" class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500" @checked($value('language') === $key) @disabled($locked)>
                                <span>{{ $name }} <span class="text-gray-500">· {{ number_format(WordList::count($key)) }} words</span></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="{{ $hint }}">The letters in the bag and what each is worth follow the language. Words are added and blocked on the <a href="{{ route('admin.games.words.list') }}" class="font-semibold text-blue-700 hover:underline">Word List</a> page.</p>
                </x-admin.field-row>

                <x-admin.field-row label="A Word That Is Not In The List" help="What happens when a player presses Play on a word the list does not have.">
                    <div class="space-y-2 md:pt-2">
                        @foreach (WordMatch::WRONG_WORD as $key => $name)
                            <label class="{{ $radio }}">
                                <input type="radio" name="wrong_word" value="{{ $key }}" class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500" @checked($value('wrong_word') === $key) @disabled($locked)>
                                {{ $name }}
                            </label>
                        @endforeach
                    </div>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="The Board" icon="grid">
                <x-admin.field-row label="Size" help="A smaller board has fewer letters in the bag, so a game is shorter.">
                    <div class="space-y-2 md:pt-2">
                        @foreach (WordTournament::SIZE_NAMES as $key => [$name, $about])
                            <label class="{{ $radio }}">
                                <input type="radio" name="size" value="{{ $key }}" class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500" @checked((int) $value('size') === $key) @disabled($locked)>
                                <span>{{ $name }} <span class="text-gray-500">· {{ WordsRules::TILES[$key] }} letters · {{ $about }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field-row>

                <x-admin.field-row label="Look" help="The colours of the board and the letters, for every game of the tournament.">
                    <div class="flex flex-wrap gap-3">
                        @foreach (WordMatch::LOOKS as $key => $name)
                            @php [$boardColour, $cell, $letterBonus, $wordBonus, $tile, $ink] = $looks[$key]; @endphp
                            <label class="{{ $card }}">
                                <input type="radio" name="look" value="{{ $key }}" class="sr-only" @checked($value('look') === $key)>
                                <span class="grid grid-cols-4 gap-1 rounded p-1.5" style="background: {{ $boardColour }}" aria-hidden="true">
                                    @foreach ([$wordBonus, $cell, $cell, $letterBonus, $cell, 'K', 'A', 'T', $letterBonus, $cell, 'A', $cell, $cell, $wordBonus, $cell, $cell] as $square)
                                        @if (strlen($square) === 1)
                                            <span class="aspect-square rounded-sm flex items-center justify-center text-[11px] font-bold leading-none" style="background: {{ $tile }}; color: {{ $ink }}">{{ $square }}</span>
                                        @else
                                            <span class="aspect-square rounded-sm" style="background: {{ $square }}"></span>
                                        @endif
                                    @endforeach
                                </span>
                                <span class="block text-center text-xs font-semibold text-gray-800 mt-1.5">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field-row>

                <x-admin.field-row label="Bonus For All Seven Letters" help="Added when a player puts down their whole hand in one turn. 0 for none." for="bonus">
                    <input type="number" id="bonus" name="bonus" min="0" max="100" value="{{ $value('bonus') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Time For Each Player" icon="activity">
                <x-admin.field-row label="Minutes" help="What each player has on the clock for the whole game. A player whose clock runs out loses." for="minutes">
                    <select id="minutes" name="minutes" class="{{ $input }} bg-white max-w-md" @disabled($locked)>
                        @foreach (array_filter(array_keys(WordMatch::TIMES)) as $minutes)
                            <option value="{{ $minutes }}" @selected((int) $value('minutes') === $minutes)>{{ $minutes }} minutes each</option>
                        @endforeach
                    </select>
                </x-admin.field-row>

                <x-admin.field-row label="Minutes For A Replayed Game" help="A drawn bracket game is played again, the other player first, on this shorter clock." for="replay_minutes">
                    <input type="number" id="replay_minutes" name="replay_minutes" min="1" max="30" value="{{ $value('replay_minutes') }}" class="{{ $narrow }}" @disabled($locked)>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Winners And Rules" icon="trophy">
                <x-admin.field-row label="Places That Win" help="3 is 1st, 2nd and 3rd. They are shown with their badges when the tournament ends." for="prize_places">
                    <input type="number" id="prize_places" name="prize_places" min="1" max="8" value="{{ $value('prize_places') }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Hall Of Fame" help="The winners are listed on the public Hall Of Fame page once the tournament ends.">
                    <input type="hidden" name="hall_of_fame" value="0">
                    <label class="inline-flex items-center gap-2.5 text-sm text-gray-800 cursor-pointer select-none md:pt-2">
                        <input type="checkbox" name="hall_of_fame" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500" @checked(old('hall_of_fame', $tournament->hall_of_fame))>
                        Put the winners in the Hall Of Fame
                    </label>
                </x-admin.field-row>

                <x-admin.field-row label="Rules" help="Anything else players must know. Shown on the tournament's page." for="rules_note">
                    <textarea id="rules_note" name="rules_note" rows="4" maxlength="2000" class="{{ $input }}" placeholder="e.g. A player who is 3 minutes late loses the game.">{{ $value('rules_note') }}</textarea>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Sponsor Logos On The Big Screen" icon="building">
                @if ($tournament->exists && $tournament->sponsors)
                    <x-admin.field-row label="Logos Now" help="Shown beside the board on the big screen, and under the list of live games.">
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

                <x-admin.field-row label="Add Logos" help="Up to eight in all. Shown beside the board on the big screen, and under the list of live games.">
                    <input type="file" name="sponsor_logos[]" multiple accept="image/jpeg,image/png,image/webp" aria-label="Sponsor logos" class="{{ $file }}">
                    <p class="{{ $hint }}">Choose several files at once to add several logos. A PNG with a clear background looks best. Up to 1 MB each.</p>
                </x-admin.field-row>
            </x-admin.panel>

            <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
                <a href="{{ $tournament->exists ? route('admin.games.words.show', $tournament) : route('admin.games.words.index') }}"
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
                <form id="remove-sponsor-{{ $index }}" action="{{ route('admin.games.words.sponsors.remove', [$tournament, $index]) }}" method="POST" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endforeach
        @endif
    </x-admin.page-card>
@endsection
