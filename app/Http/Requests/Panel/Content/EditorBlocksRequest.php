<?php

namespace App\Http\Requests\Panel\Content;

use App\Exceptions\DraftInvalidException;
use App\Services\Content\DraftBlockValidator;
use Illuminate\Foundation\Http\FormRequest;

class EditorBlocksRequest extends FormRequest
{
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
            throw new DraftInvalidException(['blocks' => ['Deze pagina is te groot om op te slaan.']]);
        }

        $data = json_decode($body, true, 16);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'revision' => [$this->isMethod('PUT') ? 'required' : 'nullable', 'integer', 'min:0'],
            'blocks' => ['present', 'array', 'list', 'max:'.DraftBlockValidator::MAX_BLOCKS],
        ];
    }

    /** @return list<mixed> */
    public function blocks(): array
    {
        return $this->validated('blocks');
    }
}
