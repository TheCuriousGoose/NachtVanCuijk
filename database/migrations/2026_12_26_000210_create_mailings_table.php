<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailings', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('body');
            $table->string('button_label')->nullable();
            $table->string('button_url', 2048)->nullable();
            $table->string('audience', 20);
            // Without its edition an "edition" mailing has no audience; it never falls back to everyone.
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('exclude_current')->default(true);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('finished_at', 3)->nullable();
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailings');
    }
};
