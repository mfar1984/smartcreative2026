@extends('layouts.master')

@section('title', 'Enter Your Code')

@section('content')
    @include('pages.games.partials.hero', [
        'title' => 'Enter Your Code',
        'lead' => $email
            ? 'Six digits, sent to the address below. It can take a minute to arrive; look in the spam folder too.'
            : 'Type the address you gave the staff, and the six digits they read out.',
    ])

    <section class="py-10 md:py-14 bg-gray-50">
        <div class="max-w-md mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices', ['beside' => ['email', 'code']])

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
                <form action="{{ route('games.verify.check') }}" method="POST" novalidate>
                    @csrf

                    @if ($email)
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Sent to</p>
                        <p class="text-base font-semibold text-gray-900 break-all mt-0.5 mb-5">{{ $email }}</p>
                    @else
                        <label for="email" class="block text-sm font-semibold text-gray-700 mb-1.5">E-mail address</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                               autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="190"
                               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                               class="w-full rounded-lg border @error('email') border-red-500 @else border-gray-300 @enderror px-4 py-3 text-base text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">

                        @error('email')
                            <p id="email-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                        @enderror

                        <div class="h-5"></div>
                    @endif

                    <label for="code" class="block text-sm font-semibold text-gray-700 mb-1.5">Six-digit code</label>
                    {{-- one-time-code lets the phone offer the digits straight
                         from the message, without switching apps. --}}
                    <input type="text" id="code" name="code" required @if ($email) autofocus @endif
                           inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="12"
                           placeholder="000000"
                           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror
                           class="w-full rounded-lg border @error('code') border-red-500 @else border-gray-300 @enderror px-4 py-3 text-2xl font-bold tracking-[0.4em] text-center text-gray-900 placeholder-gray-300 tabular-nums focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">

                    @error('code')
                        <p id="code-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror

                    <button type="submit"
                            class="w-full mt-5 rounded-lg bg-blue-600 px-5 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                        Sign In
                    </button>
                </form>
            </div>

            @if ($email)
                <div class="mt-6 text-center">
                    <form action="{{ route('games.join.send') }}" method="POST" class="inline">
                        @csrf
                        <input type="hidden" name="email" value="{{ $email }}">
                        <button type="submit" class="text-sm font-semibold text-blue-600 hover:underline">Send another code</button>
                    </form>

                    @if ($retryAt)
                        {{-- Counted on the server's clock, like everything else
                             in this module: the phone's own may be minutes out. --}}
                        <p class="text-xs text-gray-500 mt-1"
                           data-resend="{{ $retryAt->getTimestamp() }}" data-now="{{ now()->getTimestamp() }}">
                            Another can be sent in {{ max(1, (int) ceil(now()->diffInSeconds($retryAt, true))) }} seconds.
                        </p>
                    @endif

                    <p class="text-sm text-gray-600 mt-4">
                        Wrong address?
                        <a href="{{ route('games.join') }}" class="font-semibold text-blue-600 hover:underline">Start again</a>
                    </p>
                </div>
            @else
                <p class="text-sm text-gray-600 text-center mt-6">
                    No code from the staff?
                    <a href="{{ route('games.join') }}" class="font-semibold text-blue-600 hover:underline">Have one e-mailed to you</a>
                </p>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        (() => {
            const line = document.querySelector('[data-resend]');

            if (! line) {
                return;
            }

            // Seconds left by the server's reckoning when the page was made,
            // counted down by how long the page has been open since.
            const left = Number(line.dataset.resend) - Number(line.dataset.now);
            const opened = performance.now();

            const tick = () => {
                const seconds = Math.ceil(left - (performance.now() - opened) / 1000);

                if (seconds <= 0) {
                    line.textContent = 'Another code can be sent now.';

                    return;
                }

                line.textContent = `Another can be sent in ${seconds} second${seconds === 1 ? '' : 's'}.`;
                setTimeout(tick, 500);
            };

            tick();
        })();
    </script>
@endpush
