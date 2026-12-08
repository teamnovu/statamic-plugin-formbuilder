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
 * values, this rule compares the template tags: the {{ ... }} and {env:...} tags of a
 * submitted text must be those of a stored text, in the same order, or there must be
 * none. The text around them may change, but tags can't be added, removed or moved.
 * Removing a tag such as {{ noparse }} or {{ if }} would evaluate tags that the stored
 * text outputs as text or skips.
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

        $storedTags = array_map($this->tags(...), $this->storedValues(Arr::get($this->data, "{$index}.id"), $key));

        foreach ($this->strings($this->toStoredValue($value)) as $text) {
            if (! $this->usesStoredTags($text, $storedTags)) {
                $fail('statamic::validation.email_connection_template_syntax')->translate();

                return;
            }
        }
    }

    /**
     * @param  array<int, array<int, string>>  $storedTags  The tags of each stored text.
     */
    private function usesStoredTags(string $text, array $storedTags): bool
    {
        $tags = $this->tags($text);

        // A text without tags can't evaluate anything; one of a stored text, e.g. of another
        // site, evaluates as there.
        if ($tags !== [] && ! in_array($tags, $storedTags, true)) {
            return false;
        }

        // Unclosed or split tags remain after removing the complete ones.
        return ! Str::contains(preg_replace(self::TAG, '', Mentions::replace($text, [])), ['{{', '{env:']);
    }

    /**
     * The template tags of a text, in order.
     *
     * @return array<int, string>
     */
    private function tags(string $text): array
    {
        // Mentions turn into template tags when an email is sent, as in Statamic's rule.
        preg_match_all(self::TAG, Mentions::replace($text, []), $matches);

        // The editor writes quotes in text as &quot;. Both spellings render the same, so
        // an unchanged {{ if name == "Ada" }} must still match the stored tag.
        return array_map(static fn (string $tag): string => html_entity_decode($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[0]);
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
