<?php

namespace App\Support\Games;

use App\Models\Setting;

/**
 * Settings for the Games module.
 *
 * Same shape as ShopSettings: keys are stored as "games.<name>" with "games" in
 * the group column, reads are memoised for the request, and flush() is called
 * after a save so the redirect draws the new values.
 *
 * Two kinds of value live here and they behave differently.
 *
 * The General, Sign-in and Fair Play values are read LIVE. Turning the master
 * switch off closes the public pages on the next request.
 *
 * The Defaults are COPIED onto a challenge when it is created, the same way a
 * tournament copies Tournament Settings. Changing the default round length next
 * month leaves a challenge already prepared exactly as it was.
 */
final class GameSettings
{
    public const GROUP = 'games';

    /**
     * Key => default, as stored: every value is a string.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        // General
        'enabled' => '0',
        'board_poll_seconds' => '10',
        'closed_listing_days' => '30',
        'open_play' => '0',

        // Sign-in
        'code_ttl_minutes' => '10',
        'code_max_attempts' => '5',
        'code_resend_seconds' => '60',
        'codes_per_ip_per_hour' => '30',

        // Defaults for a new challenge
        'round_minutes' => '60',
        'attempts_per_round' => '3',
        'entry_cutoff_seconds' => '180',
        'points_table' => '25, 18, 15, 12, 10, 8, 6, 4, 2, 1',
        'participation_points' => '1',
        'round_prize_places' => '1',
        'overall_prize_places' => '3',
        'one_round_prize_per_player' => '1',

        // Fair Play
        'time_tolerance_ms' => '2000',
        'network_grace_seconds' => '30',
        'flag_near_floor_percent' => '8',
        'flag_clock_gap_seconds' => '20',
    ];

    /**
     * Which keys each Settings tab saves. The screen and its validation both
     * read this, so a key cannot be shown on one tab and saved from another.
     *
     * @var array<string, array<int, string>>
     */
    public const TABS = [
        'general' => ['enabled', 'board_poll_seconds', 'closed_listing_days', 'open_play'],
        'signin' => ['code_ttl_minutes', 'code_max_attempts', 'code_resend_seconds', 'codes_per_ip_per_hour'],
        'defaults' => [
            'round_minutes', 'attempts_per_round', 'entry_cutoff_seconds', 'points_table',
            'participation_points', 'round_prize_places', 'overall_prize_places', 'one_round_prize_per_player',
        ],
        'fairplay' => ['time_tolerance_ms', 'network_grace_seconds', 'flag_near_floor_percent', 'flag_clock_gap_seconds'],
    ];

    /** @var array<string, string|null> */
    private static array $cache = [];

    private static bool $loaded = false;

    /* ---------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    public static function get(string $key): string
    {
        self::load();

        $value = self::$cache[$key] ?? null;

        if ($value === null || $value === '') {
            return self::DEFAULTS[$key] ?? '';
        }

        return $value;
    }

    /**
     * Every value, filled in with defaults. What the settings form draws.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $values = [];

        foreach (array_keys(self::DEFAULTS) as $key) {
            $values[$key] = self::get($key);
        }

        return $values;
    }

    /**
     * The whole group in one query, once per request.
     *
     * The master switch is asked on every public game request, and a settings
     * screen asks for nineteen keys. One read covers both.
     */
    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        self::$cache = [];

        foreach (Setting::readGroup(self::GROUP) as $key => $value) {
            self::$cache[substr($key, strlen(self::GROUP) + 1)] = $value;
        }

        self::$loaded = true;
    }

    /* ---------------------------------------------------------------------
     | Typed accessors
     * ------------------------------------------------------------------ */

    /**
     * The master switch.
     *
     * Off until somebody turns it on. A module that opened itself the moment
     * the code was deployed would put an empty games page on the live site.
     *
     * Off closes every public game address with a 404. It never closes the
     * admin screens: a challenge has to be prepared before it is switched on.
     */
    public static function enabled(): bool
    {
        return self::get('enabled') === '1';
    }

    /**
     * Open Play: chess between players, open to everybody who has signed in,
     * with no challenge and no join code. Off until staff turn it on, and never
     * on while the master switch is off.
     */
    public static function openPlay(): bool
    {
        return self::enabled() && self::get('open_play') === '1';
    }

    /** How often an open page asks for the board. Clamped: a pasted 0 would be a request storm. */
    public static function boardPollSeconds(): int
    {
        return self::clamp('board_poll_seconds', 5, 120);
    }

    public static function closedListingDays(): int
    {
        return self::clamp('closed_listing_days', 0, 365);
    }

    public static function codeTtlMinutes(): int
    {
        return self::clamp('code_ttl_minutes', 2, 60);
    }

    public static function codeMaxAttempts(): int
    {
        return self::clamp('code_max_attempts', 3, 10);
    }

    public static function codeResendSeconds(): int
    {
        return self::clamp('code_resend_seconds', 30, 600);
    }

    public static function codesPerIpPerHour(): int
    {
        return self::clamp('codes_per_ip_per_hour', 5, 500);
    }

    public static function timeToleranceMs(): int
    {
        return self::clamp('time_tolerance_ms', 0, 10000);
    }

    public static function networkGraceSeconds(): int
    {
        return self::clamp('network_grace_seconds', 5, 120);
    }

    public static function flagNearFloorPercent(): int
    {
        return self::clamp('flag_near_floor_percent', 0, 50);
    }

    public static function flagClockGapSeconds(): int
    {
        return self::clamp('flag_clock_gap_seconds', 5, 120);
    }

    /**
     * What a new challenge starts with, typed the way a challenge stores it.
     *
     * @return array<string, mixed>
     */
    public static function challengeDefaults(): array
    {
        return [
            'round_minutes' => self::clamp('round_minutes', 15, 240),
            'attempts_per_round' => self::clamp('attempts_per_round', 1, 20),
            'entry_cutoff_seconds' => self::clamp('entry_cutoff_seconds', 60, 600),
            'points_table' => self::pointsTable(),
            'participation_points' => self::clamp('participation_points', 0, 100),
            'round_prize_places' => self::clamp('round_prize_places', 0, 10),
            'overall_prize_places' => self::clamp('overall_prize_places', 0, 10),
            'one_round_prize_per_player' => self::get('one_round_prize_per_player') === '1',
        ];
    }

    /**
     * The default points table as place => points, first place first.
     *
     * @return array<int, int>
     */
    public static function pointsTable(): array
    {
        return self::parsePointsTable(self::get('points_table'))
            ?? self::parsePointsTable(self::DEFAULTS['points_table']);
    }

    /**
     * "25, 18, 15" as [1 => 25, 2 => 18, 3 => 15], or null when it is not a
     * points table.
     *
     * A table has to go down or stay level from one place to the next. One that
     * rises would pay second place more than first, and the leaderboard would
     * then reward finishing behind somebody.
     *
     * @return array<int, int>|null
     */
    public static function parsePointsTable(string $text): ?array
    {
        $parts = array_values(array_filter(
            array_map('trim', explode(',', $text)),
            fn (string $part) => $part !== '',
        ));

        if ($parts === [] || count($parts) > 50) {
            return null;
        }

        $table = [];
        $previous = null;

        foreach ($parts as $index => $part) {
            if (! ctype_digit($part) || (int) $part > 10000) {
                return null;
            }

            $points = (int) $part;

            if ($previous !== null && $points > $previous) {
                return null;
            }

            $table[$index + 1] = $points;
            $previous = $points;
        }

        return $table;
    }

    private static function clamp(string $key, int $low, int $high): int
    {
        return max($low, min($high, (int) self::get($key)));
    }

    /* ---------------------------------------------------------------------
     | Writing
     * ------------------------------------------------------------------ */

    public static function put(string $key, string $value): void
    {
        Setting::write(self::GROUP . '.' . $key, $value, self::GROUP);
    }

    /** Forget the per-request cache after a save, and between tests. */
    public static function flush(): void
    {
        self::$cache = [];
        self::$loaded = false;
    }
}
