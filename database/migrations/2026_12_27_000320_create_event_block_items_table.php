<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_block_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_block_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('icon', 20)->nullable();
            $table->string('image_path')->nullable()->index();
            $table->string('image_alt')->nullable();
            $table->string('image_focus', 20)->nullable();
            $table->string('link_label')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->timestamps(3);

            $table->index(['event_block_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_block_items');
    }
};
