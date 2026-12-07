{{--
    A page that is nothing but a game.

    Not the site's layout. A game takes the whole screen, and on a phone the
    header, the menu and the footer would all be in the way of the one thing the
    page is for. So this is a bare document: the game's own script and
    stylesheet, one element for it to draw in, and nothing else.

    THE AGREEMENT BETWEEN THIS PAGE AND A GAME'S CLIENT is two ids.

      #<slug>-root    where the game mounts itself. The page does not know which
                      game it is showing; it loads whichever entry the game's
                      definition names.

      #game-config    a block of JSON, present when the game is being played for
                      real: where to ask for a run, where to send its result,
                      what the round plays. A page without it (Test Drive) is a
                      game with no server behind it, and the client drives with
                      nothing recorded. See resources/js/games/shared/api.js.

    The block is JSON in a <script type="application/json">, not variables in a
    <script>: nothing in it is ever run, so nothing a challenge or a player is
    called can become code. JSON_HEX_TAG keeps a "</script>" inside a name from
    ending the block early.

    viewport-fit=cover lets the game draw under the notch, and its own stylesheet
    keeps the clock and the buttons clear of it. user-scalable=no because a pinch
    in the middle of a bend should not zoom the page.

    @param string      $title
    @param string      $rootId  the element the game mounts on
    @param string      $entry   the Vite entry for the game's client
    @param array|null  $config  what the client is told, or null for none
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0b1220">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <style>
        html, body { margin: 0; height: 100%; background: #0b1220; }
        .game-noscript { margin: 0; padding: 2rem; color: #fff; font: 1rem/1.5 system-ui, sans-serif; text-align: center; }
    </style>
    @if (! empty($config))
        <script type="application/json" id="game-config">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
    @endif
    @vite($entry)
</head>
<body>
    <div id="{{ $rootId }}"></div>
    <noscript><p class="game-noscript">This game needs JavaScript, which is switched off in this browser.</p></noscript>
</body>
</html>
