<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The links of the menu on top and of the footer, the same for every edition. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_columns', function (Blueprint $table) {
            $table->id();
            $table->string('heading', 100)->nullable();
            $table->unsignedInteger('position');
            $table->timestamps(3);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('menu', 10);
            // Only footer links have a column.
            $table->foreignId('menu_column_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('link', 2048);
            $table->unsignedInteger('position');
            $table->boolean('is_visible')->default(true);
            $table->timestamps(3);

            $table->index(['menu', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_columns');
    }
};
