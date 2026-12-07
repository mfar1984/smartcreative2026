<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who won what: the frozen record.
 *
 * A row is written when staff press Confirm, copied from the round's results as
 * they stood at that moment: the name, the place, the result and the points.
 * Nothing reads them back through the player afterwards, so a name changed,
 * a ban or an anonymisation later does not change who is on record as having
 * won. Like tournament_champions.
 *
 * round_sequence 0 is the overall standing, and not a null round: MySQL treats
 * two nulls as different, and the unique index would then let two "first place
 * overall" rows in.
 *
 * Also the moment a challenge's overall winners were confirmed, on the challenge
 * itself, because "confirmed, and nobody qualified" has no rows to say it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_winners', function (Blueprint $table) {
            $table->id();

            $table->foreignId('game_challenge_id')->constrained('game_challenges')->restrictOnDelete();

            // 0 for the overall standing; 1..n for a round.
            $table->unsignedSmallInteger('round_sequence');

            // Restricted: a winner on record is not removed because the player was.
            $table->foreignId('game_player_id')->constrained('game_players')->restrictOnDelete();

            // The prize place, 1 for the first prize. Not always the player's
            // place on the board: with one round prize each, somebody who has
            // already won is passed over and the prize goes down the board.
            $table->unsignedTinyInteger('place');
            $table->string('prize_label', 120)->default('');

            // Copies. See above.
            $table->string('display_name', 60);
            $table->json('figures');

            // Whether the player could be named in public when the prize was
            // confirmed. A player staff had hidden still wins (hiding is about
            // what is shown, not who competed) but is left off the hall of fame.
            $table->boolean('is_shown')->default(true);

            $table->timestamp('confirmed_at');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('claimed_at')->nullable();
            $table->foreignId('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('claim_note', 255)->nullable();

            $table->timestamps();

            $table->unique(['game_challenge_id', 'round_sequence', 'place'], 'game_winners_one_per_place');
            $table->index(['game_challenge_id', 'game_player_id'], 'game_winners_by_player');
        });

        Schema::table('game_challenges', function (Blueprint $table) {
            $table->timestamp('overall_confirmed_at')->nullable()->after('closed_at');
            $table->foreignId('overall_confirmed_by')->nullable()->after('overall_confirmed_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('game_challenges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overall_confirmed_by');
            $table->dropColumn('overall_confirmed_at');
        });

        Schema::dropIfExists('game_winners');
    }
};
