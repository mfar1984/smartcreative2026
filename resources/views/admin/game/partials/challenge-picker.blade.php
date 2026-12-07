{{--
    Which challenge is on screen, and a picker to change it.

    Drawn at the top of the Leaderboard and Winners screens in every state, so
    it is never unclear whose board or whose prizes are below.

    @param \App\Models\GameChallenge|null $challenge
    @param \Illuminate\Support\Collection $choices
    @param string $route            the screen's own index route
    @param bool   $canSeeChallenge
--}}
@php
    use App\Models\GameChallenge;
    use App\Support\LocalTime;

    $pickerInput = 'rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
    $pickerButton = 'inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition';
    $pickerTones = [
        GameChallenge::STATUS_OPEN => 'green',
        GameChallenge::STATUS_PAUSED => 'blue',
        GameChallenge::STATUS_CLOSED => 'purple',
    ];
@endphp
<div class="px-6">
    <div class="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3.5">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Challenge On Screen</p>

            @if ($challenge)
                <p class="mt-1 flex flex-wrap items-center gap-2">
                    <span class="text-base font-bold text-gray-900">{{ $challenge->name }}</span>
                    <x-admin.badge :tone="$pickerTones[$challenge->status] ?? 'gray'" dot>{{ $challenge->statusLabel() }}</x-admin.badge>
                </p>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ LocalTime::format($challenge->starts_at) }} to {{ LocalTime::format($challenge->ends_at) }}
                    @if ($canSeeChallenge)
                        · <a href="{{ route('admin.games.challenges.show', $challenge) }}" class="font-semibold text-blue-600 hover:underline">Open the challenge</a>
                    @endif
                </p>
            @else
                <p class="mt-1 text-base font-bold text-gray-900">None chosen</p>
            @endif
        </div>

        @if ($choices->isNotEmpty())
            <form action="{{ route($route) }}" method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <label for="challenge" class="block text-xs font-semibold text-gray-600">{{ $challenge ? 'Change To' : 'Choose A Challenge' }}</label>
                    <select id="challenge" name="challenge" required class="mt-1 {{ $pickerInput }} max-w-xs">
                        @unless ($challenge)
                            <option value="">Choose…</option>
                        @endunless

                        @foreach ($choices->groupBy(fn ($choice) => $choice->isRunning() ? 'Open now' : 'Closed') as $group => $list)
                            <optgroup label="{{ $group }}">
                                @foreach ($list as $choice)
                                    <option value="{{ $choice->id }}" @selected($challenge?->id === $choice->id)>
                                        {{ $choice->name }} ({{ LocalTime::format($choice->starts_at, 'j M Y') }})
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <button type="submit" class="{{ $pickerButton }}">Show</button>
            </form>
        @endif
    </div>
</div>
