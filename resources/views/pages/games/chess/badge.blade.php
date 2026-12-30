{{--
    A place as a metal badge: gold for 1st, silver for 2nd, bronze for 3rd, blue
    steel from 4th on.

    @param int    $place
    @param string $size   Tailwind size classes, e.g. "w-10 h-10 text-base"
--}}
@php
    $metal = match (true) {
        $place === 1 => 'from-yellow-100 via-amber-400 to-amber-700 text-amber-950 ring-amber-300/70 shadow-amber-500/40',
        $place === 2 => 'from-white via-slate-300 to-slate-500 text-slate-900 ring-slate-200/70 shadow-slate-400/40',
        $place === 3 => 'from-orange-200 via-orange-500 to-orange-900 text-orange-950 ring-orange-300/60 shadow-orange-600/40',
        default => 'from-sky-200 via-blue-500 to-blue-900 text-white ring-sky-300/50 shadow-blue-600/40',
    };
    $suffix = match (true) {
        $place % 100 >= 11 && $place % 100 <= 13 => 'th',
        $place % 10 === 1 => 'st',
        $place % 10 === 2 => 'nd',
        $place % 10 === 3 => 'rd',
        default => 'th',
    };
@endphp
<span class="inline-flex items-center justify-center rounded-full bg-gradient-to-br {{ $metal }} ring-2 shadow-lg font-black leading-none shrink-0 {{ $size ?? 'w-10 h-10 text-sm' }}"
      aria-label="{{ $place }}{{ $suffix }} place">{{ $place }}<sup class="text-[0.55em] font-bold -ml-px">{{ $suffix }}</sup></span>
