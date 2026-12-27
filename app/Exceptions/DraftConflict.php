<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The page changed elsewhere since the editor read it, so saving would overwrite someone's work. */
class DraftConflict extends RuntimeException implements ShouldntReport
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** The draft was saved, published or discarded elsewhere. */
    public static function draft(): self
    {
        return new self('draft', 'Deze pagina is intussen ergens anders bewerkt. Er is niets overschreven. Laad de pagina opnieuw om verder te gaan.');
    }

    /** The published blocks changed, for example through the simple form. */
    public static function live(): self
    {
        return new self('live', 'De pagina op de website is intussen aangepast. Er is niets overschreven. Gooi het concept weg om met de nieuwe versie verder te gaan.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['reason' => $this->reason, 'message' => $this->getMessage()], 409);
    }
}
