<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The people who play, how they prove an e-mail address is theirs, and which
 * challenges they have joined.
 *
 * A table of their own, not `users`. `users` is staff, with roles and
 * admin.access; putting the public in it would mean every permission check has
 * to remember to leave them out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_players', function (Blueprint $table) {
            $table->id();

            // Lower case, always. Null once the player has been anonymised, which
            // is why the unique index has to allow more than one null.
            $table->string('email', 190)->nullable()->unique();
            $table->string('display_name', 40)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();

            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('consent_recorded_at')->nullable();
            $table->string('consent_ip', 45)->nullable();

            // Kept off every public board by staff, without stopping them playing.
            $table->boolean('is_hidden')->default(false);

            $table->timestamp('banned_at')->nullable();
            $table->string('banned_reason')->nullable();
            $table->foreignId('banned_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('anonymised_at')->nullable();
            $table->rememberToken();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamps();
        });

        /*
         | Shaped like collection_verifications on purpose: the same three rules
         | hold. The code is hashed before it touches this table, it belongs to
         | one address, and it is spent on success or when the tries run out.
         */
        Schema::create('game_login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts');
            $table->timestamp('expires_at');

            // Set only once the message has really gone, or the code has been
            // shown on a staff screen. A code without it cannot be entered, and
            // does not count towards either sending limit.
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('burned_at')->nullable();

            // Filled for a booth pass: who read the code out.
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('issued_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['email', 'sent_at']);
            $table->index(['issued_ip', 'sent_at']);
        });

        // That this player accepted the rules of this challenge. Rules differ
        // from one challenge to the next, so it cannot be kept on the player.
        Schema::create('game_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_challenge_id')->constrained('game_challenges')->cascadeOnDelete();
            $table->foreignId('game_player_id')->constrained('game_players')->cascadeOnDelete();
            $table->timestamp('rules_accepted_at');
            $table->string('joined_ip', 45)->nullable();
            $table->timestamps();

            $table->unique(['game_challenge_id', 'game_player_id']);
            $table->index('game_player_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_enrolments');
        Schema::dropIfExists('game_login_codes');
        Schema::dropIfExists('game_players');
    }
};
