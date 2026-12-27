<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dateTime('ends_at', 3)->nullable();
            $table->string('location_name')->nullable();
            $table->string('location_address')->nullable();
        });

        // Editions until now ran until 7:00 at the school.
        foreach (DB::table('events')->orderBy('id')->get(['id', 'starts_at']) as $event) {
            DB::table('events')->where('id', $event->id)->update([
                'ends_at' => Carbon::parse($event->starts_at)->addDay()->setTime(7, 0),
                'location_name' => 'Koning Willem 1 College',
                'location_address' => 'Jan van Cuijkstraat 52, 5431 GC Cuijk',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['ends_at', 'location_name', 'location_address']);
        });
    }
};
