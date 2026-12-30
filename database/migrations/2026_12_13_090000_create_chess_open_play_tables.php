<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open Play: chess between two players, outside any challenge.
 *
 * A player's icon, who their friends are, the games they create and who was
 * invited to each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_players', function (Blueprint $table) {
            // One of the ready-made icons (GamePlayer::ICONS), or none chosen yet.
            $table->unsignedTinyInteger('icon')->nullable()->after('display_name');
        });

        Schema::create('game_friendships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('game_players')->cascadeOnDelete();
            $table->foreignId('addressee_id')->constrained('game_players')->cascadeOnDelete();

            // A request until it is accepted. Declining deletes the row.
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['requester_id', 'addressee_id']);
            $table->index(['addressee_id', 'accepted_at']);
        });

        Schema::create('chess_matches', function (Blueprint $table) {
            $table->id();

            // What is sent to a friend and typed to join: short, no look-alike letters.
            $table->string('code', 12)->unique();

            $table->foreignId('host_id')->constrained('game_players')->cascadeOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->foreignId('white_id')->nullable()->constrained('game_players')->nullOnDelete();

            // Minutes each side starts with, and seconds added after every move.
            $table->unsignedSmallInteger('minutes');
            $table->unsignedSmallInteger('increment')->default(0);

            // anyone, friends (of the host), invited
            $table->string('access', 12)->default('anyone');

            // waiting, playing, finished, closed (the host gave up waiting)
            $table->string('status', 12)->default('waiting')->index();

            // white, black or draw; and how: checkmate, resign, timeout, stalemate, draw_…
            $table->string('result', 8)->nullable();
            $table->string('ending', 20)->nullable();

            // Every move in order, as the numbers the rules use.
            $table->json('moves')->nullable();

            // What each side had left when the present turn began, and when it
            // began, in milliseconds. The clock that is running is worked out
            // from these; nothing is written while a player thinks.
            $table->unsignedInteger('white_ms')->default(0);
            $table->unsignedInteger('black_ms')->default(0);
            $table->unsignedBigInteger('turn_started_ms')->nullable();

            // Goes up with every change, so a page can tell it has the latest.
            $table->unsignedInteger('version')->default(1);

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'access', 'created_at']);
        });

        Schema::create('chess_match_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chess_match_id')->constrained('chess_matches')->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('game_players')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['chess_match_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chess_match_invites');
        Schema::dropIfExists('chess_matches');
        Schema::dropIfExists('game_friendships');

        Schema::table('game_players', function (Blueprint $table) {
            $table->dropColumn('icon');
        });
    }
};
