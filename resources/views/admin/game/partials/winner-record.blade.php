{{--
    Confirmed prizes of one round or of the overall standing, as on record, with
    the button that marks each as handed over.

    The name printed is the COPY taken when the winners were confirmed, which is
    what was announced. The player's current name is linked beside it when it has
    changed since.

    @param \Illuminate\Support\Collection<\App\Models\GameWinner> $winners
    @param string   $emptyText
    @param bool     $canClaim
    @param bool     $canSeePlayers
    @param string   $head, $input   classes from the page
    @param \Closure $ordinal
--}}
@php
    use App\Support\LocalTime;
@endphp

@if ($winners->isEmpty())
    <p class="px-5 py-6 text-sm text-gray-500">{{ $emptyText }}</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left">
                <tr>
                    <th scope="col" class="{{ $head }}">Prize</th>
                    <th scope="col" class="{{ $head }}">Winner</th>
                    <th scope="col" class="{{ $head }} text-right">Finished</th>
                    <th scope="col" class="{{ $head }} text-right">{{ $winners->first()->isOverall() ? 'Points' : 'Result' }}</th>
                    <th scope="col" class="{{ $head }}">Handed Over</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($winners as $winner)
                    <tr class="align-top">
                        <td class="px-5 py-3">
                            <span class="font-bold text-gray-900">{{ $ordinal($winner->place) }}</span>
                            @if ($winner->prize_label !== '')
                                <span class="block text-xs text-gray-600 mt-0.5">{{ $winner->prize_label }}</span>
                            @endif
                        </td>

                        <td class="px-5 py-3">
                            <span class="font-semibold text-gray-900">{{ $winner->display_name }}</span>
                            @unless ($winner->is_shown)
                                <x-admin.badge tone="amber" class="ml-1.5">Not in the hall of fame</x-admin.badge>
                            @endunless

                            @if ($winner->player && $winner->player->label() !== $winner->display_name)
                                <span class="block text-xs text-gray-500 mt-0.5">
                                    Now
                                    @if ($canSeePlayers)
                                        <a href="{{ route('admin.games.players.show', $winner->player) }}" class="font-semibold text-blue-600 hover:underline">{{ $winner->player->label() }}</a>
                                    @else
                                        {{ $winner->player->label() }}
                                    @endif
                                </span>
                            @elseif ($winner->player && $canSeePlayers)
                                <a href="{{ route('admin.games.players.show', $winner->player) }}" class="block text-xs font-semibold text-blue-600 hover:underline mt-0.5">Player page</a>
                            @endif
                        </td>

                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ is_int($winner->figure('rank')) ? $ordinal($winner->figure('rank')) : '—' }}
                        </td>

                        <td class="px-5 py-3 text-right tabular-nums whitespace-nowrap">
                            @if ($winner->isOverall())
                                <span class="font-semibold">{{ $winner->figure('points') }}</span>
                                <span class="block text-xs text-gray-500 mt-0.5">{{ (int) $winner->figure('won') }} {{ Str::plural('round', (int) $winner->figure('won')) }} won</span>
                            @else
                                <span class="font-mono">{{ $winner->figure('result') ?? '—' }}</span>
                                <span class="block text-xs text-gray-500 mt-0.5">{{ $winner->figure('points') }} pts</span>
                            @endif
                        </td>

                        <td class="px-5 py-3">
                            @if ($winner->isClaimed())
                                <x-admin.badge tone="green" dot>Handed over</x-admin.badge>
                                <span class="block text-xs text-gray-600 mt-1">
                                    {{ LocalTime::format($winner->claimed_at) }} by {{ $winner->claimer?->name ?? 'a removed account' }}
                                </span>
                                @if ($winner->claim_note)
                                    <span class="block text-xs text-gray-600 mt-0.5">{{ $winner->claim_note }}</span>
                                @endif
                            @elseif ($canClaim)
                                <details>
                                    <summary class="cursor-pointer text-sm font-semibold text-blue-600 hover:underline whitespace-nowrap">
                                        Mark As Handed Over<span class="sr-only"> to {{ $winner->display_name }}</span>
                                    </summary>
                                    <form action="{{ route('admin.games.winners.claim', $winner) }}" method="POST" class="mt-2 w-64">
                                        @csrf
                                        <label for="claim-{{ $winner->id }}" class="block text-xs font-semibold text-gray-700">Note <span class="font-normal text-gray-500">(optional)</span></label>
                                        <input type="text" id="claim-{{ $winner->id }}" name="note" maxlength="255" placeholder="e.g. ID checked" class="mt-1 w-full {{ $input }}">
                                        <button type="submit" class="mt-2 inline-flex items-center rounded-lg border border-blue-600 bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700 transition">
                                            Handed Over
                                        </button>
                                        <p class="text-xs text-gray-500 mt-1.5">Once only. It records who handed it over and when.</p>
                                    </form>
                                </details>
                            @else
                                <span class="text-sm text-gray-500">Not yet</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
