<?php

namespace Teamnovu\Formbuilder\Forms2\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Forms\Connectors\Rules\EmailConnectionView;

/**
 * Statamic 6.44+ only. Statamic refuses namespaced views for email connections, which
 * would reject the formbuilder's own email templates (formbuilder::emails/...) unless
 * the views are published. This allows exactly those templates and leaves every other
 * value to Statamic's rule.
 */
class EmailView implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->isFormbuilderEmailView($value)) {
            return;
        }

        (new EmailConnectionView)->validate($attribute, $value, $fail);
    }

    private function isFormbuilderEmailView(string $value): bool
    {
        return ! str_contains($value, '..')
            && str_starts_with(str_replace('.', '/', $value), 'formbuilder::emails/')
            && view()->exists($value);
    }
}
