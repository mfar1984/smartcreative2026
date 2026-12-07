@extends('layouts.admin')

@section('title', $player->label())

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.players.index') }}" class="hover:text-gray-700 transition">Players</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ Str::limit($player->label(), 40) }}</span>
@endsection

@section('content')
    @php
        use App\Models\GamePlayer;
        use App\Support\Games\VerdictReasons;
        use App\Support\LocalTime;

        $head = 'px-5 py-3 text-xs font-bold uppercase tracking-wide text-gray-500';
        $input = 'rounded-lg border border-gray-300 px-3.5 py-2 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $button = 'inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-semibold transition';
        $term = 'text-xs font-semibold uppercase tracking-wide text-gray-500';
    @endphp

    <x-admin.page-card
        :title="$player->label()"
        :description="$player->email ?? 'The e-mail address and name were removed on request.'"
        :back="route('admin.games.players.index')">

        <x-slot:actions>
            @if ($player->isAnonymised())
                <x-admin.badge tone="gray" dot>Anonymised</x-admin.badge>
            @elseif ($player->isBanned())
                <x-admin.badge tone="red" dot>Banned</x-admin.badge>
            @elseif ($player->is_hidden)
                <x-admin.badge tone="amber" dot>Hidden</x-admin.badge>
            @else
                <x-admin.badge tone="green" dot>Playing</x-admin.badge>
            @endif
        </x-slot:actions>

        @include('admin.game.partials.switch-notice')

        @if ($player->isBanned())
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-5">
                <p class="text-sm font-semibold text-red-900">
                    Banned on {{ LocalTime::format($player->banned_at) }} by {{ $player->bannedBy?->name ?? 'a removed account' }}
                </p>
                <p class="text-sm text-red-800 mt-0.5">{{ $player->banned_reason }}</p>
            </div>
        @endif

        {{-- ------------------------------------------------------------------
             Who they are
        ------------------------------------------------------------------- --}}
        <x-admin.panel title="The Player" icon="users">
            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-4 p-5 text-sm">
                <div>
                    <dt class="{{ $term }}">E-mail Address</dt>
                    <dd class="text-gray-900 mt-1 break-all">{{ $player->email ?? 'Removed' }}</dd>
                </div>
                <div>
                    <dt class="{{ $term }}">First Signed In</dt>
                    <dd class="text-gray-900 mt-1">{{ LocalTime::format($player->created_at) }}</dd>
                </div>
                <div>
                    <dt class="{{ $term }}">Last Seen</dt>
                    <dd class="text-gray-900 mt-1">{{ LocalTime::format($player->last_seen_at) }}</dd>
                    @if ($player->last_ip)
                        <dd class="text-xs text-gray-500 mt-0.5 font-mono">{{ $player->last_ip }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="{{ $term }}">Marketing</dt>
                    @if ($player->marketing_consent)
                        <dd class="text-gray-900 mt-1">Agreed on {{ LocalTime::format($player->consent_recorded_at) }}</dd>
                        @if ($player->consent_ip)
                            <dd class="text-xs text-gray-500 mt-0.5 font-mono">{{ $player->consent_ip }}</dd>
                        @endif
                    @else
                        <dd class="text-gray-900 mt-1">Has not agreed</dd>
                        <dd class="text-xs text-gray-500 mt-0.5">Must not be sent campaign messages on the strength of having played.</dd>
                    @endif
                </div>
                @if ($player->isAnonymised())
                    <div>
                        <dt class="{{ $term }}">Anonymised</dt>
                        <dd class="text-gray-900 mt-1">{{ LocalTime::format($player->anonymised_at) }}</dd>
                    </div>
                @endif
            </dl>
        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             Name and visibility
        ------------------------------------------------------------------- --}}
        @if ($canUpdate)
            <x-admin.panel title="Name And Visibility" icon="pencil">
                <form action="{{ route('admin.games.players.update', $player) }}" method="POST" class="p-5">
                    @csrf
                    @method('PUT')

                    <div class="max-w-md">
                        <label for="display_name" class="block text-sm font-semibold text-gray-700">Display Name</label>
                        <input type="text" id="display_name" name="display_name"
                               value="{{ old('display_name', $player->display_name) }}"
                               minlength="{{ GamePlayer::NAME_MIN }}" maxlength="{{ GamePlayer::NAME_MAX }}"
                               autocomplete="off" spellcheck="false"
                               @unless ($player->needsName()) required @endunless
                               class="mt-1.5 w-full {{ $input }}">
                        <p class="text-xs text-gray-500 mt-1.5">
                            {{ GamePlayer::NAME_MIN }} to {{ GamePlayer::NAME_MAX }} characters. This is what every board shows.
                            The player can change it again themselves; hide them if that keeps happening.
                        </p>
                    </div>

                    <fieldset class="mt-5">
                        <legend class="text-sm font-semibold text-gray-700">Public Boards</legend>

                        <label class="flex items-start gap-2.5 mt-2 cursor-pointer">
                            <input type="radio" name="is_hidden" value="0" @checked(! old('is_hidden', $player->is_hidden))
                                   class="mt-0.5 h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm text-gray-800">Shown, like everybody else</span>
                        </label>

                        <label class="flex items-start gap-2.5 mt-2 cursor-pointer">
                            <input type="radio" name="is_hidden" value="1" @checked(old('is_hidden', $player->is_hidden))
                                   class="mt-0.5 h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm text-gray-800">
                                Hidden
                                <span class="block text-xs text-gray-500 mt-0.5">They keep playing and their results still count. The public simply does not see them.</span>
                            </span>
                        </label>
                    </fieldset>

                    <button type="submit" class="{{ $button }} mt-5 border-blue-600 bg-blue-600 text-white hover:bg-blue-700 shadow-sm">
                        Save
                    </button>
                </form>
            </x-admin.panel>
        @endif

        {{-- ------------------------------------------------------------------
             What they joined
        ------------------------------------------------------------------- --}}
        <x-admin.panel title="Challenges Joined" icon="gamepad" :flush="true">
            @if ($enrolments->isEmpty())
                <p class="px-5 py-6 text-sm text-gray-600">
                    None. They have signed in, and have not yet accepted the rules of any challenge.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Challenge</th>
                                <th scope="col" class="{{ $head }}">Rules Accepted</th>
                                <th scope="col" class="{{ $head }}">From</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($enrolments as $enrolment)
                                <tr>
                                    <td class="px-5 py-3">
                                        @if ($enrolment->challenge)
                                            <a href="{{ route('admin.games.challenges.show', $enrolment->challenge) }}"
                                               class="font-semibold text-blue-600 hover:underline">{{ $enrolment->challenge->name }}</a>
                                            <span class="block text-xs text-gray-500 mt-0.5">{{ $enrolment->challenge->statusLabel() }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap">{{ LocalTime::format($enrolment->rules_accepted_at) }}</td>
                                    <td class="px-5 py-3 text-gray-700 font-mono text-xs">{{ $enrolment->joined_ip ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             Their runs
        ------------------------------------------------------------------- --}}
        <x-admin.panel title="Runs" icon="activity" :flush="true">
            @if ($attempts->isEmpty())
                <p class="px-5 py-6 text-sm text-gray-600">
                    None yet. A run is listed from the moment it is started, whether or not it is finished.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Started</th>
                                <th scope="col" class="{{ $head }}">Challenge</th>
                                <th scope="col" class="{{ $head }}">Round</th>
                                <th scope="col" class="{{ $head }}">Run</th>
                                <th scope="col" class="{{ $head }} text-right">Result</th>
                                <th scope="col" class="{{ $head }}">Outcome</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($attempts as $attempt)
                                @php
                                    // Nothing on this hosting closes a run that was simply
                                    // never heard from again. Until its player comes back,
                                    // it is "running" in the table and out of time in fact.
                                    $ranOut = $attempt->isRunning() && $attempt->hasRunOut($now);
                                    $outcome = $ranOut ? 'Expired' : $attempt->outcomeLabel();
                                    $tone = match (true) {
                                        $attempt->isVoided() => 'gray',
                                        $attempt->isFinished() && $attempt->verdict === 'accepted' => 'green',
                                        $attempt->isFinished() && $attempt->verdict === 'flagged' => 'amber',
                                        $attempt->isFinished() => 'red',
                                        $attempt->isRunning() && ! $ranOut => 'blue',
                                        default => 'gray',
                                    };
                                @endphp
                                <tr>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap">{{ LocalTime::format($attempt->started_at, 'j M Y, g:i:s a') }}</td>
                                    <td class="px-5 py-3 text-gray-900">
                                        {{ $attempt->challenge?->name ?? 'a removed challenge' }}
                                        <span class="block text-xs text-gray-500">{{ $attempt->game?->name }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700 tabular-nums">{{ $attempt->round?->sequence ?? '—' }}</td>
                                    <td class="px-5 py-3 text-gray-700 tabular-nums">{{ $attempt->sequence }}</td>
                                    <td class="px-5 py-3 text-right text-gray-900 font-semibold tabular-nums whitespace-nowrap">{{ $resultText($attempt) }}</td>
                                    <td class="px-5 py-3">
                                        <x-admin.badge :tone="$tone" dot>{{ $outcome }}</x-admin.badge>
                                        @foreach (VerdictReasons::labels($attempt->verdict_reasons) as $reason)
                                            <span class="block text-xs text-gray-600 mt-1">{{ $reason }}</span>
                                        @endforeach
                                        @if ($attempt->isVoided() && filled($attempt->void_reason))
                                            <span class="block text-xs text-gray-600 mt-1">{{ $attempt->void_reason }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <p class="px-5 py-3.5 border-t border-gray-200 text-xs text-gray-500">
                @if ($attemptCount > $attempts->count())
                    The latest {{ $attempts->count() }} of {{ number_format($attemptCount) }} runs.
                @endif
                Every run started counts against the round's limit, however it ended. The reasons beside a
                rejected or flagged result are for staff: the player was told only that the run could not be verified.
            </p>
        </x-admin.panel>

        {{-- ------------------------------------------------------------------
             Sign-in codes
        ------------------------------------------------------------------- --}}
        @if ($codes->isNotEmpty())
            <x-admin.panel title="Recent Sign-in Codes" icon="lock" :flush="true">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left">
                            <tr>
                                <th scope="col" class="{{ $head }}">Asked For</th>
                                <th scope="col" class="{{ $head }}">How</th>
                                <th scope="col" class="{{ $head }}">What Happened</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($codes as $code)
                                <tr>
                                    <td class="px-5 py-3 text-gray-700 whitespace-nowrap">{{ LocalTime::format($code->created_at) }}</td>
                                    <td class="px-5 py-3 text-gray-700">
                                        {{ $code->isBoothPass() ? 'Booth pass from ' . ($code->issuer?->name ?? 'a removed account') : 'E-mail' }}
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">
                                        @if ($code->verified_at)
                                            Used to sign in
                                        @elseif ($code->sent_at === null)
                                            <span class="text-red-700">Could not be sent</span>
                                        @elseif ($code->burned_at && $code->attempts >= $code->max_attempts)
                                            Spent after {{ $code->attempts }} wrong tries
                                        @elseif ($code->burned_at)
                                            Replaced or expired, never used
                                        @elseif ($code->hasExpired())
                                            Expired, never used
                                        @else
                                            Waiting to be entered
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 py-3.5 border-t border-gray-200 text-xs text-gray-500">
                    The codes themselves are never kept, only that one was issued.
                </p>
            </x-admin.panel>
        @endif

        {{-- ------------------------------------------------------------------
             Ban, and remove
        ------------------------------------------------------------------- --}}
        @if ($canBan && ! $player->isAnonymised())
            @if ($player->isBanned())
                <x-admin.panel title="Lift The Ban" icon="shield">
                    <form action="{{ route('admin.games.players.unban', $player) }}" method="POST" class="p-5">
                        @csrf
                        <p class="text-sm text-gray-700 max-w-2xl">
                            They will be able to sign in and play again, and will be back on the boards.
                            Runs they made before the ban are not changed by this.
                        </p>
                        <button type="submit" class="{{ $button }} mt-4 border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            Lift The Ban
                        </button>
                    </form>
                </x-admin.panel>
            @else
                <x-admin.panel title="Ban" icon="shield">
                    <form action="{{ route('admin.games.players.ban', $player) }}" method="POST" class="p-5">
                        @csrf
                        <p class="text-sm text-gray-700 max-w-2xl">
                            A banned player is signed out everywhere, cannot sign in or start a run,
                            and is taken off every public board. It can be lifted.
                        </p>

                        <div class="max-w-xl mt-4">
                            <label for="reason" class="block text-sm font-semibold text-gray-700">Reason</label>
                            <input type="text" id="reason" name="reason" value="{{ old('reason') }}" required maxlength="255"
                                   class="mt-1.5 w-full {{ $input }}">
                            <p class="text-xs text-gray-500 mt-1.5">Kept with the player and in the log. The player is not shown it.</p>
                        </div>

                        <button type="submit" class="{{ $button }} mt-4 border-red-600 bg-red-600 text-white hover:bg-red-700 shadow-sm">
                            Ban This Player
                        </button>
                    </form>
                </x-admin.panel>
            @endif

            <x-admin.panel title="Anonymise" icon="lock">
                <form action="{{ route('admin.games.players.anonymise', $player) }}" method="POST" class="p-5">
                    @csrf
                    <p class="text-sm text-gray-700 max-w-2xl">
                        For a person who asks for their details to be removed. The e-mail address,
                        the name and every network address kept with them are deleted. Their results
                        stay, as "Player {{ $player->id }}", so nobody else's place changes.
                        This cannot be undone.
                    </p>

                    @if ($player->marketing_consent)
                        <p class="text-sm text-amber-800 max-w-2xl mt-2">
                            They agreed to marketing, so they are also in Campaign Contacts. That list is
                            kept separately: remove them there as well.
                        </p>
                    @endif

                    <div class="flex flex-wrap items-end gap-3 mt-4">
                        <div>
                            <label for="confirm" class="block text-sm font-semibold text-gray-700">
                                Type <span class="font-mono">ANONYMISE</span> to confirm
                            </label>
                            <input type="text" id="confirm" name="confirm" autocomplete="off" required
                                   class="mt-1.5 w-64 max-w-full font-mono {{ $input }}">
                        </div>
                        <button type="submit" class="{{ $button }} border-red-600 bg-white text-red-700 hover:bg-red-50">
                            Anonymise
                        </button>
                    </div>
                </form>
            </x-admin.panel>
        @endif

        @if ($canBan)
            <x-admin.panel title="Delete" icon="trash">
                <form action="{{ route('admin.games.players.destroy', $player) }}" method="POST" class="p-5">
                    @csrf
                    @method('DELETE')
                    <p class="text-sm text-gray-700 max-w-2xl">
                        For an account that should not be here: one made to try the games, or signed
                        in with the wrong address. The player is removed with
                        <strong>everything recorded for them</strong>, and none of it can be brought back:
                    </p>
                    <ul class="mt-3 text-sm text-gray-700 list-disc pl-5 space-y-0.5">
                        <li>{{ $goesWith['challenges'] }} {{ Str::plural('challenge', $goesWith['challenges']) }} joined</li>
                        <li>{{ $goesWith['runs'] }} {{ Str::plural('run', $goesWith['runs']) }}, with {{ $goesWith['runs'] === 1 ? 'its replay' : 'their replays' }}</li>
                        <li>{{ $goesWith['results'] }} {{ Str::plural('result', $goesWith['results']) }} on leaderboards</li>
                        <li>{{ $goesWith['winners'] }} {{ Str::plural('prize record', $goesWith['winners']) }}</li>
                    </ul>
                    @if ($goesWith['results'] > 0)
                        <p class="mt-3 text-sm text-amber-800 max-w-2xl">
                            Rounds they were ranked in are worked out again without them, so the
                            players behind them move up a place.
                        </p>
                    @endif
                    @if ($goesWith['winners'] > 0)
                        <p class="mt-3 text-sm font-semibold text-red-700 max-w-2xl">
                            A prize is recorded for this player. Deleting them removes that record too.
                        </p>
                    @endif
                    @if ($player->marketing_consent)
                        <p class="text-sm text-amber-800 max-w-2xl mt-3">
                            They agreed to marketing, so they are also in Campaign Contacts. That list is
                            kept separately: remove them there as well.
                        </p>
                    @endif

                    <div class="flex flex-wrap items-end gap-3 mt-4">
                        <div>
                            <label for="confirm_delete" class="block text-sm font-semibold text-gray-700">
                                Type <span class="font-mono">DELETE</span> to confirm
                            </label>
                            <input type="text" id="confirm_delete" name="confirm_delete" autocomplete="off" required
                                   @error('confirm_delete') aria-invalid="true" @enderror
                                   class="mt-1.5 w-64 max-w-full font-mono {{ $input }}">
                        </div>
                        <button type="submit" class="{{ $button }} border-red-600 bg-red-600 text-white hover:bg-red-700 shadow-sm">
                            Delete This Player
                        </button>
                    </div>
                    @error('confirm_delete')
                        <p class="text-sm text-red-700 mt-2">{{ $message }}</p>
                    @enderror
                </form>
            </x-admin.panel>
        @endif
    </x-admin.page-card>
@endsection
