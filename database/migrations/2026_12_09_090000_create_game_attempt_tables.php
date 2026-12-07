<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every run anybody starts, and what was recorded of it.
 *
 * A row is written the moment a run STARTS, not when it ends, and it is never
 * removed. That is how the limit on attempts holds: closing the tab, losing the
 * signal or simply giving up leaves the row behind, and the row is what is
 * counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_attempts', function (Blueprint $table) {
            $table->id();

            /*
             | restrictOnDelete on all four. A challenge, a round, a game or a
             | player that has a run against it is a record; the database refuses
             | to let any of them be removed from under their results, whatever
             | the code above it was persuaded to try.
             */
            $table->foreignId('game_challenge_id')->constrained('game_challenges')->restrictOnDelete();
            $table->foreignId('game_round_id')->constrained('game_rounds')->restrictOnDelete();
            $table->foreignId('game_id')->constrained('games')->restrictOnDelete();
            $table->foreignId('game_player_id')->constrained('game_players')->restrictOnDelete();

            // First, second, third run of this player at this game in this round.
            $table->unsignedTinyInteger('sequence');

            // sha256 of the token the browser was handed. The token itself is
            // never stored: whoever holds it owns the run, so a copy of this
            // table must not be a pile of them.
            $table->char('token_hash', 64)->unique();

            // running | finished | abandoned | expired
            $table->string('status', 12)->default('running');

            /*
             | To the millisecond, because results are. started_at is the server's
             | own clock at the moment the run was handed out; nothing the browser
             | says about the time is stored in either of the other two.
             */
            $table->dateTime('started_at', 3);
            $table->dateTime('deadline_at', 3);
            $table->dateTime('finished_at', 3)->nullable();

            // What the browser reported: milliseconds for a time, points for a score.
            $table->unsignedInteger('result_value')->nullable();

            // What the server's clock measured between start and finish.
            $table->unsignedInteger('server_elapsed_ms')->nullable();

            $table->json('splits')->nullable();

            // accepted | flagged | rejected, and why, for staff.
            $table->string('verdict', 10)->nullable();
            $table->json('verdict_reasons')->nullable();

            // Struck out by staff after the fact. Still counts as an attempt used.
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            // The second net under the limit. The lock in AttemptGate is the
            // first; if two starts ever got past it they would both be writing
            // the same sequence, and one of them fails here.
            $table->unique(['game_round_id', 'game_id', 'game_player_id', 'sequence'], 'game_attempts_one_per_sequence');

            // A round's leaderboard: its counted results, best first.
            $table->index(['game_round_id', 'game_id', 'verdict', 'result_value'], 'game_attempts_board');

            // "Has this player a run in progress?"
            $table->index(['game_player_id', 'status']);

            $table->index('game_challenge_id');
        });

        /*
         | The recording of a run, kept apart from the run. A trace is twenty
         | kilobytes and is read by one person, on one screen, when a result is
         | questioned; the table above is read by every leaderboard.
         */
        Schema::create('game_attempt_traces', function (Blueprint $table) {
            $table->foreignId('game_attempt_id')->primary()->constrained('game_attempts')->cascadeOnDelete();
            $table->mediumText('trace');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_attempt_traces');
        Schema::dropIfExists('game_attempts');
    }
};
