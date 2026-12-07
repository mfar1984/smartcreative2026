<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The catalogue of games the Games module can run.
 *
 * One row per game, holding only what staff may change: its name, its description,
 * whether it is offered, and where it sits in a list. The rally game is the first
 * row; a second game is another row, not another table.
 *
 * The class that runs a game is deliberately NOT a column here. It is mapped from
 * the slug in config/games.php. A class name in the database would mean anybody
 * who can write to this table can choose which code the server runs.
 *
 * Nothing in this module reads or writes a tournament table, and nothing outside
 * it reads this one, so an install with this table empty behaves exactly as it did
 * before the table existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();

            // "rally". What config/games.php is keyed on, and what appears in URLs.
            $table->string('slug', 60)->unique();

            $table->string('name');
            $table->text('description')->nullable();

            // time_asc (lower wins) | score_desc (higher wins)
            $table->string('result_kind', 20);

            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
