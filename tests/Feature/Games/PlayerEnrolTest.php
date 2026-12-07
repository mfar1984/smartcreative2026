<?php

namespace Tests\Feature\Games;

use App\Mail\GameSignInCode;
use App\Models\CampaignContact;
use App\Models\GameChallenge;
use App\Models\GameEnrolment;
use Illuminate\Support\Facades\Mail;

/**
 * A challenge as the public sees it, and joining one.
 *
 * Joining is the moment a person accepts a set of rules and, if they choose,
 * agrees to hear from the company again. Both are things somebody may later be
 * asked to prove, so what is tested is what gets written down, and above all
 * what does not.
 *
 * The challenge every test uses has the join code BOOTH1, three one-hour rounds
 * from 10:00, and is looked at from 09:00 unless the test moves the clock.
 */
class PlayerEnrolTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
        Mail::fake();
    }

    private function at(string $time): void
    {
        $this->travelTo($this->localTime($time));
        $this->withSession(['last_activity_at' => now()->timestamp]);
    }

    /** Arrive the way the booth's QR code brings people. */
    private function scan(GameChallenge $challenge, string $code = 'BOOTH1')
    {
        return $this->get(route('games.challenge', ['challenge' => $challenge, 'code' => $code]));
    }

    private function join(GameChallenge $challenge, array $form = ['accept' => '1'])
    {
        return $this->from(route('games.challenge', $challenge))->post(route('games.enrol', $challenge), $form);
    }

    /* ---------------------------------------------------------------------
     | The page
     * ------------------------------------------------------------------ */

    public function test_a_challenge_still_being_prepared_does_not_exist_to_the_public(): void
    {
        $this->makeEverythingReady();
        $draft = $this->draft();
        $this->asPlayer();

        $this->get(route('games.challenge', $draft))->assertNotFound();
        $this->post(route('games.enrol', $draft), ['accept' => '1'])->assertNotFound();

        $this->assertSame(0, GameEnrolment::count());
    }

    public function test_with_games_switched_off_an_open_challenge_answers_not_found(): void
    {
        $challenge = $this->opened();
        $this->asPlayer();
        $this->switchGames(false);

        $this->get(route('games.challenge', $challenge))->assertNotFound();
        $this->post(route('games.enrol', $challenge), ['accept' => '1'])->assertNotFound();

        $this->assertSame(0, GameEnrolment::count());
    }

    public function test_a_passer_by_sees_the_challenge_its_rules_and_a_way_in(): void
    {
        $challenge = $this->opened();

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertSee('Rally Challenge')
            ->assertSee('Smart Rally. 3 attempts in every round of 60 minutes.')
            ->assertSee('Starting soon')
            ->assertSee('Round 1 starts on 12 Dec 2026, 10:00 am')
            ->assertSee('One run at a time. The quickest time in each round wins it.')
            ->assertSee('Want a go?')
            ->assertSee(route('games.join', ['challenge' => 'rally-challenge']), false)
            ->assertDontSee('Join The Challenge')
            // The join code is the booth's to give out, never the page's.
            ->assertDontSee('BOOTH1');
    }

    public function test_the_page_says_where_the_clock_stands(): void
    {
        $challenge = $this->opened();
        $page = route('games.challenge', $challenge);

        $this->at('11:20:00');
        $this->get($page)
            ->assertSee('On now')
            ->assertSee('Round 2 of 3, until 12:00 pm')
            ->assertSee('New runs can start until 11:57 am.');

        $this->at('11:58:00');
        $this->get($page)->assertSee('This round is taking no new runs. The next one starts at 12:00 pm.');

        $this->at('12:58:00');
        $this->get($page)->assertSee('The last round is taking no new runs.');

        // For the few seconds a late result is given to arrive.
        $this->at('13:00:20');
        $this->get($page)->assertSee('The last round has ended');

        // Then the page itself settles the last round, and the challenge is over.
        $this->at('13:10:00');
        $this->get($page)
            ->assertSee('This challenge is over')
            ->assertSee('It closed on 12 Dec 2026, 1:10 pm.');

        $this->assertTrue($challenge->refresh()->isClosed());
    }

    public function test_a_paused_challenge_says_so(): void
    {
        $challenge = $this->opened();
        $this->post(route('admin.games.challenges.pause', $challenge));

        $this->at('10:20:00');

        $this->get(route('games.challenge', $challenge))
            ->assertSee('Paused')
            ->assertSee('The staff have paused new runs for the moment.')
            ->assertDontSee('On now');
    }

    public function test_a_finished_challenge_is_still_readable_and_takes_nobody_new(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();
        $this->scan($challenge);

        $this->at('11:20:00');
        $this->post(route('admin.games.challenges.close', $challenge), ['confirm' => $challenge->slug]);

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertSee('This challenge is over')
            ->assertSee('It closed on 12 Dec 2026, 11:20 am.')
            ->assertDontSee('Join The Challenge')
            ->assertDontSee('Want a go?');

        // A form kept open from before the close gets the same answer.
        $this->join($challenge)->assertSessionHasErrors(['accept' => 'This challenge has finished, so nobody new can join it.']);

        $this->assertFalse($player->hasJoined($challenge));
    }

    /* ---------------------------------------------------------------------
     | Joining
     * ------------------------------------------------------------------ */

    public function test_a_signed_in_player_is_shown_the_rules_and_two_boxes_neither_ticked(): void
    {
        $challenge = $this->opened();
        $this->asPlayer($this->player(['display_name' => 'Aina']));
        $this->scan($challenge);

        $page = $this->get(route('games.challenge', $challenge))->assertOk();

        $page->assertSee('Join as Aina')
            ->assertSee('I accept the rules of this challenge, and I have read the')
            ->assertSee(route('legal.privacy'), false)
            ->assertSee('Tell me about future events and offers by e-mail.')
            ->assertSee('Optional. You can play without it, and stop it at any time.')
            ->assertSee('Join The Challenge')
            ->assertDontSee('name="join_code"', false);

        // Neither box arrives ticked. The marketing one above all.
        $this->assertSame(0, preg_match('/<input type="checkbox"[^>]*\schecked/', $page->getContent()));
    }

    public function test_joining_needs_the_rules_accepted(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();
        $this->scan($challenge);

        foreach ([[], ['accept' => '0'], ['marketing' => '1']] as $form) {
            $this->join($challenge, $form)
                ->assertRedirect(route('games.challenge', $challenge))
                ->assertSessionHasErrors(['accept' => 'Tick the box to accept the rules and the privacy policy before joining.']);
        }

        $this->assertFalse($player->hasJoined($challenge));
        $this->assertFalse($player->refresh()->marketing_consent);
        $this->assertSame(0, CampaignContact::count());
    }

    public function test_joining_records_that_the_rules_were_accepted_when_and_from_where(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer($this->player(['display_name' => 'Aina']));
        $this->scan($challenge);

        $this->join($challenge)
            ->assertRedirect(route('games.challenge', $challenge))
            ->assertSessionHas('status', 'You are in, Aina. Good luck.');

        $enrolment = GameEnrolment::firstOrFail();

        $this->assertSame($challenge->id, $enrolment->game_challenge_id);
        $this->assertSame($player->id, $enrolment->game_player_id);
        $this->assertSame(now()->getTimestamp(), $enrolment->rules_accepted_at->getTimestamp());
        $this->assertSame('127.0.0.1', $enrolment->joined_ip);

        $this->get(route('games.challenge', $challenge))
            ->assertSee('You are in')
            ->assertSee('Playing as Aina')
            ->assertDontSee('Join The Challenge');

        $this->get(route('games.me'))->assertSee('Rally Challenge');
    }

    public function test_joining_twice_joins_once(): void
    {
        $challenge = $this->opened();
        $this->asPlayer();
        $this->scan($challenge);

        $this->join($challenge);
        $first = GameEnrolment::firstOrFail()->rules_accepted_at;

        $this->travel(5)->minutes();

        $this->join($challenge)->assertSessionHas('status', 'You have already joined this challenge.');

        $this->assertSame(1, GameEnrolment::count());
        $this->assertTrue($first->equalTo(GameEnrolment::firstOrFail()->rules_accepted_at));
    }

    public function test_a_visitor_who_is_not_signed_in_is_sent_to_sign_in_and_comes_back(): void
    {
        $challenge = $this->opened();
        auth()->logout();
        $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        $this->join($challenge)->assertRedirect(route('games.join'));

        $this->assertSame(0, GameEnrolment::count());

        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $this->post(route('games.verify.check'), ['code' => $this->lastCode()])
            ->assertRedirect(route('games.challenge', $challenge));
    }

    public function test_a_banned_player_reads_the_page_as_a_passer_by_and_cannot_join(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer($this->player(['display_name' => 'Aina', 'banned_at' => now(), 'banned_reason' => 'x']));
        $this->scan($challenge);

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertDontSee('Join as Aina')
            ->assertDontSee('Join The Challenge');

        $this->join($challenge)->assertRedirect(route('games.join'));

        $this->assertFalse($player->hasJoined($challenge));
    }

    /* ---------------------------------------------------------------------
     | The join code
     * ------------------------------------------------------------------ */

    public function test_the_qr_link_carries_the_code_and_the_address_is_tidied_at_once(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();

        // Straight back to the plain address, so the code is not left in the bar
        // to be shared along with the link.
        $this->scan($challenge)->assertRedirect(route('games.challenge', $challenge));

        $this->get(route('games.challenge', $challenge))->assertDontSee('name="join_code"', false);

        $this->join($challenge)->assertSessionHasNoErrors();

        $this->assertTrue($player->hasJoined($challenge));
    }

    public function test_the_code_survives_signing_in_between_scanning_and_joining(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        // Scan first, as a stranger; sign in; choose a name; join. Nothing typed twice.
        $this->scan($challenge);
        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $this->post(route('games.verify.check'), ['code' => $this->lastCode()])->assertRedirect(route('games.me'));
        $this->put(route('games.me.update'), ['display_name' => 'Aina'])->assertRedirect(route('games.challenge', $challenge));

        $this->join($challenge)->assertSessionHasNoErrors();

        $this->assertSame(1, GameEnrolment::count());
    }

    public function test_the_sign_in_message_carries_the_way_back_and_the_join_code(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        $this->scan($challenge, 'booth1');
        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);

        $link = route('games.challenge', ['challenge' => $challenge, 'code' => 'BOOTH1']);

        Mail::assertSent(GameSignInCode::class, fn (GameSignInCode $mail) => $mail->challengeName === $challenge->name
            && $mail->challengeUrl === $link
            && $mail->joinCode === 'BOOTH1');

        $html = Mail::sent(GameSignInCode::class)->last()->render();

        $this->assertStringContainsString(e($link), $html);
        $this->assertStringContainsString('Join code', $html);
        $this->assertStringContainsString('BOOTH1', $html);
    }

    public function test_the_link_in_the_message_works_in_a_browser_that_remembers_nothing(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        $this->scan($challenge);
        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);

        $mail = Mail::sent(GameSignInCode::class)->last();

        // The message is opened somewhere else: no session, nobody signed in.
        $this->flushSession();

        $this->get($mail->challengeUrl)->assertRedirect(route('games.challenge', $challenge));
        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->post(route('games.join.send'), ['email' => 'aina@example.test'])->assertRedirect(route('games.verify'));
        $this->post(route('games.verify.check'), ['code' => $mail->code])->assertRedirect(route('games.me'));
        $this->put(route('games.me.update'), ['display_name' => 'Aina'])->assertRedirect(route('games.challenge', $challenge));

        $this->get(route('games.challenge', $challenge))->assertDontSee('name="join_code"', false);
        $this->join($challenge)->assertSessionHasNoErrors();

        $this->assertSame(1, GameEnrolment::count());
    }

    public function test_the_message_tells_nobody_a_join_code_they_did_not_have(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        // A guess on the link, and then no code at all.
        $this->scan($challenge, 'GUESS');
        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);

        $mail = Mail::sent(GameSignInCode::class)->last();

        $this->assertNull($mail->joinCode);
        $this->assertSame(route('games.challenge', $challenge), $mail->challengeUrl);
        $this->assertStringNotContainsString('BOOTH1', $mail->render());
    }

    public function test_a_sign_in_that_is_for_no_challenge_sends_the_code_alone(): void
    {
        $this->opened();
        auth()->logout();

        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);

        $mail = Mail::sent(GameSignInCode::class)->last();

        $this->assertNull($mail->challengeUrl);
        $this->assertNull($mail->joinCode);
        $this->assertStringNotContainsString('Join code', $mail->render());
    }

    public function test_without_the_code_the_form_asks_for_it_and_joining_is_refused(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();

        $this->get(route('games.challenge', $challenge))
            ->assertSee('name="join_code"', false)
            ->assertSee('The code is on the poster at');

        $this->join($challenge)->assertSessionHasErrors([
            'join_code' => 'This challenge is for people at the event. Scan the QR code at the booth, or type the join code shown there.',
        ]);

        $this->join($challenge, ['accept' => '1', 'join_code' => 'BOOTH2'])->assertSessionHasErrors([
            'join_code' => 'That is not the join code for this challenge. It is on the poster at the booth.',
        ]);

        $this->assertFalse($player->hasJoined($challenge));
    }

    public function test_a_wrong_code_on_the_link_is_the_same_as_none(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();

        $this->scan($challenge, 'GUESS');

        $this->get(route('games.challenge', $challenge))->assertSee('name="join_code"', false);
        $this->join($challenge)->assertSessionHasErrors('join_code');

        $this->assertFalse($player->hasJoined($challenge));
    }

    public function test_the_code_can_be_typed_off_the_poster_in_any_capitals(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();

        $this->join($challenge, ['accept' => '1', 'join_code' => ' booth1 '])->assertSessionHasNoErrors();

        $this->assertTrue($player->hasJoined($challenge));
    }

    public function test_the_code_for_one_challenge_does_not_open_another(): void
    {
        $first = $this->opened();
        $second = $this->opened(['name' => 'Evening Sprint', 'slug' => 'evening-sprint', 'join_code' => 'NIGHT9']);
        $player = $this->asPlayer();

        $this->scan($first);

        $this->join($second)->assertSessionHasErrors('join_code');
        $this->join($second, ['accept' => '1', 'join_code' => 'BOOTH1'])->assertSessionHasErrors('join_code');

        $this->assertFalse($player->hasJoined($second));

        $this->join($first)->assertSessionHasNoErrors();
        $this->assertTrue($player->hasJoined($first));
    }

    public function test_a_challenge_with_no_join_code_is_open_to_anybody_with_the_link(): void
    {
        $challenge = $this->opened(['join_code' => '']);
        $player = $this->asPlayer();

        $this->get(route('games.challenge', $challenge))->assertDontSee('name="join_code"', false);

        $this->join($challenge)->assertSessionHasNoErrors();

        $this->assertTrue($player->hasJoined($challenge));
    }

    /* ---------------------------------------------------------------------
     | Marketing consent
     * ------------------------------------------------------------------ */

    public function test_leaving_the_box_empty_adds_nobody_to_campaign_contacts(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer();
        $this->scan($challenge);

        $this->join($challenge);

        $player->refresh();

        $this->assertTrue($player->hasJoined($challenge));
        $this->assertFalse($player->marketing_consent);
        $this->assertNull($player->consent_recorded_at);
        $this->assertNull($player->consent_ip);
        $this->assertSame(0, CampaignContact::count());
    }

    public function test_ticking_the_box_records_the_consent_and_adds_the_person_as_coming_from_games(): void
    {
        $challenge = $this->opened();
        $player = $this->asPlayer($this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']));
        $this->scan($challenge);

        $this->join($challenge, ['accept' => '1', 'marketing' => '1'])->assertSessionHasNoErrors();

        $player->refresh();

        $this->assertTrue($player->marketing_consent);
        $this->assertSame(now()->getTimestamp(), $player->consent_recorded_at->getTimestamp());
        $this->assertSame('127.0.0.1', $player->consent_ip);

        $contact = CampaignContact::firstOrFail();

        $this->assertSame('aina@example.test', $contact->email);
        $this->assertSame('Aina', $contact->name);
        $this->assertTrue((bool) $contact->consent_email);
        $this->assertFalse((bool) $contact->consent_sms);
        $this->assertSame(CampaignContact::SOURCE_GAME, $contact->consent_source);
        $this->assertSame('game', $contact->consent_source);
        $this->assertSame('127.0.0.1', $contact->consent_ip);
        $this->assertNotNull($contact->consented_at);
    }

    public function test_an_empty_box_does_not_withdraw_a_consent_given_some_other_way(): void
    {
        CampaignContact::absorb('aina@example.test', null, 'Nur Aina', true, CampaignContact::SOURCE_REGISTRATION, '198.51.100.7');

        $challenge = $this->opened();
        $this->asPlayer($this->player(['email' => 'aina@example.test']));
        $this->scan($challenge);

        $this->join($challenge);

        $contact = CampaignContact::firstOrFail();

        $this->assertSame(1, CampaignContact::count());
        $this->assertTrue((bool) $contact->consent_email);
        $this->assertSame(CampaignContact::SOURCE_REGISTRATION, $contact->consent_source);
        $this->assertNull($contact->unsubscribed_at);
    }

    public function test_ticking_the_box_for_somebody_already_a_contact_makes_no_second_one(): void
    {
        CampaignContact::absorb('aina@example.test', null, 'Nur Aina', false, CampaignContact::SOURCE_REGISTRATION);

        $challenge = $this->opened();
        $this->asPlayer($this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']));
        $this->scan($challenge);

        $this->join($challenge, ['accept' => '1', 'marketing' => '1']);

        $contact = CampaignContact::firstOrFail();

        $this->assertSame(1, CampaignContact::count());
        $this->assertTrue((bool) $contact->consent_email);
        $this->assertSame('game', $contact->consent_source);

        // The fuller name already on file is kept over a leaderboard nickname.
        $this->assertSame('Nur Aina', $contact->name);
    }

    public function test_somebody_who_has_agreed_is_not_asked_again_and_stays_agreed(): void
    {
        $first = $this->opened(['join_code' => '']);
        $second = $this->opened(['name' => 'Evening Sprint', 'slug' => 'evening-sprint', 'join_code' => '']);
        $player = $this->asPlayer();

        $this->join($first, ['accept' => '1', 'marketing' => '1']);
        $agreedAt = $player->refresh()->consent_recorded_at;

        $this->travel(3)->hours();
        $this->withSession(['last_activity_at' => now()->timestamp]);

        $this->get(route('games.challenge', $second))
            ->assertSee('Join The Challenge')
            ->assertDontSee('Tell me about future events and offers by e-mail.');

        $this->join($second)->assertSessionHasNoErrors();

        $player->refresh();

        $this->assertTrue($player->marketing_consent);
        $this->assertTrue($agreedAt->equalTo($player->consent_recorded_at));
        $this->assertSame(2, GameEnrolment::count());
        $this->assertSame(1, CampaignContact::count());
    }

    /* ---------------------------------------------------------------------
     | What staff see of it
     * ------------------------------------------------------------------ */

    public function test_the_admin_page_gives_the_public_address_and_the_link_for_the_qr_code(): void
    {
        $challenge = $this->opened();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('href="' . route('games.challenge', $challenge) . '"', false)
            ->assertSee('Open to the public now.')
            ->assertSee('QR Code For The Booth')
            ->assertSee('with the join code already filled in')
            ->assertSee(e(route('games.challenge', ['challenge' => $challenge, 'code' => 'BOOTH1'])), false);

        $draft = $this->draft(['name' => 'Later', 'slug' => 'later', 'join_code' => '']);

        $this->get(route('admin.games.challenges.show', $draft))
            ->assertSee('until the challenge is opened.')
            ->assertSee('This challenge has no join code')
            ->assertDontSee('with the join code already filled in');
    }
}
