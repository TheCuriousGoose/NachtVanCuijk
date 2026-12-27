<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'We zijn hard op weg naar de 80 en voor de 80ste inschrijving hebben wij iets leuks klaar staan. Meld je snel aan en wie weet gaat deze prijs met jou mee!';

    private const NEW = 'Er zijn al {aanmeldingen} inschrijvingen. Meld je snel aan, zolang er nog plek is!';

    public function up(): void
    {
        $this->replace(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->replace(self::NEW, self::OLD);
    }

    // Only the untouched default: a text somebody wrote stays.
    private function replace(string $from, string $to): void
    {
        DB::table('event_block_items')
            ->whereIn('event_block_id', DB::table('event_blocks')->where('type', 'call-to-action')->select('id'))
            ->where('body', $from)
            ->update(['body' => $to]);
    }
};
