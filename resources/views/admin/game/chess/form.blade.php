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

        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $label = 'block text-sm font-semibold text-gray-700 mb-1.5';
        $hint = 'text-xs text-gray-500 mt-1.5';
        $section = 'text-xs font-bold uppercase tracking-wide text-gray-500 border-b border-gray-200 pb-2 mb-4';
        $card = 'relative block rounded-xl border-2 border-gray-200 p-2 cursor-pointer transition hover:border-gray-400 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50';
        $value = fn (string $key, $default = null) => old($key, $tournament->{$key} ?? $default);
        $light = old('light_pieces', $tournament->light_pieces ?? []);
        $dark = old('dark_pieces', $tournament->dark_pieces ?? []);
    @endphp

    <x-admin.page-card
        :title="$tournament->exists ? 'Edit ' . $tournament->name : 'New Chess Tournament'"
        description="Player against player. Saved as a draft: nobody sees it until you open it for players."
        :back="$tournament->exists ? route('admin.games.chess.show', $tournament) : route('admin.games.chess.index')">

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 mb-6">
                @foreach ($errors->all() as $message)
                    <p class="text-sm text-red-800">{{ $message }}</p>
                @endforeach
            </div>
        @endif

        <form action="{{ $tournament->exists ? route('admin.games.chess.update', $tournament) : route('admin.games.chess.store') }}"
              method="POST" enctype="multipart/form-data" class="space-y-10 max-w-4xl">
            @csrf
            @if ($tournament->exists) @method('PUT') @endif

            <div>
                <h2 class="{{ $section }}">The Tournament</h2>

                <div class="grid gap-5 md:grid-cols-2">
                    <div>
                        <label for="name" class="{{ $label }}">Name</label>
                        <input type="text" id="name" name="name" required maxlength="120" value="{{ $value('name') }}" class="{{ $input }}" placeholder="Borneo Expo Chess Cup">
                    </div>
                    <div>
                        <label for="slug" class="{{ $label }}">Address</label>
                        <input type="text" id="slug" name="slug" maxlength="120" value="{{ $value('slug') }}" class="{{ $input }}" placeholder="made from the name when left empty">
                        <p class="{{ $hint }}">Players open /games/chess/<span class="font-semibold">address</span>.</p>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="{{ $section }}">How It Is Played</h2>

                @if ($locked)
                    <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 mb-5 text-sm text-amber-900">
                        This tournament has started. The format, the number of rounds and the time cannot change now; the look, the winners and the sponsors still can.
                    </p>
                @endif

                <div class="grid gap-5 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="format" class="{{ $label }}">Format</label>
                        <select id="format" name="format" class="{{ $input }}" @disabled($locked)>
                            @foreach (ChessTournament::FORMATS as $key => $name)
                                <option value="{{ $key }}" @selected($value('format') === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <p class="{{ $hint }}">
                            In the league each player meets, every round, somebody on about the same points they have not met yet. A win is 1 point, a draw ½.
                            In the brackets, lose in Upper and you drop to Lower; lose in Lower and you are out. A bracket-only tournament puts everybody in Upper.
                        </p>
                    </div>

                    <div>
                        <label for="league_rounds" class="{{ $label }}">League rounds</label>
                        <input type="number" id="league_rounds" name="league_rounds" min="1" max="15" value="{{ $value('league_rounds') }}" class="{{ $input }}" @disabled($locked)>
                        <p class="{{ $hint }}">Five suits 16 players. Never more than there are different opponents.</p>
                    </div>
                    <div>
                        <label for="max_players" class="{{ $label }}">Most players</label>
                        <input type="number" id="max_players" name="max_players" min="2" max="64" value="{{ $value('max_players') }}" class="{{ $input }}" @disabled($locked)>
                    </div>

                    <div>
                        <label for="upper_size" class="{{ $label }}">Into the Upper Bracket</label>
                        <select id="upper_size" name="upper_size" class="{{ $input }}" @disabled($locked)>
                            @foreach ([2, 4, 8] as $size)
                                <option value="{{ $size }}" @selected((int) $value('upper_size') === $size)>The top {{ $size }} of the league</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <span class="{{ $label }}">Into the Lower Bracket</span>
                        <input type="hidden" name="lower_bracket" value="0">
                        <label class="flex items-start gap-2.5 rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-800">
                            <input type="checkbox" name="lower_bracket" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600"
                                   @checked(old('lower_bracket', $tournament->lower_size > 0)) @disabled($locked)>
                            <span>The same number again, from the places just below</span>
                        </label>
                        <p class="{{ $hint }}">With the top 4 in Upper, 5th to 8th start in Lower.</p>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="{{ $section }}">Time For Each Player</h2>

                <div class="grid gap-5 md:grid-cols-3">
                    <div>
                        <label for="minutes" class="{{ $label }}">Minutes</label>
                        <input type="number" id="minutes" name="minutes" min="1" max="180" value="{{ $value('minutes') }}" class="{{ $input }}" @disabled($locked)>
                    </div>
                    <div>
                        <label for="increment" class="{{ $label }}">Seconds added after every move</label>
                        <input type="number" id="increment" name="increment" min="0" max="60" value="{{ $value('increment') }}" class="{{ $input }}" @disabled($locked)>
                    </div>
                    <div>
                        <label for="replay_minutes" class="{{ $label }}">Minutes when a bracket game is replayed</label>
                        <input type="number" id="replay_minutes" name="replay_minutes" min="1" max="30" value="{{ $value('replay_minutes') }}" class="{{ $input }}" @disabled($locked)>
                    </div>
                </div>

                <p class="{{ $hint }}">
                    The international classes: Bullet under 3 minutes, Blitz 3 to 10, Rapid 10 to 60, Classical 60 and over.
                    Usual choices:
                    @foreach (ChessTournament::TIMES as [$name, $minutes, $increment])
                        <button type="button" data-time="{{ $minutes }},{{ $increment }}" class="font-semibold text-blue-700 hover:underline disabled:text-gray-400" @disabled($locked)>{{ $name }}</button>@if (! $loop->last),@endif
                    @endforeach.
                    Standard rules of chess. A drawn bracket game is played again, colours changed, on the shorter clock.
                </p>
            </div>

            <div>
                <h2 class="{{ $section }}">Winners And Rules</h2>

                <div class="grid gap-5 md:grid-cols-3">
                    <div>
                        <label for="prize_places" class="{{ $label }}">Places that win</label>
                        <input type="number" id="prize_places" name="prize_places" min="1" max="8" value="{{ $value('prize_places') }}" class="{{ $input }}">
                        <p class="{{ $hint }}">3 is 1st, 2nd and 3rd. They are shown with their badges when the tournament ends.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="rules_note" class="{{ $label }}">Anything else players must know</label>
                        <textarea id="rules_note" name="rules_note" rows="3" maxlength="2000" class="{{ $input }}" placeholder="A player who is 3 minutes late loses the game.">{{ $value('rules_note') }}</textarea>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="{{ $section }}">Board</h2>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    @foreach (ChessTournament::BOARDS as $key => $name)
                        <label class="{{ $card }}">
                            <input type="radio" name="board" value="{{ $key }}" class="sr-only" @checked($value('board') === $key)>
                            <img src="{{ asset("images/games/chess/board-{$key}.webp") }}" alt="" loading="lazy" class="w-full aspect-square object-cover rounded-lg">
                            <span class="block text-center text-xs font-semibold text-gray-800 mt-1.5">{{ $name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <h2 class="{{ $section }}">Piece Colours Players May Pick</h2>

                <p class="text-sm text-gray-600 mb-4 max-w-3xl">
                    Whoever plays White picks from the light colours, whoever plays Black from the dark ones. So two players can never have the
                    same colour, or two that look alike, such as black and dark blue. A player who picks nothing gets the first colour ticked.
                </p>

                @foreach ([['Light side · plays White', 'light_pieces', ChessTournament::LIGHT_PIECES, $light], ['Dark side · plays Black', 'dark_pieces', ChessTournament::DARK_PIECES, $dark]] as [$title, $field, $choices, $chosen])
                    <p class="text-sm font-semibold text-gray-700 mb-2 {{ $loop->first ? '' : 'mt-5' }}">{{ $title }}</p>

                    <div class="grid grid-cols-3 sm:grid-cols-5 gap-3 max-w-3xl">
                        @foreach ($choices as $key => $name)
                            <label class="{{ $card }}">
                                <input type="checkbox" name="{{ $field }}[]" value="{{ $key }}" class="absolute top-2 left-2 h-4 w-4 rounded border-gray-300 text-blue-600" @checked(in_array($key, $chosen, true))>
                                <img src="{{ asset("images/games/chess/pieces-{$key}.webp") }}" alt="" loading="lazy" class="w-full aspect-square object-cover rounded-lg">
                                <span class="block text-center text-xs font-semibold text-gray-800 mt-1.5">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>

            <div>
                <h2 class="{{ $section }}">Background</h2>

                <div class="grid gap-5 md:grid-cols-2">
                    <div>
                        <label for="background" class="{{ $label }}">Ready-made</label>
                        <select id="background" name="background" class="{{ $input }}">
                            @foreach (ChessTournament::BACKGROUNDS as $key => $name)
                                <option value="{{ $key }}" @selected($value('background') === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="background_picture" class="{{ $label }}">Or your own picture</label>
                        <input type="file" id="background_picture" name="background_picture" accept="image/jpeg,image/png,image/webp"
                               class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer">
                        <p class="{{ $hint }}">JPG, PNG or WebP, 1920 × 1080 or larger, up to 4 MB. It fills the screen behind the board, so it can carry the event's name and artwork.</p>

                        @if ($tournament->background_path)
                            <div class="flex items-center gap-3 mt-3">
                                <img src="{{ $tournament->backgroundUrl() }}" alt="" class="h-16 rounded-lg border border-gray-200">
                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="remove_background" value="1" class="h-4 w-4 rounded border-gray-300 text-blue-600">
                                    Take this picture away
                                </label>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div>
                <h2 class="{{ $section }}">Sponsor Logos On The Big Screen</h2>

                <p class="text-sm text-gray-600 mb-4 max-w-3xl">
                    Shown along the bottom of the big screen whenever one game is opened from the list of live games. Up to eight.
                    A PNG with a clear background looks best. Up to 1 MB each.
                </p>

                @if ($tournament->exists && $tournament->sponsors)
                    <div class="flex flex-wrap gap-3 mb-4">
                        @foreach ($tournament->sponsorList() as $index => $sponsor)
                            <div class="flex items-center gap-3 rounded-lg border border-gray-200 bg-slate-900 px-3 py-2">
                                <img src="{{ $sponsor['url'] }}" alt="{{ $sponsor['name'] }}" class="h-9 max-w-28 object-contain">
                                <button type="submit" form="remove-sponsor-{{ $index }}" class="text-xs font-semibold text-red-300 hover:text-red-200 underline">Remove</button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <input type="file" name="sponsor_logos[]" multiple accept="image/jpeg,image/png,image/webp" aria-label="Sponsor logos"
                       class="block w-full max-w-xl text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer">
                <p class="{{ $hint }}">Choose several files at once to add several logos.</p>
            </div>

            <div class="flex items-center gap-3 border-t border-gray-200 pt-6">
                <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition">Save Tournament</button>
                <a href="{{ $tournament->exists ? route('admin.games.chess.show', $tournament) : route('admin.games.chess.index') }}" class="text-sm font-semibold text-gray-600 hover:text-gray-900">Cancel</a>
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
