<?php

namespace App\Http\Requests\Panel\Concerns;

use App\Services\Images\ImageUploads;

/** The rules for an uploaded image: JPG, PNG or WebP, judged by content and by extension. Never SVG. */
trait ValidatesImage
{
    /** @return array<int, string> */
    protected function imageRules(bool $required): array
    {
        return [
            'bail',
            $required ? 'required' : 'nullable',
            'file',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'extensions:jpg,jpeg,png,webp',
            'max:'.ImageUploads::MAX_KILOBYTES,
        ];
    }

    /** @return array<string, string> */
    protected function imageMessages(string $field): array
    {
        $type = 'Kies een JPG-, PNG- of WebP-afbeelding.';

        return [
            "{$field}.required" => 'Kies een afbeelding.',
            "{$field}.file" => $type,
            "{$field}.image" => $type,
            "{$field}.mimes" => $type,
            "{$field}.extensions" => $type,
            "{$field}.max" => 'De afbeelding mag niet groter zijn dan 15 MB.',
            // PHP itself refused the file, which happens when it is larger than upload_max_filesize.
            "{$field}.uploaded" => 'Het bestand is niet aangekomen, waarschijnlijk omdat het te groot is. Het mag hooguit 15 MB zijn.',
        ];
    }
}
