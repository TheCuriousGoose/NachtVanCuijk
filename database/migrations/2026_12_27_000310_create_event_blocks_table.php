<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('page', 32);
            $table->string('type', 32);
            $table->unsignedInteger('position');
            $table->boolean('is_visible')->default(true);
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('button_label')->nullable();
            $table->string('button_url', 2048)->nullable();
            $table->string('image_path')->nullable()->index();
            $table->string('image_alt')->nullable();
            $table->string('image_focus', 20)->nullable();
            $table->timestamps(3);

            $table->index(['event_id', 'page', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_blocks');
    }
};
