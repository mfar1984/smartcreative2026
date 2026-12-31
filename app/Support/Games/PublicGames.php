<?php

namespace App\Support\Games;

use App\Models\GameChallenge;
use App\Models\GameWinner;
use App\Models\QuizSession;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the public side of the website needs to know about games as a whole.
 *
 * Read from the header, which is drawn on every page of the website, and from
 * the /games page. Memoised for the request: the desktop menu and the mobile
 * menu both ask, and one visit should cost one query, not four.
 *
 * Follows the rule the Results menu and the basket already set in that header:
 * a menu item is only offered once there is something behind it. So "Games"
 * appears while the master switch is on AND there is a challenge to list or a
 * confirmed winner in the hall of fame, and at no other time.
 *
 * While the switch is off nothing here touches the challenges table at all.
 */
final class PublicGames
{
    /** @var Collection<int, GameChallenge>|null */
    private static ?Collection $running = null;

    /** @var Collection<int, GameChallenge>|null */
    private static ?Collection $finished = null;

    private static ?bool $hallOfFame = null;

    /**
     * Every challenge staff have opened and not yet closed, soonest first.
     *
     * Open or paused. One whose window has not begun is here too: staff opened
     * it, its page is public, and people can join it while they wait.
     *
     * @return Collection<int, GameChallenge>
     */
    public static function running(): Collection
    {
        if (! GameSettings::enabled()) {
            return new Collection();
        }

        return self::$running ??= GameChallenge::query()
            ->running()
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Challenges that closed recently enough to still be listed, latest first.
     *
     * "Recently" is the number of days in Games Settings. After that a challenge
     * is no longer listed; its page is still there for anybody who has the link.
     *
     * @return Collection<int, GameChallenge>
     */
    public static function finished(): Collection
    {
        $days = GameSettings::closedListingDays();

        if (! GameSettings::enabled() || $days === 0) {
            return new Collection();
        }

        return self::$finished ??= GameChallenge::query()
            ->where('status', GameChallenge::STATUS_CLOSED)
            ->where('closed_at', '>=', now()->subDays($days))
            ->orderByDesc('closed_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Whether the hall of fame has anybody in it: a confirmed winner who may be
     * named in public. Winners stay there after their challenge stops being
     * listed, so this is still true when nothing else is.
     */
    public static function hasHallOfFame(): bool
    {
        if (! GameSettings::enabled()) {
            return false;
        }

        return self::$hallOfFame ??= GameWinner::query()->shown()->exists()
            || QuizSession::query()->where('status', QuizSession::FINISHED)->where('hall_of_fame', true)->exists();
    }

    /** Whether a round is being played somewhere this minute. */
    public static function anyLive(): bool
    {
        $now = now();

        return self::running()->contains(
            fn (GameChallenge $challenge) => $challenge->starts_at <= $now && $challenge->ends_at > $now,
        );
    }

    /**
     * Nothing to show, so the menu item is left out altogether.
     *
     * Each question is only asked when the one before found nothing, which
     * keeps a busy day at one query.
     */
    public static function isEmpty(): bool
    {
        return self::running()->isEmpty() && self::finished()->isEmpty() && ! self::hasHallOfFame();
    }

    /** Forget what was read: after a round is settled within a request, and between tests. */
    public static function flush(): void
    {
        self::$running = null;
        self::$finished = null;
        self::$hallOfFame = null;
    }
}
