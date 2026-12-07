<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The six digits that sign somebody in to play.
 *
 * NOT ShouldQueue, and it must stay that way. The queue runs from cron once a
 * minute; a person standing at a booth with their phone out would wait up to a
 * minute for a code that is only useful now, and a failed send would be found
 * by nobody. PlayerLoginCodes sends this inside the request and reports a
 * failure to the person who asked.
 *
 * No SerializesModels and no model: the digits are a plain string that exists
 * for the length of the request.
 *
 * When the person was on their way to a challenge, the message also carries
 * the way back to it: its name, a link, and its join code if they arrived
 * holding the right one. The join code is needed to join, and a session does
 * not always survive the trip to the inbox: the message is often opened in
 * another browser, where nothing is remembered. The join code is only ever
 * put here for somebody who already had it.
 */
class GameSignInCode extends Mailable
{
    public function __construct(
        public string $code,
        public int $validMinutes,
        public ?string $challengeName = null,
        public ?string $challengeUrl = null,
        public ?string $joinCode = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            // The code is in the subject so it can be read off a lock-screen
            // notification without opening the message.
            subject: sprintf('%s is your code to play', $this->code),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.game-sign-in-code',
            with: [
                'siteName' => config('app.name'),
            ],
        );
    }
}
