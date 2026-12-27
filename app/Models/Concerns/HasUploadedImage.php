<?php

namespace App\Models\Concerns;

use App\Services\Images\ImageUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A model with one image whose column holds a path usable with asset(). Uploads go through
 * App\Services\Images\ImageUploads. Other paths, such as the bundled "images/..." files, are never touched.
 */
trait HasUploadedImage
{
    /** The column with the path. */
    abstract public function imageColumn(): string;

    /** The folder on the public disk for uploads. */
    abstract public function imageFolder(): string;

    /**
     * Saves the attributes and, when given, a new image. A new file is removed again when saving fails;
     * the old one is only removed after saving succeeded.
     *
     * @param  array<string, mixed>  $attributes
     * @param  string  $field  the form field to report a failed upload on
     *
     * @throws ValidationException when the file cannot be written
     */
    public function saveWithImage(array $attributes, ?UploadedFile $image, string $field): void
    {
        $column = $this->imageColumn();
        $previous = $this->getAttribute($column);
        $stored = null;

        if ($image !== null) {
            $stored = app(ImageUploads::class)->store($image, $this->imageFolder(), $field);
            $attributes[$column] = $stored;
        }

        try {
            $this->fill($attributes)->save();
        } catch (Throwable $exception) {
            if ($stored !== null) {
                app(ImageUploads::class)->delete($stored, $this->imageFolder());
            }

            throw $exception;
        }

        if ($previous !== $this->getAttribute($column)) {
            DB::afterCommit(fn () => $this->removeUpload($previous));
        }
    }

    /** Deletes the record and after that its uploaded file. */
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
            app(ImageUploads::class)->delete($path, $this->imageFolder());
        }
    }
}
