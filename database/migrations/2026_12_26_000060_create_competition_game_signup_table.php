<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_game_signup', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signup_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competition_game_id')->constrained()->cascadeOnDelete();
            $table->timestamps(3);

            $table->unique(['signup_id', 'competition_game_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_game_signup');
    }
};
