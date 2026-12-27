<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STANDARD = [
        'home' => '',
        'about' => 'about',
        'make-a-wish' => 'make-a-wish',
        'contact' => 'contact',
        'signup' => 'signup',
        'confirmation' => 'signup/confirmation',
        'competitions' => 'competitions',
        'terms' => 'terms',
    ];

    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('title', 100)->nullable();
            $table->string('slug', 100)->unique();
            $table->string('restore_slug', 100)->nullable();
            $table->string('description', 300)->nullable();
            $table->dateTime('trashed_at', 3)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps(3);
        });

        Schema::create('page_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_slug', 100)->unique();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->timestamps(3);
        });

        Schema::create('hidden_event_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('page', 32);

            $table->unique(['event_id', 'page']);
        });

        foreach (self::STANDARD as $key => $slug) {
            DB::table('pages')->insert(['key' => $key, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hidden_event_pages');
        Schema::dropIfExists('page_redirects');
        Schema::dropIfExists('pages');
    }
};
