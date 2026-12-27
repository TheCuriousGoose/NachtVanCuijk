<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Blocks from the visual editor that are refused. The errors are keyed by the editor's own keys. */
class DraftInvalid extends RuntimeException implements ShouldntReport
{
    /** @param  array<string, list<string>>  $errors  for example "n-1.items.n-2.title" */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Niet opgeslagen: controleer de gemarkeerde velden.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'errors' => $this->errors], 422);
    }
}
