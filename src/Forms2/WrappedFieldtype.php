<?php

namespace Teamnovu\Formbuilder\Forms2;

use Statamic\Facades\Blink;
use Statamic\Fields\ConfigFields;
use Statamic\Fields\Fields;
use Statamic\Forms\Fieldtypes\Fallback;

/**
 * Statamic 6.44+ only. Wraps a formbuilder fieldtype for the form builder, like
 * Statamic's Fallback, with two differences:
 *
 * - The config fields keep their stored config. Fallback passes them through
 *   toPublishArray(), which turns the nested fields of a grid (the options of
 *   radio buttons, checkboxes and selects) into the editor format. Saving such a
 *   field in the builder then fails with "Undefined array key 'field'".
 *   Reported in https://github.com/statamic/cms/issues/16195
 * - The config fields are cached per wrapped fieldtype. Fallback caches them under
 *   its own handle, so every wrapped fieldtype of a request gets the config fields
 *   of the first one, and values equal to that fieldtype's defaults are dropped
 *   when the builder saves.
 *   Reported in https://github.com/statamic/cms/issues/16196
 *
 * Once Statamic fixes both, FormFieldtypeRepository and this class can be removed.
 */
class WrappedFieldtype extends Fallback
{
    // Statamic reports the handle of the wrapping fieldtype, e.g. in the form summary.
    protected static $handle = 'fallback';

    public function extraConfigFieldItems(): array
    {
        // Config fields added with Fallback::appendConfigField() are keyed by Fallback.
        return array_merge(parent::extraConfigFieldItems(), self::$extraConfigFields[Fallback::class] ?? []);
    }

    public function configFieldItems(): array
    {
        if (! $this->wrappedFieldtype) {
            return parent::configFieldItems();
        }

        return $this->wrappedFieldtype->configFields()->all()->map->config()->all();
    }

    public function configFields(): Fields
    {
        if (! $this->wrappedFieldtype) {
            return parent::configFields();
        }

        return Blink::once($this->blinkKey('config-fields'), fn () => new ConfigFields(
            collect($this->configFieldItems())
                ->merge($this->extraConfigFieldItems())
                ->map(fn (array $field, string $handle): array => compact('handle', 'field'))
        ));
    }

    public function config(?string $key = null, $fallback = null)
    {
        if (! $this->wrappedFieldtype || ! $this->field) {
            return parent::config($key, $fallback);
        }

        $defaults = Blink::once($this->blinkKey('config-field-defaults'), fn () => $this->configFields()->all()->map->defaultValue()->all());

        $config = collect($defaults)->merge($this->field->config());

        return $key
            ? ($config->get($key) ?? $fallback)
            : $config->all();
    }

    private function blinkKey(string $name): string
    {
        return "formbuilder-form-{$name}-{$this->wrappedFieldtype->handle()}";
    }
}
