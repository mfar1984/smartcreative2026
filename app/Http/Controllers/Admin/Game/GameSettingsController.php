<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use Closure;
use Illuminate\Http\Request;

/**
 * Settings shared by every game and every challenge.
 *
 * Four tabs, and they are not all the same kind of setting:
 *
 * General, Sign-in and Fair Play take effect at once. The master switch is on
 * General, and turning it off closes the public pages on the next request.
 *
 * Defaults are a starting point. A new challenge copies them when it is created,
 * so changing a default never reaches into a challenge already prepared.
 *
 * The keys, their defaults and which tab saves which all live in GameSettings,
 * so this screen cannot drift from the code that reads the values back.
 */
class GameSettingsController extends Controller
{
    use ChecksGamePermission;

    /**
     * @var array<string, array<string, string>>
     */
    private const TAB_INTRO = [
        'general' => [
            'label' => 'General',
            'icon' => 'sliders',
            'title' => 'General',
            'description' => 'Whether the public can reach the games at all, and how the public pages behave.',
            'accent' => 'blue',
        ],
        'signin' => [
            'label' => 'Sign-in',
            'icon' => 'mail',
            'title' => 'Player Sign-in',
            'description' => 'Players sign in with a six digit code sent to their e-mail address. No password.',
            'accent' => 'green',
        ],
        'defaults' => [
            'label' => 'Defaults',
            'icon' => 'clipboard',
            'title' => 'Challenge Defaults',
            'description' => 'What a new challenge starts with. Each challenge can change any of them.',
            'accent' => 'amber',
        ],
        'fairplay' => [
            'label' => 'Fair Play',
            'icon' => 'shield',
            'title' => 'Fair Play',
            'description' => 'How much slack a reported result is given, and what gets a second look.',
            'accent' => 'purple',
        ],
    ];

    /** Keys stored as "1" or "0". An unticked box has to be written, not skipped. */
    private const SWITCHES = ['enabled', 'one_round_prize_per_player', 'open_play'];

    public function index(Request $request)
    {
        $this->need($request, 'games.settings.view');

        $tab = array_key_exists((string) $request->query('tab'), self::TAB_INTRO)
            ? (string) $request->query('tab')
            : 'general';

        return view('admin.game.settings', [
            'tabs' => collect(self::TAB_INTRO)
                ->map(fn (array $definition) => [
                    'label' => $definition['label'],
                    'icon' => $definition['icon'],
                ])
                ->all(),

            'activeTab' => $tab,
            'intro' => self::TAB_INTRO[$tab],
            'route' => 'admin.games.settings.index',
            'values' => GameSettings::all(),
            'canUpdate' => $request->user()->hasPermission('games.settings.update'),
        ]);
    }

    public function update(Request $request, string $tab)
    {
        $this->need($request, 'games.settings.update');

        if (! array_key_exists($tab, self::TAB_INTRO)) {
            abort(404);
        }

        $data = $request->validate($this->rulesFor($tab), [
            'entry_cutoff_seconds.min' => 'An entry cut-off under 60 seconds leaves no time to load the game and finish a run before the round ends.',
            'round_minutes.min' => 'A round shorter than 15 minutes loses too much of itself to the entry cut-off.',
            'board_poll_seconds.min' => 'Asking for the board more often than every 5 seconds is a load on the server for no visible gain.',
        ]);

        $before = GameSettings::all();

        // Only the keys this tab owns, whatever else was posted.
        foreach (GameSettings::TABS[$tab] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            GameSettings::put($key, $this->stored($key, $data[$key]));
        }

        GameSettings::flush();

        $after = GameSettings::all();

        AdminLogger::activity('games.settings.update', $this->describe($tab, $before, $after));
        AdminLogger::audit(
            new Setting(['key' => GameSettings::GROUP . '.*', 'group' => GameSettings::GROUP]),
            'settings.updated',
            $before,
            $after,
        );

        return redirect()
            ->route('admin.games.settings.index', ['tab' => $tab])
            ->with('status', $this->savedMessage($tab, $before, $after));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rulesFor(string $tab): array
    {
        return match ($tab) {
            'general' => [
                'enabled' => ['required', 'boolean'],
                'board_poll_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'closed_listing_days' => ['required', 'integer', 'min:0', 'max:365'],
                // Asked for only when the form sent it, so an older form still saves.
                'open_play' => ['sometimes', 'boolean'],
            ],
            'signin' => [
                'code_ttl_minutes' => ['required', 'integer', 'min:2', 'max:60'],
                'code_max_attempts' => ['required', 'integer', 'min:3', 'max:10'],
                'code_resend_seconds' => ['required', 'integer', 'min:30', 'max:600'],
                'codes_per_ip_per_hour' => ['required', 'integer', 'min:5', 'max:500'],
            ],
            'defaults' => [
                'round_minutes' => ['required', 'integer', 'min:15', 'max:240'],
                'attempts_per_round' => ['required', 'integer', 'min:1', 'max:20'],
                'entry_cutoff_seconds' => ['required', 'integer', 'min:60', 'max:600'],
                'points_table' => ['required', 'string', 'max:300', $this->pointsTableRule()],
                'participation_points' => ['required', 'integer', 'min:0', 'max:100'],
                'round_prize_places' => ['required', 'integer', 'min:0', 'max:10'],
                'overall_prize_places' => ['required', 'integer', 'min:0', 'max:10'],
                'one_round_prize_per_player' => ['required', 'boolean'],
            ],
            default => [
                'time_tolerance_ms' => ['required', 'integer', 'min:0', 'max:10000'],
                'network_grace_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'flag_near_floor_percent' => ['required', 'integer', 'min:0', 'max:50'],
                'flag_clock_gap_seconds' => ['required', 'integer', 'min:5', 'max:120'],
            ],
        };
    }

    private function pointsTableRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (GameSettings::parsePointsTable((string) $value) === null) {
                $fail('The points table is whole numbers separated by commas, first place first, never rising from one place to the next. For example: 25, 18, 15, 12, 10, 8, 6, 4, 2, 1.');
            }
        };
    }

    /** A validated value as the settings table holds it. */
    private function stored(string $key, mixed $value): string
    {
        if (in_array($key, self::SWITCHES, true)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        if ($key === 'points_table') {
            // Written back tidied, so "25,18 , 15" is not what the next person reads.
            return implode(', ', GameSettings::parsePointsTable((string) $value) ?? []);
        }

        return (string) (int) $value;
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     */
    private function describe(string $tab, array $before, array $after): string
    {
        if ($before['enabled'] !== $after['enabled']) {
            return $after['enabled'] === '1'
                ? 'Switched the Games module on. Its public pages are reachable.'
                : 'Switched the Games module off. Its public pages answer 404.';
        }

        if ($before['open_play'] !== $after['open_play']) {
            return $after['open_play'] === '1'
                ? 'Switched Open Play on. Players can play chess against each other.'
                : 'Switched Open Play off. Its pages answer 404.';
        }

        return sprintf('Updated game %s settings.', self::TAB_INTRO[$tab]['label']);
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     */
    private function savedMessage(string $tab, array $before, array $after): string
    {
        if ($before['enabled'] !== $after['enabled']) {
            return $after['enabled'] === '1'
                ? 'Games are switched on. The public games pages are now reachable.'
                : 'Games are switched off. Every public games page now answers 404; the admin screens still work.';
        }

        return $tab === 'defaults'
            ? 'Defaults saved. Challenges already created keep the values they were created with.'
            : 'Settings saved.';
    }
}
