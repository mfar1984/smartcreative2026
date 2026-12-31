@extends('layouts.admin')

@section('title', 'Question Bank')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.quiz.index') }}" class="hover:text-gray-700 transition">Quiz</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Question Bank</span>
@endsection

@section('content')
    @php
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
    @endphp

    @include('admin.game.partials.switch-notice')

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <x-admin.page-card
        title="Question Bank"
        description="Sets of questions. A quiz session plays one set."
        :back="route('admin.games.quiz.index')">

        @if ($errors->any())
            <div role="alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-5">
                @foreach ($errors->all() as $message)
                    <p class="text-sm text-red-800">{{ $message }}</p>
                @endforeach
            </div>
        @endif

        @if ($canCreate)
            <x-admin.panel title="New Set" icon="plus">
                <form action="{{ route('admin.games.quiz.sets.store') }}" method="POST">
                    @csrf
                    <x-admin.field-row label="Name" help="What the set is about, or the event it is for." for="name" :required="true">
                        <div class="flex flex-wrap items-center gap-3">
                            <input type="text" id="name" name="name" required maxlength="120" value="{{ old('name') }}" class="{{ $input }} max-w-md" placeholder="e.g. SmartCreative General Quiz">
                            <button type="submit" class="inline-flex items-center rounded-lg border border-blue-600 bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">Make The Set</button>
                        </div>
                    </x-admin.field-row>
                </form>
            </x-admin.panel>
        @endif

        <x-admin.panel title="Sets" icon="clipboard" :flush="true">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Set</th>
                            <th class="px-5 py-3 text-left font-semibold">Questions</th>
                            <th class="px-5 py-3 text-left font-semibold">Sessions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($sets as $set)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('admin.games.quiz.sets.show', $set) }}" class="font-semibold text-blue-700 hover:underline">{{ $set->name }}</a>
                                </td>
                                <td class="px-5 py-3.5 text-gray-700 tabular-nums">{{ $set->questions_count }}</td>
                                <td class="px-5 py-3.5 text-gray-700 tabular-nums">{{ $set->sessions_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-5 py-10 text-center text-gray-500">No set yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.panel>
    </x-admin.page-card>
@endsection
