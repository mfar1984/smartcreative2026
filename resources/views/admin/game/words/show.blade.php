@extends('layouts.admin')

@section('title', $tournament->name)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.words.index') }}" class="hover:text-gray-700 transition">Words</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $tournament->name }}</span>
@endsection

@section('content')
    @php
        use App\Models\WordPairing;
        use App\Models\WordTournament;

        $primary = 'inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition';
        $quiet = 'inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition';
        $heading = 'text-sm font-bold text-gray-900';
        $box = 'bg-white rounded-xl border border-gray-200 shadow-sm';
        $address = route('games.words.show', $tournament);
        $tone = ['pending' => 'bg-gray-100 text-gray-600', 'ready' => 'bg-amber-100 text-amber-800', 'playing' => 'bg-green-100 text-green-800', 'done' => 'bg-slate-100 text-slate-700'];
        $say = ['pending' => 'Not decided yet', 'ready' => 'Waiting for the players', 'playing' => 'Being played', 'done' => 'Finished'];
    @endphp

    @include('admin.game.partials.switch-notice')

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 mb-5">
            @foreach ($errors->all() as $message)
                <p class="text-sm text-red-800">{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <x-admin.page-card :title="$tournament->name" :description="(WordTournament::FORMATS[$tournament->format] ?? '') . ' · ' . $tournament->languageText() . ' · ' . $tournament->boardText() . ' · ' . $tournament->timeText() . ' · ' . $tournament->stageText()" :back="route('admin.games.words.index')">
        <x-slot:actions>
            @if ($canUpdate)
                <a href="{{ route('admin.games.words.edit', $tournament) }}" class="{{ $quiet }} py-2 px-4 text-sm">Edit</a>
            @endif

            @if ($canRun && $tournament->status === WordTournament::DRAFT)
                <form action="{{ route('admin.games.words.open', $tournament) }}" method="POST">
                    @csrf
                    <button type="submit" class="{{ $primary }}">Open For Players</button>
                </form>
            @endif

            @if ($canRun && $tournament->status === WordTournament::REGISTRATION)
                <form action="{{ route('admin.games.words.start', $tournament) }}" method="POST"
                      onsubmit="return confirm('Start with {{ $entries->count() }} players? Nobody can join after this.')">
                    @csrf
                    <button type="submit" class="{{ $primary }}">Start The Tournament</button>
                </form>
            @endif
        </x-slot:actions>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">For players</p>
                @if ($tournament->status === WordTournament::DRAFT)
                    <p class="text-gray-600 mt-1">Not visible yet. Open it for players first.</p>
                @else
                    <a href="{{ $address }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline break-all">{{ $address }}</a>
                @endif
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">For the big screen</p>
                @if ($tournament->status === WordTournament::DRAFT)
                    <p class="text-gray-600 mt-1">The list of live games, once it is open.</p>
                @else
                    <a href="{{ route('games.words.live', $tournament) }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline break-all">Live games</a>
                    <p class="text-xs text-gray-500">Click a board there to put it on the screen with the sponsor logos.</p>
                @endif
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Players</p>
                <p class="text-gray-900 font-semibold mt-1">{{ $entries->count() }} of {{ $tournament->max_players }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Places that win</p>
                <p class="text-gray-900 font-semibold mt-1">{{ $tournament->prize_places }}</p>
            </div>
        </div>
    </x-admin.page-card>

    {{-- ------------------------------------------------------------------
         Winners
    ------------------------------------------------------------------- --}}
    @if ($tournament->status === WordTournament::FINISHED)
        <div class="{{ $box }} p-6 mt-6">
            <h2 class="{{ $heading }}">Final Places</h2>

            <ol class="mt-3 divide-y divide-gray-100">
                @foreach ($entries->whereNotNull('place')->sortBy('place') as $entry)
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <span class="w-8 text-right font-bold {{ $entry->place <= $tournament->prize_places ? 'text-amber-600' : 'text-gray-400' }}">{{ $entry->place }}</span>
                        <span class="font-semibold text-gray-900">{{ $entry->player?->label() ?? 'A player who has left' }}</span>
                        @if ($entry->place <= $tournament->prize_places)
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Winner</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    {{-- ------------------------------------------------------------------
         Players, before it starts
    ------------------------------------------------------------------- --}}
    @if (in_array($tournament->status, [WordTournament::DRAFT, WordTournament::REGISTRATION], true))
        <div class="{{ $box }} p-6 mt-6">
            <h2 class="{{ $heading }}">Players</h2>
            <p class="text-xs text-gray-500 mt-1">Players join by themselves on the tournament's page. Somebody at the desk can be put in here by the name they play under.</p>

            @if ($canRun && $tournament->status === WordTournament::REGISTRATION)
                <form action="{{ route('admin.games.words.players.add', $tournament) }}" method="POST" class="flex gap-3 mt-4 max-w-md">
                    @csrf
                    <label for="name" class="sr-only">Player name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" placeholder="Player name" maxlength="40"
                           class="w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40">
                    <button type="submit" class="{{ $primary }}">Add</button>
                </form>
            @endif

            <ul class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($entries as $entry)
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm">
                        <span class="font-semibold text-gray-900 truncate">{{ $entry->player?->label() }}</span>
                        @if ($canRun && $entry->player && $tournament->status === WordTournament::REGISTRATION)
                            <form action="{{ route('admin.games.words.players.remove', [$tournament, $entry->player]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Take out</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-gray-500">Nobody has joined yet.</li>
                @endforelse
            </ul>
        </div>
    @endif

    {{-- ------------------------------------------------------------------
         One pairing, as a row. Used for the league and for the bracket.
    ------------------------------------------------------------------- --}}
    @php
        $row = function (WordPairing $pairing) use ($labels, $tone, $say, $canRun, $tournament, $quiet) {
            return view('admin.game.words.pairing', compact('pairing', 'labels', 'tone', 'say', 'canRun', 'tournament', 'quiet'))->render();
        };
    @endphp

    @if ($bracket->isNotEmpty())
        <div class="{{ $box }} mt-6 overflow-hidden">
            <h2 class="{{ $heading }} px-6 py-4 border-b border-gray-200">Bracket</h2>

            @foreach (['upper' => 'Upper Bracket', 'lower' => 'Lower Bracket', 'final' => 'Final'] as $stage => $title)
                @if ($bracket->where('stage', $stage)->isNotEmpty())
                    <p class="px-6 py-2 bg-gray-50 text-xs font-bold uppercase tracking-wide text-gray-500 border-b border-gray-200">{{ $title }}</p>
                    <div class="divide-y divide-gray-100">
                        @foreach ($bracket->where('stage', $stage) as $pairing)
                            {!! $row($pairing) !!}
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    @if ($standings)
        <div class="grid gap-6 lg:grid-cols-5 mt-6">
            <div class="{{ $box }} lg:col-span-2 overflow-hidden self-start">
                <h2 class="{{ $heading }} px-6 py-4 border-b border-gray-200">League Table</h2>

                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="pl-6 pr-2 py-2 text-left font-semibold">#</th>
                            <th class="px-2 py-2 text-left font-semibold">Player</th>
                            <th class="px-2 py-2 text-center font-semibold">P</th>
                            <th class="px-2 py-2 text-center font-semibold">W</th>
                            <th class="px-2 py-2 text-center font-semibold">D</th>
                            <th class="px-2 py-2 text-center font-semibold">L</th>
                            <th class="pl-2 pr-6 py-2 text-right font-semibold">Pts</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($standings as $line)
                            <tr>
                                <td class="pl-6 pr-2 py-2 text-gray-500">{{ $line['rank'] }}</td>
                                <td class="px-2 py-2 font-semibold text-gray-900">{{ $line['player']?->label() }}</td>
                                <td class="px-2 py-2 text-center text-gray-600">{{ $line['played'] }}</td>
                                <td class="px-2 py-2 text-center text-gray-600">{{ $line['won'] }}</td>
                                <td class="px-2 py-2 text-center text-gray-600">{{ $line['drawn'] }}</td>
                                <td class="px-2 py-2 text-center text-gray-600">{{ $line['lost'] }}</td>
                                <td class="pl-2 pr-6 py-2 text-right font-bold text-gray-900">{{ $line['points'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="{{ $box }} lg:col-span-3 overflow-hidden self-start">
                <h2 class="{{ $heading }} px-6 py-4 border-b border-gray-200">League Games</h2>

                @foreach ($league->sortKeysDesc() as $round => $pairings)
                    <p class="px-6 py-2 bg-gray-50 text-xs font-bold uppercase tracking-wide text-gray-500 border-b border-gray-200">Round {{ $round }} of {{ $tournament->league_rounds }}</p>
                    <div class="divide-y divide-gray-100">
                        @foreach ($pairings as $pairing)
                            {!! $row($pairing) !!}
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($canDelete && ! $tournament->isRunning())
        <form action="{{ route('admin.games.words.destroy', $tournament) }}" method="POST" class="mt-8"
              onsubmit="return confirm('Delete this tournament, its games and its results? This cannot be undone.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm font-semibold text-red-600 hover:underline">Delete this tournament</button>
        </form>
    @endif
@endsection
