@extends('layouts.admin')

@section('title', $quiz->name)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.quiz.index') }}" class="hover:text-gray-700 transition">Quiz</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ Str::limit($quiz->name, 40) }}</span>
@endsection

@section('content')
    @php
        use App\Models\QuizSession;

        $primary = 'inline-flex items-center justify-center rounded-lg bg-blue-600 px-6 py-3 text-base font-semibold text-white hover:bg-blue-700 transition shadow-sm';
        $quiet = 'inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition';
        $danger = 'inline-flex items-center justify-center rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 transition';

        $join = route('games.quiz.play', ['code' => $quiz->code]);
        $screen = route('games.quiz.screen', ['code' => $quiz->code]);
        $open = $quiz->isOpen();

        // What the Next button does from where the quiz is now.
        $nextSays = match (true) {
            $quiz->phase === QuizSession::QUESTION => 'Close The Question Now',
            $quiz->phase === QuizSession::REVEAL && $quiz->onLastQuestion() => 'Show The Podium',
            $quiz->phase === QuizSession::REVEAL && $quiz->leaderboard === 'every' => 'Show The Leaderboard',
            default => 'Next Question',
        };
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

    <x-admin.page-card :title="$quiz->name"
                       :description="($quiz->set?->name ?? 'Set deleted') . ' · ' . (QuizSession::JOIN_MODES[$quiz->join_mode][0] ?? '') . ' · code ' . $quiz->spacedCode()"
                       :back="route('admin.games.quiz.index')">
        <x-slot:actions>
            @if ($canUpdate && in_array($quiz->status, [QuizSession::DRAFT, QuizSession::LOBBY], true))
                <a href="{{ route('admin.games.quiz.edit', $quiz) }}" class="{{ $quiet }}">Edit</a>
            @endif

            @if ($quiz->status !== QuizSession::DRAFT)
                <a href="{{ $screen }}" target="_blank" rel="noopener" class="{{ $quiet }}">Open Big Screen</a>
            @endif
        </x-slot:actions>

        <x-admin.panel title="Host Controls" icon="power">
            <x-admin.field-row label="Now" help="This page keeps itself up to date.">
                <p class="text-xl font-bold text-gray-900" data-quiz-stage>{{ $quiz->stageText() }}</p>
                <p class="text-sm text-gray-600 mt-0.5">
                    <span data-quiz-count>{{ $players->count() }}</span> of {{ $quiz->max_players }} players
                    <span data-quiz-answered @if ($quiz->phase !== QuizSession::QUESTION) hidden @endif>· <span data-quiz-answered-count>0</span> have answered</span>
                </p>
            </x-admin.field-row>

            @if ($canRun && $quiz->status !== QuizSession::FINISHED)
                <x-admin.field-row label="Run The Quiz" :help="$quiz->advance === 'auto' ? 'This quiz moves on by itself; Next is there to hurry it.' : 'The quiz waits for you after every answer.'">
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($quiz->status === QuizSession::DRAFT)
                            <form action="{{ route('admin.games.quiz.open', $quiz) }}" method="POST">
                                @csrf
                                <button type="submit" class="{{ $primary }}">Open The Lobby</button>
                            </form>
                        @elseif ($quiz->status === QuizSession::LOBBY)
                            <form action="{{ route('admin.games.quiz.start', $quiz) }}" method="POST">
                                @csrf
                                <button type="submit" class="{{ $primary }}">Start Quiz</button>
                            </form>
                        @else
                            <form action="{{ route('admin.games.quiz.next', $quiz) }}" method="POST">
                                @csrf
                                <button type="submit" class="{{ $primary }}">{{ $nextSays }}</button>
                            </form>
                        @endif

                        @if ($open)
                            <form action="{{ route('admin.games.quiz.end', $quiz) }}" method="POST"
                                  onsubmit="return confirm('End the quiz now? The podium is shown from the points so far.')">
                                @csrf
                                <button type="submit" class="{{ $danger }}">End Quiz</button>
                            </form>
                        @endif
                    </div>
                </x-admin.field-row>
            @endif

            @if ($open)
                <x-admin.field-row label="For Players" help="What the QR code on the big screen points at.">
                    <div class="flex flex-wrap items-start gap-5">
                        <div class="w-28 shrink-0 rounded-lg border border-gray-200 bg-white p-1.5" data-qr="{{ $join }}" data-qr-label="QR code to join the quiz"></div>
                        <div class="min-w-0 text-sm">
                            <a href="{{ $join }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline break-all">{{ $join }}</a>
                            <p class="text-gray-600 mt-1">Or open <span class="font-semibold">{{ route('games.quiz') }}</span> and type the code <span class="font-mono font-semibold text-gray-900">{{ $quiz->spacedCode() }}</span>.</p>
                            <p class="text-gray-600 mt-1">Big screen: <a href="{{ $screen }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline break-all">{{ $screen }}</a></p>
                        </div>
                    </div>
                </x-admin.field-row>
            @endif
        </x-admin.panel>

        @if ($winners->isNotEmpty())
            <x-admin.panel title="Winners" icon="trophy">
                @foreach ($winners as $winner)
                    <div class="flex items-center gap-3 px-5 py-3 text-sm">
                        <span class="w-10 font-bold text-gray-900 tabular-nums">{{ $winner->place }}{{ ['st', 'nd', 'rd'][$winner->place - 1] ?? 'th' }}</span>
                        @if ($winner->avatarUrl())
                            <img src="{{ $winner->avatarUrl() }}" alt="" class="w-8 h-8 rounded-full">
                        @endif
                        <span class="font-semibold text-gray-900">{{ $winner->name }}</span>
                        <span class="ml-auto text-gray-700 tabular-nums">{{ number_format($winner->score) }} points</span>
                    </div>
                @endforeach
            </x-admin.panel>
        @endif

        <x-admin.panel title="Players" icon="users" :flush="true">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Player</th>
                            <th class="px-5 py-3 text-left font-semibold">Joined</th>
                            <th class="px-5 py-3 text-right font-semibold">Points</th>
                            @if ($canRun && $open)
                                <th class="px-5 py-3 text-right font-semibold">Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100" data-quiz-players>
                        @forelse ($players as $player)
                            <tr>
                                <td class="px-5 py-2.5">
                                    <span class="flex items-center gap-2.5 font-semibold text-gray-900">
                                        @if ($player->avatarUrl())
                                            <img src="{{ $player->avatarUrl() }}" alt="" class="w-8 h-8 rounded-full">
                                        @endif
                                        {{ $player->name }}
                                    </span>
                                </td>
                                <td class="px-5 py-2.5 text-gray-500">{{ $player->created_at?->diffForHumans() }}</td>
                                <td class="px-5 py-2.5 text-right text-gray-700 tabular-nums">{{ number_format($player->score) }}</td>
                                @if ($canRun && $open)
                                    <td class="px-5 py-2.5 text-right">
                                        <form action="{{ route('admin.games.quiz.players.remove', [$quiz, $player]) }}" method="POST"
                                              onsubmit="return confirm('Remove this player from the quiz?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-10 text-center text-gray-500">Nobody has joined yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        @if ($canDelete && $quiz->status !== QuizSession::PLAYING)
            <div class="flex justify-end mt-6">
                <form action="{{ route('admin.games.quiz.destroy', $quiz) }}" method="POST"
                      onsubmit="return confirm('Delete this session, its players and their answers?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="{{ $danger }}">Delete This Session</button>
                </form>
            </div>
        @endif
    </x-admin.page-card>
@endsection

@if ($open)
    @push('scripts')
        @vite('resources/js/games/board/qr.js')
    @endpush
@endif

@if ($open)
    @push('scripts')
        <script type="application/json" id="quiz-host">{!! json_encode([
            'feed' => route('admin.games.quiz.host', $quiz),
            'remove' => $canRun ? route('admin.games.quiz.players.remove', [$quiz, '__ID__']) : null,
            'csrf' => csrf_token(),
            'status' => $quiz->status,
            'phase' => $quiz->phase,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
        <script>
            // Keeps the host's page in step with the hall: who has joined, how
            // many have answered. When the quiz moves on without the host (time
            // up, everybody answered), the page is loaded again so its buttons
            // say what they now do.
            (function () {
                var config = JSON.parse(document.getElementById('quiz-host').textContent);
                var rows = document.querySelector('[data-quiz-players]');

                function cell(className) {
                    var td = document.createElement('td');
                    td.className = className;
                    return td;
                }

                function row(player) {
                    var tr = document.createElement('tr');
                    var name = cell('px-5 py-2.5');
                    var label = document.createElement('span');
                    label.className = 'flex items-center gap-2.5 font-semibold text-gray-900';

                    if (player.avatar) {
                        var img = document.createElement('img');
                        img.src = player.avatar;
                        img.alt = '';
                        img.className = 'w-8 h-8 rounded-full';
                        label.appendChild(img);
                    }

                    label.appendChild(document.createTextNode(player.name));
                    name.appendChild(label);

                    var joined = cell('px-5 py-2.5 text-gray-500');
                    joined.textContent = player.joined || '';

                    var points = cell('px-5 py-2.5 text-right text-gray-700 tabular-nums');
                    points.textContent = Number(player.score).toLocaleString('en');

                    tr.append(name, joined, points);

                    if (config.remove) {
                        var action = cell('px-5 py-2.5 text-right');
                        var form = document.createElement('form');
                        form.method = 'POST';
                        form.action = config.remove.replace('__ID__', player.id);
                        form.onsubmit = function () { return confirm('Remove this player from the quiz?'); };
                        form.innerHTML = '<input type="hidden" name="_method" value="DELETE"><input type="hidden" name="_token"><button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>';
                        form.querySelector('[name=_token]').value = config.csrf;
                        action.appendChild(form);
                        tr.appendChild(action);
                    }

                    return tr;
                }

                function ask() {
                    fetch(config.feed, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                        .then(function (response) { return response.ok ? response.json() : null; })
                        .then(function (data) {
                            if (!data) { return; }

                            if (data.status !== config.status || data.phase !== config.phase) {
                                window.location.reload();
                                return;
                            }

                            document.querySelector('[data-quiz-stage]').textContent = data.stage;
                            document.querySelector('[data-quiz-count]').textContent = data.players;
                            document.querySelector('[data-quiz-answered]').hidden = data.answered === null;
                            document.querySelector('[data-quiz-answered-count]').textContent = data.answered === null ? 0 : data.answered;

                            if (data.newest.length) {
                                rows.replaceChildren.apply(rows, data.newest.map(row));
                            }
                        })
                        .catch(function () {});
                }

                setInterval(ask, 2000);
                ask();
            })();
        </script>
    @endpush
@endif
