{{--
    One pairing as staff see it: who, where it stands, and the two buttons that
    give it to a player who turned up when the other did not.

    @param \App\Models\WordPairing $pairing
--}}
@php
    use App\Models\WordPairing;

    $name = fn (string $seat) => $pairing->{$seat}?->label()
        ?? ($pairing->{$seat . '_bye'} ? 'Nobody (bye)' : $pairing->waitingFor($seat, $labels));
    $game = $pairing->game();
    $open = in_array($pairing->status, [WordPairing::READY, WordPairing::PLAYING], true);
@endphp

<div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-6 py-3 text-sm">
    <p class="w-44 shrink-0 text-xs font-semibold text-gray-500">{{ $pairing->label }}</p>

    <p class="min-w-0 flex-1">
        @foreach (['a', 'b'] as $seat)
            <span class="{{ $pairing->status === WordPairing::DONE && $pairing->result === $seat ? 'font-bold text-gray-900' : 'text-gray-700' }}">
                {{ $name($seat) }}@if ($pairing->status === WordPairing::READY && $pairing->isReady($seat)) <span class="text-xs font-semibold text-green-700">· ready</span>@endif
            </span>
            @if ($loop->first) <span class="mx-1.5 text-gray-400">v</span> @endif
        @endforeach
    </p>

    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone[$pairing->status] }}">
        @if ($pairing->status === WordPairing::DONE)
            {{ $pairing->result === 'draw' ? 'Draw' : ($pairing->winner?->label() ?? 'Nobody') . ($pairing->walkover ? ' · given' : ' won') }}@if (! $pairing->walkover && $pairing->a_id && $pairing->b_id) · {{ (int) $pairing->a_score }} : {{ (int) $pairing->b_score }}@endif
        @else
            {{ $say[$pairing->status] }}@if ($pairing->games_played > 0 && $pairing->status !== WordPairing::DONE) · replay @endif
        @endif
    </span>

    @if ($game && $pairing->status === WordPairing::PLAYING)
        <a href="{{ route('games.words.watch', [$tournament, $game]) }}" target="_blank" rel="noopener" class="{{ $quiet }}">Watch</a>
    @endif

    @if ($canRun && $open)
        @foreach (['a', 'b'] as $seat)
            <form action="{{ route('admin.games.words.walkover', [$tournament, $pairing]) }}" method="POST"
                  onsubmit="return confirm('Give this game to {{ addslashes($pairing->{$seat}?->label() ?? '') }}? The other player loses it.')">
                @csrf
                <input type="hidden" name="seat" value="{{ $seat }}">
                <button type="submit" class="{{ $quiet }}">Give to {{ $pairing->{$seat}?->label() }}</button>
            </form>
        @endforeach
    @endif
</div>
