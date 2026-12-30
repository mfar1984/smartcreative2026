@extends('layouts.admin')

@section('title', 'Game Settings')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $intro['label'] }}</span>
@endsection

@section('content')
    @php
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition disabled:bg-gray-100 disabled:text-gray-500';
        $isOn = $values['enabled'] === '1';
    @endphp

    <x-admin.settings-shell
        title="Game Settings"
        description="Shared by every game and every challenge. What one challenge runs with is set on the challenge."
        :tabs="$tabs"
        :active-tab="$activeTab"
        :route="$route">

        <x-admin.section-intro
            :title="$intro['title']"
            :description="$intro['description']"
            :icon="$intro['icon']"
            :accent="$intro['accent']" />

        <form action="{{ route('admin.games.settings.update', $activeTab) }}" method="POST">
            @csrf
            @method('PUT')

            {{-- ==================== General ==================== --}}
            @if ($activeTab === 'general')
                <x-admin.panel title="Master Switch" icon="power">
                    <x-admin.field-row label="Games" help="Off closes every public games page. The admin screens are never closed by it." error="enabled">
                        <div class="md:pt-1.5">
                            {{-- The hidden field is what makes "off" arrive at all:
                                 an unticked box sends nothing. --}}
                            <input type="hidden" name="enabled" value="0">
                            <x-admin.toggle
                                name="enabled"
                                :checked="old('enabled', $values['enabled']) == '1'"
                                label="Let the public reach the games"
                                :disabled="! $canUpdate" />

                            <p class="text-xs text-gray-500 mt-2 max-w-xl">
                                @if ($isOn)
                                    <span class="font-semibold text-green-700">On.</span>
                                    <a href="{{ url('/games') }}" target="_blank" rel="noopener" class="underline font-semibold text-blue-600">/games</a>
                                    is reachable.
                                @else
                                    <span class="font-semibold text-amber-700">Off.</span>
                                    Every address under <code class="rounded bg-gray-100 px-1 py-0.5 font-mono text-gray-800">/games</code>
                                    answers 404, and nothing about games appears anywhere on the website.
                                @endif
                                Prepare a challenge first, then switch this on.
                            </p>
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Open Play" icon="users">
                    <x-admin.field-row label="Chess, open to everybody" help="Anybody who has signed in can create a game of chess, invite people, add friends and wait for an opponent, with no challenge and no join code." error="open_play">
                        <div class="md:pt-1.5">
                            <input type="hidden" name="open_play" value="0">
                            <x-admin.toggle
                                name="open_play"
                                :checked="old('open_play', $values['open_play']) == '1'"
                                label="Let players play each other"
                                :disabled="! $canUpdate" />

                            <p class="text-xs text-gray-500 mt-2 max-w-xl">
                                Open Play games are friendly games. They never change a challenge's
                                leaderboard. It stays closed while the master switch above is off;
                                switching it off here closes the waiting room at once.
                            </p>
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Public Pages" icon="globe">
                    <x-admin.field-row label="Board refresh" help="How often an open leaderboard page asks for new results." for="board_poll_seconds" :required="true" error="board_poll_seconds">
                        <div class="flex items-center gap-2">
                            <input type="number" id="board_poll_seconds" name="board_poll_seconds" min="5" max="120" required
                                   value="{{ old('board_poll_seconds', $values['board_poll_seconds']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">seconds</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            Every phone with the board open asks this often. If the site slows down
                            under a crowd, raising this is the first thing to try.
                        </p>
                    </x-admin.field-row>

                    <x-admin.field-row label="Keep closed challenges listed" help="How long a finished challenge stays on the public games page." for="closed_listing_days" :required="true" error="closed_listing_days">
                        <div class="flex items-center gap-2">
                            <input type="number" id="closed_listing_days" name="closed_listing_days" min="0" max="365" required
                                   value="{{ old('closed_listing_days', $values['closed_listing_days']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">days after it closes</span>
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>
            @endif

            {{-- ==================== Sign-in ==================== --}}
            @if ($activeTab === 'signin')
                <x-admin.panel title="Sign-in Code" icon="mail">
                    <x-admin.field-row label="Code is valid for" help="After this the player asks for a new one." for="code_ttl_minutes" :required="true" error="code_ttl_minutes">
                        <div class="flex items-center gap-2">
                            <input type="number" id="code_ttl_minutes" name="code_ttl_minutes" min="2" max="60" required
                                   value="{{ old('code_ttl_minutes', $values['code_ttl_minutes']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">minutes</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Wrong guesses allowed" help="The code is spent after this many, right or wrong." for="code_max_attempts" :required="true" error="code_max_attempts">
                        <div class="flex items-center gap-2">
                            <input type="number" id="code_max_attempts" name="code_max_attempts" min="3" max="10" required
                                   value="{{ old('code_max_attempts', $values['code_max_attempts']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">tries</span>
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Limits" icon="shield">
                    <x-admin.field-row label="Wait before resending" help="How soon the same address can be sent another code." for="code_resend_seconds" :required="true" error="code_resend_seconds">
                        <div class="flex items-center gap-2">
                            <input type="number" id="code_resend_seconds" name="code_resend_seconds" min="30" max="600" required
                                   value="{{ old('code_resend_seconds', $values['code_resend_seconds']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">seconds</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Codes per network" help="The most codes one IP address may request in an hour." for="codes_per_ip_per_hour" :required="true" error="codes_per_ip_per_hour">
                        <div class="flex items-center gap-2">
                            <input type="number" id="codes_per_ip_per_hour" name="codes_per_ip_per_hour" min="5" max="500" required
                                   value="{{ old('codes_per_ip_per_hour', $values['codes_per_ip_per_hour']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">an hour</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            Everybody on the venue Wi-Fi shares one address, so a booth with a
                            queue needs this well above the number of people in it. Too low
                            and honest players are refused; it exists to stop one script
                            sending mail to a thousand strangers.
                        </p>
                    </x-admin.field-row>
                </x-admin.panel>
            @endif

            {{-- ==================== Defaults ==================== --}}
            @if ($activeTab === 'defaults')
                <x-admin.panel title="Rounds" icon="clipboard">
                    <x-admin.field-row label="Round length" help="Each round has its own board and a fresh set of attempts." for="round_minutes" :required="true" error="round_minutes">
                        <div class="flex items-center gap-2">
                            <input type="number" id="round_minutes" name="round_minutes" min="15" max="240" required
                                   value="{{ old('round_minutes', $values['round_minutes']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">minutes</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Attempts per round" help="An attempt is spent the moment it starts, whether or not it is finished." for="attempts_per_round" :required="true" error="attempts_per_round">
                        <div class="flex items-center gap-2">
                            <input type="number" id="attempts_per_round" name="attempts_per_round" min="1" max="20" required
                                   value="{{ old('attempts_per_round', $values['attempts_per_round']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">each player</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Entry cut-off" help="No new run can start this close to the end of a round." for="entry_cutoff_seconds" :required="true" error="entry_cutoff_seconds">
                        <div class="flex items-center gap-2">
                            <input type="number" id="entry_cutoff_seconds" name="entry_cutoff_seconds" min="60" max="600" required
                                   value="{{ old('entry_cutoff_seconds', $values['entry_cutoff_seconds']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">seconds before the round ends</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            It is what guarantees a run started at the last moment still finishes
                            inside its round. The cost is that this much of every round is closed
                            to new runs: three minutes is 5% of an hour, and 20% of a 15 minute round.
                        </p>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Points" icon="trophy">
                    <x-admin.field-row label="Points table" help="What each place in a round is worth, first place first." for="points_table" :required="true" error="points_table">
                        <input type="text" id="points_table" name="points_table" maxlength="300" required
                               value="{{ old('points_table', $values['points_table']) }}"
                               placeholder="25, 18, 15, 12, 10, 8, 6, 4, 2, 1"
                               @disabled(! $canUpdate)
                               class="{{ $input }} font-mono">
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            Whole numbers separated by commas. A place beyond the end of the list
                            scores nothing but the participation points below.
                        </p>
                    </x-admin.field-row>

                    <x-admin.field-row label="Participation points" help="Given once a round to anybody who finishes at least one run in it." for="participation_points" :required="true" error="participation_points">
                        <div class="flex items-center gap-2">
                            <input type="number" id="participation_points" name="participation_points" min="0" max="100" required
                                   value="{{ old('participation_points', $values['participation_points']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">points</span>
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Prizes" icon="cash">
                    <x-admin.field-row label="Prizes each round" help="How many places win a prize when a round ends. Zero for none." for="round_prize_places" :required="true" error="round_prize_places">
                        <div class="flex items-center gap-2">
                            <input type="number" id="round_prize_places" name="round_prize_places" min="0" max="10" required
                                   value="{{ old('round_prize_places', $values['round_prize_places']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">places</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Overall prizes" help="How many places win on total points when the challenge closes." for="overall_prize_places" :required="true" error="overall_prize_places">
                        <div class="flex items-center gap-2">
                            <input type="number" id="overall_prize_places" name="overall_prize_places" min="0" max="10" required
                                   value="{{ old('overall_prize_places', $values['overall_prize_places']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">places</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="One round prize each" help="Stops one fast player taking the round prize every hour." error="one_round_prize_per_player">
                        <label class="inline-flex items-start gap-2 md:pt-2 cursor-pointer select-none">
                            <input type="hidden" name="one_round_prize_per_player" value="0">
                            <input type="checkbox" name="one_round_prize_per_player" value="1"
                                   @checked(old('one_round_prize_per_player', $values['one_round_prize_per_player']) == '1')
                                   @disabled(! $canUpdate)
                                   class="w-4 h-4 mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-2 focus:ring-blue-500/40">
                            <span class="text-sm text-gray-700">
                                A player who has already won a round prize is passed over, and the prize
                                goes to the next player down. Their points are counted as normal.
                            </span>
                        </label>
                    </x-admin.field-row>
                </x-admin.panel>
            @endif

            {{-- ==================== Fair Play ==================== --}}
            @if ($activeTab === 'fairplay')
                <x-admin.panel title="Accepting A Result" icon="check">
                    <x-admin.field-row label="Clock tolerance" help="How far a reported time may run ahead of the server's own clock." for="time_tolerance_ms" :required="true" error="time_tolerance_ms">
                        <div class="flex items-center gap-2">
                            <input type="number" id="time_tolerance_ms" name="time_tolerance_ms" min="0" max="10000" step="100" required
                                   value="{{ old('time_tolerance_ms', $values['time_tolerance_ms']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-32">
                            <span class="text-sm text-gray-600">milliseconds</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            A run cannot have taken longer than the time between the server handing
                            it out and getting it back. This is the allowance for the two clocks
                            not agreeing exactly.
                        </p>
                    </x-admin.field-row>

                    <x-admin.field-row label="Network grace" help="How long after a round ends a finished run is still accepted." for="network_grace_seconds" :required="true" error="network_grace_seconds">
                        <div class="flex items-center gap-2">
                            <input type="number" id="network_grace_seconds" name="network_grace_seconds" min="5" max="120" required
                                   value="{{ old('network_grace_seconds', $values['network_grace_seconds']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">seconds</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            For a result that was finished in time and held up on venue Wi-Fi. A
                            round's winners are not worked out until this has passed.
                        </p>
                    </x-admin.field-row>
                </x-admin.panel>

                <x-admin.panel title="Flagged For A Second Look" icon="warning">
                    <x-admin.field-row label="Close to the fastest possible" help="A result this near the quickest a stage can be driven is flagged." for="flag_near_floor_percent" :required="true" error="flag_near_floor_percent">
                        <div class="flex items-center gap-2">
                            <input type="number" id="flag_near_floor_percent" name="flag_near_floor_percent" min="0" max="50" required
                                   value="{{ old('flag_near_floor_percent', $values['flag_near_floor_percent']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">% above it</span>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Clock gap" help="A run that took this much longer in real time than it reported is flagged." for="flag_clock_gap_seconds" :required="true" error="flag_clock_gap_seconds">
                        <div class="flex items-center gap-2">
                            <input type="number" id="flag_clock_gap_seconds" name="flag_clock_gap_seconds" min="5" max="120" required
                                   value="{{ old('flag_clock_gap_seconds', $values['flag_clock_gap_seconds']) }}"
                                   @disabled(! $canUpdate)
                                   class="{{ $input }} max-w-28">
                            <span class="text-sm text-gray-600">seconds</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1.5 max-w-xl">
                            It is how a game slowed down on purpose shows up. Loading the game and
                            the start lights account for a few seconds of every honest run.
                        </p>
                    </x-admin.field-row>

                    <x-admin.field-row label="What a flag does" help="Nothing by itself.">
                        <p class="text-sm text-gray-600 md:pt-2 max-w-xl">
                            A flagged result still counts and still appears on the board. It is
                            marked on the Leaderboard screen so somebody can replay it before a
                            prize is handed over. Only a result that is impossible is refused.
                        </p>
                    </x-admin.field-row>
                </x-admin.panel>
            @endif

            @if ($canUpdate)
                <div class="flex flex-wrap items-center justify-between gap-4 bg-white rounded-lg border border-gray-200 px-5 py-4 mt-5">
                    <p class="text-xs text-gray-500 max-w-md">
                        @if ($activeTab === 'defaults')
                            A new challenge copies these when it is created. Challenges already
                            created keep the values they were created with.
                        @else
                            These take effect as soon as they are saved.
                        @endif
                    </p>
                    <button type="submit"
                            class="rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm shrink-0">
                        Save Changes
                    </button>
                </div>
            @else
                <p class="text-xs text-gray-500 mt-4">
                    Your role can view these settings but not change them.
                </p>
            @endif
        </form>
    </x-admin.settings-shell>
@endsection
