@extends('layouts.admin')

@section('title', $mode === 'create' ? 'New Challenge' : 'Edit ' . $challenge->name)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.challenges.index') }}" class="hover:text-gray-700 transition">Challenges</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $mode === 'create' ? 'New' : Str::limit($challenge->name, 40) }}</span>
@endsection

@section('content')
    @php
        use App\Support\LocalTime;

        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $narrow = 'w-32 rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $fixed = 'text-sm text-gray-900 md:pt-2';

        $chosen = collect(old('games', array_keys($picked)))->map(fn ($id) => (int) $id)->all();
        // The one game the form shows as chosen. A challenge saved before it was
        // one game each may hold more; the first of them is shown.
        $current = $games->pluck('id')->first(fn ($id) => in_array($id, $chosen, true));
        $cutoff = (int) old('entry_cutoff_seconds', $challenge->entry_cutoff_seconds);
        $minutes = (int) old('round_minutes', $challenge->round_minutes);
    @endphp

    <x-admin.page-card
        :title="$mode === 'create' ? 'New Challenge' : 'Edit ' . $challenge->name"
        description="One window of play, cut into rounds. Several can run at the same time, and none affects another."
        :back="$challenge->exists ? route('admin.games.challenges.show', $challenge) : route('admin.games.challenges.index')">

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
                    Runs have been recorded, so the start, the round length, the attempts, the entry
                    cut-off, the games and the points table are fixed. Changing any of them would
                    leave results recorded under one set of rules being ranked under another. The
                    end can still be moved later, a whole round at a time, with Extend on the
                    challenge page.
                </p>
            </div>
        @endif

        <form action="{{ $mode === 'create' ? route('admin.games.challenges.store') : route('admin.games.challenges.update', $challenge) }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            @if ($mode === 'edit') @method('PUT') @endif

            {{-- The game comes first: everything else on the form is about how
                 it is played, and its own settings depend on which one it is.
                 A challenge plays one game. Adding a game to the catalogue adds
                 a card here and its settings below, with nothing else to change. --}}
            <x-admin.panel title="Choose A Game" icon="gamepad">
                @if ($locked)
                    <x-admin.field-row label="Game" help="Fixed once a run has been recorded.">
                        <p class="{{ $fixed }}">{{ $challenge->games->pluck('name')->implode(', ') }}</p>
                    </x-admin.field-row>
                @elseif ($games->isEmpty())
                    <div class="px-5 py-6 text-sm text-gray-600">
                        No game is switched on. Switch one on in the
                        <a href="{{ route('admin.games.catalogue.index') }}" class="underline font-semibold">Catalogue</a>
                        first.
                    </div>
                @else
                    <div class="px-5 py-4">
                        <p class="text-sm text-gray-600">One game per challenge. Its settings appear below once it is chosen.</p>

                        @if (count($chosen) > 1)
                            <p role="note" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-sm text-amber-800">
                                This challenge was set up with {{ count($chosen) }} games. A challenge now plays one:
                                saving keeps only the game chosen here.
                            </p>
                        @endif

                        @error('games')
                            <p class="mt-3 text-sm text-red-700">{{ $message }}</p>
                        @enderror

                        <div class="grid gap-3 mt-4 sm:grid-cols-2 lg:grid-cols-3" role="radiogroup" aria-label="Game">
                            @foreach ($games as $game)
                                <label for="game-{{ $game->id }}"
                                       class="flex items-start gap-3 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-4 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50/40 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition">
                                    <input type="radio" id="game-{{ $game->id }}" name="games[]" value="{{ $game->id }}"
                                           @checked($game->id === $current)
                                           data-game-choice="{{ $game->id }}"
                                           aria-controls="game-options-{{ $game->id }}"
                                           class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500">
                                    <span>
                                        <span class="block text-sm font-semibold text-gray-900">{{ $game->name }}</span>
                                        <span class="block text-xs text-gray-500 mt-0.5">
                                            {{ $game->resultKindLabel() }}@unless ($game->is_active) · switched off in the Catalogue @endunless
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            </x-admin.panel>

            @if (! $locked && $games->isNotEmpty())
                <x-admin.panel title="Game Settings" icon="sliders">
                    <p data-game-none class="px-5 py-6 text-sm text-gray-500" @if ($current) hidden @endif>
                        Choose a game above to see its settings.
                    </p>

                    {{-- Whatever the chosen game asks for. The form draws it and
                         stores the answers; only the game reads them. The other
                         games' settings are disabled as well as hidden, so they
                         are never posted. --}}
                    @foreach ($games as $game)
                        @php $on = $game->id === $current; @endphp

                        <fieldset id="game-options-{{ $game->id }}" data-game-options="{{ $game->id }}"
                                  class="px-5 py-4" @unless ($on) hidden disabled @endunless>
                            <legend class="sr-only">{{ $game->name }} settings</legend>

                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <p class="text-sm font-bold text-gray-900">{{ $game->name }}</p>
                                <p class="text-xs text-gray-500">{{ $game->resultKindLabel() }}</p>
                            </div>

                            @if (empty($fields[$game->id]))
                                <p class="mt-3 text-sm text-gray-500">This game has no settings of its own.</p>
                            @endif

                            @foreach ($fields[$game->id] ?? [] as $field)
                                @php
                                    $name = "options[{$game->id}][{$field['key']}]";
                                    $dotted = "options.{$game->id}.{$field['key']}";
                                    $value = old($dotted, $picked[$game->id][$field['key']] ?? ($field['default'] ?? null));
                                @endphp

                                <div class="mt-4">
                                    <p class="text-sm font-semibold text-gray-700">{{ $field['label'] }}</p>
                                    @isset($field['help'])
                                        <p class="text-xs text-gray-500 mt-0.5">{{ $field['help'] }}</p>
                                    @endisset

                                    @if ($field['type'] === 'upload')
                                        {{-- Files go to the game itself when the form is saved.
                                             Nothing about them is kept among the options. --}}
                                        <input type="file" name="uploads[{{ $game->id }}][{{ $field['key'] }}][]"
                                               @if ($field['multiple'] ?? false) multiple @endif
                                               accept="{{ $field['accept'] ?? '' }}"
                                               class="block w-full max-w-xl mt-2 text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer">

                                        @isset($field['confirm'])
                                            <label class="flex items-start gap-2 mt-2.5 max-w-xl text-sm text-gray-700 cursor-pointer select-none">
                                                <input type="checkbox" name="options[{{ $game->id }}][{{ $field['confirm']['key'] }}]" value="1"
                                                       @checked(old("options.{$game->id}.{$field['confirm']['key']}"))
                                                       class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                                <span>{{ $field['confirm']['label'] }}</span>
                                            </label>
                                        @endisset
                                    @elseif ($field['type'] === 'checkboxes' && ! empty($field['images']))
                                        {{-- Choices that are pictures are shown as pictures. --}}
                                        <div class="flex flex-wrap gap-3 mt-2">
                                            @foreach ($field['choices'] as $choice => $label)
                                                <label class="w-36 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-2 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition">
                                                    <span class="flex h-28 items-center justify-center rounded bg-gray-100 overflow-hidden">
                                                        @isset($field['images'][$choice])
                                                            <img src="{{ $field['images'][$choice] }}" alt="" loading="lazy" class="max-h-28 max-w-full object-contain">
                                                        @endisset
                                                    </span>
                                                    <span class="flex items-start gap-2 mt-2 text-xs text-gray-800">
                                                        <input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}"
                                                               @checked(in_array($choice, (array) $value, true))
                                                               class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                                        <span class="break-words min-w-0">{{ $label }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif ($field['type'] === 'checkboxes')
                                        <div class="flex flex-wrap gap-x-5 gap-y-2 mt-2">
                                            @foreach ($field['choices'] as $choice => $label)
                                                <label class="inline-flex items-center gap-2 text-sm text-gray-800 cursor-pointer select-none">
                                                    <input type="checkbox" name="{{ $name }}[]" value="{{ $choice }}"
                                                           @checked(in_array($choice, (array) $value, true))
                                                           class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                                    {{ $label }}
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif ($field['type'] === 'radios')
                                        {{-- One of several, each shown as a picture when it has one. --}}
                                        <div class="flex flex-wrap gap-3 mt-2">
                                            @foreach ($field['choices'] as $choice => $label)
                                                <label class="w-36 cursor-pointer select-none rounded-lg border border-gray-200 bg-white p-2 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:ring-2 has-[:checked]:ring-blue-500/30 transition">
                                                    @isset($field['images'][$choice])
                                                        <span class="flex h-28 items-center justify-center rounded overflow-hidden" style="background: radial-gradient(ellipse at 50% 40%, #46527a 0%, #161d30 80%)">
                                                            <img src="{{ $field['images'][$choice] }}" alt="" loading="lazy" class="max-h-28 max-w-full object-contain">
                                                        </span>
                                                    @endisset
                                                    <span class="flex items-start gap-2 mt-2 text-xs text-gray-800">
                                                        <input type="radio" name="{{ $name }}" value="{{ $choice }}"
                                                               @checked((string) $value === (string) $choice)
                                                               class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500">
                                                        <span class="break-words min-w-0">{{ $label }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif ($field['type'] === 'select')
                                        <select name="{{ $name }}" class="{{ $input }} bg-white max-w-xs mt-2">
                                            @foreach ($field['choices'] as $choice => $label)
                                                <option value="{{ $choice }}" @selected((string) $value === (string) $choice)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input type="text" name="{{ $name }}" value="{{ $value }}" maxlength="190" class="{{ $input }} max-w-md mt-2">
                                    @endif

                                    @isset($field['note'])
                                        <p class="text-xs text-amber-700 mt-1.5 max-w-xl">{{ $field['note'] }}</p>
                                    @endisset

                                    @isset($field['link'])
                                        <p class="text-xs mt-1.5">
                                            <a href="{{ $field['link']['url'] }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 underline hover:text-blue-900">{{ $field['link']['label'] }}</a>
                                        </p>
                                    @endisset

                                    @error($dotted)
                                        <p class="text-xs text-red-700 mt-1.5">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach
                        </fieldset>
                    @endforeach
                </x-admin.panel>
            @endif

            <x-admin.panel title="What It Is" icon="clipboard">
                <x-admin.field-row label="Name" help="What players see at the top of the page and on the big screen." for="name" :required="true" error="name">
                    <input type="text" id="name" name="name" required maxlength="190"
                           value="{{ old('name', $challenge->name) }}"
                           placeholder="e.g. Rally Challenge — Borneo Esports Fest"
                           class="{{ $input }}">
                </x-admin.field-row>

                <x-admin.field-row label="Address" help="The last part of the public link, and what the QR code points at." for="slug" error="slug">
                    @if ($slugFixed)
                        <input type="hidden" name="slug" value="{{ $challenge->slug }}">
                        <p class="{{ $fixed }} font-mono">/games/{{ $challenge->slug }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">Fixed since the challenge was opened: it is on links and on the QR code.</p>
                    @else
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-gray-500 font-mono shrink-0">/games/</span>
                            <input type="text" id="slug" name="slug" maxlength="80"
                                   value="{{ old('slug', $challenge->slug) }}"
                                   placeholder="left blank, it is made from the name"
                                   class="{{ $input }} font-mono">
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5">
                            Small letters, digits and hyphens. Not one of:
                            {{ implode(', ', $reserved) }}.
                        </p>
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="Event" help="Optional. A challenge run from the website alone has no event." for="event_id" error="event_id">
                    <select id="event_id" name="event_id" class="{{ $input }} bg-white">
                        <option value="">No event</option>
                        @foreach ($events as $id => $title)
                            <option value="{{ $id }}" @selected((string) old('event_id', $challenge->event_id) === (string) $id)>{{ $title }}</option>
                        @endforeach
                    </select>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="When" icon="activity">
                <x-admin.field-row label="Start" help="On the office clock ({{ $zone }})." for="starts_at" :required="! $locked" error="starts_at">
                    @if ($locked)
                        <p class="{{ $fixed }}">{{ LocalTime::format($challenge->starts_at) }}</p>
                    @else
                        <input type="datetime-local" id="starts_at" name="starts_at" required
                               value="{{ old('starts_at', $startsAt) }}" class="{{ $input }} max-w-xs">
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="End" help="Has to be a whole number of rounds after the start." for="ends_at" :required="! $locked" error="ends_at">
                    @if ($locked)
                        <p class="{{ $fixed }}">{{ LocalTime::format($challenge->ends_at) }}</p>
                    @else
                        <input type="datetime-local" id="ends_at" name="ends_at" required
                               value="{{ old('ends_at', $endsAt) }}" class="{{ $input }} max-w-xs">
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="Round Length" help="Minutes, from 15 to 240. The leaderboard starts again every round." for="round_minutes" :required="! $locked" error="round_minutes">
                    @if ($locked)
                        <p class="{{ $fixed }}">{{ $challenge->round_minutes }} minutes</p>
                    @else
                        <input type="number" id="round_minutes" name="round_minutes" required min="15" max="240" step="1"
                               value="{{ $minutes }}" class="{{ $narrow }}">
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="Attempts Per Round" help="How many runs one player gets in each round, from 1 to 20." for="attempts_per_round" :required="! $locked" error="attempts_per_round">
                    @if ($locked)
                        <p class="{{ $fixed }}">{{ $challenge->attempts_per_round }}</p>
                    @else
                        <input type="number" id="attempts_per_round" name="attempts_per_round" required min="1" max="20" step="1"
                               value="{{ old('attempts_per_round', $challenge->attempts_per_round) }}" class="{{ $narrow }}">
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="Entry Cut-off" help="Seconds before a round ends at which no new run may start. At least 60." for="entry_cutoff_seconds" :required="! $locked" error="entry_cutoff_seconds">
                    @if ($locked)
                        <p class="{{ $fixed }}">{{ $challenge->entry_cutoff_seconds }} seconds</p>
                    @else
                        <input type="number" id="entry_cutoff_seconds" name="entry_cutoff_seconds" required min="60" max="1800" step="1"
                               value="{{ $cutoff }}" class="{{ $narrow }}">
                    @endif

                    {{-- What the cut-off costs, said where it is set. In a short
                         round it is a large part of the round. --}}
                    <p class="text-xs text-gray-500 mt-1.5 max-w-xl" data-cutoff-note>
                        @if ($minutes > 0)
                            With rounds of {{ $minutes }} minutes this closes the last
                            {{ round($cutoff / ($minutes * 60) * 100) }}% of every round to new runs.
                        @endif
                        A run is limited to {{ max(10, $cutoff - 20) }} seconds, so one started at the last
                        moment still finishes inside its round.
                    </p>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Points And Prizes" icon="trophy">
                <x-admin.field-row label="Prizes Are Given" help="Every round has its own winners, the whole challenge has overall winners, or both." for="prize_mode" :required="true" error="prize_mode">
                    <select id="prize_mode" name="prize_mode" required class="{{ $input }} bg-white max-w-md">
                        @foreach ($prizeModes as $value => $label)
                            <option value="{{ $value }}" @selected(old('prize_mode', $challenge->prize_mode) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-admin.field-row>

                <x-admin.field-row label="Points Table" help="Points for first place, second, third and so on in a round. They add up across rounds." for="points_table" :required="! $locked" error="points_table">
                    @if ($locked)
                        <p class="{{ $fixed }} font-mono">{{ $pointsTable }}</p>
                    @else
                        <input type="text" id="points_table" name="points_table" required maxlength="400"
                               value="{{ old('points_table', $pointsTable) }}" class="{{ $input }} font-mono">
                    @endif
                </x-admin.field-row>

                <x-admin.field-row label="Points For Taking Part" help="For anyone who finishes a run in a round but places below the table." for="participation_points" :required="true" error="participation_points">
                    <input type="number" id="participation_points" name="participation_points" required min="0" max="100" step="1"
                           value="{{ old('participation_points', $challenge->participation_points) }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Round Prize Places" help="How many places win a prize in each round. 0 for none." for="round_prize_places" :required="true" error="round_prize_places">
                    <input type="number" id="round_prize_places" name="round_prize_places" required min="0" max="10" step="1"
                           value="{{ old('round_prize_places', $challenge->round_prize_places) }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Round Prizes" help="One per line, first place first. Shown beside the winner." for="round_prizes" error="round_prizes">
                    <textarea id="round_prizes" name="round_prizes" rows="2" class="{{ $input }}"
                              placeholder="e.g. RM50 voucher">{{ old('round_prizes', $roundPrizes) }}</textarea>
                </x-admin.field-row>

                <x-admin.field-row label="Overall Prize Places" help="How many places win a prize on total points when the challenge closes. 0 for none." for="overall_prize_places" :required="true" error="overall_prize_places">
                    <input type="number" id="overall_prize_places" name="overall_prize_places" required min="0" max="10" step="1"
                           value="{{ old('overall_prize_places', $challenge->overall_prize_places) }}" class="{{ $narrow }}">
                </x-admin.field-row>

                <x-admin.field-row label="Overall Prizes" help="One per line, first place first." for="overall_prizes" error="overall_prizes">
                    <textarea id="overall_prizes" name="overall_prizes" rows="3" class="{{ $input }}"
                              placeholder="e.g. Gaming headset">{{ old('overall_prizes', $overallPrizes) }}</textarea>
                </x-admin.field-row>

                <x-admin.field-row label="One Round Prize Each" help="Somebody who has already won a round prize is passed over, and it goes to the next player down." error="one_round_prize_per_player">
                    <input type="hidden" name="one_round_prize_per_player" value="0">
                    <label class="inline-flex items-center gap-2.5 text-sm text-gray-800 cursor-pointer select-none md:pt-2">
                        <input type="checkbox" name="one_round_prize_per_player" value="1"
                               @checked(old('one_round_prize_per_player', $challenge->one_round_prize_per_player))
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        A player can win a round prize only once in this challenge
                    </label>
                </x-admin.field-row>
            </x-admin.panel>

            <x-admin.panel title="Who May Play, And The Rules" icon="shield">
                <x-admin.field-row label="Join Code" help="Carried by the QR code at the booth, so only people who are there can play. Leave empty to let anybody with the link play." for="join_code" error="join_code">
                    <input type="text" id="join_code" name="join_code" maxlength="40"
                           value="{{ old('join_code', $challenge->join_code) }}" class="{{ $input }} max-w-xs font-mono uppercase">
                </x-admin.field-row>

                <x-admin.field-row label="Rules" help="Shown to every player before their first run. Needed before the challenge can be opened." for="rules" error="rules">
                    <textarea id="rules" name="rules" rows="8" class="{{ $input }}"
                              placeholder="Who may play, how winners are decided, how and when a prize is collected.">{{ old('rules', $challenge->rules) }}</textarea>
                </x-admin.field-row>
            </x-admin.panel>

            <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
                <a href="{{ $challenge->exists ? route('admin.games.challenges.show', $challenge) : route('admin.games.challenges.index') }}"
                   class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                    Cancel
                </a>
                <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                    <x-admin.icon name="check" class="w-4 h-4" />
                    {{ $mode === 'create' ? 'Save As Draft' : 'Save Changes' }}
                </button>
            </div>
        </form>
    </x-admin.page-card>
@endsection

@push('scripts')
    <script>
        // Only the chosen game's settings are shown, and only they are posted:
        // the others are disabled as well as hidden. Switching games and back
        // keeps what was filled in while the page is open.
        (function () {
            const choices = document.querySelectorAll('[data-game-choice]');
            const panels = document.querySelectorAll('[data-game-options]');
            const none = document.querySelector('[data-game-none]');

            if (!choices.length) {
                return;
            }

            const show = () => {
                const picked = document.querySelector('[data-game-choice]:checked');
                const id = picked ? picked.dataset.gameChoice : null;

                panels.forEach((panel) => {
                    const on = panel.dataset.gameOptions === id;
                    panel.hidden = !on;
                    panel.disabled = !on;
                });

                if (none) {
                    none.hidden = id !== null;
                }
            };

            choices.forEach((choice) => choice.addEventListener('change', show));
            show();
        })();
    </script>
@endpush
