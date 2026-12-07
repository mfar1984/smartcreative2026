@extends('layouts.admin')

@section('title', 'Game Catalogue')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Catalogue</span>
@endsection

@section('content')
    @php
        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
    @endphp

    <x-admin.settings-shell
        title="Game Catalogue"
        description="The games a challenge can be built from. Try any of them here without anything being recorded.">

        @include('admin.game.partials.switch-notice')

        <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left">
                        <tr>
                            <th scope="col" class="{{ $head }}">Game</th>
                            <th scope="col" class="{{ $head }}">Decided By</th>
                            <th scope="col" class="{{ $head }}">Status</th>
                            <th scope="col" class="{{ $head }} text-right">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        @forelse ($games as $game)
                            <tr class="align-top">
                                <td class="px-5 py-4">
                                    <span class="font-semibold text-gray-900">{{ $game->name }}</span>
                                    <code class="ml-1.5 rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs text-gray-600">{{ $game->slug }}</code>
                                    @if ($game->description)
                                        <span class="block text-xs text-gray-500 mt-1 max-w-md">{{ $game->description }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-gray-700 whitespace-nowrap">{{ $game->resultKindLabel() }}</td>

                                <td class="px-5 py-4 whitespace-nowrap">
                                    @if (! $runnable[$game->id])
                                        {{-- A row with nothing to run it. Said here so it is
                                             found on this screen and not by a player. --}}
                                        <x-admin.badge tone="red" :dot="true">Not installed</x-admin.badge>
                                        <span class="block text-xs text-gray-500 mt-1">No class in config/games.php</span>
                                    @elseif ($game->is_active)
                                        <x-admin.badge tone="green" :dot="true">Active</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="gray" :dot="true">Switched off</x-admin.badge>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @if ($runnable[$game->id])
                                            {{-- A new tab: the game takes the whole screen and
                                                 has no way back to the admin of its own. --}}
                                            <a href="{{ route('admin.games.catalogue.test', $game) }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-1.5 rounded-lg border border-blue-600 bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                                                <x-admin.icon name="gamepad" class="w-4 h-4" />
                                                Test Drive
                                            </a>
                                        @endif

                                        @if ($canUpdate)
                                            <form action="{{ route('admin.games.catalogue.update', $game) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="is_active" value="{{ $game->is_active ? 0 : 1 }}">
                                                <button type="submit"
                                                        class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                                                    {{ $game->is_active ? 'Switch Off' : 'Switch On' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-12 text-center">
                                    <x-admin.icon name="gamepad" class="w-10 h-10 mx-auto text-gray-300" />
                                    <p class="text-sm font-semibold text-gray-700 mt-3">The catalogue is empty</p>
                                    <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                                        The games that ship with the system are added by a seeder, and it has
                                        not been run on this site yet:
                                    </p>
                                    <code class="inline-block mt-3 rounded bg-gray-100 px-2.5 py-1.5 font-mono text-xs text-gray-800">php artisan db:seed --class=GameCatalogueSeeder --force</code>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <p class="text-xs text-gray-500 mt-4 max-w-2xl">
            Switching a game off takes it out of the list a new challenge chooses from.
            A test drive records nothing: no attempt, no result, no place on any board.
            Games are added by a release of the system, not from this screen.
        </p>

        @if (auth()->user()?->hasPermission('games.pictures.view'))
            <p class="text-xs text-gray-500 mt-2 max-w-2xl">
                The puzzle's pictures are uploaded on the challenge form. To rename, retire or delete one, open the
                <a href="{{ route('admin.games.pictures.index') }}" class="font-semibold text-blue-700 underline hover:text-blue-900">picture library</a>.
            </p>
        @endif
    </x-admin.settings-shell>
@endsection
