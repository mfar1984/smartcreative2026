{{--
    The boards of one challenge, on the public page.

    NOTHING IN HERE IS FILLED IN BY BLADE. The first answer is written into the
    page as JSON, and resources/js/games/board/main.js draws it and then keeps
    it fresh from the feed. That is deliberate: the page and the feed are then
    one piece of drawing, and cannot show two different boards.

    What Blade supplies is how it looks. Each <template> is one line or one
    block, copied by the script and filled in as text. Every class a line can
    have is written here, so nothing a player is called can become markup and
    no style lives in the script.

    The marks the script looks for:
      data-b="…"   a part of the page, or a template, by name
      data-g="…"   a part inside one game's block
      data-c="…"   a cell inside one line; data-optional takes it away when empty
      data-you     shown on the viewer's own line

    $board is PublicBoard's answer with server_now added.
--}}
<script type="application/json" data-b="initial">{!! json_encode($board, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>

<noscript>
    <p class="rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700">
        The leaderboard needs JavaScript, which is switched off in this browser.
    </p>
</noscript>

<p data-b="offline" hidden role="status" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 mb-5 text-sm text-amber-800">
    Lost touch with the server for a moment. The boards will catch up when it is back.
</p>

{{-- ------------------------------------------------------------------
     The round on show
------------------------------------------------------------------- --}}
<section data-b="round" hidden class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden mb-6">
    <div class="px-5 sm:px-6 py-4 border-b border-gray-200 bg-gray-50">
        <div class="flex items-center justify-between gap-3">
            <h2 data-b="round-title" class="text-base font-bold text-gray-900"></h2>
            <span data-b="round-badge"
                  class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold uppercase tracking-wide
                         data-[state=live]:bg-green-100 data-[state=live]:text-green-800
                         data-[state=checking]:bg-amber-100 data-[state=checking]:text-amber-800
                         data-[state=settled]:bg-gray-200 data-[state=settled]:text-gray-700"></span>
        </div>
        <p data-b="round-note" class="text-xs text-gray-600 mt-1"></p>
    </div>

    <div data-b="round-games" class="divide-y divide-gray-200"></div>
</section>

<section data-b="no-round" hidden class="bg-white rounded-2xl border border-gray-200 shadow-sm px-6 py-10 mb-6 text-center">
    <p class="text-base font-bold text-gray-900">No board yet</p>
    <p class="text-sm text-gray-600 mt-1">The leaderboard appears here when the first round starts.</p>
</section>

<template data-b="game-template">
    <div class="group/board" data-points="off">
        <h3 data-g="name" hidden class="px-5 sm:px-6 pt-4 text-sm font-bold text-gray-900"></h3>

        <table data-g="table" class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs font-bold uppercase tracking-wide text-gray-500">
                    <th scope="col" class="pl-5 sm:pl-6 pr-2 py-2.5 w-12">Place</th>
                    <th scope="col" class="px-2 py-2.5">Player</th>
                    <th scope="col" data-g="result-label" class="px-2 py-2.5 text-right">Time</th>
                    <th scope="col" class="pl-2 pr-5 sm:pr-6 py-2.5 text-right group-data-[points=off]/board:hidden">Points</th>
                </tr>
            </thead>
            <tbody data-g="rows" class="divide-y divide-gray-100"></tbody>
        </table>

        <p data-g="empty" hidden class="px-5 sm:px-6 py-8 text-sm text-gray-500 text-center">
            No results in this round yet. The first one in takes first place.
        </p>

        <p data-g="more" hidden class="px-5 sm:px-6 py-3 text-xs text-gray-500 border-t border-gray-100"></p>
    </div>
</template>

<template data-b="round-row-template">
    <tr class="data-[me]:bg-amber-50">
        <td data-c="rank" class="pl-5 sm:pl-6 pr-2 py-2.5 font-bold tabular-nums text-gray-900"></td>
        <td class="px-2 py-2.5 text-gray-900 break-words">
            <span data-c="name"></span>
            <span data-you hidden class="ml-1 inline-flex rounded-full bg-amber-200 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-amber-900">You</span>
        </td>
        <td data-c="result" class="px-2 py-2.5 text-right font-mono tabular-nums text-gray-900 whitespace-nowrap"></td>
        <td data-c="points" class="pl-2 pr-5 sm:pr-6 py-2.5 text-right font-semibold tabular-nums text-gray-900 group-data-[points=off]/board:hidden"></td>
    </tr>
</template>

{{-- ------------------------------------------------------------------
     The last round's top places
------------------------------------------------------------------- --}}
<section data-b="last" hidden class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden mb-6">
    <div class="px-5 sm:px-6 py-4 border-b border-gray-200 bg-gray-50">
        <div class="flex items-center justify-between gap-3">
            <h2 data-b="last-title" class="text-base font-bold text-gray-900"></h2>
            <span data-b="last-provisional" hidden
                  class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wide text-amber-800">Provisional</span>
        </div>
        <p data-b="last-note" class="text-xs text-gray-600 mt-1"></p>
    </div>

    <ul data-b="last-places" class="divide-y divide-gray-100"></ul>
</section>

<template data-b="place-template">
    <li class="flex items-center gap-4 px-5 sm:px-6 py-3 data-[me]:bg-amber-50">
        <span data-c="label" class="w-10 shrink-0 text-base font-bold tabular-nums text-amber-600"></span>

        <span class="min-w-0 flex-1">
            <span class="block font-semibold text-gray-900 break-words">
                <span data-c="name"></span>
                <span data-you hidden class="ml-1 inline-flex rounded-full bg-amber-200 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-amber-900">You</span>
            </span>
            <span data-c="prize" data-optional class="block text-xs text-gray-600 mt-0.5"></span>
        </span>

        <span data-c="result" data-optional class="shrink-0 font-mono tabular-nums text-sm text-gray-900 whitespace-nowrap"></span>
    </li>
</template>

{{-- ------------------------------------------------------------------
     The totals
------------------------------------------------------------------- --}}
<section data-b="cumulative" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
    <div class="px-5 sm:px-6 py-4 border-b border-gray-200 bg-gray-50">
        <h2 class="text-base font-bold text-gray-900">Standings</h2>
        <p data-b="cumulative-note" class="text-xs text-gray-600 mt-1"></p>
    </div>

    <table data-b="cumulative-table" hidden class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs font-bold uppercase tracking-wide text-gray-500">
                <th scope="col" class="pl-5 sm:pl-6 pr-2 py-2.5 w-12">Place</th>
                <th scope="col" class="px-2 py-2.5">Player</th>
                <th scope="col" class="px-2 py-2.5 text-right">Rounds Won</th>
                <th scope="col" class="pl-2 pr-5 sm:pr-6 py-2.5 text-right">Points</th>
            </tr>
        </thead>
        <tbody data-b="cumulative-rows" class="divide-y divide-gray-100"></tbody>
    </table>

    <p data-b="cumulative-empty" hidden class="px-5 sm:px-6 py-8 text-sm text-gray-500 text-center">
        Nobody has points yet.
    </p>

    <p data-b="cumulative-more" hidden class="px-5 sm:px-6 py-3 text-xs text-gray-500 border-t border-gray-100"></p>
</section>

<template data-b="cumulative-row-template">
    <tr class="data-[me]:bg-amber-50">
        <td data-c="rank" class="pl-5 sm:pl-6 pr-2 py-2.5 font-bold tabular-nums text-gray-900"></td>
        <td class="px-2 py-2.5 text-gray-900 break-words">
            <span data-c="name"></span>
            <span data-you hidden class="ml-1 inline-flex rounded-full bg-amber-200 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-amber-900">You</span>
        </td>
        <td data-c="won" class="px-2 py-2.5 text-right tabular-nums text-gray-700"></td>
        <td data-c="points" class="pl-2 pr-5 sm:pr-6 py-2.5 text-right font-bold tabular-nums text-gray-900"></td>
    </tr>
</template>
