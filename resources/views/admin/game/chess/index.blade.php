@extends('layouts.admin')

@section('title', 'Chess Tournaments')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Chess</span>
@endsection

@section('content')
    @php use App\Models\ChessTournament; @endphp

    @include('admin.game.partials.switch-notice')

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <x-admin.page-card
        title="Chess Tournaments"
        description="Player against player: a league, a bracket, or a league followed by Upper and Lower brackets. Chess against the computer is a game on a challenge."
        :flush="true">

        @if ($canCreate)
            <x-slot:actions>
                <a href="{{ route('admin.games.chess.create') }}"
                   class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition">
                    New Tournament
                </a>
            </x-slot:actions>
        @endif

        <div class="overflow-x-auto border-t border-gray-200">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-6 py-3 text-left font-semibold">Tournament</th>
                        <th class="px-6 py-3 text-left font-semibold">Format</th>
                        <th class="px-6 py-3 text-left font-semibold">Time</th>
                        <th class="px-6 py-3 text-left font-semibold">Players</th>
                        <th class="px-6 py-3 text-left font-semibold">Where it is</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($tournaments as $tournament)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3.5">
                                <a href="{{ route('admin.games.chess.show', $tournament) }}" class="font-semibold text-blue-700 hover:underline">{{ $tournament->name }}</a>
                                <span class="block text-xs text-gray-500">/games/chess/{{ $tournament->slug }}</span>
                            </td>
                            <td class="px-6 py-3.5 text-gray-700">{{ ChessTournament::FORMATS[$tournament->format] ?? $tournament->format }}</td>
                            <td class="px-6 py-3.5 text-gray-700">{{ $tournament->timeText() }}</td>
                            <td class="px-6 py-3.5 text-gray-700">{{ $tournament->entries_count }} of {{ $tournament->max_players }}</td>
                            <td class="px-6 py-3.5">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold
                                    {{ $tournament->isRunning() ? 'bg-green-100 text-green-800' : ($tournament->status === ChessTournament::REGISTRATION ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700') }}">
                                    {{ $tournament->stageText() }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-500">
                                No tournament yet.
                                @if ($canCreate) Press New Tournament to set the first one up. @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($tournaments->hasPages())
            <div class="px-6 py-4 border-t border-gray-200">{{ $tournaments->links() }}</div>
        @endif
    </x-admin.page-card>
@endsection
