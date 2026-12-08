<?php

namespace Teamnovu\Formbuilder\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Support\Arr;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Multi-file input_file_upload fields only accept uploaded files. Without this rule, a
 * request could submit arbitrary strings that would be saved as if they were uploads.
 * Errors are reported under the field's own handle, like the other upload errors.
 */
class OnlyUploadedFiles implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (Arr::wrap($value) as $item) {
            if ($item !== null && ! $item instanceof UploadedFile) {
                $fail('validation.file')->translate();

                return;
            }
        }
    }
}
