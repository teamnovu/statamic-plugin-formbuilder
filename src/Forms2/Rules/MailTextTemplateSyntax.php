<?php

namespace Teamnovu\Formbuilder\Forms2\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Statamic\Fieldtypes\AutocompleteEditor\Mentions;
use Statamic\Forms\Connectors\Email;
use Statamic\Support\Arr;
use Statamic\Support\Str;

/**
 * Statamic 6.44+ only. Applies Statamic's template syntax rule (only trusted users may
 * add Antlers or env syntax to email settings) to the translatable mail_text.
 *
 * Statamic lets a value through when it equals the stored one. The editor submits Bard
 * documents, and converting them back to HTML doesn't reproduce hand-written HTML
 * exactly (<br/> becomes <br>, attributes are reordered, ...). So instead of whole
 * values, this rule compares the template tags: every {{ ... }} and {env:...} in the
 * submitted text must already be part of the stored text.
 */
class MailTextTemplateSyntax implements DataAwareRule, ValidationRule
{
    // An escaped tag (@{{ name }}) is output as text. The @ is part of the tag, so an
    // escaped tag in the stored text doesn't allow the active one.
    private const TAG = '/@?\{\{.*?\}\}|\{env:[^}]*\}/s';

    private array $data = [];

    public function __construct(private Form $form, private ?Field $field)
    {
    }

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->userCanAuthorTemplates()) {
            return;
        }

        [$index, $key] = explode('.', $attribute, 2);

        $allowedTags = $this->tags($this->storedValues(Arr::get($this->data, "{$index}.id"), $key));

        foreach ($this->strings($this->toStoredValue($value)) as $text) {
            if (! $this->onlyUsesTags($text, $allowedTags)) {
                $fail('statamic::validation.email_connection_template_syntax')->translate();

                return;
            }
        }
    }

    /**
     * @param  array<int, string>  $allowedTags
     */
    private function onlyUsesTags(string $text, array $allowedTags): bool
    {
        // Mentions turn into template tags when an email is sent, as in Statamic's rule.
        $text = Mentions::replace($text, []);

        preg_match_all(self::TAG, $text, $matches);

        // The editor writes quotes in text as &quot;. Both spellings render the same, so
        // an unchanged {{ if name == "Ada" }} must still match the stored tag.
        $decode = static fn (string $tag): string => html_entity_decode($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (array_diff(array_map($decode, $matches[0]), array_map($decode, $allowedTags)) !== []) {
            return false;
        }

        // Unclosed or split tags remain after removing the complete ones.
        return ! Str::contains(preg_replace(self::TAG, '', $text), ['{{', '{env:']);
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, string>
     */
    private function tags(array $values): array
    {
        return collect($values)
            ->flatMap(function (string $value): array {
                preg_match_all(self::TAG, Mentions::replace($value, []), $matches);

                return $matches[0];
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function strings(mixed $value): array
    {
        return array_values(array_filter(Arr::flatten(Arr::wrap($value)), is_string(...)));
    }

    // The editor submits Bard documents; they are saved as HTML.
    private function toStoredValue(mixed $value): mixed
    {
        if (! $this->field || ! is_array($value)) {
            return $value;
        }

        try {
            return $this->field->newInstance()->setValue($value)->process()->value();
        } catch (\Throwable) {
            return $value;
        }
    }

    private function userCanAuthorTemplates(): bool
    {
        $user = User::current();

        return $user && ($user->isSuper() || $user->hasPermission('configure forms'));
    }

    /**
     * @return array<int, string>
     */
    private function storedValues(mixed $id, string $key): array
    {
        if (! is_string($id)) {
            return [];
        }

        $connection = collect(Email::normalizeConnections($this->form->connections()->get(Email::handle(), [])))
            ->first(fn (array $connection) => Arr::get($connection, 'id') === $id);

        return $connection ? $this->strings($connection[$key] ?? null) : [];
    }
}
