<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hot_laps', function (Blueprint $table) {
            $table->id();
            // No ON DELETE clause: an event with hot laps cannot be deleted.
            $table->foreignId('event_id')->constrained();
            $table->string('name');
            $table->unsignedInteger('lap_time_ms');
            $table->timestamps(3);

            // The ranking of one edition.
            $table->index(['event_id', 'lap_time_ms']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hot_laps');
    }
};
