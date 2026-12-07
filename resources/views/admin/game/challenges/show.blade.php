@extends('layouts.admin')

@section('title', $challenge->name)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.challenges.index') }}" class="hover:text-gray-700 transition">Challenges</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ Str::limit($challenge->name, 40) }}</span>
@endsection

@section('content')
    @php
        use App\Models\GameChallenge;
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
        $button = 'inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-semibold transition';
        $plain = $button . ' border-gray-300 bg-white text-gray-700 hover:bg-gray-50';
        $primary = $button . ' border-blue-600 bg-blue-600 text-white hover:bg-blue-700 shadow-sm';

        $tones = [
            GameChallenge::STATUS_DRAFT => 'amber',
            GameChallenge::STATUS_OPEN => 'green',
            GameChallenge::STATUS_PAUSED => 'blue',
            GameChallenge::STATUS_CLOSED => 'purple',
        ];

        $clock = fn ($moment) => LocalTime::format($moment, LocalTime::timeFormat());
        $day = fn ($moment) => LocalTime::format($moment, 'j M');
        $manyDays = $challenge->starts_at && $challenge->ends_at
            && $day($challenge->starts_at) !== $day($challenge->ends_at);
    @endphp

    <x-admin.page-card
        :title="$challenge->name"
        :description="($challenge->event?->title ?? 'No event') . ' · ' . ($challenge->games->pluck('name')->implode(', ') ?: 'no game chosen')"
        :back="route('admin.games.challenges.index', ['tab' => $challenge->isRunning() ? 'open' : $challenge->status])">

        <x-slot:actions>
            <x-admin.badge :tone="$tones[$challenge->status] ?? 'gray'" dot>{{ $challenge->statusLabel() }}</x-admin.badge>

            @if ($canSeeBoard)
                <a href="{{ route('admin.games.leaderboard.index', ['challenge' => $challenge->id]) }}" class="{{ $plain }}">
                    <x-admin.icon name="trophy" class="w-4 h-4" />
                    Leaderboard
                </a>
            @endif

            @if ($canUpdate)
                <a href="{{ route('admin.games.challenges.edit', $challenge) }}" class="{{ $plain }}">
                    <x-admin.icon name="pencil" class="w-4 h-4" />
                    Edit
                </a>
            @endif

            @if ($canRun && $challenge->isOpen())
                <form action="{{ route('admin.games.challenges.pause', $challenge) }}" method="POST">
                    @csrf
                    <button type="submit" class="{{ $plain }}">Pause</button>
                </form>
            @endif

            @if ($canRun && $challenge->isPaused())
                <form action="{{ route('admin.games.challenges.resume', $challenge) }}" method="POST">
                    @csrf
                    <button type="submit" class="{{ $primary }}">Resume</button>
                </form>
            @endif
        </x-slot:actions>

        @include('admin.game.partials.switch-notice')

        {{-- ------------------------------------------------------------------
             Draft: what still prevents opening
        ------------------------------------------------------------------- --}}
        @if ($challenge->isDraft())
            <x-admin.panel title="Before It Can Be Opened" icon="clipboard" :flush="true">
                <ul class="divide-y divide-gray-100">
                    @foreach ($checklist as $item)
                        <li class="flex items-start gap-3 px-5 py-3.5">
                            @if ($item['ok'])
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-green-100 text-green-700">
                                    <x-admin.icon name="check" class="w-3.5 h-3.5" />
                                </span>
                            @else
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">
                                    <x-admin.icon name="close" class="w-3.5 h-3.5" />
                                </span>
                            @endif

                            <div class="min-w-0">
                                <p class="text-sm font-semibold {{ $item['ok'] ? 'text-gray-900' : 'text-red-900' }}">
                                    {{ $item['label'] }}
                                    <span class="sr-only">{{ $item['ok'] ? '(done)' : '(not done)' }}</span>
                                </p>
                                <p class="text-sm {{ $item['ok'] ? 'text-gray-500' : 'text-red-800' }} mt-0.5">{{ $item['detail'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-t border-gray-200 bg-gray-50">
                    <p class="text-sm text-gray-600 max-w-xl">
                        @if ($ready)
                            Everything is in place. Opening writes the timetable below and makes the challenge public.
                        @else
                            It can be opened once every line above is ticked.
                        @endif
                    </p>

                    @if ($canRun)
                        <form action="{{ route('admin.games.challenges.open', $challenge) }}" method="POST">
                            @csrf
                            <button type="submit" @disabled(! $ready)
                                    class="{{ $primary }} disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-admin.icon name="bolt" class="w-4 h-4" />
                                Open Challenge
                            </button>
                        </form>
                    @endif
                </div>
            </x-admin.panel>
        @endif

        {{-- ------------------------------------------------------------------
             Running: where the clock is
        ------------------------------------------------------------------- --}}
        @if ($challenge->isRunning() && $moment)
            <x-admin.panel title="Right Now" icon="activity">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 p-5">
                    @if ($moment->isLive())
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Round</p>
                            <p class="text-2xl font-bold text-gray-900 tabular-nums mt-1">{{ $moment->sequence }} <span class="text-base font-semibold text-gray-500">of {{ $moment->rounds }}</span></p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Round Ends</p>
                            <p class="text-2xl font-bold text-gray-900 tabular-nums mt-1">{{ $clock($moment->roundEndsAt) }}</p>
                            <p class="text-xs text-gray-500 mt-0.5" data-countdown="{{ $moment->roundEndsAt->getTimestamp() }}" data-now="{{ $now->getTimestamp() }}"></p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">New Runs</p>
                            @if ($challenge->isPaused())
                                <p class="text-2xl font-bold text-blue-700 mt-1">Paused</p>
                                <p class="text-xs text-gray-500 mt-0.5">The round clock is still running.</p>
                            @elseif ($moment->entriesOpen)
                                <p class="text-2xl font-bold text-green-700 mt-1">Open</p>
                                <p class="text-xs text-gray-500 mt-0.5">Until {{ $clock($moment->entriesCloseAt) }}</p>
                            @else
                                <p class="text-2xl font-bold text-amber-700 mt-1">Closed</p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    {{ $moment->nextRoundAt ? 'Open again at ' . $clock($moment->nextRoundAt) : 'This is the last round.' }}
                                </p>
                            @endif
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Players This Round</p>
                            @php $current = $rounds->firstWhere('sequence', $moment->sequence); @endphp
                            <p class="text-2xl font-bold text-gray-900 tabular-nums mt-1">{{ $players[$current?->id] ?? 0 }}</p>
                        </div>
                    @elseif ($moment->isBefore())
                        <div class="sm:col-span-2 lg:col-span-4">
                            <p class="text-sm font-semibold text-gray-900">The window has not started.</p>
                            <p class="text-sm text-gray-600 mt-0.5">
                                Round 1 begins on {{ LocalTime::format($moment->nextRoundAt) }}. The challenge is open, so it will begin by itself.
                            </p>
                        </div>
                    @else
                        <div class="sm:col-span-2 lg:col-span-4">
                            <p class="text-sm font-semibold text-gray-900">The window is over.</p>
                            <p class="text-sm text-gray-600 mt-0.5">
                                The last round ended on {{ LocalTime::format($challenge->ends_at) }}. Nothing more can be played.
                                Results still on their way are given a few seconds to arrive; the round is then settled and
                                the challenge closes itself. To add rounds instead, extend it now.
                            </p>
                        </div>
                    @endif
                </div>
            </x-admin.panel>
        @endif

        {{-- ------------------------------------------------------------------
             The rounds
        ------------------------------------------------------------------- --}}
        <x-admin.panel :title="$rounds->isEmpty() && $preview ? 'Timetable Once Opened' : 'Rounds'" icon="grid" :flush="true">
            @if ($rounds->isEmpty() && ! $preview)
                <p class="px-5 py-6 text-sm text-gray-600">
                    @if ($challenge->isDraft())
                        The rounds appear here once the start, the end and the round length divide into whole rounds.
                    @else
                        This challenge was closed before its window started, so no round was played.
                    @endif
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Round</th>
                                <th scope="col" class="{{ $head }}">Time</th>
                                <th scope="col" class="{{ $head }}">Entries Close</th>
                                <th scope="col" class="{{ $head }}">Plays</th>
                                <th scope="col" class="{{ $head }} text-right">Players</th>
                                <th scope="col" class="{{ $head }}">Result</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            @foreach ($rounds as $round)
                                @php
                                    $isCurrent = $challenge->isRunning() && $moment?->isLive() && $moment->sequence === $round->sequence;
                                    $over = $round->ends_at->getTimestamp() <= $now->getTimestamp();
                                @endphp

                                <tr @class(['align-top', 'bg-green-50/60' => $isCurrent])>
                                    <td class="px-5 py-3 font-semibold text-gray-900 tabular-nums whitespace-nowrap">
                                        {{ $round->sequence }}
                                        @if ($isCurrent)
                                            <x-admin.badge tone="green" class="ml-1.5">Now</x-admin.badge>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap tabular-nums">
                                        @if ($manyDays) <span class="text-gray-500">{{ $day($round->starts_at) }},</span> @endif
                                        {{ $clock($round->starts_at) }} – {{ $clock($round->ends_at) }}
                                    </td>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap tabular-nums">{{ $clock($round->entries_close_at) }}</td>
                                    <td class="px-5 py-3 text-gray-700">
                                        @foreach ($round->setups as $setup)
                                            <span class="block">
                                                @if ($round->setups->count() > 1)
                                                    <span class="text-gray-500">{{ $setup->game?->name }}:</span>
                                                @endif
                                                {{ $setup->setup['label'] ?? collect($setup->setup)->implode(' · ') }}
                                            </span>
                                        @endforeach
                                    </td>
                                    <td class="px-5 py-3 text-right text-gray-900 tabular-nums">{{ $players[$round->id] ?? 0 }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        @if ($round->isSettled())
                                            <x-admin.badge tone="purple" dot>Settled</x-admin.badge>
                                        @elseif ($over)
                                            <x-admin.badge tone="amber" dot>Ended, being settled</x-admin.badge>
                                        @elseif ($isCurrent)
                                            <x-admin.badge tone="green" dot>Being played</x-admin.badge>
                                        @else
                                            <x-admin.badge tone="gray" dot>To come</x-admin.badge>
                                        @endif

                                        @if ($canSeeBoard && ($round->isSettled() || $over || $isCurrent))
                                            <a href="{{ route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => $round->sequence]) }}"
                                               class="block text-xs font-semibold text-blue-600 hover:underline mt-1">
                                                Board<span class="sr-only"> of round {{ $round->sequence }}</span>
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach

                            {{-- A draft has no rounds of its own yet: these are the
                                 times it WILL have, so the day can be read first. --}}
                            @foreach ($preview as $row)
                                <tr class="align-top text-gray-600">
                                    <td class="px-5 py-3 font-semibold tabular-nums">{{ $row['sequence'] }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap tabular-nums">
                                        @if ($manyDays) <span class="text-gray-500">{{ $day($row['starts_at']) }},</span> @endif
                                        {{ $clock($row['starts_at']) }} – {{ $clock($row['ends_at']) }}
                                    </td>
                                    <td class="px-5 py-3 whitespace-nowrap tabular-nums">{{ $clock($row['entries_close_at']) }}</td>
                                    <td class="px-5 py-3 text-gray-400">Chosen when opened</td>
                                    <td class="px-5 py-3 text-right">—</td>
                                    <td class="px-5 py-3"><x-admin.badge tone="gray" dot>Not opened</x-admin.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             What was set
        ------------------------------------------------------------------- --}}
        <x-admin.panel title="Set Up As" icon="sliders">
            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-4 p-5 text-sm">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Window</dt>
                    <dd class="text-gray-900 mt-1">{{ LocalTime::format($challenge->starts_at) }}<br>to {{ LocalTime::format($challenge->ends_at) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Rounds</dt>
                    <dd class="text-gray-900 mt-1">{{ $challenge->roundCount() }} of {{ $challenge->round_minutes }} minutes<br>{{ $challenge->attempts_per_round }} {{ Str::plural('attempt', $challenge->attempts_per_round) }} each, entries close {{ $challenge->entry_cutoff_seconds }} s before the end</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Prizes</dt>
                    <dd class="text-gray-900 mt-1">{{ $challenge->prizeModeLabel() }}<br>
                        <span class="text-gray-600">Points: {{ implode(', ', $challenge->points_table ?? []) }}</span></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Public Address</dt>
                    @if ($challenge->isDraft())
                        <dd class="text-gray-900 mt-1 font-mono break-all">{{ route('games.challenge', $challenge) }}</dd>
                        <dd class="text-xs text-gray-500 mt-0.5">Answers "not found" until the challenge is opened.</dd>
                    @else
                        <dd class="mt-1 font-mono break-all">
                            <a href="{{ route('games.challenge', $challenge) }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">{{ route('games.challenge', $challenge) }}</a>
                        </dd>
                        <dd class="text-xs text-gray-500 mt-0.5">{{ $enabled ? 'Open to the public now.' : 'Answers "not found" while games are switched off.' }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Join Code</dt>
                    <dd class="text-gray-900 mt-1 font-mono">{{ $challenge->join_code ?? 'None: anybody with the link may play' }}</dd>
                    @if ($challenge->needsJoinCode())
                        <dd class="text-xs text-gray-500 mt-0.5">The booth's QR code below carries it, so nobody has to type it.</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Created By</dt>
                    <dd class="text-gray-900 mt-1">{{ $challenge->creator?->name ?? 'a removed account' }}</dd>
                    @if ($challenge->opened_at)
                        <dd class="text-xs text-gray-500 mt-0.5">Opened {{ LocalTime::format($challenge->opened_at) }}</dd>
                    @endif
                    @if ($challenge->closed_at)
                        <dd class="text-xs text-gray-500 mt-0.5">Closed {{ LocalTime::format($challenge->closed_at) }}</dd>
                    @endif
                </div>
            </dl>

            @if ($hasAttempts)
                <p class="px-5 pb-5 text-xs text-amber-700">
                    Runs have been recorded. The start, round length, attempts, entry cut-off, games and points table are now fixed.
                </p>
            @endif
        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             The booth: the QR code people scan, and the screen on the wall.
             The same code and the same link the big screen itself shows.
        ------------------------------------------------------------------- --}}
        <x-admin.panel title="Booth And Big Screen" icon="globe">
            <div class="flex flex-col sm:flex-row gap-6 p-5">
                <div class="shrink-0">
                    {{-- Drawn in the browser by resources/js/games/board/qr.js. --}}
                    <div data-qr="{{ $challenge->joinUrl(withCode: true) }}" data-qr-label="QR code to join {{ $challenge->name }}"
                         class="w-44 h-44 rounded-lg border border-gray-200 bg-white p-1"></div>
                </div>

                <dl class="min-w-0 flex-1 space-y-4 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">QR Code For The Booth</dt>
                        <dd class="text-gray-900 mt-1">
                            @if ($challenge->needsJoinCode())
                                Whoever scans it lands on the challenge with the join code already filled in.
                                It is as secret as the code is: print it for the booth, do not post it online.
                            @else
                                This challenge has no join code, so the code is simply its public address.
                            @endif
                        </dd>
                        <dd class="text-xs text-gray-900 font-mono break-all mt-1.5">{{ $challenge->joinUrl(withCode: true) }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Big Screen</dt>
                        <dd class="text-gray-900 mt-1">
                            The leaderboard, the countdown and this QR code on one page with no menu, for a television or a projector.
                        </dd>

                        @if ($challenge->isDraft())
                            <dd class="text-xs text-gray-500 mt-1.5">It answers "not found" until the challenge is opened.</dd>
                        @else
                            <dd class="mt-2.5">
                                <a href="{{ $challenge->screenUrl() }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                                    <x-admin.icon name="globe" class="w-4 h-4" />
                                    Open The Big Screen
                                </a>
                            </dd>
                            <dd class="text-xs text-gray-500 mt-2">
                                @if (! $enabled)
                                    It answers "not found" while games are switched off.
                                @elseif ($challenge->needsJoinCode())
                                    Open it from this button. The link is signed, and that is what lets the screen's QR code carry the join code;
                                    the same page opened without it shows a QR code that asks for the code.
                                @else
                                    Its address can be opened on any device.
                                @endif
                            </dd>
                        @endif
                    </div>
                </dl>
            </div>
        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             Extend, close, delete
        ------------------------------------------------------------------- --}}
        @if ($canRun && $challenge->isRunning())
            <x-admin.panel title="Extend" icon="plus">
                <form action="{{ route('admin.games.challenges.extend', $challenge) }}" method="POST"
                      class="flex flex-wrap items-end gap-3 p-5">
                    @csrf
                    <div>
                        <label for="rounds" class="block text-sm font-semibold text-gray-700">Add Rounds</label>
                        <input type="number" id="rounds" name="rounds" min="1" max="48" step="1" value="{{ old('rounds', 1) }}" required
                               class="mt-1.5 w-28 rounded-lg border border-gray-300 px-3.5 py-2 text-sm text-gray-900 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">
                    </div>
                    <button type="submit" class="{{ $plain }}">Move The End Later</button>
                    <p class="basis-full text-xs text-gray-500 max-w-xl">
                        Whole rounds of {{ $challenge->round_minutes }} minutes, added after the last one. The end cannot be moved earlier; close the challenge instead.
                    </p>
                </form>
            </x-admin.panel>
        @endif

        @if ($canRun && ! $challenge->isClosed())
            <x-admin.panel title="Close" icon="lock">
                <form action="{{ route('admin.games.challenges.close', $challenge) }}" method="POST" class="p-5">
                    @csrf
                    <p class="text-sm text-gray-700 max-w-2xl">
                        Closing is final. The round being played ends at once, rounds that have not
                        started are removed, and the challenge cannot be opened again.
                        @if ($challenge->isDraft())
                            This one is still a draft, so nothing has been played; deleting it is usually what is wanted.
                        @endif
                    </p>
                    <div class="flex flex-wrap items-end gap-3 mt-4">
                        <div>
                            <label for="confirm" class="block text-sm font-semibold text-gray-700">
                                Type <span class="font-mono">{{ $challenge->slug }}</span> to confirm
                            </label>
                            <input type="text" id="confirm" name="confirm" autocomplete="off" required
                                   class="mt-1.5 w-72 max-w-full rounded-lg border border-gray-300 px-3.5 py-2 text-sm text-gray-900 font-mono focus:outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/40 transition">
                        </div>
                        <button type="submit"
                                class="{{ $button }} border-red-600 bg-red-600 text-white hover:bg-red-700 shadow-sm">
                            Close Challenge
                        </button>
                    </div>
                </form>
            </x-admin.panel>
        @endif

        @if ($canDelete && ! $challenge->isDraft())
            <x-admin.panel title="Delete" icon="trash">
                <form action="{{ route('admin.games.challenges.destroy', $challenge) }}" method="POST" class="p-5" id="delete-challenge">
                    @csrf
                    @method('DELETE')
                    <p class="text-sm text-gray-700 max-w-2xl">
                        For a challenge that was set up wrongly or only played to try it out.
                        Deleting removes the challenge and <strong>everything recorded on it</strong>,
                        and none of it can be brought back:
                    </p>
                    <ul class="mt-3 text-sm text-gray-700 list-disc pl-5 space-y-0.5">
                        <li>{{ $goesWith['players'] }} {{ Str::plural('player', $goesWith['players']) }} who joined (they stay signed up to the site, and are no longer on this challenge)</li>
                        <li>{{ $goesWith['runs'] }} {{ Str::plural('run', $goesWith['runs']) }}, with {{ $goesWith['runs'] === 1 ? 'its replay' : 'their replays' }}</li>
                        <li>{{ $goesWith['results'] }} {{ Str::plural('result', $goesWith['results']) }} on the leaderboard</li>
                        <li>{{ $goesWith['winners'] }} {{ Str::plural('winner', $goesWith['winners']) }} and {{ $goesWith['winners'] === 1 ? 'its prize record' : 'their prize records' }}</li>
                    </ul>
                    @if ($challenge->isRunning())
                        <p class="mt-3 text-sm font-semibold text-red-700 max-w-2xl">
                            This challenge is open now. Anybody playing it at this moment loses the run they are in.
                        </p>
                    @endif
                    <div class="flex flex-wrap items-end gap-3 mt-4">
                        <div>
                            <label for="confirm_delete" class="block text-sm font-semibold text-gray-700">
                                Type <span class="font-mono">{{ $challenge->slug }}</span> to confirm
                            </label>
                            <input type="text" id="confirm_delete" name="confirm_delete" autocomplete="off" required
                                   @error('confirm_delete') aria-invalid="true" @enderror
                                   class="mt-1.5 w-72 max-w-full rounded-lg border @error('confirm_delete') border-red-500 @else border-gray-300 @enderror px-3.5 py-2 text-sm text-gray-900 font-mono focus:outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/40 transition">
                        </div>
                        <button type="submit"
                                class="{{ $button }} border-red-600 bg-red-600 text-white hover:bg-red-700 shadow-sm">
                            Delete Challenge And Results
                        </button>
                    </div>
                    @error('confirm_delete')
                        <p class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror
                </form>
            </x-admin.panel>
        @endif

        @if ($canDelete && $challenge->isDraft())
            <form action="{{ route('admin.games.challenges.destroy', $challenge) }}" method="POST" class="mt-5 text-right"
                  onsubmit="return confirm('Delete this draft? It has never been opened, so nothing is lost but the setup.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm font-semibold text-red-700 hover:underline">Delete this draft</button>
            </form>
        @endif
    </x-admin.page-card>
@endsection

@push('scripts')
@vite('resources/js/games/board/qr.js')
<script>
    // Time left in the round, counted from the server's clock and not this
    // computer's: the page is told what time the server thought it was.
    (function () {
        const label = document.querySelector('[data-countdown]');

        if (! label) {
            return;
        }

        const ends = Number(label.dataset.countdown);
        const skew = Number(label.dataset.now) - Date.now() / 1000;

        function show() {
            const left = Math.max(0, Math.round(ends - (Date.now() / 1000 + skew)));
            const minutes = Math.floor(left / 60);
            const seconds = String(left % 60).padStart(2, '0');

            label.textContent = left > 0 ? minutes + ':' + seconds + ' left' : 'Ended. Reload for the next round.';
        }

        show();
        setInterval(show, 1000);
    })();
</script>
@endpush
