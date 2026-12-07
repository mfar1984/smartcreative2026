@extends('layouts.admin')

@section('title', 'Players')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Players</span>
@endsection

@section('content')
    @php
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
        $input = 'rounded-lg border border-gray-300 px-3.5 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
    @endphp

    <x-admin.settings-shell
        title="Players"
        description="Everybody who has signed in to play, and what staff may do about them."
        :tabs="$tabs"
        :active-tab="$activeTab"
        route="admin.games.players.index">

        @include('admin.game.partials.switch-notice')

        <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
            <x-admin.section-intro
                :title="$intro['title']"
                :description="$intro['description']"
                :icon="$intro['icon']"
                :accent="$intro['accent']"
                class="mb-0" />

            @if ($canExport)
                <a href="{{ route('admin.games.players.export') }}"
                   class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition shrink-0">
                    <x-admin.icon name="clipboard" class="w-4 h-4" />
                    Export CSV
                </a>
            @endif
        </div>

        {{-- ------------------------------------------------------------------
             Booth pass
        ------------------------------------------------------------------- --}}
        @if ($canPass)
            <x-admin.panel title="Booth Pass" icon="bolt">
                <form action="{{ route('admin.games.players.pass') }}" method="POST" class="p-5">
                    @csrf

                    <p class="text-sm text-gray-700 max-w-2xl">
                        For a player whose sign-in e-mail has not arrived. Type the address they
                        tell you and a code is shown on this screen, once, for you to read out.
                        Nothing is e-mailed.
                    </p>

                    <div class="flex flex-wrap items-end gap-3 mt-4">
                        <div class="flex-1 min-w-64 max-w-md">
                            <label for="pass-email" class="block text-sm font-semibold text-gray-700">Player's E-mail Address</label>
                            <input type="email" id="pass-email" name="email" value="{{ old('email') }}" required maxlength="190"
                                   autocomplete="off" autocapitalize="none" spellcheck="false"
                                   @error('email') aria-invalid="true" aria-describedby="pass-email-error" @enderror
                                   class="mt-1.5 w-full {{ $input }} @error('email') border-red-500 @enderror">
                        </div>

                        <button type="submit"
                                class="inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                            Issue A Code
                        </button>
                    </div>

                    @error('email')
                        <p id="pass-email-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror

                    <p class="text-xs text-gray-500 mt-3 max-w-2xl">
                        Read the address back to them first. Whoever holds the code plays as that address,
                        and your name is recorded against every pass you issue.
                    </p>
                </form>
            </x-admin.panel>
        @endif

        {{-- ------------------------------------------------------------------
             The list
        ------------------------------------------------------------------- --}}
        <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <x-admin.filter-bar
                :action="route('admin.games.players.index')"
                :reset="$search !== '' ? route('admin.games.players.index', ['tab' => $activeTab]) : null">

                <input type="hidden" name="tab" value="{{ $activeTab }}">

                <div class="relative flex-1 min-w-56">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true">
                        <x-admin.icon name="search" class="w-4 h-4" />
                    </span>
                    <label for="q" class="sr-only">Search players</label>
                    <input type="search" id="q" name="q" value="{{ $search }}"
                           placeholder="Search by e-mail address or display name..."
                           class="w-full rounded-lg border border-gray-300 pl-9 pr-3 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">
                </div>
            </x-admin.filter-bar>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left">
                        <tr>
                            <th scope="col" class="{{ $head }}">Player</th>
                            <th scope="col" class="{{ $head }}">E-mail Address</th>
                            <th scope="col" class="{{ $head }} text-right">Challenges</th>
                            <th scope="col" class="{{ $head }}">Last Seen</th>
                            <th scope="col" class="{{ $head }}">State</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        @forelse ($players as $player)
                            <tr class="hover:bg-blue-50/40 align-top">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.games.players.show', $player) }}"
                                       class="font-semibold text-blue-600 hover:underline">{{ $player->label() }}</a>
                                    @if ($player->needsName() && ! $player->isAnonymised())
                                        <span class="block text-xs text-gray-500 mt-0.5">No name chosen yet</span>
                                    @endif
                                </td>

                                <td class="px-5 py-3 text-gray-700 break-all">{{ $player->email ?? '—' }}</td>

                                <td class="px-5 py-3 text-right text-gray-900 tabular-nums">{{ $player->enrolments_count }}</td>

                                <td class="px-5 py-3 text-gray-700 whitespace-nowrap">{{ LocalTime::format($player->last_seen_at) }}</td>

                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($player->isAnonymised())
                                        <x-admin.badge tone="gray" dot>Anonymised</x-admin.badge>
                                    @elseif ($player->isBanned())
                                        <x-admin.badge tone="red" dot>Banned</x-admin.badge>
                                    @elseif ($player->is_hidden)
                                        <x-admin.badge tone="amber" dot>Hidden</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="green" dot>Playing</x-admin.badge>
                                    @endif

                                    @if ($player->marketing_consent)
                                        <span class="block text-xs text-gray-500 mt-1">Agreed to marketing</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-12 text-center">
                                    <x-admin.icon name="users" class="w-10 h-10 mx-auto text-gray-300" />
                                    <p class="text-sm font-semibold text-gray-700 mt-3">
                                        {{ $search !== '' ? 'Nobody matches that search' : ($activeTab === 'all' ? 'No players yet' : 'Nobody here') }}
                                    </p>
                                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                                        @if ($search !== '')
                                            Try part of the address, or clear the search.
                                        @elseif ($activeTab === 'all')
                                            Players sign in with a code sent to their e-mail address. They are
                                            listed here from the first time they do.
                                        @else
                                            {{ $intro['description'] }}
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-5 py-3.5 border-t border-gray-200">
                @if ($players->hasPages())
                    {{ $players->links() }}
                @else
                    <p class="text-xs text-gray-500">
                        {{ $players->total() }} {{ Str::plural('player', $players->total()) }}
                    </p>
                @endif
            </div>
        </div>
    </x-admin.settings-shell>
@endsection
