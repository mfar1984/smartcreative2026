@extends('layouts.admin')

@section('title', 'Quiz Sessions')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Quiz</span>
@endsection

@section('content')
    @php use App\Models\QuizSession; @endphp

    @include('admin.game.partials.switch-notice')

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <x-admin.page-card
        title="Quiz Sessions"
        description="A live quiz on the big screen. Players scan a QR code and answer from their phones."
        :flush="true">

        <x-slot:actions>
            <a href="{{ route('admin.games.quiz.sets.index') }}"
               class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                Question Bank
            </a>

            @if ($canCreate)
                <a href="{{ route('admin.games.quiz.create') }}"
                   class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition">
                    New Session
                </a>
            @endif
        </x-slot:actions>

        <div class="overflow-x-auto border-t border-gray-200">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-6 py-3 text-left font-semibold">Session</th>
                        <th class="px-6 py-3 text-left font-semibold">Questions</th>
                        <th class="px-6 py-3 text-left font-semibold">Code</th>
                        <th class="px-6 py-3 text-left font-semibold">Players</th>
                        <th class="px-6 py-3 text-left font-semibold">Where it is</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($sessions as $session)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3.5">
                                <a href="{{ route('admin.games.quiz.show', $session) }}" class="font-semibold text-blue-700 hover:underline">{{ $session->name }}</a>
                                <span class="block text-xs text-gray-500">{{ QuizSession::JOIN_MODES[$session->join_mode][0] ?? '' }}</span>
                            </td>
                            <td class="px-6 py-3.5 text-gray-700">
                                {{ $session->set?->name ?? 'Set deleted' }}
                                @if ($session->questionCount() > 0)
                                    <span class="block text-xs text-gray-500">{{ $session->questionCount() }} questions</span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-700">{{ $session->spacedCode() }}</td>
                            <td class="px-6 py-3.5 text-gray-700 tabular-nums">{{ $session->active_players_count }} of {{ $session->max_players }}</td>
                            <td class="px-6 py-3.5">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold
                                    {{ $session->status === QuizSession::PLAYING ? 'bg-green-100 text-green-800' : ($session->status === QuizSession::LOBBY ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700') }}">
                                    {{ $session->stageText() }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-500">
                                No quiz session yet. Make a set of questions in the Question Bank first@if ($canCreate), then press New Session@endif.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sessions->hasPages())
            <div class="px-6 py-4 border-t border-gray-200">{{ $sessions->links() }}</div>
        @endif
    </x-admin.page-card>
@endsection
