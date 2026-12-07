<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each player finished in each round, and what it was worth.
 *
 * One row per player per game per round, written when the round is settled and
 * at no other time. Every total on every board is a sum over these rows: there
 * is no column anywhere that is added to as results come in, so a total can
 * never drift away from the results that make it up.
 *
 * When a result is struck out after its round was settled, the round's rows are
 * deleted and written again. They are never edited in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_round_results', function (Blueprint $table) {
            $table->id();

            // Restricted, like the runs themselves: what the prizes were given
            // on is not removed because something above it was.
            $table->foreignId('game_challenge_id')->constrained('game_challenges')->restrictOnDelete();
            $table->foreignId('game_round_id')->constrained('game_rounds')->restrictOnDelete();
            $table->foreignId('game_id')->constrained('games')->restrictOnDelete();
            $table->foreignId('game_player_id')->constrained('game_players')->restrictOnDelete();

            // The run that earned the place: the player's best in the round.
            $table->foreignId('game_attempt_id')->constrained('game_attempts')->restrictOnDelete();

            $table->unsignedInteger('best_value');

            // When that run finished, to the millisecond. It is what separates
            // two players on the same result: whoever got there first.
            $table->dateTime('achieved_at', 3);

            $table->unsignedSmallInteger('rank');
            $table->unsignedSmallInteger('points');

            // The second net under settling: two requests that both believed the
            // round was theirs to settle cannot both write a player's row.
            $table->unique(['game_round_id', 'game_id', 'game_player_id'], 'game_round_results_one_per_player');

            $table->index(['game_challenge_id', 'game_player_id'], 'game_round_results_totals');
            $table->index(['game_round_id', 'game_id', 'rank'], 'game_round_results_board');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_round_results');
    }
};
