@extends('layouts.master')

@section('title', 'Smart Quiz')

@section('content')
    @include('pages.games.partials.hero', [
        'kicker' => 'Games',
        'title' => 'Smart Quiz',
        'lead' => 'A live quiz on the big screen. Scan its QR code, or type the six-digit code shown under it.',
    ])

    <section class="py-10 md:py-14 bg-slate-950 text-slate-100">
        <div class="max-w-md mx-auto px-4 sm:px-6">
            <form action="{{ route('games.quiz') }}" method="GET" class="rounded-2xl border border-slate-700/80 bg-slate-900/80 p-6 shadow-lg shadow-black/30">
                <label for="code" class="block text-xs font-bold uppercase tracking-widest text-amber-300/90">Quiz code</label>
                <input type="text" id="code" name="code" inputmode="numeric" autocomplete="off" maxlength="7" required autofocus
                       value="{{ request('code') }}" placeholder="482 913"
                       class="mt-3 w-full rounded-xl border border-slate-600 bg-slate-950 px-4 py-3.5 text-center text-2xl font-bold tracking-[0.3em] text-white placeholder:text-slate-600 focus:outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-400/40">

                @if ($tried)
                    <p role="alert" class="mt-3 text-sm text-red-300">No quiz is open with that code. Check the big screen and try again.</p>
                @endif

                <button type="submit" class="mt-4 w-full rounded-xl bg-amber-400 px-5 py-3.5 text-base font-bold text-slate-950 hover:bg-amber-300 focus:outline-none focus:ring-2 focus:ring-amber-400/50 transition">Join</button>
            </form>

            @if ($open->isNotEmpty())
                <h2 class="text-xs font-bold uppercase tracking-widest text-amber-300/90 mt-10 mb-3">Open now</h2>

                <div class="space-y-3">
                    @foreach ($open as $session)
                        <a href="{{ route('games.quiz.play', ['code' => $session->code]) }}"
                           class="flex items-center justify-between gap-4 rounded-2xl border border-slate-700/80 bg-slate-900/80 p-5 hover:border-amber-400/70 transition">
                            <span class="min-w-0 text-base font-bold text-white break-words">{{ $session->name }}</span>
                            <span class="shrink-0 rounded-full bg-amber-400 px-3 py-1 text-xs font-bold text-slate-950">Join</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
