@extends('layouts.admin')

@section('title', 'Challenges')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Challenges</span>
@endsection

@section('content')
    @php
        use App\Models\GameChallenge;
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';

        $tones = [
            GameChallenge::STATUS_DRAFT => 'amber',
            GameChallenge::STATUS_OPEN => 'green',
            GameChallenge::STATUS_PAUSED => 'blue',
            GameChallenge::STATUS_CLOSED => 'purple',
        ];
    @endphp

    <x-admin.settings-shell
        title="Challenges"
        description="A challenge opens one or more games to players for a set window, cut into rounds."
        :tabs="$tabs"
        :active-tab="$activeTab"
        route="admin.games.challenges.index">

        @include('admin.game.partials.switch-notice')

        <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
            <x-admin.section-intro
                :title="$intro['title']"
                :description="$intro['description']"
                :icon="$intro['icon']"
                :accent="$intro['accent']"
                class="mb-0" />

            {{-- Said on every tab: more than one can run at a time, and each is
                 entirely separate from the others. --}}
            <div class="flex flex-wrap items-center gap-3 shrink-0">
                <div class="inline-flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-3.5 py-2.5">
                    <span class="text-xs font-semibold uppercase tracking-wide text-green-700">Running Now</span>
                    <span class="text-sm font-bold text-green-900 tabular-nums">{{ $runningTotal }}</span>
                </div>

                @if ($canCreate)
                    <a href="{{ route('admin.games.challenges.create') }}"
                       class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                        <x-admin.icon name="plus" class="w-4 h-4" />
                        New Challenge
                    </a>
                @endif
            </div>
        </div>

        <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <x-admin.filter-bar
                :action="route('admin.games.challenges.index')"
                :reset="$search !== '' ? route('admin.games.challenges.index', ['tab' => $activeTab]) : null">

                <input type="hidden" name="tab" value="{{ $activeTab }}">

                <div class="relative flex-1 min-w-56">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true">
                        <x-admin.icon name="search" class="w-4 h-4" />
                    </span>
                    <label for="q" class="sr-only">Search challenges</label>
                    <input type="search" id="q" name="q" value="{{ $search }}"
                           placeholder="Search by name..."
                           class="w-full rounded-lg border border-gray-300 pl-9 pr-3 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">
                </div>
            </x-admin.filter-bar>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left">
                        <tr>
                            <th scope="col" class="{{ $head }}">Challenge</th>
                            <th scope="col" class="{{ $head }}">Games</th>
                            <th scope="col" class="{{ $head }}">Window</th>
                            <th scope="col" class="{{ $head }}">Rounds</th>
                            <th scope="col" class="{{ $head }}">Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        @forelse ($challenges as $challenge)
                            @php $moment = $moments[$challenge->id] ?? null; @endphp

                            <tr class="hover:bg-blue-50/40 align-top">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.games.challenges.show', $challenge) }}"
                                       class="font-semibold text-blue-600 hover:underline">{{ $challenge->name }}</a>
                                    <span class="block text-xs text-gray-500 mt-0.5">
                                        {{ $challenge->event?->title ?? 'No event' }}
                                    </span>
                                </td>

                                <td class="px-5 py-3 text-gray-700">
                                    {{ $challenge->games->pluck('name')->implode(', ') ?: '—' }}
                                </td>

                                <td class="px-5 py-3 text-gray-700 whitespace-nowrap">
                                    {{ LocalTime::format($challenge->starts_at) }}
                                    <span class="block text-xs text-gray-500 mt-0.5">to {{ LocalTime::format($challenge->ends_at) }}</span>
                                </td>

                                <td class="px-5 py-3 text-gray-700 whitespace-nowrap tabular-nums">
                                    {{ $challenge->roundCount() }} × {{ $challenge->round_minutes }} min
                                    <span class="block text-xs text-gray-500 mt-0.5">{{ $challenge->attempts_per_round }} {{ Str::plural('attempt', $challenge->attempts_per_round) }} each</span>
                                </td>

                                <td class="px-5 py-3 whitespace-nowrap">
                                    <x-admin.badge :tone="$tones[$challenge->status] ?? 'gray'" dot>
                                        {{ $challenge->statusLabel() }}
                                    </x-admin.badge>

                                    @if ($moment?->isLive())
                                        <span class="block text-xs text-gray-600 mt-1">Round {{ $moment->sequence }} of {{ $moment->rounds }}</span>
                                    @elseif ($moment?->isBefore())
                                        <span class="block text-xs text-gray-600 mt-1">Window not started</span>
                                    @elseif ($moment?->isAfter())
                                        <span class="block text-xs text-amber-700 mt-1">Window over, last round being settled</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-12 text-center">
                                    <x-admin.icon name="gamepad" class="w-10 h-10 mx-auto text-gray-300" />
                                    <p class="text-sm font-semibold text-gray-700 mt-3">
                                        {{ $search !== '' ? 'Nothing matches that search' : 'No ' . strtolower($intro['label']) . ' challenges' }}
                                    </p>
                                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                                        @if ($search !== '')
                                            Try a different name, or clear the search.
                                        @else
                                            A challenge is where the window, the round length, the number of
                                            attempts and the prizes are set. Several can run at the same time.
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-5 py-3.5 border-t border-gray-200">
                @if ($challenges->hasPages())
                    {{ $challenges->links() }}
                @else
                    <p class="text-xs text-gray-500">
                        {{ $challenges->total() }} {{ Str::plural('challenge', $challenges->total()) }}
                    </p>
                @endif
            </div>
        </div>
    </x-admin.settings-shell>
@endsection
