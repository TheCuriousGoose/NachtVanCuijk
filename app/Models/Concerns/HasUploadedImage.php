<?php

namespace App\Models\Concerns;

use App\Services\Images\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

trait HasUploadedImage
{
    abstract public function imageColumn(): string;

    abstract public function imageFolder(): string;

    /**
     * The old image is only removed after saving succeeded, a new one is removed when it fails.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function saveWithImage(array $attributes, ?UploadedFile $image, string $field): void
    {
        $column = $this->imageColumn();
        $previous = $this->getAttribute($column);
        $stored = null;

        if ($image !== null) {
            $stored = app(ImageUploadService::class)->store($image, $this->imageFolder(), $field);
            $attributes[$column] = $stored;
        }

        try {
            $this->fill($attributes)->save();
        } catch (Throwable $exception) {
            if ($stored !== null) {
                app(ImageUploadService::class)->delete($stored, $this->imageFolder());
            }

            throw $exception;
        }

        if ($previous !== $this->getAttribute($column)) {
            DB::afterCommit(fn () => $this->removeUpload($previous));
        }
    }

    public function deleteWithImage(): void
    {
        $path = $this->getAttribute($this->imageColumn());

        $this->delete();

        // Waits for a surrounding transaction: a rollback must not leave a record without its file.
        DB::afterCommit(fn () => $this->removeUpload($path));
    }

    /** Removes an uploaded file of this model, unless another record still shows it. */
    private function removeUpload(?string $path): void
    {
        if ($path !== null && ! static::query()->where($this->imageColumn(), $path)->exists()) {
            app(ImageUploadService::class)->delete($path, $this->imageFolder());
        }
    }
}
