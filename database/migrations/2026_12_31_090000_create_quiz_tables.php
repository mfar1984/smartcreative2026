<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart Quiz: a live quiz on a big screen, answered from phones.
 *
 * A set holds questions. A session is one playing of a set: it has a code the
 * QR points at, the players who joined with it, and their answers. When the
 * lobby opens the session takes its own copy of the questions, so editing the
 * set afterwards never changes a quiz that is being played or has been.
 *
 * The moments a question opens and closes are kept as milliseconds since 1970,
 * not as timestamps: points depend on how fast an answer came, to the
 * millisecond, and every phone counts down on the same numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_set_id')->constrained('quiz_sets')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('text', 300);
            $table->string('image_path')->nullable();

            // Four answers, in the order A to D, and which one is right (0 to 3).
            $table->json('answers');
            $table->unsignedTinyInteger('correct')->default(0);

            $table->unsignedSmallInteger('seconds')->default(20);

            // standard, double, none
            $table->string('points', 10)->default('standard');
            $table->timestamps();

            $table->index(['quiz_set_id', 'position']);
        });

        Schema::create('quiz_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_set_id')->nullable()->constrained('quiz_sets')->nullOnDelete();
            $table->string('name', 120);
            $table->char('code', 6)->unique();

            // draft, lobby, playing, finished
            $table->string('status', 12)->default('draft')->index();

            // While playing: question, reveal, scores
            $table->string('phase', 12)->nullable();

            // name (scan, type a name, play) or registered (sign in by e-mail first)
            $table->string('join_mode', 12)->default('name');
            $table->boolean('give_icons')->default(true);
            $table->boolean('change_icon')->default(true);
            $table->boolean('block_rude')->default(true);
            $table->unsignedSmallInteger('max_players')->default(200);

            // host (the host presses Next) or auto (by itself after a few seconds)
            $table->string('advance', 8)->default('host');

            // every (after every question) or end (only at the end)
            $table->string('leaderboard', 8)->default('every');

            $table->unsignedTinyInteger('prize_places')->default(3);
            $table->boolean('hall_of_fame')->default(true);

            // The session's own copy of the questions, taken when the lobby opens.
            $table->json('questions')->nullable();

            $table->smallInteger('current_index')->default(-1);
            $table->unsignedBigInteger('opens_at_ms')->nullable();
            $table->unsignedBigInteger('closes_at_ms')->nullable();
            $table->unsignedBigInteger('phase_at_ms')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quiz_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_session_id')->constrained('quiz_sessions')->cascadeOnDelete();

            // Only when the session asks for registered players.
            $table->foreignId('game_player_id')->nullable()->constrained('game_players')->nullOnDelete();

            $table->string('name', 40);

            // The name in small letters, so "Aiman" and "aiman" are one name in a session.
            $table->string('name_key', 40);
            $table->unsignedTinyInteger('avatar')->nullable();

            // What proves which phone is which player. Only its hash is kept.
            $table->char('token_hash', 64)->unique();

            $table->unsignedInteger('score')->default(0);

            // Time spent on correct answers: the quicker of two equal scores is ahead.
            $table->unsignedInteger('time_ms')->default(0);
            $table->unsignedSmallInteger('streak')->default(0);
            $table->unsignedInteger('last_gain')->default(0);
            $table->unsignedSmallInteger('standing')->nullable();
            $table->unsignedSmallInteger('previous_standing')->nullable();
            $table->unsignedSmallInteger('place')->nullable();

            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['quiz_session_id', 'name_key']);
        });

        Schema::create('quiz_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_session_id')->constrained('quiz_sessions')->cascadeOnDelete();
            $table->foreignId('quiz_player_id')->constrained('quiz_players')->cascadeOnDelete();
            $table->unsignedSmallInteger('question_index');
            $table->unsignedTinyInteger('choice');
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('ms')->default(0);
            $table->unsignedInteger('points')->default(0);
            $table->timestamps();

            // One answer a question, whatever a phone sends twice.
            $table->unique(['quiz_player_id', 'question_index']);
            $table->index(['quiz_session_id', 'question_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_players');
        Schema::dropIfExists('quiz_sessions');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quiz_sets');
    }
};
