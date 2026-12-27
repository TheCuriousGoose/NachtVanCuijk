<?php

namespace App\Http\Requests\Panel\Content;

use App\Exceptions\DraftInvalid;
use App\Services\Content\DraftBlocks;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The blocks of the visual editor, for autosave (with "revision") and for rendering. This only
 * checks the outside; App\Services\Content\DraftBlocks checks every block.
 */
class EditorBlocksRequest extends FormRequest
{
    /** Far more than a full page of long texts. */
    public const MAX_BYTES = 2_000_000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Read from the raw body: the global trimming of input would rewrite texts nobody touched.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $body = (string) $this->getContent();

        if (strlen($body) > self::MAX_BYTES) {
            throw new DraftInvalid(['blocks' => ['Deze pagina is te groot om op te slaan.']]);
        }

        $data = json_decode($body, true, 16);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'revision' => [$this->isMethod('PUT') ? 'required' : 'nullable', 'integer', 'min:0'],
            'blocks' => ['present', 'array', 'list', 'max:'.DraftBlocks::MAX_BLOCKS],
        ];
    }

    /** @return list<mixed> */
    public function blocks(): array
    {
        return $this->validated('blocks');
    }
}
