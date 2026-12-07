@extends('layouts.master')

@section('title', 'Join In')

@section('content')
    @include('pages.games.partials.hero', [
        'title' => 'Join In',
        'lead' => 'Your e-mail address is all it takes. We send a six-digit code to it, you type the code, and you are playing.',
    ])

    <section class="py-10 md:py-14 bg-gray-50">
        <div class="max-w-md mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices', ['beside' => ['email']])

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
                <form action="{{ route('games.join.send') }}" method="POST" novalidate>
                    @csrf

                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-1.5">E-mail address</label>
                    <input type="email" id="email" name="email" value="{{ $email }}" required autofocus
                           autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="190"
                           placeholder="you@example.com"
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                           class="w-full rounded-lg border @error('email') border-red-500 @else border-gray-300 @enderror px-4 py-3 text-base text-gray-900 placeholder-gray-400 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">

                    @error('email')
                        <p id="email-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror

                    <button type="submit"
                            class="w-full mt-5 rounded-lg bg-blue-600 px-5 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                        Send Me A Code
                    </button>
                </form>

                <p class="text-xs text-gray-500 mt-4 leading-relaxed">
                    No password to remember. This phone stays signed in for 30 days, so the
                    next round does not need another code. How your address is used is in the
                    <a href="{{ route('legal.privacy') }}" class="font-semibold text-blue-600 hover:underline">Privacy Policy</a>.
                </p>
            </div>

            {{-- A booth pass: staff read a code out, so no e-mail is asked for
                 and the next screen takes the address and the code together. --}}
            <p class="text-sm text-gray-600 text-center mt-6">
                Given a code by the staff at the booth?
                <a href="{{ route('games.verify', ['pass' => 1]) }}" class="font-semibold text-blue-600 hover:underline">Enter it here</a>
            </p>
        </div>
    </section>
@endsection
