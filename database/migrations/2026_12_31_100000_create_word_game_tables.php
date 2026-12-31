<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart Words: a game of making words on a board.
 *
 * The word lists (one for each language, with what staff added or blocked on
 * top), the games two players play against each other, and the tournaments
 * those games can belong to. The game against the computer needs no table of
 * its own: it is an ordinary game on a challenge.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The base list of a language. Loaded once from a file; staff do not edit it.
        Schema::create('word_entries', function (Blueprint $table) {
            $table->id();
            $table->string('language', 2);
            $table->string('word', 15);

            $table->unique(['language', 'word']);
        });

        // What staff changed on top of the base list: a word added, or a word blocked.
        Schema::create('word_changes', function (Blueprint $table) {
            $table->id();
            $table->string('language', 2);
            $table->string('word', 15);

            // added, blocked
            $table->string('change', 8);
            $table->string('note', 160)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['language', 'word']);
        });

        Schema::create('word_tournaments', function (Blueprint $table) {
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

            // The words: ms or en, and what happens to a word that is not in
            // the list (keep the turn, or lose it).
            $table->string('language', 2)->default('ms');
            $table->string('wrong_word', 8)->default('keep');

            // The board: 11, 13 or 15 squares a side, and how it looks.
            $table->unsignedTinyInteger('size')->default(13);
            $table->string('look', 12)->default('paper');

            // Minutes each player has for the whole game (0 for no clock), the
            // minutes of a bracket game played again after a draw, and the
            // points for using all seven letters in one turn.
            $table->unsignedSmallInteger('minutes')->default(10);
            $table->unsignedSmallInteger('replay_minutes')->default(5);
            $table->unsignedSmallInteger('bonus')->default(40);

            $table->unsignedTinyInteger('prize_places')->default(3);
            $table->boolean('hall_of_fame')->default(true);
            $table->text('rules_note')->nullable();

            // [{ name, path }], shown on the big screen.
            $table->json('sponsors')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('word_tournament_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('word_tournament_id')->constrained('word_tournaments')->cascadeOnDelete();
            $table->foreignId('game_player_id')->constrained('game_players')->cascadeOnDelete();

            // Where they start in the bracket, and where they finished.
            $table->unsignedSmallInteger('seed')->nullable();
            $table->unsignedSmallInteger('place')->nullable();
            $table->timestamps();

            $table->unique(['word_tournament_id', 'game_player_id'], 'word_tournament_players_one_each');
        });

        Schema::create('word_pairings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('word_tournament_id')->constrained('word_tournaments')->cascadeOnDelete();

            // league, upper, lower, final
            $table->string('stage', 8);
            $table->unsignedTinyInteger('round');
            $table->unsignedTinyInteger('slot');

            // "R3.2", "U1.1", "L2.1", "GF": how other pairings name this one.
            $table->string('key', 12);
            $table->string('label', 60);

            // The two seats, as in a chess tournament: a player, a bye, or not
            // known yet, and then *_from says where the player comes from.
            $table->foreignId('a_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->foreignId('b_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->boolean('a_bye')->default(false);
            $table->boolean('b_bye')->default(false);
            $table->string('a_from', 12)->nullable();
            $table->string('b_from', 12)->nullable();

            // Which seat plays first in the next game: a or b.
            $table->string('white', 1)->default('a');

            $table->timestamp('a_ready_at')->nullable();
            $table->timestamp('b_ready_at')->nullable();

            // pending, ready, playing, done
            $table->string('status', 8)->default('pending')->index();

            // a, b or draw. A bracket pairing is never left drawn: it is played again.
            $table->string('result', 4)->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->foreignId('loser_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->boolean('walkover')->default(false);
            $table->unsignedTinyInteger('games_played')->default(0);

            // What each seat scored and let in, for the league table, and what
            // each spent on its clock.
            $table->unsignedInteger('a_score')->default(0);
            $table->unsignedInteger('b_score')->default(0);
            $table->unsignedInteger('a_used_ms')->default(0);
            $table->unsignedInteger('b_used_ms')->default(0);

            $table->timestamps();

            $table->unique(['word_tournament_id', 'key']);
        });

        Schema::create('word_matches', function (Blueprint $table) {
            $table->id();

            // What is sent to a friend and typed to join: short, no look-alike letters.
            $table->string('code', 12)->unique();

            $table->foreignId('host_id')->constrained('game_players')->cascadeOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained('game_players')->nullOnDelete();

            // Set when the game belongs to a tournament. Open Play games have none.
            $table->foreignId('word_pairing_id')->nullable()->constrained('word_pairings')->nullOnDelete();

            $table->string('language', 2)->default('ms');
            $table->unsignedTinyInteger('size')->default(13);
            $table->string('look', 12)->default('paper');
            $table->string('wrong_word', 8)->default('keep');
            $table->unsignedSmallInteger('bonus')->default(40);

            // Minutes each player has for the whole game. 0 is no clock.
            $table->unsignedSmallInteger('minutes')->default(10);

            // anyone, friends (of the host), invited
            $table->string('access', 12)->default('anyone');

            // waiting, playing, finished, closed (the host gave up waiting)
            $table->string('status', 12)->default('waiting')->index();

            // host or guest: who plays first, and whose turn it is.
            $table->string('first', 5)->nullable();
            $table->string('turn', 5)->nullable();

            // host, guest or draw; and how: out, passes, timeout, resign, walkover
            $table->string('result', 8)->nullable();
            $table->string('ending', 20)->nullable();

            $table->unsignedInteger('host_score')->default(0);
            $table->unsignedInteger('guest_score')->default(0);

            // The board, both hands, the bag and every turn so far. Only the
            // server reads all of it: a player is sent their own hand and no other.
            $table->json('state')->nullable();

            // What each player had left when the present turn began, and when
            // it began, in milliseconds.
            $table->unsignedInteger('host_ms')->default(0);
            $table->unsignedInteger('guest_ms')->default(0);
            $table->unsignedBigInteger('turn_started_ms')->nullable();

            // Goes up with every change, so a page can tell it has the latest.
            $table->unsignedInteger('version')->default(1);

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'access', 'created_at']);
        });

        Schema::create('word_match_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('word_match_id')->constrained('word_matches')->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('game_players')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['word_match_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('word_match_invites');
        Schema::dropIfExists('word_matches');
        Schema::dropIfExists('word_pairings');
        Schema::dropIfExists('word_tournament_players');
        Schema::dropIfExists('word_tournaments');
        Schema::dropIfExists('word_changes');
        Schema::dropIfExists('word_entries');
    }
};
