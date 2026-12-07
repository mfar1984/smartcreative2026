{{--
    One challenge on a screen on a wall.

    Not the site's layout: no header, no menu, no footer. A bare document, dark,
    with type sized by the width of the screen so that it reads from across a
    hall on anything from a laptop to a projector.

    Three things on it: the round on show with its countdown, the standings, and
    a QR code that takes a phone to the challenge to join.

    The boards are the same ones the public page shows, drawn by the same script
    from the same feed (see pages/games/partials/boards.blade.php for the marks
    it looks for). Only the templates differ: bigger, and ten lines each.

    THE QR CODE carries the challenge's join code only when this screen was
    opened from the signed link on the staff side. See
    Games\ChallengeController::screen for why.

    @param \App\Models\GameChallenge $challenge
    @param array   $board         PublicBoard's answer with server_now added
    @param string  $feed          where the script asks again
    @param string  $joinUrl       what the QR code holds
    @param bool    $mustTypeCode  a join code is needed and the QR does not carry it
--}}
@php
    $headline = $board['headline'];
    $countdown = $board['countdown'];

    $left = $countdown === null ? 0 : max(0, intdiv($countdown['to'] - $board['server_now'] + 999, 1000));
    $leftText = $left >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($left, 3600), intdiv($left % 3600, 60), $left % 60)
        : sprintf('%d:%02d', intdiv($left, 60), $left % 60);

    // The address as somebody would type it: no scheme, and never the code.
    $address = preg_replace('#^https?://#', '', route('games.challenge', $challenge));

    $gap = 'gap-[clamp(1rem,1.6vw,2.5rem)]';
    $card = 'rounded-[clamp(0.75rem,1vw,1.5rem)] border border-slate-800 bg-slate-900 overflow-hidden';
    $cardHead = 'flex items-center justify-between gap-4 px-[1.2em] py-[0.7em] border-b border-slate-800 text-[clamp(1rem,1.5vw,2.3rem)]';
    $small = 'text-[clamp(0.75rem,1vw,1.5rem)]';
    $line = 'text-[clamp(0.95rem,1.35vw,2.1rem)]';
    $pad = 'px-[1.2em]';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#020617">
    <title>{{ $challenge->name }} · Big Screen</title>
    @vite(['resources/css/app.css', 'resources/js/games/board/main.js', 'resources/js/games/board/qr.js'])
</head>
<body class="bg-slate-950 text-white antialiased">
    <main data-games-board data-url="{{ $feed }}" data-rows="10"
          class="min-h-screen flex flex-col {{ $gap }} p-[clamp(1rem,2.2vw,3.5rem)]">

        <script type="application/json" data-b="initial">{!! json_encode($board, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>

        {{-- ----------------------------------------------------------
             What it is, and how long is left
        ----------------------------------------------------------- --}}
        <header class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <div class="min-w-0">
                <p data-b="kicker" data-tone="{{ $headline['tone'] }}"
                   class="font-bold uppercase tracking-[0.2em] text-[clamp(0.8rem,1.3vw,2rem)]
                          data-[tone=green]:text-green-400 data-[tone=blue]:text-sky-400
                          data-[tone=amber]:text-amber-400 data-[tone=gray]:text-slate-400">{{ $headline['kicker'] }}</p>

                <h1 class="font-bold uppercase leading-none break-words text-[clamp(1.75rem,3.6vw,5.5rem)] mt-[0.35em]">{{ $challenge->name }}</h1>

                <p data-b="title" class="text-slate-300 text-[clamp(1rem,1.7vw,2.6rem)] mt-[0.5em]">{{ $headline['title'] }}</p>
            </div>

            <div data-b="countdown-box" @if ($countdown === null) hidden @endif class="text-right">
                <p data-b="countdown" role="timer" aria-live="off"
                   class="font-bold tabular-nums leading-none text-[clamp(3rem,8vw,12rem)] data-[urgent]:text-red-400">{{ $leftText }}</p>
                <p data-b="countdown-label" class="uppercase tracking-[0.2em] text-slate-400 text-[clamp(0.75rem,1.2vw,1.8rem)] mt-[0.5em]">{{ $countdown['label'] ?? '' }}</p>
            </div>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-12 {{ $gap }} flex-1 items-start">

            {{-- ------------------------------------------------------
                 The round on show
            ------------------------------------------------------- --}}
            <section data-b="round" hidden class="lg:col-span-5 {{ $card }}">
                <div class="{{ $cardHead }}">
                    <h2 data-b="round-title" class="font-bold uppercase tracking-wide"></h2>
                    <span data-b="round-badge"
                          class="rounded-full px-[0.8em] py-[0.15em] text-[0.7em] font-bold uppercase tracking-wide
                                 data-[state=live]:bg-green-500 data-[state=live]:text-slate-950
                                 data-[state=checking]:bg-amber-400 data-[state=checking]:text-slate-950
                                 data-[state=settled]:bg-slate-700 data-[state=settled]:text-white"></span>
                </div>

                <div data-b="round-games" class="divide-y divide-slate-800"></div>
            </section>

            <section data-b="no-round" hidden class="lg:col-span-5 {{ $card }} px-[1.5em] py-[2.5em] text-center {{ $line }}">
                <p class="font-bold">No board yet</p>
                <p class="text-slate-400 mt-[0.4em]">It appears here when the first round starts.</p>
            </section>

            <template data-b="game-template">
                <div class="group/board" data-points="off">
                    <h3 data-g="name" hidden class="px-[1.2em] pt-[0.8em] font-bold text-slate-300 {{ $line }}"></h3>

                    <table data-g="table" class="w-full {{ $line }}">
                        <thead class="sr-only">
                            <tr>
                                <th scope="col">Place</th>
                                <th scope="col">Player</th>
                                <th scope="col" data-g="result-label">Time</th>
                                <th scope="col">Points</th>
                            </tr>
                        </thead>
                        <tbody data-g="rows" class="divide-y divide-slate-800"></tbody>
                    </table>

                    <p data-g="empty" hidden class="px-[1.5em] py-[2em] text-center text-slate-400 {{ $line }}">
                        No results yet. The first one in takes first place.
                    </p>

                    <p data-g="more" hidden class="px-[1.2em] py-[0.6em] text-slate-500 border-t border-slate-800 {{ $small }}"></p>
                </div>
            </template>

            <template data-b="round-row-template">
                <tr class="group/row">
                    <td data-c="rank" class="w-[3.2em] pl-[1.2em] pr-[0.4em] py-[0.35em] font-bold tabular-nums text-slate-400 group-data-[rank=1]/row:text-amber-300"></td>
                    <td data-c="name" class="px-[0.4em] py-[0.35em] font-semibold break-words group-data-[rank=1]/row:text-amber-300"></td>
                    <td data-c="result" class="px-[0.4em] py-[0.35em] text-right font-mono tabular-nums whitespace-nowrap group-data-[points=on]/board:text-slate-300"></td>
                    <td data-c="points" class="w-[3.5em] pl-[0.4em] pr-[1.2em] py-[0.35em] text-right font-bold tabular-nums group-data-[points=off]/board:hidden"></td>
                </tr>
            </template>

            {{-- ------------------------------------------------------
                 The standings
            ------------------------------------------------------- --}}
            <section data-b="cumulative" class="lg:col-span-4 {{ $card }}">
                <div class="{{ $cardHead }}">
                    <h2 class="font-bold uppercase tracking-wide">Standings</h2>
                    <span class="text-[0.7em] font-bold uppercase tracking-wide text-slate-400">Points</span>
                </div>

                <table data-b="cumulative-table" hidden class="w-full {{ $line }}">
                    <thead class="sr-only">
                        <tr>
                            <th scope="col">Place</th>
                            <th scope="col">Player</th>
                            <th scope="col">Points</th>
                        </tr>
                    </thead>
                    <tbody data-b="cumulative-rows" class="divide-y divide-slate-800"></tbody>
                </table>

                <p data-b="cumulative-empty" hidden class="px-[1.5em] py-[2em] text-center text-slate-400 {{ $line }}">Nobody has points yet.</p>

                <p data-b="cumulative-note" class="px-[1.2em] py-[0.7em] text-slate-400 border-t border-slate-800 {{ $small }}"></p>
            </section>

            <template data-b="cumulative-row-template">
                <tr class="group/row">
                    <td data-c="rank" class="w-[3.2em] pl-[1.2em] pr-[0.4em] py-[0.35em] font-bold tabular-nums text-slate-400 group-data-[rank=1]/row:text-amber-300"></td>
                    <td data-c="name" class="px-[0.4em] py-[0.35em] font-semibold break-words group-data-[rank=1]/row:text-amber-300"></td>
                    <td data-c="points" class="w-[4em] pl-[0.4em] pr-[1.2em] py-[0.35em] text-right font-bold tabular-nums"></td>
                </tr>
            </template>

            {{-- ------------------------------------------------------
                 How to join, and who won last time
            ------------------------------------------------------- --}}
            <aside class="lg:col-span-3 flex flex-col {{ $gap }}">
                <div class="rounded-[clamp(0.75rem,1vw,1.5rem)] bg-white text-slate-900 p-[clamp(1rem,1.4vw,2.2rem)] text-center">
                    <p class="font-bold uppercase tracking-[0.15em] text-[clamp(1rem,1.6vw,2.4rem)]">Scan to play</p>

                    {{-- Drawn in the browser by resources/js/games/board/qr.js. --}}
                    <div data-qr="{{ $joinUrl }}" data-qr-label="QR code to join {{ $challenge->name }}"
                         class="mx-auto w-full max-w-[20rem] lg:max-w-none aspect-square"></div>

                    <p class="font-mono break-all text-slate-600 {{ $small }}">{{ $address }}</p>

                    @if ($mustTypeCode)
                        <p class="font-semibold text-slate-900 mt-[0.6em] {{ $small }}">Ask at the booth for the join code.</p>
                    @endif
                </div>

                <section data-b="last" hidden class="rounded-[clamp(0.75rem,1vw,1.5rem)] border border-amber-400/50 bg-slate-900 overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-[1.2em] py-[0.7em] border-b border-slate-800 text-[clamp(0.9rem,1.2vw,1.9rem)]">
                        <h2 data-b="last-title" class="font-bold uppercase tracking-wide text-amber-300"></h2>
                        <span data-b="last-provisional" hidden
                              class="rounded-full bg-amber-400 px-[0.8em] py-[0.15em] text-[0.65em] font-bold uppercase tracking-wide text-slate-950">Provisional</span>
                    </div>

                    <ul data-b="last-places" class="divide-y divide-slate-800"></ul>
                </section>

                <template data-b="place-template">
                    <li class="flex items-baseline gap-[0.8em] {{ $pad }} py-[0.5em] text-[clamp(0.9rem,1.25vw,2rem)]">
                        <span data-c="label" class="shrink-0 font-bold tabular-nums text-amber-300"></span>

                        <span class="min-w-0 flex-1">
                            <span data-c="name" class="block font-semibold break-words"></span>
                            <span data-c="prize" data-optional class="block text-[0.75em] text-slate-400"></span>
                        </span>

                        <span data-c="result" data-optional class="shrink-0 font-mono tabular-nums text-slate-300"></span>
                    </li>
                </template>
            </aside>
        </div>

        <p data-b="offline" hidden role="status"
           class="fixed bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-amber-400 px-6 py-2 font-semibold text-slate-950 shadow-lg {{ $small }}">
            Lost touch with the server. This is the last board received.
        </p>

        <noscript>
            <p class="text-center text-slate-300">This screen needs JavaScript, which is switched off in this browser.</p>
        </noscript>
    </main>
</body>
</html>
