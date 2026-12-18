<?php

namespace Teamnovu\Formbuilder\Tests\Fixtures;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

// A class-based rule as editors write it in a field's validation config.
class NoVirusFileName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value instanceof UploadedFile && str_contains($value->getClientOriginalName(), 'virus')) {
            $fail('The :attribute looks dangerous.');
        }
    }
}
