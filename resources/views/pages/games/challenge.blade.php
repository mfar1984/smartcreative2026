@extends('layouts.master')

@section('title', $challenge->name)

@section('content')
    @php
        $games = $challenge->games->pluck('name')->implode(', ');
        $headline = $board['headline'];
        $countdown = $board['countdown'];

        // The time left as the page is sent. The script takes it over at once
        // and counts on the server's clock; this is what is there before it does.
        $left = $countdown === null ? 0 : max(0, intdiv($countdown['to'] - $board['server_now'] + 999, 1000));
        $leftText = $left >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($left, 3600), intdiv($left % 3600, 60), $left % 60)
            : sprintf('%d:%02d', intdiv($left, 60), $left % 60);
    @endphp

    @include('pages.games.partials.hero', [
        'kicker' => $challenge->event?->title ?? 'Games',
        'title' => $challenge->name,
        'lead' => $games !== ''
            ? sprintf('%s. %d %s in every round of %d minutes.', $games, $challenge->attempts_per_round, Str::plural('attempt', $challenge->attempts_per_round), $challenge->round_minutes)
            : null,
    ])

    {{--
        One element around the whole page for the board script: it says where
        the feed is, and whose line to mark. Everything marked data-b inside it
        is kept fresh without the page being loaded again.

        On a phone the order is: the clock, joining and playing, the boards, the
        rules. On a wide screen the boards stand beside the rest.
    --}}
    <section class="py-10 md:py-14 bg-gray-50">
        <div data-games-board data-url="{{ $feed }}" @if ($joined) data-me="{{ $player->display_name }}" @endif
             class="max-w-2xl lg:max-w-6xl mx-auto px-4 sm:px-6 lg:grid lg:grid-cols-5 lg:grid-rows-[auto_1fr] lg:gap-x-6 lg:items-start">

          <div class="lg:col-span-2 lg:col-start-1 lg:row-start-1">
            @include('pages.games.partials.notices', ['beside' => ['accept', 'join_code']])

            {{-- ----------------------------------------------------------
                 Where the clock stands
            ----------------------------------------------------------- --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p data-b="kicker" data-tone="{{ $headline['tone'] }}"
                           class="text-xs font-bold uppercase tracking-wide
                                  data-[tone=green]:text-green-700 data-[tone=blue]:text-blue-700
                                  data-[tone=amber]:text-amber-700 data-[tone=gray]:text-gray-500">{{ $headline['kicker'] }}</p>
                        <p data-b="title" class="text-lg font-bold text-gray-900 mt-1">{{ $headline['title'] }}</p>
                        <p data-b="detail" class="text-sm text-gray-600 mt-1">{{ $headline['detail'] }}</p>
                    </div>

                    {{-- Counted on the server's clock, so a phone whose own
                         clock is wrong shows the same time left as the screen
                         at the booth. --}}
                    <div data-b="countdown-box" @if ($countdown === null) hidden @endif class="shrink-0 text-right">
                        <p data-b="countdown" role="timer" aria-live="off"
                           class="text-3xl font-bold tabular-nums leading-none text-gray-900 data-[urgent]:text-red-600">{{ $leftText }}</p>
                        <p data-b="countdown-label" class="text-xs text-gray-500 mt-1.5">{{ $countdown['label'] ?? '' }}</p>
                    </div>
                </div>

                {{-- What is below this card was written for one round. When
                     the round changes it is out of date, and says so. --}}
                <p data-b="stale" hidden role="status" class="mt-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    Things have moved on since this page was opened.
                    <a href="{{ route('games.challenge', $challenge) }}" class="font-semibold underline">Refresh</a>
                    to see what you can do now.
                </p>
            </div>

            {{-- ----------------------------------------------------------
                 Being in it
            ----------------------------------------------------------- --}}
            @unless ($challenge->isClosed())
                <div id="join" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 mt-6">
                    @if ($joined)
                        <p class="text-xs font-bold uppercase tracking-wide text-green-700">You are in</p>
                        <p class="text-lg font-bold text-gray-900 mt-1">Playing as {{ $player->display_name }}</p>
                        <p class="text-sm text-gray-600 mt-1">
                            You have accepted the rules below.
                            <a href="{{ route('games.me') }}" class="font-semibold text-blue-600 hover:underline">Change your name</a>
                        </p>

                        {{-- One row per game: play it, or the reason it cannot
                             be played this minute. The page only reports; the
                             server decides again when Play is pressed. --}}
                        @foreach ($plays as $play)
                            <div class="mt-5 pt-5 border-t border-gray-200">
                                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                                    <div class="min-w-0">
                                        <p class="text-base font-bold text-gray-900">{{ $play['game']->name }}</p>
                                        @if ($play['left'] !== null)
                                            <p class="text-sm text-gray-600 mt-0.5">
                                                {{ $play['left'] }} of {{ $challenge->attempts_per_round }}
                                                {{ Str::plural('run', $challenge->attempts_per_round) }} left in this round
                                            </p>
                                        @endif
                                    </div>

                                    @if ($play['refusal'] === null)
                                        <a href="{{ route('games.play', [$challenge, $play['game']]) }}"
                                           class="inline-flex items-center justify-center w-full sm:w-auto rounded-lg bg-blue-600 px-6 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                                            Play
                                        </a>
                                    @endif
                                </div>

                                @if ($play['refusal'] !== null)
                                    <p class="text-sm text-gray-700 mt-2">{{ $play['refusal'] }}</p>
                                @else
                                    <p class="text-xs text-gray-500 mt-2">
                                        Opening the game uses nothing. A run is used when you press Start, and it cannot be paused.
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    @elseif ($player === null)
                        <p class="text-lg font-bold text-gray-900">Want a go?</p>
                        <p class="text-sm text-gray-600 mt-1">
                            Sign in with your e-mail address. It takes a minute, and there is no password.
                        </p>

                        <a href="{{ route('games.join', ['challenge' => $challenge->slug]) }}"
                           class="inline-flex items-center justify-center w-full sm:w-auto mt-5 rounded-lg bg-blue-600 px-6 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                            Join In
                        </a>
                    @else
                        <p class="text-lg font-bold text-gray-900">Join as {{ $player->display_name }}</p>
                        <p class="text-sm text-gray-600 mt-1">Read the rules below, then tick the box.</p>

                        <form action="{{ route('games.enrol', $challenge) }}" method="POST" class="mt-5" novalidate>
                            @csrf

                            {{-- Asked for only when the QR link did not bring it. --}}
                            @unless ($hasJoinCode)
                                <label for="join_code" class="block text-sm font-semibold text-gray-700 mb-1.5">Join code</label>
                                <input type="text" id="join_code" name="join_code" value="{{ old('join_code') }}" maxlength="40"
                                       autocomplete="off" autocapitalize="characters" spellcheck="false"
                                       aria-describedby="join_code-help @error('join_code') join_code-error @enderror"
                                       @error('join_code') aria-invalid="true" @enderror
                                       class="w-full rounded-lg border @error('join_code') border-red-500 @else border-gray-300 @enderror px-4 py-3 text-base font-mono text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">

                                @error('join_code')
                                    <p id="join_code-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                                @enderror

                                <p id="join_code-help" class="text-xs text-gray-500 mt-2 mb-5">
                                    This challenge is for people at the event. The code is on the poster at
                                    the booth; scanning its QR code fills this in for you.
                                </p>
                            @endunless

                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="accept" value="1" @checked(old('accept')) required
                                       @error('accept') aria-invalid="true" aria-describedby="accept-error" @enderror
                                       class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                <span class="text-sm text-gray-800">
                                    I accept the rules of this challenge, and I have read the
                                    <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Privacy Policy</a>.
                                </span>
                            </label>

                            @error('accept')
                                <p id="accept-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                            @enderror

                            {{-- Its own box, and never ticked for them. Not shown
                                 to somebody who has already said yes. --}}
                            @unless ($player->marketing_consent)
                                <label class="flex items-start gap-3 cursor-pointer mt-4">
                                    <input type="checkbox" name="marketing" value="1" @checked(old('marketing'))
                                           class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                    <span class="text-sm text-gray-800">
                                        Tell me about future events and offers by e-mail.
                                        <span class="block text-xs text-gray-500 mt-0.5">Optional. You can play without it, and stop it at any time.</span>
                                    </span>
                                </label>
                            @endunless

                            <button type="submit"
                                    class="w-full sm:w-auto mt-6 rounded-lg bg-blue-600 px-6 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                                Join The Challenge
                            </button>
                        </form>
                    @endif
                </div>
            @endunless

          </div>

          {{-- ----------------------------------------------------------
               The boards
          ----------------------------------------------------------- --}}
          <div class="mt-6 lg:mt-0 lg:col-span-3 lg:col-start-3 lg:row-start-1 lg:row-span-2">
            @include('pages.games.partials.boards')
          </div>

          <div class="lg:col-span-2 lg:col-start-1 lg:row-start-2">
            {{-- ----------------------------------------------------------
                 The rules
            ----------------------------------------------------------- --}}
            @if (filled($challenge->rules))
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm mt-6 overflow-hidden">
                    <h2 class="px-6 py-4 text-xs font-bold uppercase tracking-wide text-gray-600 border-b border-gray-200 bg-gray-50">Rules</h2>
                    <div class="px-6 py-5 text-sm text-gray-800 leading-relaxed">{!! nl2br(e($challenge->rules)) !!}</div>
                </div>
            @endif

            @if ($player)
                <p class="text-xs text-gray-500 text-center mt-6">
                    Signed in as <a href="{{ route('games.me') }}" class="font-semibold text-gray-700 hover:underline">{{ $player->label() }}</a>
                </p>
            @endif
          </div>
        </div>
    </section>
@endsection

@push('scripts')
    @vite('resources/js/games/board/main.js')
@endpush
