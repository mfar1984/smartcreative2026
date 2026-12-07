{{--
    A player's name on a staff board, with what staff should know about them.

    A link to their page for whoever may open it; plain text for everybody else.
    Never the e-mail address: a board is read over shoulders at a booth.

    @param \App\Models\GamePlayer|null $player
    @param bool $canSeePlayers
--}}
@if ($player === null)
    <span class="text-gray-500">A removed player</span>
@else
    @if ($canSeePlayers)
        <a href="{{ route('admin.games.players.show', $player) }}" class="font-semibold text-blue-600 hover:underline">{{ $player->label() }}</a>
    @else
        <span class="font-semibold text-gray-900">{{ $player->label() }}</span>
    @endif

    @if ($player->isBanned())
        <x-admin.badge tone="red" class="ml-1.5">Banned</x-admin.badge>
    @elseif ($player->is_hidden)
        <x-admin.badge tone="amber" class="ml-1.5">Hidden from public screens</x-admin.badge>
    @elseif ($player->isAnonymised())
        <x-admin.badge tone="gray" class="ml-1.5">Anonymised</x-admin.badge>
    @endif
@endif
