<?php

namespace App\Services\Games;

use App\Mail\GameSignInCode;
use App\Models\GameChallenge;
use App\Models\GameLoginCode;
use App\Models\GamePlayer;
use App\Models\User;
use App\Support\Games\GameSettings;
use App\Support\MailSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Request;

/**
 * Proving an e-mail address belongs to the person typing it, with a code.
 *
 * A sibling of CollectionVerifier, on purpose, and not built on top of it. That
 * one is tied to a telephone number and the SMS gateway; the rules are the same
 * here and the transport is not. The three rules:
 *
 *   1. The code is hashed before it touches the database, so a live code cannot
 *      be read out of the table by anybody who can read the table.
 *   2. The code belongs to one address. It is looked up by the address and never
 *      by its own value, so a code sent to one person opens nobody else's door.
 *   3. The code is spent on success, and spent on failure once the tries run out.
 *
 * Sent inside the request that asked for it. Not queued, and that is not an
 * oversight: the queue here runs from cron once a minute, so a queued code
 * reaches a person standing at a booth up to a minute late, and a failure would
 * be discovered by nobody. Sending now means a failure is on their screen now.
 */
class PlayerLoginCodes
{
    /**
     * Days a code's row is kept, spent or not.
     *
     * Long enough to look into a complaint about a sign-in after an event; the
     * privacy policy promises this figure. There is no cron here, so old rows
     * are cleared whenever a new code is issued, which is often while games are
     * running and never matters while they are not.
     */
    public const KEEP_DAYS = 30;

    /* ---------------------------------------------------------------------
     | Issuing
     * ------------------------------------------------------------------ */

    /**
     * Send a fresh six-digit code to an address, or hand one to staff.
     *
     * With `$issuedBy` it is a booth pass: nothing is e-mailed, the digits come
     * back in the result to be shown once on that staff member's screen, and the
     * row records who issued it. The sending limits do not apply, because they
     * exist to stop a stranger making this site mail people, and a booth pass
     * mails nobody.
     *
     * With `$for`, the e-mail also carries a link back to that challenge, and
     * with `$joinCode` the challenge's join code, on the link and in words.
     * The join code is checked here and left out unless it is the right one,
     * so this never tells anybody a code they did not already have.
     *
     * @throws LoginCodeRefused  by our own limits; says when to try again
     * @throws LoginCodeNotSent  the mail could not be handed over
     */
    public function issue(string $email, ?User $issuedBy = null, ?GameChallenge $for = null, ?string $joinCode = null): IssuedLoginCode
    {
        $email = GamePlayer::normaliseEmail($email);
        $ip = Request::ip();

        if ($issuedBy === null) {
            if ($retryAt = $this->retryAt($email)) {
                throw LoginCodeRefused::tooSoon($retryAt);
            }

            if ($ip !== null && $this->sentFromSince($ip, now()->subHour()) >= GameSettings::codesPerIpPerHour()) {
                throw LoginCodeRefused::networkBusy();
            }
        }

        /*
         | The only place the digits exist on this side. Hashed on the way into
         | the table, put in the message or the staff screen below, and assigned
         | nowhere that outlives the request: not the model, not a log line.
         */
        $digits = $this->freshCode();

        GameLoginCode::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        $code = DB::transaction(function () use ($email, $digits, $issuedBy, $ip) {
            // One live code per address, so "the code" is never ambiguous and an
            // older message cannot be read out in place of the newest.
            $this->live($email)->update(['burned_at' => now()]);

            return GameLoginCode::create([
                'email' => $email,
                'code_hash' => Hash::make($digits),
                'attempts' => 0,
                'max_attempts' => GameSettings::codeMaxAttempts(),
                'expires_at' => now()->addMinutes(GameSettings::codeTtlMinutes()),
                'issued_by' => $issuedBy?->getKey(),
                'issued_ip' => $ip,
            ]);
        });

        if ($issuedBy !== null) {
            $code->forceFill(['sent_at' => now()])->save();

            return new IssuedLoginCode($code, $digits);
        }

        try {
            MailSettings::apply();

            Mail::to($email)->send($this->message($digits, $for, $joinCode));
        } catch (\Throwable $e) {
            /*
             | Nobody received this one, so it must not sit there holding the
             | resend limit shut. Burned rather than deleted: the row is the
             | record that a send was tried and failed. `sent_at` stays null,
             | which is what both limits count, so the next try goes at once.
             */
            $code->forceFill(['burned_at' => now()])->save();

            // The reason is for whoever reads the log. The visitor is told only
            // that it did not go: a mail server's error text is no use to them
            // and can name hosts and accounts.
            Log::warning('A games sign-in code could not be sent.', ['error' => $e->getMessage()]);

            throw new LoginCodeNotSent(previous: $e);
        }

        // What makes the code usable, and what starts the resend limit. Set
        // only once the mailer has taken the message.
        $code->forceFill(['sent_at' => now()])->save();

        return new IssuedLoginCode($code);
    }

    /* ---------------------------------------------------------------------
     | Verifying
     * ------------------------------------------------------------------ */

    public function verify(string $email, string $entered): LoginCodeCheck
    {
        $email = GamePlayer::normaliseEmail($email);
        $entered = preg_replace('/\D+/', '', $entered) ?? '';

        /** @var GameLoginCode|null $code */
        $code = $this->pending($email)->first();

        if ($code === null) {
            return new LoginCodeCheck(LoginCodeCheck::NONE);
        }

        if ($code->hasExpired()) {
            $code->forceFill(['burned_at' => now()])->save();

            return new LoginCodeCheck(LoginCodeCheck::EXPIRED);
        }

        if ($entered === '' || ! Hash::check($entered, $code->code_hash)) {
            $code->increment('attempts');
            $code->refresh();

            if ($code->attemptsLeft() <= 0) {
                $code->forceFill(['burned_at' => now()])->save();

                return new LoginCodeCheck(LoginCodeCheck::BURNED);
            }

            return new LoginCodeCheck(LoginCodeCheck::WRONG, $code->attemptsLeft());
        }

        // Single use. Both set together, so there is no moment in which a code
        // that has been accepted could be accepted again.
        $code->forceFill(['verified_at' => now(), 'burned_at' => now()])->save();

        return new LoginCodeCheck(LoginCodeCheck::VERIFIED);
    }

    /* ---------------------------------------------------------------------
     | Asking about state
     * ------------------------------------------------------------------ */

    /**
     * When another code may be e-mailed to this address, or null when one may go now.
     *
     * Counted from the last code that was actually sent, so a failed send can be
     * retried at once. A booth pass does not start it: staff reading a code out
     * should not stop the player's own e-mail arriving.
     */
    public function retryAt(string $email): ?Carbon
    {
        $last = GameLoginCode::query()
            ->where('email', GamePlayer::normaliseEmail($email))
            ->whereNull('issued_by')
            ->whereNotNull('sent_at')
            ->max('sent_at');

        if ($last === null) {
            return null;
        }

        $at = Carbon::parse($last)->addSeconds(GameSettings::codeResendSeconds());

        return $at->isFuture() ? $at : null;
    }

    /** Whether a code is waiting to be entered for this address. */
    public function hasPending(string $email): bool
    {
        return $this->pending(GamePlayer::normaliseEmail($email))->exists();
    }

    /** Forget every code ever issued for an address. For anonymising a player. */
    public function forget(string $email): void
    {
        GameLoginCode::where('email', GamePlayer::normaliseEmail($email))->delete();
    }

    /* ---------------------------------------------------------------------
     | Internals
     * ------------------------------------------------------------------ */

    private function message(string $digits, ?GameChallenge $for, ?string $joinCode): GameSignInCode
    {
        if ($for === null) {
            return new GameSignInCode($digits, GameSettings::codeTtlMinutes());
        }

        // Written as the challenge has it, whatever capitals it was typed in.
        $held = $for->needsJoinCode() && $joinCode !== null && $for->acceptsJoinCode($joinCode)
            ? $for->join_code
            : null;

        return new GameSignInCode(
            $digits,
            GameSettings::codeTtlMinutes(),
            $for->name,
            route('games.challenge', ['challenge' => $for] + ($held !== null ? ['code' => $held] : [])),
            $held,
        );
    }

    /**
     * Six digits, from the cryptographic generator.
     *
     * random_int and not rand or mt_rand: everything rests on the code being
     * unguessable, and the fast generators are seeded predictably enough that a
     * run of codes can be reconstructed from a few of them.
     */
    private function freshCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Codes that went out and have not been spent, newest first.
     *
     * Expiry is deliberately not in this clause. An expired code still has to be
     * found, so the person can be told it expired rather than that there is no
     * code at all.
     */
    private function pending(string $email): Builder
    {
        return GameLoginCode::query()
            ->where('email', $email)
            ->whereNotNull('sent_at')
            ->whereNull('verified_at')
            ->whereNull('burned_at')
            ->orderByDesc('id');
    }

    private function live(string $email): Builder
    {
        return GameLoginCode::query()
            ->where('email', $email)
            ->whereNull('verified_at')
            ->whereNull('burned_at');
    }

    private function sentFromSince(string $ip, Carbon $since): int
    {
        return GameLoginCode::query()
            ->where('issued_ip', $ip)
            ->whereNull('issued_by')
            ->where('sent_at', '>=', $since)
            ->count();
    }
}
