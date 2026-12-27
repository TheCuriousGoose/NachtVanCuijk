<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The site no longer has F1 hot laps. An old database keeps its own f1HotLaps table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('hot_laps');
    }

    /** The table as it was; the lap times themselves do not come back. */
    public function down(): void
    {
        Schema::create('hot_laps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained();
            $table->string('name');
            $table->unsignedInteger('lap_time_ms');
            $table->timestamps(3);

            $table->index(['event_id', 'lap_time_ms']);
        });
    }
};
