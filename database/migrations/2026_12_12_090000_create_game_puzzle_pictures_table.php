<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pictures the puzzle game cuts up.
 *
 * A row is one picture as the game uses it: already shrunk, turned the right way
 * up and saved in a form every phone can draw. What staff uploaded is not kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_puzzle_pictures', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);

            // Named after what is in the file, so the same picture uploaded
            // twice is one file, and a URL cannot be guessed from an id.
            $table->string('path')->unique();
            $table->string('thumb_path');

            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('bytes');

            // The smallest number of pieces at which too many pieces would be
            // plain colour to tell apart. Null when the picture is busy enough
            // for every size.
            $table->unsignedSmallInteger('flat_from')->nullable();

            // Who said the organiser may use this picture. Never null: a
            // picture is not stored without it.
            $table->foreignId('rights_confirmed_by')->nullable()->constrained('users')->nullOnDelete();

            // Retired: no new challenge can choose it. Challenges that already
            // have it keep it.
            $table->timestamp('retired_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_puzzle_pictures');
    }
};
