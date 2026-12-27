<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            // Nobody gave consent before the checkbox existed, so existing rows get false.
            $table->boolean('wants_updates')->default(false);
            $table->dateTime('confirmation_sent_at', 3)->nullable();
            $table->dateTime('confirmation_failed_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->dropColumn(['wants_updates', 'confirmation_sent_at', 'confirmation_failed_at']);
        });
    }
};
