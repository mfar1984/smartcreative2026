<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Challenges, the rounds they are cut into, and what each round plays.
 *
 * Every instant in these four tables is UTC, including a challenge's start and
 * end. That is unlike events.starts_at, which is a wall-clock time somebody
 * typed, and it is deliberate: which round is current is arithmetic on instants,
 * and a wall-clock start would put every round eight hours out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_challenges', function (Blueprint $table) {
            $table->id();

            // Optional. A challenge usually belongs to an event, but a promotion
            // run from the website with no event behind it has to work too.
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();

            $table->string('name');
            $table->string('slug', 80)->unique();
            $table->string('status', 20)->default('draft');

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->unsignedSmallInteger('round_minutes');
            $table->unsignedTinyInteger('attempts_per_round');
            $table->unsignedSmallInteger('entry_cutoff_seconds')->default(180);

            $table->string('prize_mode', 20)->default('both');
            $table->json('points_table');
            $table->unsignedSmallInteger('participation_points')->default(1);
            $table->unsignedTinyInteger('round_prize_places')->default(1);
            $table->unsignedTinyInteger('overall_prize_places')->default(3);
            $table->json('prize_labels')->nullable();
            $table->boolean('one_round_prize_per_player')->default(true);

            $table->string('join_code', 40)->nullable();
            $table->text('rules')->nullable();

            // The module's defaults as they stood when this was created. Copied,
            // not referenced, so changing a default later leaves this alone.
            $table->json('settings')->nullable();

            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            // Kept when the account goes: the challenge and its winners outlive
            // whoever set it up.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('game_challenge_game', function (Blueprint $table) {
            $table->foreignId('game_challenge_id')->constrained('game_challenges')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);

            // Whatever the game asked for on the challenge form. The platform
            // stores it and hands it back without reading it.
            $table->json('options')->nullable();

            $table->primary(['game_challenge_id', 'game_id']);
        });

        Schema::create('game_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_challenge_id')->constrained('game_challenges')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('entries_close_at')->nullable();

            // There is no status column, on purpose. Which round is current is
            // worked out from the clock; a column would need somebody to update
            // it on the second, and here nobody is there to.
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('winners_confirmed_at')->nullable();
            $table->foreignId('winners_confirmed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unique(['game_challenge_id', 'sequence']);
            $table->index(['game_challenge_id', 'settled_at', 'ends_at']);
        });

        Schema::create('game_round_setups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_round_id')->constrained('game_rounds')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->restrictOnDelete();

            $table->json('setup');

            // Worked out by the game once and kept, so checking a result never
            // needs to understand what the game is.
            $table->unsignedInteger('floor_value');
            $table->unsignedInteger('limit_value');

            $table->unique(['game_round_id', 'game_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_round_setups');
        Schema::dropIfExists('game_rounds');
        Schema::dropIfExists('game_challenge_game');
        Schema::dropIfExists('game_challenges');
    }
};
