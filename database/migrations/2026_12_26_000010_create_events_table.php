<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Wall-clock time in the app timezone.
            $table->dateTime('starts_at', 3);
            $table->decimal('snack_car_price', 8, 2)->default(0);
            $table->boolean('is_active')->default(false);
            // Closed by hand: the edition stays active, but nobody new can sign up.
            $table->boolean('signups_open')->default(true);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
