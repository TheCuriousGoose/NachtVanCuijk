<?php

namespace App\Services\Participants;

use App\Models\Signup;
use Illuminate\Database\Eloquent\Collection;

class SignupCsvExporter
{
    private const COLUMNS = [
        'Voornaam', 'Achternaam', 'E-mail', 'Leerlingnummer', 'Bezoeker', 'Lokaal',
        'Frietkar', 'Frietkar betaald', 'Binnen', 'Competities', 'Ingeschreven op',
    ];

    /** @param  Collection<int, Signup>  $signups */
    public function export(Collection $signups): string
    {
        $handle = fopen('php://temp', 'r+b');
        // Excel needs the byte order mark for UTF-8, and semicolons in a Dutch locale.
        fwrite($handle, "\xEF\xBB\xBF");
        $this->row($handle, self::COLUMNS);

        foreach ($signups as $signup) {
            $this->row($handle, [
                $signup->first_name,
                $signup->last_name,
                $signup->email,
                $signup->student_number,
                $signup->is_visitor ? 'ja' : 'nee',
                (string) $signup->classroom?->number,
                $signup->wants_snack_car ? 'ja' : 'nee',
                $signup->has_paid_snack_car ? 'ja' : 'nee',
                $signup->is_present ? 'ja' : 'nee',
                $signup->competitionGames->pluck('title')->sort()->implode(', '),
                (string) $signup->created_at?->format('d-m-Y H:i'),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param  resource  $handle
     * @param  list<string|null>  $cells
     */
    private function row($handle, array $cells): void
    {
        fputcsv($handle, array_map($this->withoutFormula(...), $cells), ';', '"', '', "\r\n");
    }

    /** Names come from the public form: a spreadsheet must not run one as a formula. */
    private function withoutFormula(?string $cell): string
    {
        $cell = (string) $cell;

        return preg_match('/^(?:[\t\r\n]|\s*[=+\-@])/u', $cell) === 1 ? "'".$cell : $cell;
    }
}
