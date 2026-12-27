<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailing_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailing_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('first_name');
            $table->string('status', 20)->default('pending');
            // Set by the one worker that is going to send this mail, before it does so.
            $table->dateTime('claimed_at', 3)->nullable();
            $table->string('error')->nullable();
            $table->dateTime('sent_at', 3)->nullable();
            $table->timestamps(3);

            $table->unique(['mailing_id', 'email']);
            $table->index(['mailing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailing_recipients');
    }
};
