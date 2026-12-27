<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signups', function (Blueprint $table) {
            $table->id();
            // No ON DELETE clause: an event with signups cannot be deleted.
            $table->foreignId('event_id')->constrained();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('student_number', 50);
            $table->string('email');
            $table->boolean('is_visitor')->default(false);
            $table->boolean('wants_snack_car')->default(false);
            $table->boolean('is_present')->default(false);
            $table->boolean('has_paid_snack_car')->default(false);
            $table->timestamps(3);

            // Not unique: imported data may hold duplicates. The application validates uniqueness.
            $table->index(['event_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signups');
    }
};
