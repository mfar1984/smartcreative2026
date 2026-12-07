<?php

namespace App\Support\Games;

use App\Games\ChecksReadiness;
use App\Games\GameRegistry;
use App\Models\GameChallenge;
use App\Support\LocalTime;
use App\Support\MailSettings;
use DateTimeInterface;

/**
 * What still stands between a draft challenge and opening it.
 *
 * Five things, each of which would otherwise be found out at the booth: the
 * public pages answering 404, a player waiting for a sign-in code that is never
 * sent, a challenge with nothing in it to play, a window that has already gone
 * by, and a prize handed over with no rules anybody agreed to.
 *
 * Every item says what is wrong and what to do about it, in words for the person
 * setting the challenge up. Opening is refused while any one of them fails, and
 * it is this same list that refuses it, so the screen and the rule cannot
 * disagree.
 */
final class ChallengeReadiness
{
    /**
     * @return array<int, array{key: string, label: string, ok: bool, detail: string}>
     */
    public static function check(GameChallenge $challenge, DateTimeInterface $now): array
    {
        return [
            self::masterSwitch(),
            self::mail(),
            self::games($challenge),
            self::window($challenge, $now),
            self::rules($challenge),
        ];
    }

    public static function ready(GameChallenge $challenge, DateTimeInterface $now): bool
    {
        foreach (self::check($challenge, $now) as $item) {
            if (! $item['ok']) {
                return false;
            }
        }

        return true;
    }

    private static function masterSwitch(): array
    {
        $on = GameSettings::enabled();

        return self::item(
            'switch',
            'Games are switched on',
            $on,
            $on
                ? 'The public games pages are open.'
                : 'Every public games page answers 404 until the master switch is on. Switch it on under Games, Settings, General.',
        );
    }

    private static function mail(): array
    {
        $configured = MailSettings::isConfigured();

        return self::item(
            'mail',
            'Outgoing e-mail is set up',
            $configured,
            $configured
                ? 'Sign-in codes can be sent.'
                : 'Players sign in with a code sent to their e-mail address, and nothing can be sent yet. Set it up under General Config, Mail.',
        );
    }

    private static function games(GameChallenge $challenge): array
    {
        $chosen = $challenge->games;
        $playable = $chosen->filter(fn ($game) => $game->is_active && GameRegistry::has($game->slug));

        if ($chosen->isEmpty()) {
            return self::item('games', 'At least one game is chosen', false, 'No game has been chosen. Edit the challenge and tick one.');
        }

        if ($playable->count() < $chosen->count()) {
            $off = $chosen->diff($playable)->pluck('name')->implode(', ');

            return self::item(
                'games',
                'Every chosen game can be played',
                false,
                sprintf('%s cannot be played at the moment. Switch it on in the Catalogue, or take it off this challenge.', $off),
            );
        }

        // A game can be switched on and still not be playable the way this
        // challenge has it set up. Only the game knows; it is asked.
        $problems = [];

        foreach ($chosen as $game) {
            $definition = GameRegistry::for($game);

            if ($definition instanceof ChecksReadiness) {
                $options = is_array($game->pivot->options ?? null) ? $game->pivot->options : [];

                foreach ($definition->readinessProblems($challenge, $options) as $problem) {
                    $problems[] = sprintf('%s: %s', $game->name, $problem);
                }
            }
        }

        if ($problems !== []) {
            return self::item('games', 'Every chosen game is set up', false, implode(' ', $problems));
        }

        return self::item('games', 'At least one game is chosen', true, $chosen->pluck('name')->implode(', ') . '.');
    }

    private static function window(GameChallenge $challenge, DateTimeInterface $now): array
    {
        $label = 'The window is still to come, or running now';

        if ($challenge->starts_at === null || $challenge->ends_at === null || $challenge->windowSeconds() === 0) {
            return self::item('window', $label, false, 'The start and the end have not both been set, or the end is not after the start.');
        }

        if ($challenge->roundCount() < 1 || $challenge->leftoverSeconds() !== 0) {
            return self::item(
                'window',
                $label,
                false,
                sprintf('The window does not divide into whole rounds of %d minutes. Edit the start, the end or the round length.', $challenge->round_minutes),
            );
        }

        if ($challenge->ends_at->getTimestamp() <= $now->getTimestamp()) {
            return self::item(
                'window',
                $label,
                false,
                sprintf('The window ended on %s. Move the start and the end to when the challenge will really run.', LocalTime::format($challenge->ends_at)),
            );
        }

        $rounds = $challenge->roundCount();

        return self::item(
            'window',
            $label,
            true,
            sprintf(
                '%s to %s: %d %s of %d minutes.',
                LocalTime::format($challenge->starts_at),
                LocalTime::format($challenge->ends_at),
                $rounds,
                $rounds === 1 ? 'round' : 'rounds',
                $challenge->round_minutes,
            ),
        );
    }

    private static function rules(GameChallenge $challenge): array
    {
        $written = trim((string) $challenge->rules) !== '';

        return self::item(
            'rules',
            'The rules are written',
            $written,
            $written
                ? 'Shown to every player before their first run.'
                : 'Players agree to the rules before they play, and a prize is awarded under them. Edit the challenge and write them.',
        );
    }

    private static function item(string $key, string $label, bool $ok, string $detail): array
    {
        return compact('key', 'label', 'ok', 'detail');
    }
}
