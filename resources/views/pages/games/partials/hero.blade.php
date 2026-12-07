{{--
    The dark band at the top of every games page.

    The hero-section class stays because the main header measures this
    element's height to decide when to switch to its scrolled state.

    $kicker, $title, and optionally $lead.
--}}
<section class="hero-section relative bg-gradient-to-br from-slate-900 via-blue-950 to-slate-900 text-white pt-28 pb-10 md:pt-32 md:pb-12 overflow-hidden">
    <div class="absolute -top-28 -right-20 w-[24rem] h-[24rem] rounded-full bg-amber-500/15 blur-3xl" aria-hidden="true"></div>

    <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <a href="{{ route('games') }}"
           class="inline-flex items-center gap-2 rounded-full bg-amber-500/15 border border-amber-400/40 px-3.5 py-1.5 text-xs font-bold uppercase tracking-widest text-amber-300 hover:bg-amber-500/25 transition">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h10a5 5 0 015 5v1.5a3.5 3.5 0 01-6.3 2.1L14.5 14h-5l-1.2 1.6A3.5 3.5 0 012 13.5V12a5 5 0 015-5z"/>
            </svg>
            {{ $kicker ?? 'Games' }}
        </a>

        <h1 class="text-2xl md:text-4xl font-bold leading-tight uppercase mt-4 break-words">{{ $title }}</h1>

        <div class="w-24 h-1 bg-amber-500 mt-4 rounded-full"></div>

        @isset($lead)
            <p class="text-sm md:text-base text-gray-300 mt-4 max-w-2xl">{{ $lead }}</p>
        @endisset
    </div>
</section>
