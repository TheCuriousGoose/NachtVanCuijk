<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per page of an edition, for the unpublished changes of the visual editor. The row
     * stays when a draft is published or discarded, so that its revision only ever goes up.
     */
    public function up(): void
    {
        Schema::create('event_page_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('page', 32);
            $table->longText('content');
            $table->unsignedInteger('revision');
            // Users are no parent of events, so this is not a second cascade path on SQL Server.
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps(3);

            $table->unique(['event_id', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_page_drafts');
    }
};
