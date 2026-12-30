@extends('layouts.master')

@section('title', 'Choose Your Icon')

@section('content')
    @php use App\Models\GamePlayer; @endphp

    @include('pages.games.partials.hero', [
        'kicker' => 'Open Play',
        'title' => 'Choose Your Icon',
        'lead' => 'This is the picture beside your name wherever you play. You can change it whenever you like.',
    ])

    <section class="py-8 md:py-12 bg-slate-950 text-slate-100">
        <div class="max-w-xl mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices')

            <form action="{{ route('games.open.icon.save') }}" method="POST"
                  class="rounded-2xl border border-slate-700/80 bg-slate-900/80 shadow-lg shadow-black/30 p-5 sm:p-7">
                @csrf
                @method('PUT')

                <fieldset>
                    <legend class="sr-only">Icon</legend>

                    <div class="grid grid-cols-4 gap-3 sm:gap-4">
                        @foreach (GamePlayer::ICONS as $number => $name)
                            <label class="group relative cursor-pointer" title="{{ $name }}">
                                <input type="radio" name="icon" value="{{ $number }}" class="peer sr-only"
                                       @checked((int) old('icon', $player->icon ?? 1) === $number)>
                                <img src="{{ asset(GamePlayer::iconPath($number)) }}" alt="{{ $name }}" width="160" height="160" loading="lazy"
                                     class="w-full aspect-square rounded-full ring-2 ring-transparent opacity-80 transition
                                            group-hover:opacity-100 peer-checked:opacity-100 peer-checked:ring-4 peer-checked:ring-amber-400
                                            peer-focus-visible:ring-4 peer-focus-visible:ring-sky-400">
                                <span class="block text-center text-[11px] leading-tight text-slate-400 mt-1.5 peer-checked:text-amber-300 peer-checked:font-bold">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <button type="submit"
                        class="w-full mt-7 rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-base font-bold text-slate-950 shadow-md shadow-amber-900/40 hover:from-amber-200 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300/60 transition">
                    {{ $player->icon === null ? 'Use This Icon' : 'Save Icon' }}
                </button>
            </form>
        </div>
    </section>
@endsection
