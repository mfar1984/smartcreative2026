<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chess tournaments: player against player, as a league, a bracket, or a
 * league followed by Upper and Lower brackets.
 *
 * A tournament has players and pairings. A pairing is one meeting of two
 * players; the game itself is a row of chess_matches, the same table Open Play
 * uses, so the board, the rules and the clocks are the same in both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chess_tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();

            // draft, registration, league, bracket, finished
            $table->string('status', 16)->default('draft')->index();

            // league, bracket, league_bracket
            $table->string('format', 16)->default('league_bracket');
            $table->unsignedTinyInteger('league_rounds')->default(5);
            $table->unsignedTinyInteger('current_round')->default(0);

            // How many go from the league into each bracket.
            $table->unsignedTinyInteger('upper_size')->default(4);
            $table->unsignedTinyInteger('lower_size')->default(4);

            $table->unsignedSmallInteger('max_players')->default(16);

            // Minutes each side starts with, seconds added a move, and the
            // minutes of a bracket game played again after a draw.
            $table->unsignedSmallInteger('minutes')->default(5);
            $table->unsignedSmallInteger('increment')->default(0);
            $table->unsignedSmallInteger('replay_minutes')->default(3);

            $table->unsignedTinyInteger('prize_places')->default(3);
            $table->text('rules_note')->nullable();

            // How it looks. The colours are the ones players may pick from:
            // light for whoever plays White, dark for whoever plays Black.
            $table->string('board', 20)->default('carbon');
            $table->json('light_pieces');
            $table->json('dark_pieces');
            $table->string('background', 20)->default('arena');
            $table->string('background_path')->nullable();

            // [{ name, path }], shown on the big screen.
            $table->json('sponsors')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chess_tournament_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chess_tournament_id')->constrained('chess_tournaments')->cascadeOnDelete();
            $table->foreignId('game_player_id')->constrained('game_players')->cascadeOnDelete();

            // Where they start in the bracket, and where they finished.
            $table->unsignedSmallInteger('seed')->nullable();
            $table->unsignedSmallInteger('place')->nullable();

            // The colours they chose: one for when they play White, one for Black.
            $table->string('light', 20)->nullable();
            $table->string('dark', 20)->nullable();
            $table->timestamps();

            // Named: the name Laravel would make is longer than MySQL allows.
            $table->unique(['chess_tournament_id', 'game_player_id'], 'chess_tournament_players_one_each');
        });

        Schema::create('chess_pairings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chess_tournament_id')->constrained('chess_tournaments')->cascadeOnDelete();

            // league, upper, lower, final
            $table->string('stage', 8);
            $table->unsignedTinyInteger('round');
            $table->unsignedTinyInteger('slot');

            // "R3.2", "U1.1", "L2.1", "GF": how other pairings name this one.
            $table->string('key', 12);
            $table->string('label', 60);

            // The two seats. A seat is a player, a bye, or not known yet; when
            // it is not known, *_from says where it comes from: "S:3" the third
            // seed, "W:U1.1" the winner of that pairing, "L:U1.1" its loser.
            $table->foreignId('a_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->foreignId('b_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->boolean('a_bye')->default(false);
            $table->boolean('b_bye')->default(false);
            $table->string('a_from', 12)->nullable();
            $table->string('b_from', 12)->nullable();

            // Which seat plays White in the next game: a or b.
            $table->string('white', 1)->default('a');

            $table->timestamp('a_ready_at')->nullable();
            $table->timestamp('b_ready_at')->nullable();

            // pending (a seat is not known), ready (waiting for both to press
            // Ready), playing, done
            $table->string('status', 8)->default('pending')->index();

            // a, b or draw. A bracket pairing is never left drawn: it is played again.
            $table->string('result', 4)->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->foreignId('loser_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->boolean('walkover')->default(false);
            $table->unsignedTinyInteger('games_played')->default(0);

            // What each seat spent on its clock, for the tie-break.
            $table->unsignedInteger('a_used_ms')->default(0);
            $table->unsignedInteger('b_used_ms')->default(0);

            $table->timestamps();

            $table->unique(['chess_tournament_id', 'key']);
        });

        Schema::table('chess_matches', function (Blueprint $table) {
            // Set when the game belongs to a tournament. Open Play games have none.
            $table->foreignId('chess_pairing_id')->nullable()->after('guest_id')->constrained('chess_pairings')->nullOnDelete();

            // The colours of this game's pieces, when a tournament set them.
            $table->string('light', 20)->nullable()->after('access');
            $table->string('dark', 20)->nullable()->after('light');
        });
    }

    public function down(): void
    {
        Schema::table('chess_matches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('chess_pairing_id');
            $table->dropColumn(['light', 'dark']);
        });

        Schema::dropIfExists('chess_pairings');
        Schema::dropIfExists('chess_tournament_players');
        Schema::dropIfExists('chess_tournaments');
    }
};
