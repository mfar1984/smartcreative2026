@extends('layouts.admin')

@section('title', 'Booth Pass')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.players.index') }}" class="hover:text-gray-700 transition">Players</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Booth Pass</span>
@endsection

@section('content')
    @php use App\Support\LocalTime; @endphp

    <x-admin.page-card
        title="Booth Pass"
        description="Read this code out to the player. It is shown this once."
        :back="route('admin.games.players.index')">

        @include('admin.game.partials.switch-notice')

        <x-admin.panel title="The Code" icon="bolt">
            <div class="p-6 text-center">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">For</p>
                <p class="text-base font-semibold text-gray-900 break-all mt-0.5">{{ $email }}</p>

                {{-- Spaced in threes so it can be read out and heard correctly
                     over a hall's noise. The player may type it with or
                     without the gap. --}}
                <p class="text-5xl sm:text-6xl font-bold text-gray-900 tabular-nums tracking-widest mt-6" aria-label="{{ implode(' ', str_split($digits)) }}">
                    {{ substr($digits, 0, 3) }}&nbsp;{{ substr($digits, 3) }}
                </p>

                <p class="text-sm text-gray-600 mt-5">
                    Works once, for {{ $minutes }} minutes: until {{ LocalTime::format($expiresAt, LocalTime::timeFormat()) }}.
                </p>

                @unless ($known)
                    <p class="text-xs text-gray-500 mt-1">Nobody has played under this address before. They will be asked to choose a name.</p>
                @endunless
            </div>
        </x-admin.panel>

        <x-admin.panel title="On The Player's Phone" icon="clipboard">
            <ol class="list-decimal pl-9 pr-5 py-5 space-y-2 text-sm text-gray-800">
                <li>Open the games page and tap <strong>Join In</strong>.</li>
                <li>Under the form, tap <strong>Enter it here</strong>, beside "Given a code by the staff at the booth?".</li>
                <li>Type the same e-mail address, then this code, and tap <strong>Sign In</strong>.</li>
            </ol>

            <p class="px-5 pb-5 text-xs text-gray-500 max-w-2xl">
                If they tap <strong>Send Me A Code</strong> instead, this pass stops working and an e-mail is sent in its place.
                Leaving or reloading this page does not show the code again; issue another if it is lost.
            </p>
        </x-admin.panel>

        <div class="mt-5">
            <a href="{{ route('admin.games.players.index') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                Done
            </a>
        </div>
    </x-admin.page-card>
@endsection
