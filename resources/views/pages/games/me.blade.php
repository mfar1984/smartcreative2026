@extends('layouts.master')

@section('title', $firstTime ? 'Choose Your Name' : 'Your Player')

@section('content')
    @php
        use App\Models\GamePlayer;
        use App\Support\LocalTime;
    @endphp

    @include('pages.games.partials.hero', [
        'title' => $firstTime ? 'Choose Your Name' : $player->display_name,
        'lead' => $firstTime
            ? 'One more thing before you play. This is the name on the leaderboard, where everybody at the event can see it.'
            : 'The name you play under, and the challenges you have joined.',
    ])

    <section class="py-10 md:py-14 bg-gray-50">
        <div class="max-w-md mx-auto px-4 sm:px-6">
            @include('pages.games.partials.notices', ['beside' => ['display_name']])

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
                <form action="{{ route('games.me.update') }}" method="POST" novalidate>
                    @csrf
                    @method('PUT')

                    <label for="display_name" class="block text-sm font-semibold text-gray-700 mb-1.5">Display name</label>
                    <input type="text" id="display_name" name="display_name"
                           value="{{ old('display_name', $player->display_name) }}" required
                           @if ($firstTime) autofocus @endif
                           minlength="{{ GamePlayer::NAME_MIN }}" maxlength="{{ GamePlayer::NAME_MAX }}"
                           autocomplete="nickname" autocapitalize="words" spellcheck="false"
                           aria-describedby="display_name-help @error('display_name') display_name-error @enderror"
                           @error('display_name') aria-invalid="true" @enderror
                           class="w-full rounded-lg border @error('display_name') border-red-500 @else border-gray-300 @enderror px-4 py-3 text-base text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition">

                    @error('display_name')
                        <p id="display_name-error" class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror

                    <p id="display_name-help" class="text-xs text-gray-500 mt-2 leading-relaxed">
                        {{ GamePlayer::NAME_MIN }} to {{ GamePlayer::NAME_MAX }} characters. Letters and numbers, with
                        spaces, dots, hyphens or underscores between them. It is public, so not your
                        e-mail address; staff may change a name that is not fit for a screen.
                    </p>

                    <button type="submit"
                            class="w-full mt-5 rounded-lg bg-blue-600 px-5 py-3 text-base font-semibold text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 transition">
                        {{ $firstTime ? ($onward ? 'Save And Continue' : 'Save My Name') : 'Change Name' }}
                    </button>
                </form>
            </div>

            @unless ($firstTime)
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm mt-6 overflow-hidden">
                    <h2 class="px-6 py-4 text-xs font-bold uppercase tracking-wide text-gray-600 border-b border-gray-200 bg-gray-50">
                        Challenges You Have Joined
                    </h2>

                    @forelse ($challenges as $challenge)
                        <a href="{{ route('games.challenge', $challenge) }}"
                           class="flex items-center justify-between gap-3 px-6 py-4 border-b border-gray-100 last:border-b-0 hover:bg-blue-50/50 transition">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900 truncate">{{ $challenge->name }}</span>
                                <span class="block text-xs text-gray-500 mt-0.5">{{ LocalTime::format($challenge->starts_at) }}</span>
                            </span>
                            <span class="shrink-0 text-xs font-semibold {{ $challenge->isClosed() ? 'text-gray-500' : 'text-green-700' }}">
                                {{ $challenge->isClosed() ? 'Finished' : 'Open' }}
                            </span>
                        </a>
                    @empty
                        <p class="px-6 py-6 text-sm text-gray-600">
                            None yet. Scan the QR code at a booth, or pick a challenge from the
                            <a href="{{ route('games') }}" class="font-semibold text-blue-600 hover:underline">games page</a>.
                        </p>
                    @endforelse
                </div>
            @endunless

            <div class="mt-6 text-center">
                <p class="text-xs text-gray-500 break-all">Signed in as {{ $player->email }}</p>

                <form action="{{ route('games.logout') }}" method="POST" class="mt-2">
                    @csrf
                    <button type="submit" class="text-sm font-semibold text-gray-600 hover:text-gray-900 hover:underline">
                        Sign out on this device
                    </button>
                </form>
            </div>
        </div>
    </section>
@endsection
